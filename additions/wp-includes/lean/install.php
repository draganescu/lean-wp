<?php
/**
 * Puts the files of a part at their original paths, and takes them away again.
 *
 * Plugins and themes load many of these files by path or by address, so they do not work from anywhere else.
 */

require_once ABSPATH . 'wp-admin/includes/file.php';

/**
 * Connects to the file system without asking for a password.
 *
 * @return WP_Filesystem_Base|WP_Error
 */
function _lean_filesystem() {
	global $wp_filesystem;
	if ( ! WP_Filesystem() ) {
		return new WP_Error( 'lean_not_writable', 'WordPress cannot write to its own directory, so it cannot add or remove this part.' );
	}
	return $wp_filesystem;
}

/**
 * Creates a directory below the WordPress directory, with its parents.
 */
function _lean_make_directory( WP_Filesystem_Base $files, string $dir ): void {
	$path = $files->abspath();
	foreach ( explode( '/', $dir ) as $name ) {
		$path .= "$name/";
		if ( ! $files->is_dir( $path ) ) {
			$files->mkdir( $path, FS_CHMOD_DIR );
		}
	}
}

/**
 * Deletes files, and the directories that are empty after that.
 *
 * @param string[] $paths Paths relative to the WordPress directory.
 * @return string[] The files that are still there.
 */
function _lean_delete( WP_Filesystem_Base $files, array $paths ): array {
	$root = $files->abspath();
	$dirs = array();
	$left = array();
	foreach ( $paths as $path ) {
		wp_opcache_invalidate( ABSPATH . $path, true );
		if ( $files->exists( $root . $path ) && ! $files->delete( $root . $path ) ) {
			$left[] = $path;
		}
		for ( $dir = dirname( $path ); '.' !== $dir; $dir = dirname( $dir ) ) {
			$dirs[ $dir ] = strlen( $dir );
		}
	}
	arsort( $dirs );
	foreach ( array_keys( $dirs ) as $dir ) {
		if ( $files->is_dir( $root . $dir ) && ! $files->dirlist( $root . $dir ) ) {
			$files->rmdir( $root . $dir );
		}
	}
	return $left;
}

/**
 * Reads the list of files that belongs to a part.
 *
 * @return array{part: string, version: string, build: string, files: string[]}|null
 */
function _lean_read_part( string $file ): ?array {
	return is_file( $file ) ? wp_json_file_decode( $file, array( 'associative' => true ) ) : null;
}

/**
 * Says whether a part can be added to this site.
 *
 * @param string $plugin Directory of the plugin.
 * @return true|WP_Error
 */
function lean_check_part( string $plugin ) {
	$part = _lean_read_part( "$plugin/part.json" );
	if ( ! $part ) {
		return new WP_Error( 'lean_not_a_part', 'This plugin has no part.json, so it is incomplete. Download it again.' );
	}
	if ( lean_version() !== $part['version'] ) {
		return new WP_Error(
			'lean_wrong_version',
			sprintf( 'This plugin is for lean core %s, but this site runs %s. Both need the same version.', $part['version'], lean_version() )
		);
	}
	$files = _lean_filesystem();
	return is_wp_error( $files ) ? $files : true;
}

/**
 * Copies the files of a part to their original paths.
 *
 * The code is loaded from the next request on.
 *
 * @param string $plugin Directory of the plugin.
 * @return true|WP_Error
 */
function lean_install_part( string $plugin ) {
	$check = lean_check_part( $plugin );
	if ( is_wp_error( $check ) ) {
		return $check;
	}

	$files   = _lean_filesystem();
	$root    = $files->abspath();
	$part    = _lean_read_part( "$plugin/part.json" );
	$records = WPINC . '/lean/parts';
	$record  = "$records/{$part['part']}";
	$old     = _lean_read_part( ABSPATH . "$record.json" );

	foreach ( array_unique( array_map( 'dirname', $part['files'] ) ) as $dir ) {
		if ( '.' !== $dir ) {
			_lean_make_directory( $files, $dir );
		}
	}
	_lean_make_directory( $files, $records );

	$copied = array();
	foreach ( $part['files'] as $path ) {
		$content = file_get_contents( "$plugin/files/$path" );
		if ( false === $content || ! $files->put_contents( $root . $path, $content, FS_CHMOD_FILE ) ) {
			if ( ! $old ) {
				_lean_delete( $files, array( ...$copied, $path ) );
			}
			return new WP_Error( 'lean_copy_failed', "Could not write $path." );
		}
		wp_opcache_invalidate( ABSPATH . $path, true );
		$copied[] = $path;
	}
	if ( $old ) {
		_lean_delete( $files, array_diff( $old['files'], $part['files'] ) );
	}

	// Core loads the part once the last of these is there, so no request sees half of it.
	if (
		! $files->put_contents( "$root$record.json", file_get_contents( "$plugin/part.json" ), FS_CHMOD_FILE ) ||
		! $files->put_contents( "$root$record.txt", $part['build'], FS_CHMOD_FILE )
	) {
		return new WP_Error( 'lean_copy_failed', "Could not write $record." );
	}

	// Some parts add addresses, such as wp-json. WordPress works them out again on the next request.
	delete_option( 'rewrite_rules' );
	return true;
}

/**
 * Removes the files of a part.
 *
 * @param string $part Name of the part.
 * @return true|WP_Error
 */
function lean_remove_part( string $part ) {
	$files = _lean_filesystem();
	if ( is_wp_error( $files ) ) {
		return $files;
	}

	$record = WPINC . "/lean/parts/$part";
	$placed = _lean_read_part( ABSPATH . "$record.json" );
	if ( ! $placed ) {
		return true;
	}

	$files->delete( $files->abspath() . "$record.txt" );
	$left = _lean_delete( $files, $placed['files'] );
	if ( $left ) {
		return new WP_Error( 'lean_delete_failed', 'Could not delete ' . implode( ', ', $left ) . '.' );
	}
	_lean_delete( $files, array( "$record.json" ) );
	delete_option( 'rewrite_rules' );
	return true;
}
