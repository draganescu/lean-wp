<?php
/**
 * Helpers shared by the command line scripts.
 */

declare( strict_types = 1 );

/**
 * Prints a message to STDERR and stops with a failure status.
 */
function fail( string $message ): never {
	fwrite( STDERR, "Error: $message\n" );
	exit( 1 );
}

/**
 * Lists every file below a directory, as sorted paths relative to it.
 *
 * @return string[]
 */
function list_files( string $dir ): array {
	$files    = array();
	$iterator = new RecursiveIteratorIterator(
		new RecursiveCallbackFilterIterator(
			new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ),
			static fn( SplFileInfo $file ): bool => '.git' !== $file->getFilename()
		)
	);

	foreach ( $iterator as $file ) {
		$path = substr( $file->getPathname(), strlen( $dir ) + 1 );
		if ( $file->isLink() ) {
			fail( "$path is a symbolic link, which a release should not contain." );
		}
		$files[] = $path;
	}

	sort( $files, SORT_STRING );
	return $files;
}

/**
 * Reads the version number out of a WordPress directory.
 */
function wordpress_version( string $dir ): string {
	$file = "$dir/wp-includes/version.php";
	if ( ! is_file( $file ) || ! preg_match( '/^\$wp_version = \'([^\']+)\';/m', file_get_contents( $file ), $match ) ) {
		fail( "$dir does not look like a WordPress release." );
	}
	return $match[1];
}

/**
 * Resolves a directory argument to an absolute path.
 */
function directory_argument( ?string $path, string $usage ): string {
	if ( null === $path ) {
		fail( "Usage: $usage" );
	}
	$dir = realpath( $path );
	if ( false === $dir || ! is_dir( $dir ) ) {
		fail( "$path is not a directory." );
	}
	return $dir;
}

/**
 * Reads cut.json.
 */
function read_rules(): array {
	return json_decode( file_get_contents( dirname( __DIR__ ) . '/cut.json' ), true, 512, JSON_THROW_ON_ERROR );
}

/**
 * Turns a WordPress version into one that always has three numbers.
 */
function release_version( string $wordpress ): string {
	return preg_match( '/^\d+\.\d+$/', $wordpress ) ? "$wordpress.0" : $wordpress;
}

/**
 * Names the plugin or theme that a part ships as.
 *
 * WordPress.org has plugins called classic-editor and rest-api, so our own plugins get a prefix.
 */
function item_name( string $part, array $rule ): string {
	return isset( $rule['as-is'] ) ? $part : "lean-$part";
}

/**
 * Copies files from one directory to another.
 *
 * @param string[] $files Paths relative to both directories.
 */
function copy_files( string $from, string $to, array $files ): void {
	foreach ( $files as $file ) {
		$dir = dirname( "$to/$file" );
		if ( ! is_dir( $dir ) && ! mkdir( $dir, 0755, true ) ) {
			fail( "Could not create $dir." );
		}
		if ( ! copy( "$from/$file", "$to/$file" ) ) {
			fail( "Could not copy $file." );
		}
	}
}

/**
 * Lists the patches that core needs, as absolute paths.
 *
 * @return string[]
 */
function patches( array $rules ): array {
	$patches = array_merge( $rules['patches'], array_values( array_filter( array_column( $rules['parts'], 'patch' ) ) ) );
	return array_map( static fn( string $patch ): string => dirname( __DIR__ ) . "/$patch", $patches );
}

/**
 * Lists the files that a patch changes.
 *
 * @return string[]
 */
function patched_files( string $patch ): array {
	preg_match_all( '#^\+\+\+ b/(.+)$#m', file_get_contents( $patch ), $matches );
	return $matches[1];
}

/**
 * Applies the patches to a copy of core, and adds the files in additions/.
 */
function finish_core( string $core, array $rules ): void {
	foreach ( patches( $rules ) as $patch ) {
		// Without the ceiling, git would use the repository around the directory and skip the files.
		$command = sprintf(
			'GIT_CEILING_DIRECTORIES=%s git -C %s apply %s 2>&1',
			escapeshellarg( dirname( realpath( $core ) ) ),
			escapeshellarg( $core ),
			escapeshellarg( $patch )
		);
		exec( $command, $output, $status );
		if ( 0 !== $status ) {
			fail( "Could not apply $patch:\n" . implode( "\n", $output ) );
		}
	}

	$additions = dirname( __DIR__ ) . '/additions';
	$files     = list_files( $additions );
	foreach ( $files as $file ) {
		if ( file_exists( "$core/$file" ) ) {
			fail( "$file is in additions/, but WordPress has a file with that name." );
		}
	}
	copy_files( $additions, $core, $files );
}

/**
 * Deletes a directory and everything in it.
 */
function delete_directory( string $dir ): void {
	foreach ( list_files( $dir ) as $file ) {
		unlink( "$dir/$file" );
	}
	$dirs = new RecursiveIteratorIterator(
		new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ),
		RecursiveIteratorIterator::CHILD_FIRST
	);
	foreach ( $dirs as $path ) {
		rmdir( $path->getPathname() );
	}
	rmdir( $dir );
}
