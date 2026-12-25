<?php
/**
 * Signs in with WordPress.com and connects an agent over OAuth, the way a browser and an agent do.
 * It needs lean-oauth and lean-wpcom-sign-in. A stand-in plays WordPress.com, so this does not show that the real one agrees.
 *
 * Usage: php tests/mcp-adapter.php <site-dir>
 */

$_SERVER['HTTP_HOST']   = substr( getenv( 'LEAN_URL' ), strlen( 'http://' ) );
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
require $argv[1] . '/wp-load.php';

if ( ! class_exists( 'WP\OAuth\Server' ) || ! function_exists( 'Lean\WPCOM\connect' ) ) {
	echo "  FAIL  add lean-oauth and lean-wpcom-sign-in\n";
	exit( 1 );
}

$failures = 0;
$cookies  = array();

function check( string $what, bool $passed, $seen = null ): void {
	global $failures;
	echo $passed ? '  ok    ' : '  FAIL  ', $what, "\n";
	if ( ! $passed ) {
		++$failures;
		echo '        ', substr( json_encode( $seen, JSON_UNESCAPED_SLASHES ), 0, 1200 ), "\n";
	}
}

/** Sends a request. A browser keeps its cookies in $jar. */
function send( string $url, $body = null, array $headers = array(), ?string $jar = null ): array {
	global $cookies;
	$url  = str_starts_with( $url, 'http' ) ? $url : getenv( 'LEAN_URL' ) . $url;
	$seen = array();
	$curl = curl_init( $url );
	if ( null !== $jar && ! empty( $cookies[ $jar ] ) ) {
		$headers[] = 'Cookie: ' . implode( '; ', array_map( fn( $name, $value ) => "$name=$value", array_keys( $cookies[ $jar ] ), $cookies[ $jar ] ) );
	}
	curl_setopt_array( $curl, array( CURLOPT_RETURNTRANSFER => true, CURLOPT_PROXY => '', CURLOPT_TIMEOUT => 60, CURLOPT_HTTPHEADER => $headers ) );
	curl_setopt(
		$curl,
		CURLOPT_HEADERFUNCTION,
		function ( $curl, $line ) use ( &$seen, &$cookies, $jar ) {
			if ( str_contains( $line, ':' ) ) {
				list( $name, $value )        = explode( ':', trim( $line ), 2 );
				$seen[ strtolower( $name ) ] = trim( $value );
				if ( null !== $jar && 'set-cookie' === strtolower( $name ) ) {
					list( $key, $content )   = explode( '=', strtok( trim( $value ), ';' ), 2 ) + array( '', '' );
					$cookies[ $jar ][ $key ] = $content;
					if ( str_contains( $value, 'Max-Age=0' ) ) {
						unset( $cookies[ $jar ][ $key ] );
					}
				}
			}
			return strlen( $line );
		}
	);
	if ( null !== $body ) {
		curl_setopt( $curl, CURLOPT_POSTFIELDS, is_array( $body ) ? http_build_query( $body ) : $body );
	}
	$raw = (string) curl_exec( $curl );
	return array( 'status' => curl_getinfo( $curl, CURLINFO_RESPONSE_CODE ), 'headers' => $seen, 'body' => $raw, 'json' => json_decode( $raw, true ), 'to' => $seen['location'] ?? '' );
}

/** The hidden fields of the form on a page, and what one of its buttons adds. */
function fields( string $html, string $button = '' ): array {
	preg_match_all( '~<input type="hidden"[^>]*?name="([^"]+)"[^>]*?value="([^"]*)"~', $html, $found );
	$fields = array_combine( $found[1], array_map( 'html_entity_decode', $found[2] ) );
	return $button ? $fields + array( $button => '1' ) : $fields;
}

function query( string $url ): array {
	parse_str( (string) parse_url( $url, PHP_URL_QUERY ), $query );
	return $query;
}

$setup    = WPMU_PLUGIN_DIR . '/setup-waits.php';
$stand_in = WPMU_PLUGIN_DIR . '/wordpress-com.php';
copy( __DIR__ . '/wordpress-com.php', $stand_in );

