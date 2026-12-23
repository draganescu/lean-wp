<?php
/**
 * Core without the rest-api package: nothing answers as a REST API, and nothing points to one.
 */

_lean_remove_hooks(
	array(
		'init'              => array( 'rest_api_init' ),
		'parse_request'     => array( 'rest_api_loaded' ),
		'template_redirect' => array( 'rest_output_link_header' ),
		'wp_head'           => array( 'rest_output_link_wp_head', 'wp_oembed_add_discovery_links' ),
		'xmlrpc_rsd_apis'   => array( 'rest_output_rsd' ),
	)
);
