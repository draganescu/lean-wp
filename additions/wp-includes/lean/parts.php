<?php
/**
 * Tells core which removed parts are here.
 *
 * This is not part of WordPress. Every part of WordPress that lean core leaves out is a plugin. While
 * that plugin is active, its files are at their original paths and there is a record of it in parts/.
 */

/**
 * Says whether the files of a part are in place.
 *
 * @param string $part Name of the part, such as rest-api.
 */
function lean_has( string $part ): bool {
	return is_file( __DIR__ . "/parts/$part.txt" );
}

/**
 * Returns the version of lean core, always with three numbers.
 */
function lean_version(): string {
	global $wp_version;
	return preg_match( '/^\d+\.\d+$/', $wp_version ) ? "$wp_version.0" : $wp_version;
}

/**
 * Returns the address of the admin of this site, or nothing if it has none.
 *
 * An admin that is not the classic one gives its address with the lean_admin_url filter.
 */
function lean_admin_url(): string {
	return lean_has( 'classic-admin' ) ? admin_url() : (string) apply_filters( 'lean_admin_url', '' );
}

/**
 * Puts the files of an active part back after an update of its plugin.
 *
 * Every part calls this when it loads.
 *
 * @param string $plugin  Directory of the plugin.
 * @param string $part    Name of the part.
 * @param string $version Version of the plugin.
 * @param string $build   Identifies the files in the plugin.
 */
function lean_keep_part( string $plugin, string $part, string $version, string $build ): void {
	$record = __DIR__ . "/parts/$part.txt";
	if ( is_file( $record ) && file_get_contents( $record ) === $build ) {
		return;
	}

	if ( lean_version() !== $version ) {
		$problem = sprintf( '%s is version %s, but lean core is version %s. Update both to the same version.', "lean-$part", $version, lean_version() );
	} elseif ( get_transient( "lean_keep_$part" ) ) {
		return;
	} else {
		// One request at a time, and no retry on every page if the directory is read-only.
		set_transient( "lean_keep_$part", 1, MINUTE_IN_SECONDS );
		require_once __DIR__ . '/install.php';
		$result = lean_install_part( $plugin );
		if ( true === $result ) {
			delete_transient( "lean_keep_$part" );
			return;
		}
		$problem = $result->get_error_message();
	}

	$notice = static function () use ( $problem ) {
		wp_admin_notice( esc_html( $problem ), array( 'type' => 'error' ) );
	};
	add_action( 'admin_notices', $notice );
	add_action( 'network_admin_notices', $notice );
}
