<?php
/**
 * Cuts a WordPress release into a lean core, plugins and themes.
 *
 * Usage: php bin/cut.php <wordpress-dir> <output-dir>
 *
 * Every file of the release goes to exactly one place: core or a part. cut.json holds the rules.
 * The longest rule that matches a file decides, and files that no rule matches stay in core.
 * Core then gets the stand-ins and additions that let it run without the parts. No file of WordPress is edited.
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

/**
 * Lists the parts that a part needs.
 *
 * @param array                 $rule   The part in cut.json.
 * @param array<string, string> $fill   What to put in place of {name}.
 * @param string                $source The WordPress release.
 * @return string[]
 */
function requirements( array $rule, array $fill, string $source ): array {
	$requires  = $rule['requires'] ?? array();
	$condition = $rule['requires-if'] ?? null;
	if ( $condition ) {
		$present  = is_file( "$source/" . strtr( $condition['file'], $fill ) );
		$requires = array_merge( $requires, $condition[ $present ? 'present' : 'absent' ] );
	}
	sort( $requires );
	return $requires;
}

/**
 * Puts items after the items that they require.
 *
 * @param array<string, array> $items Items, keyed by name.
 * @return array[]
 */
function in_install_order( array $items ): array {
	$sorted = array();
	$add    = static function ( string $name, array $path ) use ( &$add, &$sorted, $items ): void {
		if ( isset( $sorted[ $name ] ) ) {
			return;
		}
		if ( ! isset( $items[ $name ] ) ) {
			fail( end( $path ) . " requires $name, which does not exist." );
		}
		if ( in_array( $name, $path, true ) ) {
			fail( "$name requires itself, through " . implode( ', ', $path ) . '.' );
		}
		foreach ( $items[ $name ]['requires'] as $required ) {
			$add( $required, array( ...$path, $name ) );
		}
		$sorted[ $name ] = $items[ $name ];
	};
	foreach ( array_keys( $items ) as $name ) {
		$add( $name, array() );
	}
	return array_values( $sorted );
}

/**
 * Writes the plugin that puts the files of a part back.
 *
 * @param string   $source The WordPress release.
 * @param string   $dir    Directory of the plugin.
 * @param string   $part   Name of the part.
 * @param array    $item   The plugin, as the manifest lists it.
 * @param string[] $files  Files of the part.
 */
function write_plugin( string $source, string $dir, string $part, array $item, array $files ): void {
	copy_files( $source, "$dir/files", $files );

	$hashes = array_map( static fn( string $file ): string => hash_file( 'sha256', "$source/$file" ), $files );
	$build  = hash( 'sha256', $item['version'] . implode( $files ) . implode( $hashes ) );
	file_put_contents(
		"$dir/part.json",
		json_encode(
			array(
				'part'    => $part,
				'version' => $item['version'],
				'build'   => $build,
				'files'   => $files,
			),
			JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
		) . "\n"
	);

	$wordpress = wordpress_version( $source );
	preg_match( '/^\$required_php_version = \'([^\']+)\';/m', file_get_contents( "$source/wp-includes/version.php" ), $php );
	$code = strtr(
		file_get_contents( dirname( __DIR__ ) . '/templates/part.php' ),
		array(
			'{title}'     => $item['title'],
			'{name}'      => $item['name'],
			'{part}'      => $part,
			'{version}'   => $item['version'],
			'{wordpress}' => $wordpress,
			'{php}'       => $php[1],
			'{requires}'  => implode( ', ', $item['requires'] ),
			'{build}'     => $build,
		)
	);
	// WordPress takes an empty header for a plugin without a name.
	file_put_contents( "$dir/{$item['name']}.php", preg_replace( '/^ \* Requires Plugins: *\n/m', '', $code ) );
}

$source = directory_argument( $argv[1] ?? null, USAGE );
$output = $argv[2] ?? fail( 'Usage: ' . USAGE );
if ( file_exists( $output ) ) {
	fail( "$output already exists. Choose a new directory." );
}

$wordpress = wordpress_version( $source );
$version   = release_version( $wordpress );
$rules     = read_rules();
$core      = array();
$parts     = array();

