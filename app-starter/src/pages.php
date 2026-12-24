<?php
/**
 * What visitors see, and the forms they send. No theme is needed.
 */

namespace Events;

defined( 'ABSPATH' ) || exit;

add_filter(
	'template_include',
	function ( $template ) {
		if ( is_singular( EVENT ) ) {
			return __DIR__ . '/../views/event.php';
		}
		if ( is_front_page() || is_post_type_archive( EVENT ) ) {
			return __DIR__ . '/../views/events.php';
		}
		return $template ? $template : __DIR__ . '/../views/not-found.php';
	}
);

add_action( 'after_setup_theme', fn() => add_theme_support( 'title-tag' ) );
add_action( 'wp_enqueue_scripts', fn() => wp_enqueue_style( 'events', plugins_url( '../assets/app.css', __FILE__ ), array(), '0.1.0' ) );

// The booking form, for visitors and for people who are signed in.
add_action( 'admin_post_nopriv_events_book', receive_booking( ... ) );
add_action( 'admin_post_events_book', receive_booking( ... ) );

function receive_booking(): void {
	$event = absint( wp_unslash( $_POST['event'] ?? 0 ) );
	if ( ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['_wpnonce'] ?? '' ) ), 'events_book_' . $event ) ) {
		wp_die( esc_html__( 'This form is too old. Go back, reload the page and try again.', 'events' ), '', array( 'response' => 403 ) );
	}
	$result = book(
		$event,
		sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) ),
		sanitize_email( wp_unslash( $_POST['email'] ?? '' ) )
	);
	$answer = is_wp_error( $result ) ? $result->get_error_code() : 'booked';
	wp_safe_redirect( add_query_arg( 'events_answer', $answer, get_post_type( $event ) === EVENT ? get_permalink( $event ) : home_url( '/' ) ) );
	exit;
}

/**
 * The message after the form was sent. The address holds only a code, so nobody can put their own text on the page.
 */
function form_answer(): string {
	return match ( sanitize_key( wp_unslash( $_GET['events_answer'] ?? '' ) ) ) {
		'booked'            => __( 'You have a seat.', 'events' ),
		'events_full'       => __( 'Sorry, this event is full.', 'events' ),
		'events_started'    => __( 'Sorry, this event has already started.', 'events' ),
		'events_incomplete' => __( 'Enter your name and your email address.', 'events' ),
		default             => '',
	};
}

function start_time( int $event_id ): string {
	return (string) wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) strtotime( get_post_meta( $event_id, 'starts_at', true ) . ' UTC' ) );
}