/** Goes to WordPress.com from the sign-in page, or from a form, and returns the way back with a code for an account. */
function visit_wpcom( string $jar, int $account, ?array $form = null, string $redirect_to = '', string $start = '/wp-login.php?action=lean_wpcom' ): string {
	$there = query( send( $start . '&redirect_to=' . rawurlencode( $redirect_to ), $form, array(), $jar )['to'] );
	return ( $there['redirect_uri'] ?? '/?' ) . "&code=$account." . ( $there['code_challenge'] ?? '' ) . '&state=' . ( $there['state'] ?? '' );
}

function connected_to( int $user ): string {
	wp_cache_flush();
	return (string) get_user_meta( $user, 'lean_wpcom_id', true );
}

$password = 'a long test password';
$owner    = wp_insert_user( array( 'user_login' => 'oauth-owner', 'user_pass' => $password, 'user_email' => 'oauth-owner@example.com', 'role' => 'administrator' ) );
$other    = wp_insert_user( array( 'user_login' => 'oauth-other', 'user_pass' => $password, 'user_email' => 'oauth-other@example.com', 'role' => 'editor' ) );
$login    = array( 'log' => 'oauth-owner', 'pwd' => $password, 'wp-submit' => 'Log In' );
$signed   = fn( string $jar ) => (bool) preg_grep( '/^wordpress_logged_in_/', array_keys( $GLOBALS['cookies'][ $jar ] ?? array() ) );

echo "WordPress.com next to local sign-in\n";
update_option( 'lean_password_sign_in', 1 );
$page = send( '/wp-login.php', null, array(), 'one' );
check( 'the sign-in page offers both ways', str_contains( $page['body'], 'Continue with WordPress.com' ) && str_contains( $page['body'], 'name="pwd"' ), $page );

$back = visit_wpcom( 'one', 501 );
check( 'the way back works only in the browser that left', str_contains( send( $back, null, array(), 'thief' )['to'], 'lean_wpcom=expired' ) );
$new = send( $back, null, array(), 'one' );
check( 'an unknown account does not get in', str_contains( $new['to'], 'lean_wpcom=new' ) && ! $signed( 'one' ), $new );
check( 'a way back works once', str_contains( send( $back, null, array(), 'one' )['to'], 'lean_wpcom=expired' ) );

$back = visit_wpcom( 'one', 501 );
$page = send( send( $back, null, array(), 'one' )['to'], null, array(), 'one' );
check( 'it asks for the password once', str_contains( $page['body'], 'wpcom501' ) && isset( fields( $page['body'] )['lean_wpcom_pending'] ), $page['body'] );
$wrong = send( '/wp-login.php', array( 'pwd' => 'wrong' ) + $login + fields( $page['body'] ), array(), 'one' );
check( 'a wrong password connects nothing', ! $signed( 'one' ) && '' === connected_to( $owner ) );
send( '/wp-login.php', $login + fields( $wrong['body'] ), array(), 'one' );
check( 'the right password connects the account', $signed( 'one' ) && '501' === connected_to( $owner ) );

$in = send( visit_wpcom( 'two', 501, null, home_url( '/?after' ) ), null, array(), 'two' );
check( 'the account now opens the site', $signed( 'two' ) && home_url( '/?after' ) === $in['to'], $in );
$in = send( visit_wpcom( 'away', 501, null, 'https://evil.example/' ), null, array(), 'away' );
check( 'it does not lead to another site', $signed( 'away' ) && ! str_contains( $in['to'], 'evil' ), $in );
send( visit_wpcom( 'three', 502 ), null, array(), 'three' );
check( 'another account does not open it', ! $signed( 'three' ) );

$account = '/wp-login.php?action=lean_wpcom_account';
send( '/wp-login.php', array( 'log' => 'oauth-other' ) + $login, array(), 'other' );
$page = send( $account, null, array(), 'other' );
$took = send( visit_wpcom( 'other', 501, fields( $page['body'] ) ), null, array(), 'other' );
check( 'an account opens one user only', str_contains( $took['to'], 'lean_wpcom=taken' ), $took );
$took = send( visit_wpcom( 'other', 503, fields( $page['body'] ) ), null, array(), 'other' );
check( 'a signed-in user connects an account', str_contains( $took['to'], 'lean_wpcom=connected' ) && '503' === connected_to( $other ), $took );
check( 'another site cannot connect or disconnect', 403 === send( $account, array( 'x' => '1' ), array(), 'other' )['status'] && 403 === send( '/wp-login.php?action=lean_wpcom', array( 'x' => '1' ), array(), 'other' )['status'] );
send( $account, fields( send( $account, null, array(), 'other' )['body'] ), array(), 'other' );
check( 'the user disconnects it', '' === connected_to( $other ) );

