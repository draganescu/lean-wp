<?php
/**
 * Turns the test site into a multisite network.
 *
 * Usage: php tests/network.php <site-dir>
 */

$_SERVER['HTTP_HOST'] = substr( getenv( 'LEAN_URL' ), strlen( 'http://' ) );
require $argv[1] . '/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/upgrade.php';

foreach ( $wpdb->tables( 'ms_global' ) as $table => $name ) {
	$wpdb->$table = $name;
}
dbDelta( wp_get_db_schema( 'ms_global' ) );

$result = populate_network( 1, $_SERVER['HTTP_HOST'], 'admin@example.com', 'Lean network', '/', false );
if ( is_wp_error( $result ) ) {
	fwrite( STDERR, $result->get_error_message() . "\n" );
	exit( 1 );
}

file_put_contents( ABSPATH . 'lean-network', '' );
