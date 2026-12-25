<?php
/**
 * Helpers shared by the command line scripts.
 */

declare( strict_types = 1 );

/**
 * Prints a message to STDERR and stops with a failure status.
 */
function fail( string $message ): never {
	fwrite( STDERR, "Error: $message\n" );
	exit( 1 );
}

/**
 * Lists every file below a directory, as sorted paths relative to it.
 *
 * @return string[]
 */
function list_files( string $dir ): array {
	$files    = array();
	$iterator = new RecursiveIteratorIterator(
		new RecursiveCallbackFilterIterator(
			new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ),
			static fn( SplFileInfo $file ): bool => '.git' !== $file->getFilename()
		)
	);

	foreach ( $iterator as $file ) {
		$path = substr( $file->getPathname(), strlen( $dir ) + 1 );
		if ( $file->isLink() ) {
			fail( "$path is a symbolic link, which a release should not contain." );
		}
		$files[] = $path;
	}

	sort( $files, SORT_STRING );
	return $files;
}

/**
 * Reads the version number out of a WordPress directory.
 */
function wordpress_version( string $dir ): string {
	$file = "$dir/wp-includes/version.php";
	if ( ! is_file( $file ) || ! preg_match( '/^\$wp_version = \'([^\']+)\';/m', file_get_contents( $file ), $match ) ) {
		fail( "$dir does not look like a WordPress release." );
	}
	return $match[1];
}

/**
 * Resolves a directory argument to an absolute path.
 */
function directory_argument( ?string $path, string $usage ): string {
	if ( null === $path ) {
		fail( "Usage: $usage" );
	}
	$dir = realpath( $path );
	if ( false === $dir || ! is_dir( $dir ) ) {
		fail( "$path is not a directory." );
	}
	return $dir;
}

/**
 * Reads cut.json.
 */
function read_rules(): array {
	return json_decode( file_get_contents( dirname( __DIR__ ) . '/cut.json' ), true, 512, JSON_THROW_ON_ERROR );
}

/**
 * Turns a WordPress version into one that always has three numbers.
 */
function release_version( string $wordpress ): string {
	return preg_match( '/^\d+\.\d+$/', $wordpress ) ? "$wordpress.0" : $wordpress;
}

/**
 * Names the plugin or theme that a part ships as.
 *
 * WordPress.org has plugins called classic-editor and rest-api, so our own plugins get a prefix.
 */
function item_name( string $part, array $rule ): string {
	return isset( $rule['as-is'] ) ? $part : "lean-$part";
}

/**
 * Copies files from one directory to another.
 *
 * @param string[] $files Paths relative to both directories.
 */
function copy_files( string $from, string $to, array $files ): void {
	foreach ( $files as $file ) {
		$dir = dirname( "$to/$file" );
		if ( ! is_dir( $dir ) && ! mkdir( $dir, 0755, true ) ) {
			fail( "Could not create $dir." );
		}
		if ( ! copy( "$from/$file", "$to/$file" ) ) {
			fail( "Could not copy $file." );
		}
	}
}

/**
 * Lists the PHP files that core always loads, whether or not they are there.
 *
 * Such a line of code is not in a function or condition, so it is not indented.
 *
 * @param string   $source The WordPress release.
 * @param string[] $core   Files that stay in core.
 * @return array<string, string> The file that loads it, keyed by the file.
 */
function always_loaded( string $source, array $core ): array {
	$loaded = array();
	foreach ( preg_grep( '/\.php$/D', $core ) as $file ) {
		preg_match_all( "/^require(?:_once)? ABSPATH \. (WPINC \. )?'\/?([^']+)'/m", file_get_contents( "$source/$file" ), $matches, PREG_SET_ORDER );
		foreach ( $matches as list( , $includes, $path ) ) {
			$loaded[ ( $includes ? 'wp-includes/' : '' ) . $path ] = $file;
		}
	}
	return $loaded;
}

/**
 * Returns what takes the place of files that left core.
 *
 * The files in stand-ins/ do this for code that core or plugins still need. Any other file that core always loads
 * gets one that does nothing.
 *
 * @param string   $source The WordPress release.
 * @param string[] $core   Files that stay in core.
 * @param string[] $left   Files that are in a part.
 * @return array<string, string> Code, keyed by file.
 */
