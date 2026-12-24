<?php
/**
 * Checks that the app uses only what FUNCTIONS.md allows, and a few rules that keep it safe.
 * It finds mistakes. It is not a sandbox: code that wants to get around it can.
 *
 * Usage: php tools/check.php [folder]
 */

if ( 'cli' !== PHP_SAPI || defined( 'ABSPATH' ) ) {
	exit;
}

const SKIP = array( 'node_modules', 'tools', 'tests', '.site', '.git' );

// Functions that take a callback, and its place.
const CALLBACKS = array(
	'add_action'                 => 1,
	'add_filter'                 => 1,
	'register_activation_hook'   => 1,
	'register_deactivation_hook' => 1,
	'array_map'                  => 0,
	'array_filter'               => 1,
	'array_reduce'               => 1,
	'usort'                      => 1,
	'uasort'                     => 1,
	'uksort'                     => 1,
);

/**
 * Reads the tables. A cell can hold several names, each in backticks and with or without arguments.
 */
function read_tables( string $file ): array {
	$tables  = array();
	$section = '';
	foreach ( file( $file ) as $line ) {
		if ( preg_match( '/^## (.+)$/', trim( $line ), $match ) ) {
			$section = $match[1];
		} elseif ( preg_match( '/^\| (`.+?`) \|/', $line, $match ) ) {
			preg_match_all( '/`([\w*]+)/', $match[1], $names );
			$tables[ $section ] = array_merge( $tables[ $section ] ?? array(), $names[1] );
		}
	}
	return $tables;
}

final class Checker {
	public array $problems  = array();
	private array $own      = array();
	private array $classes  = array( 'self', 'static', 'parent' );
	private array $files    = array();
	private string $file    = '';
	private array $tokens   = array();
	private array $functions;
	private array $safe;

	public function __construct( private string $root, private array $tables ) {
		$this->safe      = $tables['Safe to print'];
		$this->functions = array_merge( $tables['Functions'], $this->safe, $tables['PHP'], $tables['Added for this app'] ?? array() );
		$this->classes   = array_merge( $this->classes, array_map( 'strtolower', $tables['Classes'] ) );
	}

	public function run(): int {
		$found = new RecursiveIteratorIterator(
			new RecursiveCallbackFilterIterator(
				new RecursiveDirectoryIterator( $this->root, FilesystemIterator::SKIP_DOTS ),
				fn( $item ) => ! in_array( $item->getFilename(), SKIP, true )
			)
		);
		foreach ( $found as $item ) {
			if ( ! preg_match( '/\.(php|phtml|phar|inc)$/i', $item->getFilename() ) ) {
				continue;
			}
			$name = substr( $item->getPathname(), strlen( $this->root ) + 1 );
			try {
				$tokens = PhpToken::tokenize( file_get_contents( $item->getPathname() ), TOKEN_PARSE );
			} catch ( ParseError $error ) {
				$this->problems[] = "$name:{$error->getLine()}: PHP cannot read this file: {$error->getMessage()}";
				continue;
			}
			$this->files[ $name ] = array_values( array_filter( $tokens, fn( $token ) => ! $token->isIgnorable() || $token->is( array( T_OPEN_TAG, T_CLOSE_TAG ) ) ) );
		}
		ksort( $this->files );

		foreach ( $this->files as $tokens ) {
			foreach ( $tokens as $i => $token ) {
				$next = $tokens[ $i + 1 ] ?? null;
				if ( $token->is( T_FUNCTION ) ) {
					$name = '&' === $next?->text ? $tokens[ $i + 2 ] : $next;
					$name?->is( T_STRING ) && $this->own[] = strtolower( $name->text );
				} elseif ( $token->is( array( T_CLASS, T_INTERFACE, T_TRAIT, T_ENUM ) ) && $next?->is( T_STRING ) ) {
					$this->classes[] = strtolower( $next->text );
				}
			}
		}
		foreach ( $this->files as $file => $tokens ) {
			$this->file   = $file;
			$this->tokens = $tokens;
			$this->check_file();
		}
		return count( $this->files );
	}

