<?php
/**
 * Stand-in: plugins add settings and boxes on admin_init, which admin-ajax.php and admin-post.php also run.
 * There is no screen to show them on.
 */

require_once ABSPATH . 'wp-admin/includes/class-wp-internal-pointers.php';

function add_meta_box( $id, $title, $callback, $screen = null, $context = 'advanced', $priority = 'default', $callback_args = null ) {}

function remove_meta_box( $id, $screen, $context ) {}

function add_settings_section( $id, $title, $callback, $page, $args = array() ) {}

function add_settings_field( $id, $title, $callback, $page, $section = 'default', $args = array() ) {}

function add_settings_error( $setting, $code, $message, $type = 'error' ) {}

function get_settings_errors( $setting = '', $sanitize = false ) {
	return array();
}

function settings_errors( $setting = '', $sanitize = false, $hide_on_update = false ) {}

/** An update that needs an FTP password prints a form with this, and then says that it could not connect. */
function submit_button( $text = '', $type = 'primary', $name = 'submit', $wrap = true, $other_attributes = '' ) {
	printf( '<input type="submit" name="%s" value="%s">', esc_attr( $name ), esc_attr( $text ?: __( 'Save Changes' ) ) );
}
