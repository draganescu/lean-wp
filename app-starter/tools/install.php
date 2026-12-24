<?php
/**
 * Playground installs WordPress through wp-admin/install.php, which lean core does not have.
 * tools/playground.mjs puts this file there. It is never part of a real site.
 */

define( 'WP_INSTALLING', true );
require dirname( __DIR__ ) . '/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/upgrade.php';

if ( ! is_blog_installed() ) {
	wp_install( 'My app', 'admin', 'admin@example.com', true, '', 'password' );
}
echo 'Success';