update_option( 'wpcom_down', 1 );
delete_option( 'lean_wpcom_client' );
$page = send( send( '/wp-login.php?action=lean_wpcom', null, array(), 'down' )['to'], null, array(), 'down' );
send( '/wp-login.php', $login, array(), 'down' );
check( 'without WordPress.com, the password still works', str_contains( $page['body'], 'sign in with your password' ) && $signed( 'down' ), $page );
delete_option( 'wpcom_down' );

echo "WordPress.com only\n";
delete_option( 'lean_password_sign_in' );
$page = send( '/wp-login.php', null, array(), 'only' );
check( 'the sign-in page has no password form', str_contains( $page['body'], 'Continue with WordPress.com' ) && ! str_contains( $page['body'], 'name="pwd"' ), $page );
$page = send( '/wp-login.php', $login, array(), 'only' );
send( '/wp-login.php', array( 'log' => 'oauth-owner@example.com' ) + $login, array(), 'only' );
check( 'the right password does not work', ! $signed( 'only' ) && str_contains( $page['body'], 'does not take passwords' ), $page );
wp_cache_flush();
check( 'nor anywhere else in WordPress', is_wp_error( wp_authenticate( 'oauth-owner', $password ) ) );
$program = WP_Application_Passwords::create_new_application_password( $owner, array( 'name' => 'check' ) )[0];
check( 'an application password still does', 200 === send( rest_url( 'wp/v2/users/me' ), null, array( 'Authorization: Basic ' . base64_encode( "oauth-owner:$program" ) ) )['status'] );
$page = send( send( visit_wpcom( 'only', 504 ), null, array(), 'only' )['to'], null, array(), 'only' );
check( 'an unknown account does not get in, and hears about the link', ! $signed( 'only' ) && str_contains( $page['body'], 'get a link by email' ) && ! str_contains( $page['body'], 'name="pwd"' ), $page );

$sent = send( '/wp-login.php?action=lostpassword', array( 'user_login' => 'oauth-other' ), array(), 'mail' );
wp_cache_flush();
preg_match( '~http\S+action=rp\S+~', (string) get_option( 'last_mail' ), $link );
check( 'a user gets a link by email', str_contains( $sent['to'], 'checkemail=confirm' ) && isset( $link[0] ), array( $sent, get_option( 'last_mail' ) ) );
$rp   = send( $link[0] ?? '/', null, array(), 'mail' )['to'];
$rp   = str_starts_with( $rp, '/' ) ? $rp : '/?' . $rp;
$page = send( $rp, null, array(), 'mail' );
check( 'the link does not ask for a password', isset( fields( $page['body'] )['lean_wpcom_invite'] ) && ! str_contains( $page['body'], 'name="pass1"' ), $page );
$key = query( $link[0] ?? '' )['key'] ?? '';
send( $rp, array( 'pass1' => 'another password', 'pass2' => 'another password', 'rp_key' => $key ), array(), 'mail' );
wp_cache_flush();
check( 'nor sets one', wp_check_password( $password, get_userdata( $other )->user_pass, $other ) );
$page = send( $rp, null, array(), 'mail' );
check( 'the link works only in the browser that opened it', 403 === send( '/wp-login.php?action=lean_wpcom', fields( $page['body'] ), array(), 'thief' )['status'] );
$took = send( visit_wpcom( 'mail', 501, fields( $page['body'] ) ), null, array(), 'mail' );
check( 'it cannot take the account of another user', str_contains( $took['to'], 'lean_wpcom=taken' ) && ! $signed( 'mail' ), $took );
$page = send( $rp, null, array(), 'mail' );
send( visit_wpcom( 'mail', 504, fields( $page['body'] ) ), null, array(), 'mail' );
check( 'it connects the account and signs the user in', $signed( 'mail' ) && '504' === connected_to( $other ) );
send( $link[0] ?? '/', null, array(), 'again' );
check( 'it works once', str_contains( send( $rp, null, array(), 'again' )['to'], 'error=' ) );

