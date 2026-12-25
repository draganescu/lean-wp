<?php
/**
 * Stand-in: plugins and themes extend this class while they load. Widgets never show.
 */

class WP_Widget {
	public $id_base;
	public $name;
	public $option_name;
	public $widget_options;
	public $control_options;
	public $number = false;
	public $id     = false;

	public function __construct( $id_base, $name, $widget_options = array(), $control_options = array() ) {
		$this->id_base         = $id_base;
		$this->name            = $name;
		$this->widget_options  = $widget_options;
		$this->control_options = $control_options;
	}

	public function __call( $name, $arguments ) {
		return null;
	}
}
