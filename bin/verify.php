<?php
/**
 * Checks that a cut adds up to the release it came from, byte for byte. Core has more files than that, but no edited ones.
 *
 * It also stops when WordPress adds, changes or removes a function in a file that has a stand-in. originals.txt lists
 * what was there when a person last compared them. "accept" writes that list again.
 *
 * Usage: php bin/verify.php <wordpress-dir> <cut-dir> [accept]
 */

declare( strict_types = 1 );

require __DIR__ . '/lib.php';

const USAGE = 'php bin/verify.php <wordpress-dir> <cut-dir> [accept]';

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

// Our code stands in for whole files, and for some functions and classes of others.
$name = static fn( string $signature ): string => preg_split( '/::|\(/', $signature )[0];
$ours = array();
foreach ( preg_grep( '/\.php$/D', list_files( "$cut/core/wp-includes/lean" ) ) as $file ) {
	$ours += array_flip( array_map( $name, signatures( "$cut/core/wp-includes/lean/$file" ) ) );
}
$originals = array();
foreach ( preg_grep( '/\.php$/D', $left ) as $file ) {
	$signatures = signatures( "$source/$file" );
	if ( isset( $stand_ins[ $file ] ) || array_intersect_key( $ours, array_flip( array_map( $name, $signatures ) ) ) ) {
		foreach ( $signatures as $signature ) {
			$originals[] = "$file: $signature";
		}
	}
}
$list = dirname( __DIR__ ) . '/originals.txt';
if ( 'accept' === ( $argv[3] ?? '' ) ) {
	file_put_contents( $list, implode( "\n", $originals ) . "\n" );
}
$known   = file( $list, FILE_IGNORE_NEW_LINES );
$changes = array(
	...preg_replace( '/^/', '+ ', array_diff( $originals, $known ) ),
	...preg_replace( '/^/', '- ', array_diff( $known, $originals ) ),
);
if ( $changes ) {
	fail(
		"WordPress changed functions that core has stand-ins for:\n" . implode( "\n", $changes ) .
		"\nUpdate stand-ins/ and the without-*.php files if core or plugins need these. Then run bin/verify.php again with \"accept\" at the end."
	);
}

printf(
	"All files of WordPress %s are there, unchanged. Core has %d of them, and %d stand-ins for others.\n",
	wordpress_version( $source ),
	count( $core ),
	count( $stand_ins )
);