echo "Claiming a new site\n";
// The installer answers this filter while it waits for an owner. Here the browser "claim" is the one that may.
file_put_contents(
	$setup,
	<<<'PHP'
	<?php
	add_filter( 'lean_setup_owner', static function ( $owner, $username ) {
		if ( ! isset( $_COOKIE['test_claim'] ) ) {
			return $owner;
		}
		$id = wp_insert_user( array( 'user_login' => $username, 'user_pass' => wp_generate_password(), 'user_email' => 'claim@example.com', 'role' => 'administrator' ) );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		wp_set_auth_cookie( $id );
		return get_userdata( $id );
	}, 10, 2 );
	PHP
);
$offer = apply_filters( 'lean_setup_claim', array( 'password' => true, 'links' => array() ) );
check( 'without local sign-in, a claim offers only WordPress.com', ! $offer['password'] && str_contains( $offer['links'][0]['url'] ?? '', 'lean_wpcom_claim' ), $offer );
update_option( 'lean_password_sign_in', 1 );
$offer = apply_filters( 'lean_setup_claim', array( 'password' => true, 'links' => array() ) );
check( 'with it, a claim offers both', $offer['password'] && 1 === count( $offer['links'] ), $offer );
delete_option( 'lean_password_sign_in' );
$start = $offer['links'][0]['url'];
$took  = send( visit_wpcom( 'stranger', 601, null, '', $start ), null, array(), 'stranger' );
check( 'another browser cannot claim', site_url( '/?setup-problem' ) === $took['to'] && ! $signed( 'stranger' ) && ! username_exists( 'wpcom601' ), $took );
$cookies['claim'] = array( 'test_claim' => '1' );
$back = visit_wpcom( 'claim', 601, null, '', $start );
$took = send( str_replace( '&code=', '&error=access_denied&not=', $back ), null, array(), 'claim' );
check( 'a person who says no goes back to setup', site_url( '/?setup-problem' ) === $took['to'] && ! $signed( 'claim' ), $took );
$took = send( visit_wpcom( 'claim', 601, null, '', $start ), null, array(), 'claim' );
wp_cache_flush();
$claimed = get_user_by( 'login', 'wpcom601' );
check( 'the person owns the site, without a password', site_url( '/' ) === $took['to'] && $signed( 'claim' ) && $claimed && '601' === connected_to( $claimed->ID ), $took );
wp_set_current_user( $claimed ? $claimed->ID : 0 );
check( 'there is nothing left to connect', array() === apply_filters( 'lean_setup_next_steps', array() ) );
wp_set_current_user( 0 );
if ( $claimed ) {
	require_once ABSPATH . 'wp-admin/includes/user.php';
	wp_delete_user( $claimed->ID );
}
unlink( $setup );

delete_user_meta( $owner, 'lean_wpcom_id' );
check( 'passwords work until an administrator is connected', str_contains( send( '/wp-login.php' )['body'], 'name="pwd"' ) );
update_user_meta( $owner, 'lean_wpcom_id', '501' );

echo "OAuth for agents\n";
$mcp   = rest_url( 'mcp/mcp-adapter-default-server' );
$hello = json_encode( array( 'jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize', 'params' => array( 'protocolVersion' => '2025-06-18', 'capabilities' => new stdClass(), 'clientInfo' => array( 'name' => 'check', 'version' => '1' ) ) ) );
$json  = array( 'Content-Type: application/json', 'Accept: application/json, text/event-stream' );
$no    = send( $mcp, $hello, $json );
preg_match( '/resource_metadata="([^"]+)"/', $no['headers']['www-authenticate'] ?? '', $match );
check( 'without a token, the MCP server says where to sign in', 401 === $no['status'] && isset( $match[1] ), $no );
$resource = send( $match[1] ?? '/' )['json'];
check( 'the address of the server is right', ( $resource['resource'] ?? '' ) === $mcp, $resource );
$issuer = $resource['authorization_servers'][0] ?? '';
$server = send( "$issuer/.well-known/oauth-authorization-server" )['json'];
check( 'agents can name themselves by address, with PKCE', true === ( $server['client_id_metadata_document_supported'] ?? '' ) && array( 'S256' ) === $server['code_challenge_methods_supported'] && in_array( 'none', $server['token_endpoint_auth_methods_supported'], true ), $server );

