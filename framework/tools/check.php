<?php
/**
 * Returns what the app uses that is not in FUNCTIONS.md.
 * It runs inside WordPress, which knows the functions of WordPress, of PHP and of the app.
 */

defined( 'ABSPATH' ) || exit;

require_once ABSPATH . 'wp-admin/includes/file.php';

$root = dirname( __DIR__ ) . '/';
preg_match_all( '/^\| `(\w+)\(/m', file_get_contents( $root . 'FUNCTIONS.md' ), $match );
$table    = $match[1];
$problems = array();

foreach ( $table as $name ) {
	if ( ! function_exists( $name ) ) {
		$problems[] = "FUNCTIONS.md: WordPress has no $name().";
	}
}

foreach ( list_files( $root, 100, array( 'node_modules', 'tests', 'tools' ) ) as $file ) {
	if ( ! str_ends_with( $file, '.php' ) ) {
		continue;
	}
	$tokens    = array_values( array_filter( PhpToken::tokenize( file_get_contents( $file ) ), fn( $token ) => ! $token->isIgnorable() ) );
	$namespace = '';
	foreach ( $tokens as $i => $token ) {
		$place = substr( $file, strlen( $root ) ) . ":$token->line";
		if ( $token->is( T_NAMESPACE ) ) {
			$namespace = $tokens[ $i + 1 ]->text;
		} elseif ( '$wpdb' === $token->text ) {
			$problems[] = "$place: \$wpdb is not in FUNCTIONS.md.";
		} elseif (
			$token->is( array( T_STRING, T_NAME_FULLY_QUALIFIED ) )
			&& '(' === ( $tokens[ $i + 1 ]->text ?? '' )
			&& ! ( $tokens[ $i - 1 ] ?? $token )->is( array( T_FUNCTION, T_NEW, T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON ) )
		) {
			$name = ltrim( $token->text, '\\' );
			if ( in_array( $name, $table, true ) || ( $namespace && function_exists( "$namespace\\$name" ) ) ) {
				continue;
			}
			if ( ! function_exists( $name ) || ( new ReflectionFunction( $name ) )->isUserDefined() ) {
				$problems[] = "$place: $name() is not in FUNCTIONS.md.";
			}
		}
	}
}

return $problems;