	private function problem( PhpToken $token, string $text ): void {
		$this->problems[] = "$this->file:$token->line: $text";
	}

	private function text( int $i ): string {
		return $this->tokens[ $i ]->text ?? '';
	}

	private function check_file(): void {
		$names = array_map( fn( $token ) => $token->text, $this->tokens );
		if ( 'ABSPATH' !== trim( $names[ array_search( 'defined', $names, true ) + 2 ] ?? '', '\'"' ) ) {
			$this->problem( $this->tokens[0], "Start with defined( 'ABSPATH' ) || exit; so that nobody can open the file by its address." );
		}
		if ( in_array( '$_POST', $names, true ) && ! array_intersect( array( 'wp_verify_nonce', 'check_admin_referer' ), $names ) ) {
			$this->problem( $this->tokens[ array_search( '$_POST', $names, true ) ], 'This reads a form without checking its nonce. Call wp_verify_nonce() first.' );
		}
		foreach ( $this->tokens as $i => $token ) {
			$this->check_token( $token, $i );
		}
	}

	private function check_token( PhpToken $token, int $i ): void {
		$before = $this->text( $i - 1 );
		$after  = $this->text( $i + 1 );

		if ( $token->is( array( T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_NAME_RELATIVE ) ) ) {
			$name  = substr( strrchr( '\\' . $token->text, '\\' ), 1 );
			$lower = strtolower( $name );
			if ( 'new' === strtolower( $before ) || '::' === $after ) {
				if ( ! in_array( $lower, $this->classes, true ) ) {
					$this->problem( $token, "The class $name is not in FUNCTIONS.md." );
				}
			} elseif ( '(' === $after && ! in_array( strtolower( $before ), array( '->', '?->', '::', 'function', '&' ), true ) ) {
				$this->check_call( $token, $name, $i );
			} elseif ( '(' === $after && '&' === $before && 'function' !== strtolower( $this->text( $i - 2 ) ) ) {
				$this->check_call( $token, $name, $i );
			}
			return;
		}

		if ( '(' === $token->text ) {
			$previous = $this->tokens[ $i - 1 ] ?? null;
			if ( $previous && ( $previous->is( array( T_VARIABLE, T_CONSTANT_ENCAPSED_STRING ) ) || in_array( $previous->text, array( ']', ')' ), true ) ) ) {
				$this->problem( $token, 'Call a function by its name, not through a variable or an expression.' );
			}
			return;
		}

		if ( $token->is( array( T_ECHO, T_OPEN_TAG_WITH_ECHO ) ) ) {
			$this->check_echo( $i );
		} elseif ( $token->is( array( T_REQUIRE, T_REQUIRE_ONCE ) ) ) {
			if ( '__DIR__' !== $after || '.' !== $this->text( $i + 2 ) || ! $this->tokens[ $i + 3 ]->is( T_CONSTANT_ENCAPSED_STRING ) || ';' !== $this->text( $i + 4 ) ) {
				$this->problem( $token, "Write require __DIR__ . '/file.php'; with the name in quotes." );
			}
		} elseif ( $token->is( array( T_INCLUDE, T_INCLUDE_ONCE ) ) ) {
			$this->problem( $token, 'Use require, so that a missing file is noticed.' );
		} elseif ( $token->is( array( T_EVAL, T_GLOBAL, T_GOTO, T_PRINT, T_HALT_COMPILER ) ) || in_array( $token->text, array( '`', '@' ), true ) ) {
			$this->problem( $token, "$token->text is not allowed." );
		} elseif ( $token->is( T_NEW ) && ! $this->tokens[ $i + 1 ]->is( array( T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_CLASS, T_STATIC ) ) ) {
			$this->problem( $token, 'Name the class after new.' );
		} elseif ( $token->is( T_USE ) && $this->tokens[ $i + 1 ]->is( T_FUNCTION ) ) {
			$this->problem( $token, 'Do not rename functions with use function.' );
		} elseif ( $token->is( T_VARIABLE ) ) {
			$this->check_variable( $token, $i );
		} elseif ( $token->is( T_CONSTANT_ENCAPSED_STRING ) && '=>' === $after && preg_match( '/callback$/', trim( $token->text, '\'"' ) ) ) {
			$this->check_callback( $i + 2 );
			$value = $this->text( $i + 2 ) . $this->text( $i + 3 ) . $this->text( $i + 4 ) . $this->text( $i + 5 ) . $this->text( $i + 6 );
			if ( str_contains( $token->text, 'permission' ) && 'fn()=>true' === strtolower( $value ) ) {
				$this->problem( $token, 'This lets everybody in. Check a permission with current_user_can().' );
			}
		}
	}