// Longest path first, so that the first match is the most specific one.
$paths = array();
foreach ( array( '' => $rules['core'] ) + array_map( static fn( array $rule ): array => $rule['paths'], $rules['parts'] ) as $id => $list ) {
	foreach ( $list as $path ) {
		if ( isset( $paths[ $path ] ) ) {
			fail( "\"$path\" is in cut.json twice." );
		}
		$paths[ $path ] = $id;
	}
}
uksort( $paths, static fn( string $a, string $b ): int => strlen( $b ) <=> strlen( $a ) );
$unused = $paths;

foreach ( list_files( $source ) as $file ) {
	foreach ( $paths as $path => $id ) {
		if ( preg_match( path_pattern( $path ), $file, $match ) ) {
			unset( $unused[ $path ] );
			if ( '' === $id ) {
				break;
			}
			$fill = array( '{name}' => $match['name'] ?? '' );
			$part = strtr( $id, $fill );

			$parts[ $part ]['rule']    = $rules['parts'][ $id ];
			$parts[ $part ]['fill']    = $fill;
			$parts[ $part ]['files'][] = $file;
			continue 2;
		}
	}
	$core[] = $file;
}

// A rule that covers nothing means WordPress moved something, so the cut list needs a look.
foreach ( $unused as $path => $id ) {
	if ( empty( $rules['parts'][ $id ]['optional'] ) ) {
		fail( "Nothing in WordPress $wordpress matches \"$path\". Update cut.json." );
	}
}

// Work in another directory, so that a cut that fails does not look finished.
$work = "$output.part";
if ( file_exists( $work ) ) {
	delete_directory( $work );
}
copy_files( $source, "$work/core", $core );
$ours  = array_keys( array_filter( $parts, static fn( array $part ): bool => ! isset( $part['rule']['as-is'] ) ) );
$left  = array_merge( ...array_values( array_column( $parts, 'files' ) ) );
$added = added_files( stand_ins( $source, $core, $left ), $ours );
foreach ( $added as $file => $content ) {
	if ( file_exists( "$work/core/$file" ) ) {
		fail( "$file is in additions/, but WordPress has a file with that name." );
	}
	if ( ! is_dir( dirname( "$work/core/$file" ) ) ) {
		mkdir( dirname( "$work/core/$file" ), 0755, true );
	}
	file_put_contents( "$work/core/$file", $content );
}

$items = array();
foreach ( $parts as $part => list( 'rule' => $rule, 'fill' => $fill, 'files' => $files ) ) {
	$name  = item_name( $part, $rule );
	$as_is = $rule['as-is'] ?? null;
	$item  = array(
		'name'     => $name,
		'kind'     => $as_is['kind'] ?? 'plugin',
		'title'    => strtr( $rule['title'], $fill ),
		'version'  => $version,
		'main'     => "$name/" . ( $as_is['main'] ?? "$name.php" ),
		'requires' => array_map(
			static fn( string $required ): string => item_name( $required, $rules['parts'][ $required ] ?? fail( "$part requires $required, which does not exist." ) ),
			requirements( $rule, $fill, $source )
		),
	);

	if ( $as_is ) {
		$from = strtr( $as_is['from'], $fill );
		copy_files( "$source/$from", "$work/{$item['kind']}s/$name", array_map( static fn( string $file ): string => substr( $file, strlen( $from ) ), $files ) );
		// Bundled themes and plugins keep the version that their authors gave them.
		$header = file_get_contents( "$source/$from" . ( $as_is['main'] ?? 'style.css' ) );
		if ( ! preg_match( '/^[ \t*]*Version:\s*(\S+)/mi', $header, $match ) ) {
			fail( "$name has no version." );
		}
		$item['version'] = $match[1];
		if ( 'theme' === $item['kind'] ) {
			unset( $item['main'] );
		}
	} else {
		write_plugin( $source, "$work/plugins/$name", $part, $item, $files );
	}
	$items[ $name ] = $item;
}

ksort( $items );
$items = in_install_order( $items );
file_put_contents(
	"$work/manifest.json",
	json_encode(
		array(
			'version'   => $version,
			'wordpress' => $wordpress,
			'items'     => $items,
		),
		JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
	) . "\n"
);
rename( $work, $output );

printf( "WordPress %s cut into lean core %s, with %d plugins and themes, in %s\n", $wordpress, $version, count( $items ), $output );
