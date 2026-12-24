<?php
/**
 * What the app stores.
 */

namespace Events;

defined( 'ABSPATH' ) || exit;

const EVENT   = 'events_event';
const BOOKING = 'events_booking';

add_action( 'init', register_data( ... ) );

function register_data(): void {
	register_post_type(
		EVENT,
		array(
			'label'       => __( 'Events', 'events' ),
			'public'      => true,
			'has_archive' => 'events',
			'rewrite'     => array( 'slug' => 'events' ),
			'supports'    => array( 'title', 'editor', 'custom-fields' ),
		)
	);
	// Always in UTC, as "2027-01-31 18:00:00", so that text order is time order.
	register_post_meta(
		EVENT,
		'starts_at',
		array(
			'type'              => 'string',
			'single'            => true,
			'sanitize_callback' => clean_time( ... ),
		)
	);
	register_post_meta(
		EVENT,
		'seats',
		array(
			'type'              => 'integer',
			'single'            => true,
			'default'           => 0,
			'sanitize_callback' => absint( ... ),
		)
	);

	// Bookings hold names and email addresses, so they have no public pages. The event is the parent.
	register_post_type(
		BOOKING,
		array(
			'label'    => __( 'Bookings', 'events' ),
			'public'   => false,
			'show_ui'  => true,
			'supports' => array( 'title', 'custom-fields' ),
		)
	);
	register_post_meta(
		BOOKING,
		'email',
		array(
			'type'              => 'string',
			'single'            => true,
			'sanitize_callback' => sanitize_email( ... ),
		)
	);
}

/**
 * @return string The time in UTC, or an empty string if it is not a time.
 */
function clean_time( $value ): string {
	$time = is_string( $value ) ? strtotime( $value . ' UTC' ) : false;
	return $time ? gmdate( 'Y-m-d H:i:s', $time ) : '';
}
