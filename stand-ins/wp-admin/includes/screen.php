<?php
/**
 * Stand-in: core and plugins ask for the current screen, also outside the admin. There is none.
 */

function get_current_screen() {
	return null;
}

function set_current_screen( $hook_name = '' ) {}
