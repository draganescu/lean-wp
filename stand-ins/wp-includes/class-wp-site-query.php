<?php
/**
 * Stand-in: a network needs its own code before anything else can load.
 *
 * This is the first file of a network that wp-settings.php asks for.
 */

if ( is_multisite() ) {
	http_response_code( 503 );
	header( 'Content-Type: text/plain; charset=utf-8' );
	exit( "This site is a multisite network, so it needs the lean-multisite plugin.\n" );
}
