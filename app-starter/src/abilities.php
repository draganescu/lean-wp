<?php
/**
 * What an agent or another program can do with the app. Each ability says who may use it.
 */

namespace Events;

defined( 'ABSPATH' ) || exit;

add_action(
	'wp_abilities_api_categories_init',
	function () {
		wp_register_ability_category(
			'events',
			array(
				'label'       => __( 'Events', 'events' ),
				'description' => __( 'Events and their bookings.', 'events' ),
			)
		);
	}
);

add_action(
	'wp_abilities_api_init',
	function () {
		wp_register_ability(
			'events/create-event',
			array(
				'label'               => __( 'Create an event', 'events' ),
				'description'         => __( 'Publishes an event that visitors can book.', 'events' ),
				'category'            => 'events',
				'input_schema'        => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'required'             => array( 'title', 'starts_at', 'seats' ),
					'properties'           => array(
						'title'     => array( 'type' => 'string' ),
						'about'     => array( 'type' => 'string' ),
						'starts_at' => array(
							'type'        => 'string',
							'description' => __( 'In UTC, such as 2027-01-31 18:00.', 'events' ),
						),
						'seats'     => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
					),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'id'  => array( 'type' => 'integer' ),
						'url' => array( 'type' => 'string' ),
					),
				),
				'permission_callback' => fn() => current_user_can( 'publish_posts' ),
				'execute_callback'    => function ( array $input ) {
					$id = create_event( $input['title'], $input['about'] ?? '', $input['starts_at'], $input['seats'] );
					return is_wp_error( $id ) ? $id : array(
						'id'  => $id,
						'url' => get_permalink( $id ),
					);
				},
				'meta'                => array(
					'annotations' => array(
						'readonly'    => false,
						'destructive' => false,
						'idempotent'  => false,
					),
					'mcp'         => array( 'public' => true ),
				),
			)
		);

		wp_register_ability(
			'events/list-bookings',
			array(
				'label'               => __( 'List bookings', 'events' ),
				'description'         => __( 'Lists who booked an event, with their email addresses.', 'events' ),
				'category'            => 'events',
				'input_schema'        => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'required'             => array( 'event' ),
					'properties'           => array( 'event' => array( 'type' => 'integer' ) ),
				),
				'output_schema'       => array( 'type' => 'array' ),
				'permission_callback' => fn() => current_user_can( 'edit_others_posts' ),
				'execute_callback'    => fn( array $input ) => array_map(
					fn( $booking ) => array(
						'name'  => $booking->post_title,
						'email' => get_post_meta( $booking->ID, 'email', true ),
					),
					bookings( $input['event'] )
				),
				'meta'                => array(
					'annotations' => array(
						'readonly'    => true,
						'destructive' => false,
						'idempotent'  => true,
					),
					'mcp'         => array( 'public' => true ),
				),
			)
		);
	}
);
