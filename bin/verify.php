<?php
/**
 * Checks that a cut adds up to the release it came from, byte for byte, apart from the patches.
 *
 * Usage: php bin/verify.php <wordpress-dir> <cut-dir>
 */

declare( strict_types = 1 );

require __DIR__ . '/lib.php';

const USAGE = 'php bin/verify.php <wordpress-dir> <cut-dir>';

$source = directory_argument( $argv[1] ?? null, USAGE );
$cut    = directory_argument( $argv[2] ?? null, USAGE );

$found = array();
foreach ( array( "$cut/core", ...glob( "$cut/packages/*", GLOB_ONLYDIR ) ) as $part ) {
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
	fail(
		sprintf(
			"%d files are missing and %d are extra, starting with:\n%s",
			count( $missing ),
			count( $extra ),
			implode( "\n", array_slice( array_merge( $missing, $extra ), 0, 20 ) )
		)
	);
}

// Patch copies of the original files, to know exactly how the patched ones should look.
$patches = patches( read_rules() );
$patched = array_unique( array_merge( ...array_map( 'patched_files', $patches ) ) );
$scratch = sys_get_temp_dir() . '/lean-wp-' . bin2hex( random_bytes( 8 ) );
foreach ( $patched as $file ) {
	if ( ! is_dir( dirname( "$scratch/$file" ) ) ) {
		mkdir( dirname( "$scratch/$file" ), 0700, true );
	}
	copy( "$source/$file", "$scratch/$file" );
}
foreach ( $patches as $patch ) {
	apply_patch( $scratch, $patch );
}

$hashes = array();
foreach ( $patched as $file ) {
	$hashes[ $file ] = hash_file( 'sha256', "$scratch/$file" );
	unlink( "$scratch/$file" );
}

foreach ( $found as $file => $part ) {
	if ( ( $hashes[ $file ] ?? hash_file( 'sha256', "$source/$file" ) ) !== hash_file( 'sha256', "$part/$file" ) ) {
		fail( "$file is not what the release and the patches give." );
	}
}

printf(
	"All %d files match WordPress %s. %d of them carry only the changes in patches/.\n",
	count( $found ),
	wordpress_version( $source ),
	count( $patched )
);
