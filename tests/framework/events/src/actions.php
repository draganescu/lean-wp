<?php
/**
 * What the app does. Pages and abilities both call these functions, so the rules are in one place.
 */

namespace Events;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * @return int|WP_Error The ID of the event.
 */
function create_event( string $title, string $about, string $starts_at, int $seats ) {
	$starts_at = clean_time( $starts_at );
	if ( '' === trim( $title ) || '' === $starts_at || $seats < 1 ) {
		return new WP_Error( 'events_incomplete', __( 'An event needs a title, a start time and at least one seat.', 'events' ) );
	}
	return wp_insert_post(
		wp_slash(
			array(
				'post_type'    => EVENT,
				'post_status'  => 'publish',
				'post_title'   => sanitize_text_field( $title ),
				'post_content' => wp_kses_post( $about ),
				'meta_input'   => array(
					'starts_at' => $starts_at,
					'seats'     => $seats,
				),
			)
		),
		true
	);
}

/**
 * @return \WP_Post[] Events that have not started, the next one first.
 */
function upcoming_events(): array {
	return get_posts(
		array(
			'post_type'   => EVENT,
			'numberposts' => 50,
			'meta_key'    => 'starts_at',
			'orderby'     => 'meta_value',
			'order'       => 'ASC',
			'meta_query'  => array(
				array(
					'key'     => 'starts_at',
					'value'   => gmdate( 'Y-m-d H:i:s' ),
					'compare' => '>=',
				),
			),
		)
	);
}

/**
 * @return \WP_Post[]
 */
function bookings( int $event_id ): array {
	return get_posts(
		array(
			'post_type'   => BOOKING,
			'post_status' => 'private',
			'post_parent' => $event_id,
			'numberposts' => -1,
			'orderby'     => 'ID',
			'order'       => 'ASC',
		)
	);
}

function seats_left( int $event_id ): int {
	return max( 0, (int) get_post_meta( $event_id, 'seats', true ) - count( bookings( $event_id ) ) );
}

/**
 * Two people who book the last seat at the same moment can both get it. See "Limits" in AGENTS.md of the framework.
 *
 * @return int|WP_Error The ID of the booking.
 */
function book( int $event_id, string $name, string $email ) {
	$name  = sanitize_text_field( $name );
	$email = sanitize_email( $email );
	if ( EVENT !== get_post_type( $event_id ) || 'publish' !== get_post_status( $event_id ) ) {
		return new WP_Error( 'events_unknown', __( 'This event does not exist.', 'events' ) );
	}
	if ( '' === $name || ! is_email( $email ) ) {
		return new WP_Error( 'events_incomplete', __( 'Enter your name and your email address.', 'events' ) );
	}
	if ( get_post_meta( $event_id, 'starts_at', true ) < gmdate( 'Y-m-d H:i:s' ) ) {
		return new WP_Error( 'events_started', __( 'This event has already started.', 'events' ) );
	}
	if ( seats_left( $event_id ) < 1 ) {
		return new WP_Error( 'events_full', __( 'This event is full.', 'events' ) );
	}
	return wp_insert_post(
		wp_slash(
			array(
				'post_type'   => BOOKING,
				'post_status' => 'private',
				'post_parent' => $event_id,
				'post_title'  => $name,
				'meta_input'  => array( 'email' => $email ),
			)
		),
		true
	);
}
