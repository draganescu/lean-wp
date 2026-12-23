<?php
/**
 * Core without the REST API: nothing answers over HTTP, and nothing points to it.
 *
 * The server class stays in core, so plugins can still register routes and call them with rest_do_request().
 */

_lean_remove_hooks(
	array(
		'init'              => array( 'rest_api_init' ),
		'parse_request'     => array( 'rest_api_loaded' ),
		'rest_api_init'     => array( 'create_initial_rest_routes', 'wp_oembed_register_route' ),
		'template_redirect' => array( 'rest_output_link_header' ),
		'wp_head'           => array( 'rest_output_link_wp_head', 'wp_oembed_add_discovery_links' ),
		'xmlrpc_rsd_apis'   => array( 'rest_output_rsd' ),
	)
);

add_filter(
	'site_status_tests',
	static function ( $tests ) {
		unset( $tests['direct']['rest_availability'], $tests['async']['authorization_header'] );
		return $tests;
	}
);
