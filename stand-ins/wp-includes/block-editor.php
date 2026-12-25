<?php
/**
 * Stand-in: there is no block editor to give settings to.
 */

function get_default_block_editor_settings() {
	return array();
}

function get_block_editor_settings( array $custom_settings, $block_editor_context ) {
	return $custom_settings;
}

function get_block_categories( $post_or_block_editor_context ) {
	return array();
}

function get_classic_theme_supports_block_editor_settings() {
	return array();
}
