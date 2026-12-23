<?php
/**
 * Core without the classic-themes package: no widgets, classic menus or Customizer.
 */

_lean_remove_hooks(
	array(
		'admin_enqueue_scripts'  => array( '_wp_customize_loader_settings' ),
		'admin_head'             => array( 'wp_check_widget_editor_deps' ),
		'after_setup_theme'      => array( 'wp_setup_widgets_block_editor' ),
		'after_switch_theme'     => array( '_wp_menus_changed', '_wp_sidebars_changed' ),
		'change_locale'          => array( array( 'WP_Widget_Media', 'reset_default_labels' ) ),
		'delete_post'            => array( '_wp_delete_post_menu_item', '_wp_delete_customize_changeset_dependent_auto_drafts' ),
		'delete_term'            => array( '_wp_delete_tax_menu_item' ),
		'init'                   => array( 'wp_widgets_init', 'register_block_core_legacy_widget' ),
		'nav_menu_css_class'     => array( 'wp_nav_menu_remove_menu_item_has_children_class' ),
		'nav_menu_item_id'       => array( '_nav_menu_item_id_use_once' ),
		// The first of these answers to a URL parameter, so any visitor could reach the missing code.
		'plugins_loaded'         => array( '_wp_customize_include', 'wp_maybe_load_widgets' ),
		'split_shared_term'      => array( '_wp_check_split_terms_in_menus', '_wp_check_split_nav_menu_terms' ),
		'transition_post_status' => array( '_wp_auto_add_pages_to_menu', '_wp_customize_publish_changeset' ),
		'widgets_init'           => array( '_wp_block_theme_register_classic_sidebars', 'wp_widget_media' ),
	)
);
_lean_remove_routes( '#^/wp/v2/(menu-items|menu-locations|menus|sidebars|widget-types|widgets)(/|$)#' );

/** Stand-in: a site without classic menus has none to find. */
function wp_get_nav_menus( $args = array() ) {
	return array();
}

/** Stand-in: see wp_get_nav_menus(). */
function get_nav_menu_locations() {
	return array();
}

/** Stand-in: see wp_get_nav_menus(). */
function wp_get_nav_menu_object( $menu ) {
	return false;
}

/** Stand-in: see wp_get_nav_menus(). */
function wp_get_nav_menu_items( $menu, $args = array() ) {
	return false;
}

/** Stand-in: see wp_get_nav_menus(). */
function is_nav_menu( $menu ) {
	return false;
}

/** Stand-in: WP_Query calls this when it finds menu items that were saved earlier. */
function update_menu_item_cache( $menu_items ) {}
