<?php
/**
 * Core without the theme-support package: blocks render, but without generated styles or fonts.
 */

_lean_remove_hooks(
	array(
		'admin_head'         => array( 'wp_print_view_transitions_render_blocking_link' ),
		'before_delete_post' => array( '_wp_before_delete_font_face' ),
		'deleted_post'       => array( '_wp_after_delete_font_family' ),
		'init'               => array( '_wp_register_default_font_collections' ),
		// custom-css.php stays in core only to remove the CSS that untrusted users save.
		'render_block'       => array( 'wp_render_typography_support', 'wp_render_custom_css_class_name' ),
		'render_block_data'  => array( 'wp_render_custom_css_support_styles' ),
		// Global styles need the layout and duotone code.
		'wp_enqueue_scripts' => array( 'wp_enqueue_global_styles', 'wp_enqueue_block_custom_css' ),
		'wp_footer'          => array( 'wp_enqueue_global_styles', 'wp_print_speculation_rules' ),
		'wp_head'            => array( 'wp_print_font_faces' ),
	)
);
_lean_remove_routes( '#^/wp/v2/(font-collections|font-families|global-styles)(/|$)#' );

/** Stand-in: there is no theme to read style variations from. */
function wp_register_block_style_variations_from_theme_json_partials( $variations ) {}

/** Stand-in: a font size without the theme is the size itself. */
function wp_get_typography_font_size_value( $preset, $settings = array() ) {
	return $preset['size'] ?? null;
}

/** Stand-in: the block keeps the colors that were saved with it. */
function wp_apply_colors_support( WP_Block_Type $block_type, array $block_attributes ): array {
	return array();
}

/** Stand-in: fonts that were installed earlier stay where they are. */
function wp_get_font_dir() {
	return wp_font_dir( false );
}

/** Stand-in: see wp_get_font_dir(). */
function wp_font_dir( $create_dir = true ) {
	$uploads = wp_upload_dir( null, $create_dir );
	$path    = untrailingslashit( $uploads['basedir'] ) . '/fonts';
	$url     = untrailingslashit( $uploads['baseurl'] ) . '/fonts';
	/** This filter is documented in wp-includes/fonts.php */
	return apply_filters(
		'font_dir',
		array(
			'path'    => $path,
			'url'     => $url,
			'subdir'  => '',
			'basedir' => $path,
			'baseurl' => $url,
			'error'   => false,
		)
	);
}

/** Stand-in: pages load no fonts. */
function wp_print_font_faces( $fonts = array() ) {}

/** Stand-in: see wp_print_font_faces(). */
function wp_print_font_faces_from_style_variations() {}

/** Stand-in: see wp_print_font_faces(). */
function wp_register_font_collection( string $slug, array $args ) {
	return _lean_missing( 'theme-support' );
}

/** Stand-in: see wp_print_font_faces(). */
function wp_unregister_font_collection( string $slug ) {
	return false;
}

/** Stand-in: images keep their own colors. */
final class WP_Duotone {
	public static function get_filter_svg_from_preset( $preset ) {
		return '';
	}
}

/** Stand-in: no layouts, so no styles for them. */
function wp_get_layout_definitions() {
	return array();
}

/** Stand-in: only styled hover and focus states need this. */
function wp_get_state_text_clip_escape( array $state_style, string $base_clip ): array {
	return array();
}

/** Stand-in: see wp_get_state_text_clip_escape(). */
function wp_get_state_text_fill_reset( array $state_style ): array {
	return array();
}
