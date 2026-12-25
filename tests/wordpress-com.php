<?php
/**
 * Plays WordPress.com for the tests, as a plugin of the site. It also keeps email instead of sending it.
 *
 * A code is the ID of the account and the PKCE challenge, with a dot between them.
 * The option wpcom_down makes WordPress.com unreachable.
 */

add_filter(
	'pre_http_request',
	static function ( $response, $args, $url ) {
		if ( ! str_starts_with( $url, 'https://public-api.wordpress.com/' ) ) {
			return $response;
		}
		if ( get_option( 'wpcom_down' ) ) {
			return new WP_Error( 'http_request_failed', 'down' );
		}
		$answer = static fn( $data, $status = 200 ) => array( 'headers' => array(), 'body' => json_encode( $data ), 'response' => array( 'code' => $status, 'message' => '' ), 'cookies' => array(), 'filename' => null );
		switch ( parse_url( $url, PHP_URL_PATH ) ) {
			case '/oauth2-1/register':
				$sent = json_decode( $args['body'], true );
				return $answer( array( 'client_id' => 'app-' . md5( $sent['redirect_uris'][0] ) ), 201 );
			case '/oauth2-1/token':
				list( $id, $challenge ) = explode( '.', $args['body']['code'] ) + array( '', '' );
				$right = rtrim( strtr( base64_encode( hash( 'sha256', $args['body']['code_verifier'], true ) ), '+/', '-_' ), '=' ) === $challenge;
				return $right ? $answer( array( 'access_token' => "token-$id" ) ) : $answer( array( 'error' => 'invalid_grant' ), 400 );
			case '/oauth2-1/userinfo':
				$id = substr( $args['headers']['Authorization'], strlen( 'Bearer token-' ) );
				return $answer( array( 'sub' => $id, 'preferred_username' => "wpcom$id" ) );
		}
		return $answer( array( 'error' => 'not_found' ), 404 );
	},
	20,
	3
);
add_filter( 'pre_wp_mail', static fn( $sent, $mail ) => update_option( 'last_mail', $mail['message'] ) || true, 10, 2 );
