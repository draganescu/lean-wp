<?php
/**
 * Downloads a WordPress release and checks it against the checksums of WordPress.org.
 *
 * Usage: php bin/fetch.php latest|<version> <dir> [--mirror]
 *
 * With --mirror, the files come from GitHub, for places that cannot reach WordPress.org. There are no checksums
 * then, Akismet is missing and "latest" does not work, so releases are never made that way.
 */

declare( strict_types = 1 );

require __DIR__ . '/lib.php';

/**
 * Downloads a file over HTTPS.
 */
function download( string $url ): string {
	$context = stream_context_create( array( 'http' => array( 'timeout' => 120 ) ) );
	$body    = @file_get_contents( $url, false, $context );
	if ( false === $body ) {
		fail( "Could not download $url." );
	}
	return $body;
}

/**
 * Downloads JSON.
 */
function download_json( string $url ): array {
	return json_decode( download( $url ), true, 512, JSON_THROW_ON_ERROR );
}

$usage   = 'Usage: php bin/fetch.php latest|<version> <dir> [--mirror]';
$version = $argv[1] ?? fail( $usage );
$dir     = $argv[2] ?? fail( $usage );
$mirror  = '--mirror' === ( $argv[3] ?? '' );

if ( file_exists( $dir ) ) {
	fail( "$dir exists already." );
}
if ( 'latest' === $version && ! $mirror ) {
	// The first offer is the newest stable release.
	$version = download_json( 'https://api.wordpress.org/core/version-check/1.7/?locale=en_US' )['offers'][0]['version'] ?? '';
}
if ( ! preg_match( '/^\d+\.\d+(\.\d+)?$/', $version ) ) {
	fail( "\"$version\" is not the version of a stable release." );
}

if ( $mirror ) {
	passthru(
		sprintf(
			'git -c advice.detachedHead=false clone --quiet --depth 1 --branch %s https://github.com/WordPress/WordPress.git %s',
			escapeshellarg( $version ),
			escapeshellarg( $dir )
		),
		$status
	);
	if ( 0 !== $status ) {
		fail( "Could not clone WordPress $version." );
	}
	echo "WordPress $version from the mirror is in $dir\n";
	exit;
}

$zip = tempnam( sys_get_temp_dir(), 'wordpress' );
file_put_contents( $zip, download( "https://downloads.wordpress.org/release/wordpress-$version.zip" ) );
$archive = new ZipArchive();
$unpack  = "$dir.part";
if ( true !== $archive->open( $zip ) || ! $archive->extractTo( $unpack ) ) {
	fail( "Could not unpack WordPress $version." );
}
$archive->close();
unlink( $zip );

$checksums = download_json( "https://api.wordpress.org/core/checksums/1.0/?version=$version&locale=en_US" )['checksums'];
if ( ! is_array( $checksums ) ) {
	fail( "WordPress.org has no checksums for $version." );
}
$found = array();
foreach ( list_files( "$unpack/wordpress" ) as $file ) {
	$found[ $file ] = md5_file( "$unpack/wordpress/$file" );
}
$wrong = array_merge( array_diff_assoc( $found, $checksums ), array_diff_assoc( $checksums, $found ) );
if ( $wrong ) {
	fail( "These files do not match the checksums of WordPress $version:\n  " . implode( "\n  ", array_keys( $wrong ) ) );
}
if ( wordpress_version( "$unpack/wordpress" ) !== $version ) {
	fail( "The download is not WordPress $version." );
}

if ( ! is_dir( dirname( $dir ) ) ) {
	mkdir( dirname( $dir ), 0755, true );
}
rename( "$unpack/wordpress", $dir );
rmdir( $unpack );
printf( "WordPress %s is in %s, and its %d files match their checksums\n", $version, $dir, count( $found ) );
