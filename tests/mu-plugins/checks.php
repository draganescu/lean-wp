<?php
/**
 * Test plugin: a custom type, taxonomy, field and hook for the checks to use.
 * It also keeps the site offline, so that results do not depend on wordpress.org.
 */

add_action(
	'init',
	static function () {
		register_post_type(
			'book',
			array(
				'label'        => 'Books',
				'public'       => true,
				'show_in_rest' => true,
				'supports'     => array( 'title', 'editor', 'custom-fields' ),
				'taxonomies'   => array( 'genre' ),
			)
		);
		register_taxonomy( 'genre', 'book', array( 'show_in_rest' => true ) );
		register_post_meta(
			'book',
			'isbn',
			array(
				'type'         => 'string',
				'single'       => true,
				'show_in_rest' => true,
			)
		);
	}
);

add_filter(
	'rest_prepare_book',
	static function ( $response ) {
		$response->data['from_hook'] = true;
		return $response;
	}
);

add_filter( 'pre_wp_mail', '__return_true' );

add_filter(
	'pre_http_request',
	static function ( $response, $args, $url ) {
		if ( str_starts_with( $url, WP_HOME ) ) {
			return $response;
		}
		return array(
			'headers'  => array(),
			'body'     => '{"offers":[],"plugins":[],"themes":[],"no_update":[],"translations":[]}',
			'response' => array(
				'code'    => 200,
				'message' => 'OK',
			),
			'cookies'  => array(),
			'filename' => null,
		);
	},
	10,
	3
);
