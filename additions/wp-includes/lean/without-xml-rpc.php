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

// To see if pretty permalinks work, WordPress opens a post while it installs, and looks for the pingback header.
// The short link of the post, in another header, tells the same.
if ( wp_installing() ) {
	add_filter(
		'http_response',
		static function ( $response, $args, $url ) {
			$post = url_to_postid( $url );
			$link = implode( ', ', (array) wp_remote_retrieve_header( $response, 'link' ) );
			if ( $post && str_contains( $link, '<' . wp_get_shortlink( $post ) . '>' ) ) {
				$response['headers']['x-pingback'] = get_bloginfo( 'pingback_url' );
			}
			return $response;
		},
		10,
		3
	);
}