function stand_ins( string $source, array $core, array $left ): array {
	$dir   = dirname( __DIR__ ) . '/stand-ins';
	$codes = array();
	foreach ( list_files( $dir ) as $file ) {
		if ( ! in_array( $file, $left, true ) ) {
			fail( "stand-ins/$file is for a file that no part has. Update cut.json or delete it." );
		}
		$codes[ $file ] = file_get_contents( "$dir/$file" );
	}
	foreach ( array_intersect( array_keys( always_loaded( $source, $core ) ), $left ) as $file ) {
		$codes[ $file ] ??= "<?php\n// Stand-in: WordPress always loads this file. Its code is in a plugin.\n";
	}
	ksort( $codes );
	return $codes;
}

/**
 * Lists the functions and public methods of a PHP file, with their arguments.
 *
 * @return string[]
 */
function signatures( string $path ): array {
	$tokens = array_values( array_filter( PhpToken::tokenize( file_get_contents( $path ) ), static fn( PhpToken $token ): bool => ! $token->isIgnorable() ) );
	$found  = array();
	$depth  = 0;
	$class  = '';
	$inside = 0;
	foreach ( $tokens as $i => $token ) {
		if ( $token->is( array( '{', T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES ) ) ) {
			++$depth;
		} elseif ( $token->is( '}' ) && --$depth === $inside ) {
			$class = '';
		} elseif ( $token->is( array( T_CLASS, T_INTERFACE, T_TRAIT ) ) && $tokens[ $i + 1 ]->is( T_STRING ) ) {
			$class  = $tokens[ $i + 1 ]->text . '::';
			$inside = $depth;
		} elseif ( $token->is( T_FUNCTION ) ) {
			$name = $i + ( '&' === $tokens[ $i + 1 ]->text ? 2 : 1 );
			for ( $before = $i - 1; $before >= 0 && $tokens[ $before ]->is( array( T_STATIC, T_FINAL, T_ABSTRACT ) ); ) {
				--$before;
			}
			// A function without a name is a value.
			if ( ! $tokens[ $name ]->is( T_STRING ) || ( $before >= 0 && $tokens[ $before ]->is( array( T_PRIVATE, T_PROTECTED ) ) ) ) {
				continue;
			}
			$arguments = '';
			$open      = 0;
			for ( $j = $name + 1; $j < count( $tokens ); $j++ ) {
				$arguments .= $tokens[ $j ]->text . ( $tokens[ $j + 1 ]->is( T_VARIABLE ) || ',' === $tokens[ $j ]->text ? ' ' : '' );
				$open      += array( '(' => 1, ')' => -1 )[ $tokens[ $j ]->text ] ?? 0;
				if ( 0 === $open ) {
					break;
				}
			}
			$found[] = $class . $tokens[ $name ]->text . $arguments;
		}
	}
	return $found;
}

/**
 * Lists what core has besides the files of the release: additions/, the stand-ins and an empty record of each part.
 *
 * @param array<string, string> $stand_ins See stand_ins().
 * @param string[]              $parts     Names of the parts that ship as our plugins.
 * @return array<string, string> Content, keyed by file.
 */
function added_files( array $stand_ins, array $parts ): array {
	$dir   = dirname( __DIR__ ) . '/additions';
	$added = $stand_ins;
	foreach ( $stand_ins as $file => $code ) {
		// A part overwrites the first copy, and this one brings it back.
		$added[ "wp-includes/lean/stand-ins/$file" ] = $code;
	}
	foreach ( $parts as $part ) {
		$added[ "wp-includes/lean/parts/$part.txt" ] = '';
	}
	foreach ( list_files( $dir ) as $file ) {
		$added[ $file ] = file_get_contents( "$dir/$file" );
	}
	return $added;
}

/**
 * Deletes a directory and everything in it.
 */
function delete_directory( string $dir ): void {
	foreach ( list_files( $dir ) as $file ) {
		unlink( "$dir/$file" );
	}
	$dirs = new RecursiveIteratorIterator(
		new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ),
		RecursiveIteratorIterator::CHILD_FIRST
	);
	foreach ( $dirs as $path ) {
		rmdir( $path->getPathname() );
	}
	rmdir( $dir );
}
