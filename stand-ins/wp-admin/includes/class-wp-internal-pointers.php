<?php
/**
 * Stand-in: there is no screen for the tips about new features. WordPress still calls these on its hooks.
 */

class WP_Internal_Pointers {
	public static function enqueue_scripts( $hook_suffix ) {}

	public static function dismiss_pointers_for_new_users( $user_id ) {}
}
