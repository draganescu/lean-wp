<?php
/**
 * Installs a test site and prints the credentials the checks use, as JSON.
 *
 * Usage: php tests/install.php <site-dir>
 */

define( 'WP_INSTALLING', true );
$_SERVER['HTTP_HOST'] = parse_url( getenv( 'LEAN_URL' ), PHP_URL_HOST );

require $argv[1] . '/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/upgrade.php';

$password = wp_generate_password( 24, false );
$admin    = wp_install( 'Lean', 'admin', 'admin@example.com', true, '', $password );
$author   = wp_insert_user(
	array(
		'user_login' => 'author',
		'user_pass'  => wp_generate_password( 24, false ),
		'user_email' => 'author@example.com',
		'role'       => 'author',
	)
);

$credentials = array( 'password' => $password );
foreach ( array( 'admin' => $admin['user_id'], 'author' => $author ) as $name => $user_id ) {
	$credentials[ $name ] = WP_Application_Passwords::create_new_application_password( $user_id, array( 'name' => 'Checks' ) )[0];
}

echo json_encode( $credentials );
