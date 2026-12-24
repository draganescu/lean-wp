<?php
/**
 * The check has to refuse each line that ends in "Refused", and nothing else.
 */

namespace Events;

defined( 'ABSPATH' ) || exit;

function mistakes( $value, $other ) {
	global $db; // Refused
	$GLOBALS['a'] = 1; // Refused
	$wpdb = 1; // Refused
	query_posts( '' ); // Refused
	\exec( 'ls' ); // Refused
	$value( 'ls' ); // Refused
	( 'sys' . 'tem' )( 'ls' ); // Refused
	$list[0]( 'ls' ); // Refused
	array_map( 'system', array() ); // Refused
	usort( $other, array( $value, 'compare' ) ); // Refused
	add_action( 'init', 'phpinfo' ); // Refused
	add_action( 'wp_login', fn() => 1 ); // Refused
	add_action( $value, fn() => 1 ); // Refused
	echo $value; // Refused
	echo esc_html( $value ) . $other; // Refused
	echo $value ? 'yes' : 'no'; // Refused
	print 'text'; // Refused
	new \PDO( 'sqlite::memory:' ); // Refused
	new $value(); // Refused
	\PDO::connect( 'sqlite::memory:' ); // Refused
	sanitize_key( $_GET['name'] ); // Refused
	$all = wp_unslash( $_GET['name'] ); // Refused
	sanitize_key( wp_unslash( $_SERVER['HTTP_HOST'] ) ); // Refused
	sanitize_key( wp_unslash( $_POST['name'] ) ); // Refused
	include 'a.php'; // Refused
	require $value; // Refused
	eval( 'x' ); // Refused
	$list = `ls`; // Refused
	$$value = 1; // Refused
	@count( $list ); // Refused
	$args = array( 'permission_callback' => fn() => true ); // Refused
	$args = array( 'execute_callback' => 'system' ); // Refused

	echo 'text', 5, (int) $value, esc_html( $value ) . ' ' . absint( $value );
	echo wp_kses_post( wpautop( trim( $value ) ) );
	add_action( 'events_reminder', mistakes( ... ) );
	add_action( 'save_post_events_event', fn() => 1 );
	usort( $other, fn( $a, $b ) => $a <=> $b );
	$name = sanitize_text_field( wp_unslash( $_GET['name'] ?? '' ) );
	if ( isset( $_GET['name'] ) ) {
		$value->anything( 'system' );
	}
	return new \WP_Error( 'events_mistake', "Not $name" );
}
