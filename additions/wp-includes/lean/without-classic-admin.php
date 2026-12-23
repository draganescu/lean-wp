<?php
/**
 * Core without the classic-admin package: no toolbar on the front end.
 */

_lean_remove_hooks(
	array(
		'activate_header'       => array( '_wp_admin_bar_init' ),
		'admin_enqueue_scripts' => array( 'wp_enqueue_admin_bar_header_styles' ),
		'admin_init'            => array( '_wp_admin_bar_init' ),
		'before_signup_header'  => array( '_wp_admin_bar_init' ),
		'in_admin_header'       => array( 'wp_admin_bar_render' ),
		'template_redirect'     => array( '_wp_admin_bar_init' ),
		'wp_body_open'          => array( 'wp_admin_bar_render' ),
		'wp_enqueue_scripts'    => array( 'wp_enqueue_admin_bar_bump_styles', 'wp_enqueue_admin_bar_header_styles' ),
		'wp_footer'             => array( 'wp_admin_bar_render' ),
	)
);

// Taxonomies add an action to admin-ajax.php, whose code only the admin has.
$_lean_remove_ajax = static function ( $taxonomy ) {
	remove_action( "wp_ajax_add-$taxonomy", '_wp_ajax_add_hierarchical_term' );
};
array_map( $_lean_remove_ajax, get_taxonomies() );
add_action( 'registered_taxonomy', $_lean_remove_ajax );
unset( $_lean_remove_ajax );

/** Stand-in: there is no toolbar to show or hide. */
function show_admin_bar( $show ) {}

/** Stand-in: the toolbar never shows, so the show_admin_bar filter does not run. */
function is_admin_bar_showing() {
	return false;
}
