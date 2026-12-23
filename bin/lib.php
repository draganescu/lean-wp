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
 * Lists the files that a patch changes.
 *
 * @return string[]
 */
function patched_files( string $patch ): array {
	preg_match_all( '#^\+\+\+ b/(.+)$#m', file_get_contents( $patch ), $matches );
	return $matches[1];
}

/**
 * Applies a patch to a directory. Lines may have moved, but the text around them has to match.
 */
function apply_patch( string $dir, string $patch ): void {
	// Without the ceiling, git would use the repository around the directory and skip the files.
	$command = sprintf(
		'GIT_CEILING_DIRECTORIES=%s git -C %s apply %s 2>&1',
		escapeshellarg( dirname( realpath( $dir ) ) ),
		escapeshellarg( $dir ),
		escapeshellarg( $patch )
	);
	exec( $command, $output, $status );
	if ( 0 !== $status ) {
		fail( "Could not apply $patch:\n" . implode( "\n", $output ) );
	}
}

/**
 * Reads cut.json.
 */
function read_rules(): array {
	return json_decode( file_get_contents( dirname( __DIR__ ) . '/cut.json' ), true, 512, JSON_THROW_ON_ERROR );
}

/**
 * Lists the patches that core needs, as absolute paths.
 *
 * @return string[]
 */
function patches( array $rules ): array {
	return array_map(
		static fn( string $patch ): string => dirname( __DIR__ ) . "/$patch",
		array_values( array_filter( array_column( $rules['packages'], 'patch' ) ) )
	);
}
