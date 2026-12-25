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
 * Says whether core always loads a file, so that a stand-in takes its place when it goes.
 *
 * @param string $path Path relative to the WordPress directory.
 */
function _lean_has_stand_in( string $path ): bool {
	return is_file( __DIR__ . "/stand-ins/$path" );
}

/**
 * Asks visitors to come back later while core has some files of a part and some stand-ins.
 *
 * Without this, a request at that moment could end in a fatal error.
 *
 * @template T
 * @param callable(): T $work What to do in the meantime.
 * @return T
 */
function _lean_while_paused( WP_Filesystem_Base $files, callable $work ) {
	$file = $files->abspath() . '.maintenance';
	// An update of WordPress pauses the site too, and then it also ends the pause.
	$ours = ! $files->exists( $file );
	if ( $ours ) {
		$files->put_contents( $file, '<?php $upgrading = ' . time() . ';', FS_CHMOD_FILE );
	}
	try {
		return $work();
	} finally {
		if ( $ours ) {
			$files->delete( $file );
		}
	}
}

/**
 * Copies files of a part to their original paths.
 *
 * @param string   $plugin Directory of the plugin.
 * @param string[] $paths  Paths relative to the WordPress directory.
 * @return true|WP_Error
 */
function _lean_copy( WP_Filesystem_Base $files, string $plugin, array $paths ) {
	foreach ( $paths as $path ) {
		$content = file_get_contents( "$plugin/files/$path" );
		if ( false === $content || ! $files->put_contents( $files->abspath() . $path, $content, FS_CHMOD_FILE ) ) {
			return new WP_Error( 'lean_copy_failed', "Could not write $path." );
		}
		wp_opcache_invalidate( ABSPATH . $path, true );
	}
	return true;
}

/**
 * Deletes files, and the directories that are empty after that. A file that core always loads gets its stand-in back.
 *
 * @param string[] $paths Paths relative to the WordPress directory.
 * @return string[] The files that could not be removed.
 */
function _lean_delete( WP_Filesystem_Base $files, array $paths ): array {
	$root = $files->abspath();
	$dirs = array();
	$left = array();
	foreach ( $paths as $path ) {
		wp_opcache_invalidate( ABSPATH . $path, true );
		if ( _lean_has_stand_in( $path ) ) {
			if ( ! $files->put_contents( $root . $path, file_get_contents( __DIR__ . "/stand-ins/$path" ), FS_CHMOD_FILE ) ) {
				$left[] = $path;
			}
			continue;
		}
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

	$files  = _lean_filesystem();
	$root   = $files->abspath();
	$part   = _lean_read_part( "$plugin/part.json" );
	$record = WPINC . "/lean/parts/{$part['part']}";
	$old    = _lean_read_part( ABSPATH . "$record.json" );

	foreach ( array_unique( array_map( 'dirname', $part['files'] ) ) as $dir ) {
		if ( '.' !== $dir ) {
			_lean_make_directory( $files, $dir );
		}
	}

	// Nothing uses the files without a stand-in yet, so the site can go on while they arrive.
	$loaded = array_filter( $part['files'], '_lean_has_stand_in' );
	$result = _lean_copy( $files, $plugin, array_diff( $part['files'], $loaded ) );
	if ( true === $result ) {
		$result = _lean_while_paused(
			$files,
			static function () use ( $files, $plugin, $part, $old, $loaded, $root, $record ) {
				$result = _lean_copy( $files, $plugin, $loaded );
				if ( true !== $result ) {
					// The site has to work again before the pause ends.
					if ( ! lean_has( $part['part'] ) ) {
						_lean_delete( $files, $loaded );
					}
					return $result;
				}
				if ( $old ) {
					_lean_delete( $files, array_diff( $old['files'], $part['files'] ) );
				}
				// Core stops standing in for the part once the last of these is there.
				if (
					! $files->put_contents( "$root$record.json", file_get_contents( "$plugin/part.json" ), FS_CHMOD_FILE ) ||
					! $files->put_contents( "$root$record.txt", $part['build'], FS_CHMOD_FILE )
				) {
					return new WP_Error( 'lean_copy_failed', "Could not write $record." );
				}
				return true;
			}
		);
	}
	if ( true !== $result ) {
		if ( ! lean_has( $part['part'] ) ) {
			_lean_delete( $files, $part['files'] );
		}
		return $result;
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

	$loaded = array_filter( $placed['files'], '_lean_has_stand_in' );
	$left   = _lean_while_paused(
		$files,
		static function () use ( $files, $record, $loaded ) {
			$files->put_contents( $files->abspath() . "$record.txt", '', FS_CHMOD_FILE );
			return _lean_delete( $files, $loaded );
		}
	);
	$left   = array_merge( $left, _lean_delete( $files, array_diff( $placed['files'], $loaded ) ) );
	if ( $left ) {
		return new WP_Error( 'lean_delete_failed', 'Could not delete ' . implode( ', ', $left ) . '.' );
	}
	_lean_delete( $files, array( "$record.json" ) );
	delete_option( 'rewrite_rules' );
	return true;
}
