<?php
/**
 * Checks that a cut adds up to the release it came from, byte for byte.
 *
 * Usage: php bin/verify.php <wordpress-dir> <cut-dir>
 */

declare( strict_types = 1 );

require __DIR__ . '/lib.php';

const USAGE = 'php bin/verify.php <wordpress-dir> <cut-dir>';

$source = directory_argument( $argv[1] ?? null, USAGE );
$cut    = directory_argument( $argv[2] ?? null, USAGE );

$found = array();
foreach ( array( "$cut/core", "$cut/dropped", ...glob( "$cut/packages/*", GLOB_ONLYDIR ) ) as $part ) {
	foreach ( list_files( $part ) as $file ) {
		if ( isset( $found[ $file ] ) ) {
			fail( "$file is in both {$found[ $file ]} and $part." );
		}
		$found[ $file ] = $part;
	}
}

$expected = list_files( $source );
$missing  = array_diff( $expected, array_keys( $found ) );
$extra    = array_diff( array_keys( $found ), $expected );
if ( $missing || $extra ) {
	fail( 'Missing: ' . implode( ', ', $missing ) . "\nExtra: " . implode( ', ', $extra ) );
}

foreach ( $found as $file => $part ) {
	if ( hash_file( 'sha256', "$source/$file" ) !== hash_file( 'sha256', "$part/$file" ) ) {
		fail( "$file differs from the release." );
	}
}

printf( "All %d files match WordPress %s.\n", count( $found ), wordpress_version( $source ) );
