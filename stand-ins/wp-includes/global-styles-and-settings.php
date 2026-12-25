<?php
/**
 * Stand-in: there is no theme.json, so there are no settings or styles in it.
 */

function wp_get_global_settings( $path = array(), $context = array() ) {
	return array();
}

function wp_get_global_styles( $path = array(), $context = array() ) {
	return array();
}

function wp_get_global_stylesheet( $types = array() ) {
	return '';
}

function wp_theme_has_theme_json() {
	return false;
}

function wp_clean_theme_json_cache() {}

function wp_get_viewport_media_queries( $viewport_settings = null, $options = array() ) {
	return WP_Theme_JSON::get_viewport_media_queries( $viewport_settings, $options );
}

function wp_add_global_styles_for_blocks() {}

function wp_get_theme_directory_pattern_slugs() {
	return array();
}

function wp_get_theme_data_custom_templates() {
	return array();
}

function wp_get_theme_data_template_parts() {
	return array();
}

function wp_get_block_css_selector( $block_type, $target = 'root', $fallback = false ) {
	return null;
}
