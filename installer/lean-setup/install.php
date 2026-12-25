<?php
/**
 * Creates the database of a new site. Usage: php install.php <site>, with {"url"} on standard input.
 */

if ( 'cli' !== PHP_SAPI ) {
	exit;
}

$data = json_decode( stream_get_contents( STDIN ), true );
$url  = parse_url( $data['url'] );

$_SERVER['HTTP_HOST']   = $url['host'] . ( isset( $url['port'] ) ? ":$url[port]" : '' );
$_SERVER['REQUEST_URI'] = '/';
define( 'WP_INSTALLING', true );
define( 'WP_SITEURL', $data['url'] );

require $argv[1] . '/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/upgrade.php';

$old = $GLOBALS['wpdb']->check_database_version();
if ( is_wp_error( $old ) ) {
	echo wp_strip_all_tags( $old->get_error_message() );
	exit( 1 );
}

// Nobody ever learns this password. The owner replaces this user after the run.
add_filter( 'pre_wp_mail', '__return_false' );
wp_install( 'WordPress', 'setup-' . bin2hex( random_bytes( 6 ) ), 'setup@example.com', true, '', wp_generate_password( 40 ) );

if ( ! is_blog_installed() ) {
	echo 'WordPress could not create its database.';
	exit( 1 );
}
