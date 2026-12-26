<?php
/**
 * Returns the functions that the app calls and this WordPress does not have.
 * Lean core lacks those of the parts that were removed.
 */

defined( 'ABSPATH' ) || exit;

require_once ABSPATH . 'wp-admin/includes/upgrade.php'; // Loads the functions of the admin too, such as dbDelta().

$root     = dirname( __DIR__ ) . '/';
$problems = array();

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
		} elseif (
			$token->is( array( T_STRING, T_NAME_FULLY_QUALIFIED ) )
			&& '(' === ( $tokens[ $i + 1 ]->text ?? '' )
			&& ! ( $tokens[ $i - 1 ] ?? $token )->is( array( T_FUNCTION, T_NEW, T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON ) )
		) {
			$name = ltrim( $token->text, '\\' );
			if ( ! function_exists( $name ) && ! ( $namespace && function_exists( "$namespace\\$name" ) ) ) {
				$problems[] = "$place: this WordPress has no $name().";
			}
		}
	}
}

return $problems;
