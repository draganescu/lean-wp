<?php
/**
 * Core without incoming trackbacks: their addresses lead to the post.
 */

add_action(
	'template_redirect',
	static function () {
		if ( is_trackback() ) {
			wp_safe_redirect( is_singular() ? get_permalink() : home_url( '/' ) );
			exit;
		}
	},
	0
);
