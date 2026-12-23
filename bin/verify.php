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
$rules  = read_rules();

// Where each part keeps its files, and what comes before those paths in the release.
$places   = array( 'core' => '' );
$manifest = json_decode( file_get_contents( "$cut/manifest.json" ), true, 512, JSON_THROW_ON_ERROR );
foreach ( $manifest['items'] as $item ) {
	$dir = "{$item['kind']}s/{$item['name']}";
	if ( str_starts_with( $item['name'], 'lean-' ) ) {
		$places[ "$dir/files" ] = '';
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

// Build the files that differ from the release a second time, to know exactly how they should look.
$patched = array_unique( array_merge( ...array_map( 'patched_files', patches( $rules ) ) ) );
$scratch = sys_get_temp_dir() . '/lean-wp-' . bin2hex( random_bytes( 8 ) );
register_shutdown_function( static fn() => is_dir( $scratch ) && delete_directory( $scratch ) );
copy_files( $source, $scratch, $patched );
finish_core( $scratch, $rules );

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

foreach ( $found as $file => list( $place, $path ) ) {
	if ( hash_file( 'sha256', $path ) !== $expected[ $file ] ) {
		fail( "$file is not what the release, patches/ and additions/ give." );
	}
	if ( 'core' !== $place && in_array( $file, $changed, true ) ) {
		fail( "$file has changes, so it belongs in core and not in $place." );
	}
}

// Core loads some files only while a part is there. A new one that stayed in core would never load.
$settings = file_get_contents( "$cut/core/wp-settings.php" );
preg_match_all( "/^if \( lean_has\( '([\w-]+)' \) \) \{\n(.*?)^\}/ms", $settings, $guards, PREG_SET_ORDER );
$inside = array();
foreach ( $guards as list( $block, $part, $code ) ) {
	preg_match_all( "#require ABSPATH \. WPINC \. '/([^']+)'#", $code, $matches );
	foreach ( $matches[1] as $path ) {
		$inside[] = $path;
		if ( "plugins/lean-$part/files" !== $found[ "wp-includes/$path" ][0] ) {
			fail( "wp-settings.php loads wp-includes/$path only with the $part part, but that part does not have it. Update cut.json or the patch." );
		}
	}
}
preg_match_all( "#^require ABSPATH \. WPINC \. '/([^']+)'#m", $settings, $matches );
foreach ( array_diff( $matches[1], $inside ) as $path ) {
	if ( ! is_file( "$cut/core/wp-includes/$path" ) ) {
		fail( "wp-settings.php always loads wp-includes/$path, but it is not in core." );
	}
}

printf(
	"All files of WordPress %s are there. %d have small patches, %d were added, and the rest are unchanged.\n",
	wordpress_version( $source ),
	count( $patched ),
	count( $changed ) - count( $patched )
);
