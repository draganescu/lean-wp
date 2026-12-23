<?php
/**
 * Checks that a cut adds up to the release it came from, byte for byte, apart from patches/ and additions/.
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

// Build the files that differ from the release a second time, to know exactly how they should look.
$rules   = read_rules();
$patched = array_unique( array_merge( ...array_map( 'patched_files', patches( $rules ) ) ) );
$scratch = sys_get_temp_dir() . '/lean-wp-' . bin2hex( random_bytes( 8 ) );
copy_files( $source, $scratch, $patched );
finish_core( $scratch, $rules );
register_shutdown_function( static fn() => exec( 'rm -r ' . escapeshellarg( $scratch ) ) );

$expected = array();
foreach ( list_files( $source ) as $file ) {
	$expected[ $file ] = hash_file( 'sha256', "$source/$file" );
}
$changed = list_files( $scratch );
foreach ( $changed as $file ) {
	$expected[ $file ] = hash_file( 'sha256', "$scratch/$file" );
}

$missing = array_keys( array_diff_key( $expected, $found ) );
$extra   = array_keys( array_diff_key( $found, $expected ) );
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

foreach ( $found as $file => $part ) {
	if ( hash_file( 'sha256', "$part/$file" ) !== $expected[ $file ] ) {
		fail( "$file is not what the release, patches/ and additions/ give." );
	}
	if ( in_array( $file, $changed, true ) && "$cut/core" !== $part ) {
		fail( "$file has changes, so it belongs in core and not in $part." );
	}
}

printf(
	"All files of WordPress %s are there. %d have small patches, %d were added, and the rest are unchanged.\n",
	wordpress_version( $source ),
	count( $patched ),
	count( $changed ) - count( $patched )
);
