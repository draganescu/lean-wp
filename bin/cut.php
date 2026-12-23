<?php
/**
 * Cuts a WordPress release into a lean core and optional packages.
 *
 * Usage: php bin/cut.php <wordpress-dir> <output-dir>
 *
 * Every file of the release goes to exactly one place: core, a package, or the dropped files.
 * cut.json holds the rules. Files that no rule names stay in core.
 */

declare( strict_types = 1 );

require __DIR__ . '/lib.php';

const USAGE = 'php bin/cut.php <wordpress-dir> <output-dir>';

/**
 * Finds the rule path that covers a file.
 *
 * A path that ends in a slash covers a directory, and any other path is one exact file.
 * {name} stands for a single directory name.
 *
 * @param string[] $paths Paths from cut.json.
 * @return array{path: string, name: string}|null
 */
function match_path( string $file, array $paths ): ?array {
	foreach ( $paths as $path ) {
		$pattern = str_replace( '\{name\}', '(?<name>[^/]+)', preg_quote( $path, '#' ) );
		$end     = str_ends_with( $path, '/' ) ? '' : '$';
		if ( preg_match( "#^$pattern$end#D", $file, $match ) ) {
			return array(
				'path' => $path,
				'name' => $match['name'] ?? '',
			);
		}
	}
	return null;
}

$source = directory_argument( $argv[1] ?? null, USAGE );
$output = $argv[2] ?? fail( 'Usage: ' . USAGE );
if ( file_exists( $output ) ) {
	fail( "$output already exists. Choose a new directory." );
}

$version = wordpress_version( $source );
$rules   = json_decode( file_get_contents( dirname( __DIR__ ) . '/cut.json' ), true, 512, JSON_THROW_ON_ERROR );
$used    = array();
$parts   = array(
	'core'    => array(),
	'dropped' => array(),
);
$details = array();

foreach ( list_files( $source ) as $file ) {
	$owners = array();

	$match = match_path( $file, $rules['dropped']['paths'] );
	if ( $match ) {
		$owners[]                            = 'dropped';
		$used['dropped'][ $match['path'] ] = true;
	}

	foreach ( $rules['packages'] as $id => $rule ) {
		$match = match_path( $file, $rule['paths'] );
		if ( ! $match ) {
			continue;
		}
		$used[ $id ][ $match['path'] ] = true;

		$exception = match_path( $file, $rule['except'] ?? array() );
		if ( $exception ) {
			$used[ $id ][ $exception['path'] ] = true;
			continue;
		}

		$package             = str_replace( '{name}', $match['name'], $id );
		$owners[]            = "packages/$package";
		$details[ $package ] = array(
			'name'     => $package,
			'title'    => str_replace( '{name}', $match['name'], $rule['title'] ),
			'version'  => $version,
			'requires' => $rule['requires'] ?? array(),
		);
	}

	if ( count( $owners ) > 1 ) {
		fail( "$file is claimed more than once: " . implode( ', ', $owners ) . '.' );
	}
	$parts[ $owners[0] ?? 'core' ][] = $file;
}

// A rule that covers nothing means WordPress moved something, so the cut list needs a look.
foreach ( array( 'dropped' => $rules['dropped'] ) + $rules['packages'] as $id => $rule ) {
	foreach ( array_merge( $rule['paths'], $rule['except'] ?? array() ) as $path ) {
		if ( ! isset( $used[ $id ][ $path ] ) ) {
			fail( "Nothing in WordPress $version matches \"$path\" ($id). Update cut.json." );
		}
	}
}

foreach ( $details as $package ) {
	foreach ( $package['requires'] as $required ) {
		if ( ! isset( $details[ $required ] ) ) {
			fail( "{$package['name']} requires $required, which is not a package." );
		}
	}
}

ksort( $parts );
ksort( $details );

$manifest = array(
	'wordpress' => $version,
	'packages'  => array_values( $details ),
	'files'     => array(),
);

foreach ( $parts as $part => $files ) {
	$bytes = 0;
	foreach ( $files as $file ) {
		$target = "$output/$part/$file";
		if ( ! is_dir( dirname( $target ) ) && ! mkdir( dirname( $target ), 0755, true ) ) {
			fail( "Could not create the directory for $target." );
		}
		if ( ! copy( "$source/$file", $target ) ) {
			fail( "Could not copy $file." );
		}
		$bytes += filesize( $target );

		$manifest['files'][ $part ][ $file ] = hash_file( 'sha256', $target );
	}
	printf( "%-36s %5d files %8.1f MB\n", $part, count( $files ), $bytes / 1048576 );
}

file_put_contents(
	"$output/manifest.json",
	json_encode( $manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR ) . "\n"
);
echo "WordPress $version cut into $output\n";
