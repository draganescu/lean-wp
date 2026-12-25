<?php
/**
 * Checks that a cut adds up to the release it came from, byte for byte. Core has more files than that, but no edited ones.
 *
 * Usage: php bin/verify.php <wordpress-dir> <cut-dir>
 */

declare( strict_types = 1 );

require __DIR__ . '/lib.php';

const USAGE = 'php bin/verify.php <wordpress-dir> <cut-dir>';

$source = directory_argument( $argv[1] ?? null, USAGE );
$cut    = directory_argument( $argv[2] ?? null, USAGE );
$rules  = read_rules();

// Where each part keeps its files, and what comes before those paths in the release.
$places   = array();
$parts    = array();
$manifest = json_decode( file_get_contents( "$cut/manifest.json" ), true, 512, JSON_THROW_ON_ERROR );
foreach ( $manifest['items'] as $item ) {
	$dir = "{$item['kind']}s/{$item['name']}";
	if ( str_starts_with( $item['name'], 'lean-' ) ) {
		$places[ "$dir/files" ] = '';
		$parts[]                = substr( $item['name'], strlen( 'lean-' ) );
	} else {
		$rule           = $rules['parts'][ $item['name'] ] ?? $rules['parts']['{name}'];
		$places[ $dir ] = strtr( $rule['as-is']['from'], array( '{name}' => $item['name'] ) );
	}
}

$found = array();
foreach ( $places as $place => $prefix ) {
	foreach ( list_files( "$cut/$place" ) as $path ) {
		$file = $prefix . $path;
		if ( isset( $found[ $file ] ) ) {
			fail( "$file is in both {$found[ $file ][0]} and $place." );
		}
		$found[ $file ] = array( $place, "$cut/$place/$path" );
	}
}

$release   = list_files( $source );
$left      = array_keys( $found );
$core      = array_diff( $release, $left );
$stand_ins = stand_ins( $source, $core, $left );
$added     = added_files( $stand_ins, $parts );

foreach ( list_files( "$cut/core" ) as $file ) {
	if ( isset( $added[ $file ] ) ) {
		if ( file_get_contents( "$cut/core/$file" ) !== $added[ $file ] ) {
			fail( "$file in core is not what additions/ and stand-ins/ give." );
		}
		unset( $added[ $file ] );
	} elseif ( isset( $found[ $file ] ) ) {
		fail( "$file is in both core and {$found[ $file ][0]}." );
	} else {
		$found[ $file ] = array( 'core', "$cut/core/$file" );
	}
}

$missing = array( ...array_diff( $release, array_keys( $found ) ), ...array_keys( $added ) );
$extra   = array_diff( array_keys( $found ), $release );
if ( $missing || $extra ) {
	fail(
		sprintf(
			"%d files are missing and %d are extra, starting with:\n%s",
			count( $missing ),
			count( $extra ),
			implode( "\n", array_slice( array( ...$missing, ...$extra ), 0, 20 ) )
		)
	);
}

foreach ( $found as $file => list( , $path ) ) {
	if ( hash_file( 'sha256', $path ) !== hash_file( 'sha256', "$source/$file" ) ) {
		fail( "$file is not the same as in the release." );
	}
}

foreach ( always_loaded( $source, $core ) as $file => $by ) {
	if ( ! is_file( "$cut/core/$file" ) ) {
		fail( "$by always loads $file, but it is not in core." );
	}
}

printf(
	"All files of WordPress %s are there, unchanged. Core has %d of them, and %d stand-ins for others.\n",
	wordpress_version( $source ),
	count( $core ),
	count( $stand_ins )
);
