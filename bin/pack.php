<?php
/**
 * Packs a cut into the files of a release: one zip per item, and a manifest with checksums.
 *
 * Usage: php bin/pack.php <cut-dir> <dist-dir>
 */

declare( strict_types = 1 );

require __DIR__ . '/lib.php';

const USAGE = 'php bin/pack.php <cut-dir> <dist-dir>';

/**
 * Zips a directory and describes the result.
 *
 * @param string $dir  Directory to zip.
 * @param string $root Name of the only directory in the zip.
 * @param string $zip  Path of the zip.
 * @return array{asset: string, sha256: string, bytes: int}
 */
function pack_directory( string $dir, string $root, string $zip ): array {
	$archive = new ZipArchive();
	if ( true !== $archive->open( $zip, ZipArchive::CREATE | ZipArchive::EXCL ) ) {
		fail( "Could not create $zip." );
	}
	foreach ( list_files( $dir ) as $file ) {
		$name = "$root/$file";
		$archive->addFile( "$dir/$file", $name );
		// A fixed time, so that the same cut always gives the same zip.
		$archive->setMtimeName( $name, gmmktime( 0, 0, 0, 1, 1, 2000 ) );
	}
	if ( ! $archive->close() ) {
		fail( "Could not write $zip." );
	}
	return array(
		'asset'  => basename( $zip ),
		'sha256' => hash_file( 'sha256', $zip ),
		'bytes'  => filesize( $zip ),
	);
}

$cut  = directory_argument( $argv[1] ?? null, USAGE );
$dist = $argv[2] ?? fail( 'Usage: ' . USAGE );
if ( ! mkdir( $dist, 0755, true ) ) {
	fail( "Could not create $dist. Choose a new directory." );
}

$manifest = json_decode( file_get_contents( "$cut/manifest.json" ), true, 512, JSON_THROW_ON_ERROR );
$items    = array();
foreach ( $manifest['items'] as $item ) {
	$items[] = $item + pack_directory( "$cut/{$item['kind']}s/{$item['name']}", $item['name'], "$dist/{$item['name']}.zip" );
}
$packed = array(
	'version'   => $manifest['version'],
	'wordpress' => $manifest['wordpress'],
	'core'      => pack_directory( "$cut/core", 'wordpress', "$dist/lean-core.zip" ),
	'items'     => $items,
);
file_put_contents(
	"$dist/manifest.json",
	json_encode( $packed, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR ) . "\n"
);
printf( "Lean core %s and %d plugins and themes are in %s\n", $packed['version'], count( $items ), $dist );
