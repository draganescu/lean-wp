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
		'widgets_init'           => array( '_wp_block_theme_register_classic_sidebars' ),
	)
);
_lean_remove_routes( '#^/wp/v2/(menu-items|menu-locations|menus|sidebars|widget-types|widgets)(/|$)#' );

// Plugins and themes extend these classes while they load.
require_once ABSPATH . WPINC . '/class-walker-nav-menu.php';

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

/** Stand-in: remembers the locations, as themes ask for them later. */
function register_nav_menus( $locations = array() ) {
	global $_wp_registered_nav_menus;
	add_theme_support( 'menus' );
	$_wp_registered_nav_menus = array_merge( (array) $_wp_registered_nav_menus, $locations );
}

/** Stand-in: see register_nav_menus(). */
function register_nav_menu( $location, $description ) {
	register_nav_menus( array( $location => $description ) );
}

/** Stand-in: see register_nav_menus(). */
function unregister_nav_menu( $location ) {
	global $_wp_registered_nav_menus;
	$found = isset( $_wp_registered_nav_menus[ $location ] );
	unset( $_wp_registered_nav_menus[ $location ] );
	return $found;
}

/** Stand-in: see register_nav_menus(). */
function get_registered_nav_menus() {
	return $GLOBALS['_wp_registered_nav_menus'] ?? array();
}

/** Stand-in: no location has a menu. */
function has_nav_menu( $location ) {
	return apply_filters( 'has_nav_menu', false, $location );
}

/** Stand-in: see has_nav_menu(). */
function wp_get_nav_menu_name( $location ) {
	return apply_filters( 'wp_get_nav_menu_name', '', $location );
}

/** Stand-in: shows the fallback, as WordPress does when there is no menu. By default it lists the pages. */
function wp_nav_menu( $args = array() ) {
	$args = apply_filters(
		'wp_nav_menu_args',
		wp_parse_args(
			$args,
			array(
				'menu'                 => '',
				'container'            => 'div',
				'container_class'      => '',
				'container_id'         => '',
				'container_aria_label' => '',
				'menu_class'           => 'menu',
				'menu_id'              => '',
				'echo'                 => true,
				'fallback_cb'          => 'wp_page_menu',
				'before'               => '',
				'after'                => '',
				'link_before'          => '',
				'link_after'           => '',
				'items_wrap'           => '<ul id="%1$s" class="%2$s">%3$s</ul>',
				'item_spacing'         => 'preserve',
				'depth'                => 0,
				'walker'               => '',
				'theme_location'       => '',
			)
		)
	);
	$menu = apply_filters( 'pre_wp_nav_menu', null, (object) $args );
	if ( null !== $menu ) {
		if ( $args['echo'] ) {
			echo $menu;
			return;
		}
		return $menu;
	}
	return $args['fallback_cb'] && is_callable( $args['fallback_cb'] ) ? call_user_func( $args['fallback_cb'], $args ) : false;
}

/** Stand-in: menus cannot be saved. */
function wp_create_nav_menu( $menu_name ) {
	return _lean_missing( 'classic-themes' );
}

/** Stand-in: see wp_create_nav_menu(). */
function wp_update_nav_menu_object( $menu_id = 0, $menu_data = array() ) {
	return _lean_missing( 'classic-themes' );
}

/** Stand-in: see wp_create_nav_menu(). */
function wp_update_nav_menu_item( $menu_id = 0, $menu_item_db_id = 0, $menu_item_data = array(), $fire_after_hooks = true ) {
	return _lean_missing( 'classic-themes' );
}

/** Stand-in: see wp_create_nav_menu(). */
function wp_delete_nav_menu( $menu ) {
	return _lean_missing( 'classic-themes' );
}

/** Stand-in: saved menu items are still posts. */
function is_nav_menu_item( $menu_item_id = 0 ) {
	return 'nav_menu_item' === get_post_type( $menu_item_id );
}

/** Stand-in: widgets and sidebars can be registered, but none is ever shown. */
function register_widget( $widget ) {}

/** Stand-in: see register_widget(). */
function unregister_widget( $widget ) {}

/** Stand-in: see register_widget(). */
function register_sidebar( $args = array() ) {
	$args = wp_parse_args( $args );
	return $args['id'] ?? 'sidebar-1';
}

/** Stand-in: see register_widget(). */
function register_sidebars( $number = 1, $args = array() ) {}

/** Stand-in: see register_widget(). */
function unregister_sidebar( $sidebar_id ) {}

/** Stand-in: see register_widget(). */
function is_registered_sidebar( $sidebar_id ) {
	return false;
}

/** Stand-in: see register_widget(). */
function wp_register_sidebar_widget( $id, $name, $output_callback, $options = array(), ...$params ) {}

/** Stand-in: see register_widget(). */
function wp_unregister_sidebar_widget( $id ) {}

/** Stand-in: see register_widget(). */
function wp_register_widget_control( $id, $name, $control_callback, $options = array(), ...$params ) {}

/** Stand-in: see register_widget(). */
function wp_unregister_widget_control( $id ) {}

/** Stand-in: see register_widget(). */
function dynamic_sidebar( $index = 1 ) {
	return apply_filters( 'dynamic_sidebar_has_widgets', false, $index );
}

/** Stand-in: see register_widget(). */
function is_active_sidebar( $index ) {
	return apply_filters( 'is_active_sidebar', false, $index );
}

/** Stand-in: see register_widget(). */
function is_active_widget( $callback = false, $widget_id = false, $id_base = false, $skip_inactive = true ) {
	return false;
}

/** Stand-in: see register_widget(). */
function is_dynamic_sidebar() {
	return false;
}

/** Stand-in: see register_widget(). */
function the_widget( $widget, $instance = array(), $args = array() ) {}

/** Stand-in: see register_widget(). */
function wp_get_sidebar( $id ) {
	return null;
}

/** Stand-in: keeps what was saved, for when the part comes back. */
function wp_get_sidebars_widgets( $deprecated = true ) {
	return array();
}

/** Stand-in: see wp_get_sidebars_widgets(). */
function wp_set_sidebars_widgets( $sidebars_widgets ) {}

/** Stand-in: see register_widget(). */
function wp_use_widgets_block_editor() {
	return false;
}
