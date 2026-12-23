<?php
/**
 * Cuts a WordPress release into a lean core and optional packages.
 *
 * Usage: php bin/cut.php <wordpress-dir> <output-dir>
 *
 * Every file of the release goes to exactly one place: core or a package. cut.json holds the rules.
 * The longest rule that matches a file decides, and files that no rule matches stay in core.
 * Core then gets the patches and additions that let it run without the packages.
 */

declare( strict_types = 1 );

require __DIR__ . '/lib.php';

const USAGE = 'php bin/cut.php <wordpress-dir> <output-dir>';

/**
 * Turns a path from cut.json into a regular expression.
 *
 * A path that ends in a slash covers a directory, and any other path is one file. {name} stands for
 * a directory name, and * for any part of a file or directory name.
 */
function path_pattern( string $path ): string {
	$pattern = strtr(
		preg_quote( $path, '#' ),
		array(
			'\{name\}' => '(?<name>[^/]+)',
			'\*'       => '[^/]*',
		)
	);
	return "#^$pattern" . ( str_ends_with( $path, '/' ) ? '' : '$' ) . '#D';
}

$source = directory_argument( $argv[1] ?? null, USAGE );
$output = $argv[2] ?? fail( 'Usage: ' . USAGE );
if ( file_exists( $output ) ) {
	fail( "$output already exists. Choose a new directory." );
}

$version  = wordpress_version( $source );
$rules    = read_rules();
$parts    = array( 'core' => array() );
$packages = array();

// Longest path first, so that the first match is the most specific one.
$paths = array();
foreach ( array( 'core' => $rules['core'] ) + array_column_with_keys( $rules['packages'], 'paths' ) as $id => $list ) {
	foreach ( $list as $path ) {
		if ( isset( $paths[ $path ] ) ) {
			fail( "\"$path\" is in both {$paths[ $path ]} and $id." );
		}
		$paths[ $path ] = $id;
	}
}
uksort( $paths, static fn( string $a, string $b ): int => strlen( $b ) <=> strlen( $a ) );
$unused = $paths;

foreach ( list_files( $source ) as $file ) {
	$part = 'core';
	foreach ( $paths as $path => $id ) {
		if ( ! preg_match( path_pattern( $path ), $file, $match ) ) {
			continue;
		}
		unset( $unused[ $path ] );
		if ( 'core' !== $id ) {
			$fill              = array( '{name}' => $match['name'] ?? '' );
			$name              = strtr( $id, $fill );
			$part              = "packages/$name";
			$packages[ $name ] = array(
				'name'     => $name,
				'title'    => strtr( $rules['packages'][ $id ]['title'], $fill ),
				'version'  => $version,
				'requires' => requirements( $rules['packages'][ $id ], $fill, $source ),
			);
		}
		break;
	}
	$parts[ $part ][] = $file;
}

// A rule that covers nothing means WordPress moved something, so the cut list needs a look.
foreach ( $unused as $path => $id ) {
	fail( "Nothing in WordPress $version matches \"$path\" ($id). Update cut.json." );
}

foreach ( $packages as $package ) {
	foreach ( $package['requires'] as $required ) {
		if ( ! isset( $packages[ $required ] ) ) {
			fail( "{$package['name']} requires $required, which is not a package." );
		}
	}
}

ksort( $parts );
ksort( $packages );

foreach ( $parts as $part => $files ) {
	copy_files( $source, "$output/$part", $files );
}
finish_core( "$output/core", $rules );
$parts['core'] = list_files( realpath( "$output/core" ) );

$manifest = array(
	'wordpress' => $version,
	'packages'  => array_values( $packages ),
	'files'     => array(),
);
foreach ( $parts as $part => $files ) {
	$bytes = 0;
	foreach ( $files as $file ) {
		$bytes += filesize( "$output/$part/$file" );

		$manifest['files'][ $part ][ $file ] = hash_file( 'sha256', "$output/$part/$file" );
	}
	printf( "%-36s %5d files %8.1f MB\n", $part, count( $files ), $bytes / 1048576 );
}

file_put_contents(
	"$output/manifest.json",
	json_encode( $manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR ) . "\n"
);
echo "WordPress $version cut into $output\n";