	private function check_call( PhpToken $token, string $name, int $i ): void {
		$lower = strtolower( $name );
		if ( in_array( $lower, $this->own, true ) && '\\' !== $token->text[0] ) {
			return;
		}
		if ( ! in_array( $name, $this->functions, true ) ) {
			$this->problem( $token, "$name() is not in FUNCTIONS.md." );
			return;
		}
		if ( '...' === $this->text( $i + 2 ) && ')' === $this->text( $i + 3 ) ) {
			return;
		}
		$arguments = $this->arguments( $i + 1 );
		if ( isset( CALLBACKS[ $lower ], $arguments[ CALLBACKS[ $lower ] ] ) ) {
			$this->check_callback( $arguments[ CALLBACKS[ $lower ] ] );
		}
		if ( in_array( $lower, array( 'add_action', 'add_filter', 'wp_schedule_event' ), true ) ) {
			$this->check_hook( $token, $arguments[ 'wp_schedule_event' === $lower ? 2 : 0 ] ?? $i );
		}
	}

	/**
	 * @return int[] Where each argument starts.
	 */
	private function arguments( int $open ): array {
		$starts = array( $open + 1 );
		$depth  = 0;
		for ( $i = $open; isset( $this->tokens[ $i ] ); $i++ ) {
			$text = $this->text( $i );
			if ( in_array( $text, array( '(', '[', '{', '${', '{$', '#[' ), true ) ) {
				++$depth;
			} elseif ( in_array( $text, array( ')', ']', '}' ), true ) ) {
				if ( 0 === --$depth ) {
					break;
				}
			} elseif ( ',' === $text && 1 === $depth ) {
				$starts[] = $i + 1;
			}
		}
		return $starts;
	}

	private function check_callback( int $i ): void {
		$token = $this->tokens[ $i ];
		if ( $token->is( array( T_CONSTANT_ENCAPSED_STRING, T_ARRAY ) ) || in_array( $token->text, array( '[', '"' ), true ) ) {
			$this->problem( $token, 'Write a callback as fn() => ..., function () { ... } or name( ... ), so that it can be checked.' );
		}
	}

	private function check_hook( PhpToken $token, int $i ): void {
		$prefix = strtolower( preg_replace( '/\W+/', '_', $this->app_name() ) ) . '_';
		if ( ! $this->tokens[ $i ]->is( T_CONSTANT_ENCAPSED_STRING ) ) {
			$this->problem( $token, 'Write the name of the hook in quotes.' );
			return;
		}
		$hook = trim( $this->text( $i ), '\'"' );
		foreach ( $this->tables['Hooks'] as $allowed ) {
			if ( fnmatch( $allowed, $hook ) || ( str_ends_with( $allowed, '*' ) && rtrim( $allowed, '*' ) === $hook ) ) {
				return;
			}
		}
		if ( ! str_starts_with( $hook, $prefix ) ) {
			$this->problem( $token, "The hook $hook is not in FUNCTIONS.md, and does not start with $prefix." );
		}
	}

