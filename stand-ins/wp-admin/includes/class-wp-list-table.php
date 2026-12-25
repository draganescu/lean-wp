<?php
/**
 * Stand-in: plugins extend this class while they load. Their tables need the lean-admin-screens plugin.
 */

class WP_List_Table {
	public function __construct( $args = array() ) {}

	public function __call( $name, $arguments ) {
		return null;
	}
}
