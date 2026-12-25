<?php
/**
 * Stand-in: only what core asks for when it saves and shows content.
 */

class WP_Theme_JSON {
	const LATEST_SCHEMA                = 3;
	const VALID_BLOCK_PSEUDO_SELECTORS = array();

	/** Keeps no styles of users that core does not trust, because this code cannot tell which are safe. */
	public static function remove_insecure_properties( $theme_json, $origin = 'theme' ) {
		return array( 'version' => self::LATEST_SCHEMA );
	}

	public static function get_element_class_name( $element ) {
		return array(
			'button'  => 'wp-element-button',
			'caption' => 'wp-element-caption',
		)[ $element ] ?? '';
	}

	/** A block that is hidden on some screens has to stay hidden there. These are the default sizes. */
	public static function get_viewport_media_queries( $viewport_settings = null, $options = array() ) {
		$queries = array(
			'@mobile' => '@media (width <= 480px)',
			'@tablet' => '@media (480px < width <= 782px)',
		);
		if ( ! empty( $options['include_desktop'] ) ) {
			$queries['@desktop'] = '@media (width > 782px)';
		}
		return $queries;
	}
}
