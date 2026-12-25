<?php
/**
 * Core without the old-names package: the old functions that core and WP-CLI still use.
 *
 * Core only looks whether the first four are on their hooks. Then it puts newer functions in their place.
 */

/** Stand-in: see wp_enqueue_img_auto_sizes_contain_css_fix(). */
function wp_print_auto_sizes_contain_css_fix() {}

/** Stand-in: see wp_enqueue_embed_styles(). */
function print_embed_styles() {}

/** Stand-in: see wp_enqueue_emoji_styles(). */
function print_emoji_styles() {}

/** Stand-in: see wp_enqueue_block_template_skip_link(). */
function the_block_template_skip_link() {}

/** Stand-in: `wp site empty` calls it. */
function global_terms_enabled() {
	return false;
}