	/**
	 * The namespace of app.php.
	 */
	private function app_name(): string {
		foreach ( $this->files['app.php'] ?? array() as $i => $token ) {
			if ( $token->is( T_NAMESPACE ) ) {
				return $this->files['app.php'][ $i + 1 ]->text;
			}
		}
		return 'app';
	}

	private function check_variable( PhpToken $token, int $i ): void {
		if ( in_array( $token->text, array( '$GLOBALS', '$wpdb', '$_SERVER', '$_REQUEST', '$_COOKIE', '$_FILES', '$_ENV', '$_SESSION' ), true ) ) {
			$this->problem( $token, "$token->text is not allowed." );
		} elseif ( in_array( $token->text, array( '$_GET', '$_POST' ), true ) ) {
			$around = strtolower( $this->text( $i - 2 ) . $this->text( $i - 1 ) );
			$inner  = strtolower( $this->text( $i - 4 ) );
			if ( ! in_array( $around, array( 'isset(', 'empty(' ), true ) && ( 'wp_unslash(' !== $around || ! preg_match( '/^(sanitize_\w+|absint|wp_kses_post|array_map)$/', $inner ) ) ) {
				$this->problem( $token, "Read $token->text as sanitize_text_field( wp_unslash( {$token->text}['name'] ?? '' ) ), or with another function from \"Input\"." );
			}
		} elseif ( '$' === $this->text( $i - 1 ) ) {
			$this->problem( $token, 'Variable variables are not allowed.' );
		}
	}

	private function check_echo( int $start ): void {
		$part  = array();
		$depth = 0;
		for ( $i = $start + 1; isset( $this->tokens[ $i ] ); $i++ ) {
			$token = $this->tokens[ $i ];
			$end   = 0 === $depth && ( ';' === $token->text || $token->is( T_CLOSE_TAG ) );
			if ( $end || ( 0 === $depth && in_array( $token->text, array( '.', ',' ), true ) ) ) {
				$this->check_echo_part( $part );
				$part = array();
				if ( $end ) {
					return;
				}
				continue;
			}
			$depth += in_array( $token->text, array( '(', '[', '{' ), true ) ? 1 : ( in_array( $token->text, array( ')', ']', '}' ), true ) ? -1 : 0 );
			$part[] = $token;
		}
	}

	private function check_echo_part( array $part ): void {
		$first = $part[0] ?? null;
		if ( ! $first || $first->is( T_INT_CAST ) || ( 1 === count( $part ) && $first->is( array( T_CONSTANT_ENCAPSED_STRING, T_LNUMBER, T_DNUMBER ) ) ) ) {
			return;
		}
		if ( in_array( ltrim( $first->text, '\\' ), $this->safe, true ) && '(' === ( $part[1]->text ?? '' ) ) {
			$depth = 0;
			foreach ( $part as $i => $token ) {
				$depth += '(' === $token->text ? 1 : ( ')' === $token->text ? -1 : 0 );
				if ( $i && 0 === $depth ) {
					if ( count( $part ) - 1 === $i ) {
						return;
					}
					break;
				}
			}
		}
		$this->problem( $first, 'Print only through a function from "Safe to print", such as esc_html(). Put conditions in an if around it.' );
	}
}

$root    = realpath( $argv[1] ?? dirname( __DIR__ ) );
$tables  = read_tables( dirname( __DIR__ ) . '/FUNCTIONS.md' );
$checker = new Checker( $root, $tables );
$files   = $checker->run();

foreach ( $checker->problems as $problem ) {
	echo $problem, "\n";
}
$added = $tables['Added for this app'] ?? array();
if ( $added ) {
	echo 'Added for this app, with the yes of the person: ', implode( ', ', $added ), "\n";
}
if ( $checker->problems ) {
	echo count( $checker->problems ), " problems. FUNCTIONS.md has what the app may use.\n";
	exit( 1 );
}
if ( ! $files ) {
	echo "Found no PHP files.\n";
	exit( 1 );
}
echo "$files files use only what FUNCTIONS.md allows.\n";
