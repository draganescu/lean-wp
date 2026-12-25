<?php
/**
 * Stand-in: accepts widgets, but there is nowhere to show them.
 */

class WP_Widget_Factory {
	public $widgets = array();

	public function register( $widget ) {}

	public function unregister( $widget ) {}

	public function _register_widgets() {}

	public function get_widget_object( $id_base ) {
		return null;
	}

	public function get_widget_key( $id_base ) {
		return '';
	}
}
