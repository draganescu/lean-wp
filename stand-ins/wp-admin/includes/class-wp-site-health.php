<?php
/**
 * Stand-in: there is no screen for the results, so it checks nothing.
 */

class WP_Site_Health {
	private static $instance = null;

	public static function get_instance() {
		return self::$instance ??= new self();
	}

	public function __call( $name, $arguments ) {
		return array();
	}
}
