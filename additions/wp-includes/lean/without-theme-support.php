<?php
/**
 * Core without the theme-support package: blocks render, but without generated styles or fonts.
 */

_lean_remove_hooks(
	array(
		'before_delete_post' => array( '_wp_before_delete_font_face' ),
		'deleted_post'       => array( '_wp_after_delete_font_family' ),
		'init'               => array( '_wp_register_default_font_collections' ),
		// Global styles need the layout and duotone code.
		'wp_enqueue_scripts' => array( 'wp_enqueue_global_styles' ),
		'wp_footer'          => array( 'wp_enqueue_global_styles' ),
		'wp_head'            => array( 'wp_print_font_faces' ),
	)
);
_lean_remove_routes( '#^/wp/v2/(font-collections|font-families|global-styles)(/|$)#' );

/** Stand-in: there is no theme to read style variations from. */
function wp_register_block_style_variations_from_theme_json_partials( $variations ) {}

/** Stand-in: the block keeps the colors that were saved with it. */
function wp_apply_colors_support( $block_type, $block_attributes ) {
	return array();
}

/** Stand-in: fonts that were installed earlier stay where they are. */
function wp_get_font_dir() {
	$uploads = wp_get_upload_dir();
	return array(
		'path'    => $uploads['basedir'] . '/fonts',
		'url'     => $uploads['baseurl'] . '/fonts',
		'subdir'  => '',
		'basedir' => $uploads['basedir'] . '/fonts',
		'baseurl' => $uploads['baseurl'] . '/fonts',
		'error'   => false,
	);
}

/** Stand-in: no layouts, so no styles for them. */
function wp_get_layout_definitions() {
	return array();
}

/** Stand-in: only styled hover and focus states need this. */
function wp_get_state_text_clip_escape( $state_style, $base_clip ) {
	return array();
}

/** Stand-in: see wp_get_state_text_clip_escape(). */
function wp_get_state_text_fill_reset( $state_style ) {
	return array();
}
