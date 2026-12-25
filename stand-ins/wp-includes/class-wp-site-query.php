<?php
/**
 * Stand-in: a network needs its own code before anything else can load.
 *
 * This is the first file of a network that wp-settings.php asks for.
 */

if ( is_multisite() ) {
	// Lean core was copied over a network. The other files are still there, and the plugin puts this one back later.
	$original = WP_CONTENT_DIR . '/plugins/lean-multisite/files/wp-includes/class-wp-site-query.php';
	if ( is_file( ABSPATH . WPINC . '/ms-settings.php' ) && is_file( $original ) ) {
		require $original;
		return;
	}
	http_response_code( 503 );
	header( 'Content-Type: text/plain; charset=utf-8' );
	exit( "This site is a multisite network, so it needs the lean-multisite plugin.\n" );
}
