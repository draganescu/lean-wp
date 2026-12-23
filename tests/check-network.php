<?php
/**
 * Checks a multisite network: its sites work, and stay apart.
 *
 * Usage: php tests/check-network.php <site-dir> <credentials.json>
 */

$_SERVER['HTTP_HOST']   = substr( getenv( 'LEAN_URL' ), strlen( 'http://' ) );
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
require $argv[1] . '/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/admin.php';

$url         = getenv( 'LEAN_URL' );
$credentials = json_decode( file_get_contents( $argv[2] ), true );
$failures    = 0;

function check( string $what, bool $passed ): void {
	global $failures;
	echo $passed ? '  ok    ' : '  FAIL  ', $what, "\n";
	$failures += $passed ? 0 : 1;
}

function get( string $url, array $cookies = array() ): array {
	$response = wp_remote_get( $url, array( 'cookies' => $cookies, 'timeout' => 30 ) );
	return array( wp_remote_retrieve_response_code( $response ), wp_remote_retrieve_body( $response ) );
}

echo "Network\n";
$admin  = get_user_by( 'login', 'admin' );
$author = get_user_by( 'login', 'author' );
check( 'it is a network', is_multisite() && 1 === count( get_sites() ) );
check( 'the administrator runs it', is_super_admin( $admin->ID ) && ! is_super_admin( $author->ID ) );

$second = wp_insert_site(
	array(
		'domain'  => get_network()->domain,
		'path'    => '/second/',
		'title'   => 'Second',
		'user_id' => $admin->ID,
	)
);
check( 'add a site', ! is_wp_error( $second ) );

switch_to_blog( $second );
$post = wp_insert_post( array( 'post_title' => 'Only on the second site', 'post_status' => 'publish' ) );
wp_set_current_user( $author->ID );
check( 'an author of one site cannot write on another', $post > 0 && ! current_user_can( 'edit_posts' ) );
restore_current_blog();
check( 'the same author can write on the first site', current_user_can( 'edit_posts' ) );
check( 'content stays on its own site', array() === get_posts( array( 's' => 'Only on the second site' ) ) );

foreach ( array( '/' => 'Lean', '/second/' => 'Second' ) as $path => $title ) {
	list( $status, $body ) = get( "$url{$path}?feed=rss2" );
	check( "$path answers as its own site", 200 === $status && str_contains( $body, "<title>$title</title>" ) );
	check( "$path shows only its own content", ( '/second/' === $path ) === str_contains( $body, 'Only on the second site' ) );
}

if ( is_file( ABSPATH . 'wp-admin/network/index.php' ) ) {
	$response = wp_remote_post(
		"$url/wp-login.php",
		array(
			'body'        => array( 'log' => 'admin', 'pwd' => $credentials['password'], 'testcookie' => 1 ),
			'cookies'     => array( 'wordpress_test_cookie' => 'WP Cookie check' ),
			'redirection' => 0,
		)
	);
	$cookies  = wp_remote_retrieve_cookies( $response );
	foreach ( array( 'network/index.php', 'network/sites.php', 'network/users.php', 'network/themes.php', 'network/settings.php', 'my-sites.php', 'user/index.php' ) as $screen ) {
		list( $status, $body ) = get( "$url/wp-admin/$screen", $cookies );
		check( "open $screen", 200 === $status && str_contains( $body, '</html>' ) && ! str_contains( $body, 'id="loginform"' ) );
	}
}

// The sign-up page needs a classic theme for its header and footer.
$headers = glob( ABSPATH . 'wp-content/themes/*/header.php' );
if ( $headers && is_file( ABSPATH . 'wp-signup.php' ) ) {
	update_site_option( 'registration', 'all' );
	// WordPress sends a 404 status with this page here, with or without the cut, so only the form counts.
	list( , $body ) = get( "$url/wp-signup.php?lean_theme=" . basename( dirname( $headers[0] ) ) );
	check( 'open wp-signup.php', str_contains( $body, 'id="setupform"' ) );
}

exit( $failures ? 1 : 0 );
