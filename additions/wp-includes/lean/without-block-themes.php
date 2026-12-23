<?php
/**
 * Core without the block-themes package: no block templates or template parts.
 */

_lean_remove_hooks(
	array(
		'after_setup_theme'                => array( 'wp_enable_block_templates' ),
		'init'                             => array( 'register_block_core_template_part' ),
		'plugins_loaded'                   => array( 'wp_initialize_theme_preview_hooks' ),
		'pre_wp_unique_post_slug'          => array( 'wp_filter_wp_template_unique_post_slug' ),
		'render_block_context'             => array( '_block_template_render_without_post_block_context' ),
		'rest_pre_insert_wp_template'      => array( 'inject_ignored_hooked_blocks_metadata_attributes' ),
		'rest_pre_insert_wp_template_part' => array( 'inject_ignored_hooked_blocks_metadata_attributes' ),
		'save_post_wp_template_part'       => array( 'wp_set_unique_slug_on_create_template_part' ),
		'wp_enqueue_scripts'               => array( 'wp_enqueue_block_template_skip_link' ),
		'wp_footer'                        => array( 'the_block_template_skip_link' ),
		'wp_loaded'                        => array( '_add_template_loader_filters' ),
	)
);
_lean_remove_routes( '#^/wp/v2/(templates|template-parts|wp_template|wp_template_part)(/|$)|^/wp-block-editor/v1/export$#' );

// Core uses these names for blocks and images as well.
foreach ( array( 'header', 'footer', 'sidebar', 'uncategorized', 'navigation-overlay' ) as $_lean_area ) {
	$_lean_constant = 'WP_TEMPLATE_PART_AREA_' . strtoupper( strtr( $_lean_area, '-', '_' ) );
	if ( ! defined( $_lean_constant ) ) {
		define( $_lean_constant, $_lean_area );
	}
}
unset( $_lean_area, $_lean_constant );

// The index.php of a block theme prints nothing.
add_filter(
	'template_include',
	static fn( $template ) => get_theme_file_path( 'index.php' ) === $template && wp_get_theme()->is_block_theme() ? '' : $template
);

/** Stand-in: only PHP templates are left, so the one that was found is the one to use. */
function locate_block_template( $template, $type, array $templates ) {
	return $template;
}

/** Stand-in: there are no block templates to find. */
function get_block_templates( $query = array(), $template_type = 'wp_template' ) {
	return array();
}

/** Stand-in: see get_block_templates(). */
function get_block_file_template( $id, $template_type = 'wp_template' ) {
	return null;
}

/** Stand-in: see get_block_templates(). */
function _build_block_template_result_from_post( $post ) {
	return new WP_Error( 'template_missing', __( 'No templates exist with that id.' ) );
}

/** Stand-in: see get_block_templates(). */
function get_default_block_template_types() {
	return array();
}

/** Stand-in: see get_block_templates(). */
function get_allowed_block_template_part_areas() {
	return array();
}

/** Stand-in: a template part means nothing without block templates. */
function _inject_theme_attribute_in_template_part_block( &$block ) {}

/** Stand-in: see get_block_templates(). */
function get_block_template( $id, $template_type = 'wp_template' ) {
	return null;
}

/** Stand-in: a plugin can offer a template, but no theme can use it. */
function register_block_template( $template_name, $args = array() ) {
	return _lean_missing( 'block-themes' );
}

/** Stand-in: see register_block_template(). */
function unregister_block_template( $template_name ) {
	return _lean_missing( 'block-themes' );
}

/** Stand-in: see get_block_templates(). */
function block_template_part( $part ) {}

/** Stand-in: see get_block_templates(). */
function block_header_area() {}

/** Stand-in: see get_block_templates(). */
function block_footer_area() {}

/** Stand-in: see get_block_templates(). */
function get_the_block_template_html() {
	return '';
}

/** Stand-in: the names that current themes use. */
function get_block_theme_folders( $theme_stylesheet = null ) {
	return array(
		'wp_template'      => 'templates',
		'wp_template_part' => 'parts',
	);
}