// The document that Claude Code publishes, as if the site had just fetched it and an administrator had approved it.
$agent    = 'https://claude.ai/oauth/claude-code-client-metadata';
$document = array( 'client_id' => $agent, 'client_name' => 'Claude Code', 'redirect_uris' => array( 'http://localhost/callback', 'http://127.0.0.1/callback' ), 'grant_types' => array( 'authorization_code', 'refresh_token' ), 'response_types' => array( 'code' ), 'token_endpoint_auth_method' => 'none' );
$document = WP\OAuth\Clients\Cimd\CimdDocument::normalize( $agent, $document );
WP\OAuth\Server::instance()->clients()->save_cimd( $agent, $document, time() + 600, false );

$verifier = str_repeat( 'verifier', 8 );
$ask      = array(
	'response_type'         => 'code',
	'client_id'             => $agent,
	'redirect_uri'          => 'http://localhost:3118/callback',
	'state'                 => 'state',
	'code_challenge'        => rtrim( strtr( base64_encode( hash( 'sha256', $verifier, true ) ), '+/', '-_' ), '=' ),
	'code_challenge_method' => 'S256',
	'resource'              => $mcp,
);
$to       = send( $server['authorization_endpoint'] . '&' . http_build_query( $ask ), null, array(), 'agent' )['to'];
check( 'the person signs in first', isset( query( $to )['redirect_to'] ), $to );
$in = send( visit_wpcom( 'agent', 501, null, query( $to )['redirect_to'] ?? '' ), null, array(), 'agent' );
check( 'WordPress.com sign-in leads back to the question', str_contains( $in['to'], 'oauth_authorize' ), $in );
$page = send( $in['to'], null, array(), 'agent' );
check( 'the person is asked', str_contains( $page['body'], 'Claude Code' ) && isset( fields( $page['body'] )['request_id'] ), $page );
$yes = send( $server['authorization_endpoint'], fields( $page['body'], 'approve' ), array(), 'agent' );
$got = query( $yes['to'] );
check( 'the agent gets a code', str_starts_with( $yes['to'], 'http://localhost:3118/callback?' ) && isset( $got['code'] ) && $issuer === ( $got['iss'] ?? '' ), $yes );

$trade = array( 'grant_type' => 'authorization_code', 'code' => $got['code'] ?? '', 'client_id' => $agent, 'redirect_uri' => $ask['redirect_uri'], 'code_verifier' => $verifier, 'resource' => $mcp );
$token = send( $server['token_endpoint'], $trade )['json'];
check( 'the code gives a token that expires', isset( $token['access_token'], $token['refresh_token'] ) && $token['expires_in'] <= 3600, $token );
$bearer = fn( $token ) => array( 'Authorization: Bearer ' . ( $token['access_token'] ?? '' ) );
$answer = send( $mcp, $hello, array_merge( $json, $bearer( $token ) ) );
check( 'the agent uses the MCP server', isset( $answer['json']['result']['serverInfo'] ), $answer );
check( 'the token opens nothing else', 401 === send( rest_url( 'wp/v2/users/me' ), null, $bearer( $token ) )['status'] );
$refresh = array( 'grant_type' => 'refresh_token', 'refresh_token' => $token['refresh_token'] ?? '', 'client_id' => $agent, 'resource' => $mcp );
$second  = send( $server['token_endpoint'], $refresh )['json'];
check( 'the agent renews it', isset( $second['access_token'] ) && 200 === send( $mcp, $hello, array_merge( $json, $bearer( $second ) ) )['status'], $second );
send( $server['revocation_endpoint'], array( 'token' => $second['access_token'] ?? '', 'client_id' => $agent ) );
check( 'a token that was taken back stops working', 401 === send( $mcp, $hello, array_merge( $json, $bearer( $second ) ) )['status'] );

unlink( $stand_in );
delete_option( 'last_mail' );
// The checks that come next sign in with a password.
delete_user_meta( $owner, 'lean_wpcom_id' );
exit( $failures ? 1 : 0 );
