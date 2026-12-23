<?php
/**
 * Core without the xml-rpc package: no pingbacks, and nothing points to XML-RPC.
 */

_lean_remove_hooks(
	array(
		'do_all_pings' => array( 'do_all_pingbacks', 'generic_ping' ),
		'wp_head'      => array( 'rsd_link' ),
	)
);

add_filter(
	'wp_headers',
	static function ( $headers ) {
		unset( $headers['X-Pingback'] );
		return $headers;
	}
);
