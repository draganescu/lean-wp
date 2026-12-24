<?php
/**
 * What wp-admin/index.php does without the classic admin: it leads to the admin that the site has.
 *
 * /admin and /dashboard come here too, because WordPress sends them to wp-admin.
 */

require_once dirname( __DIR__, 2 ) . '/wp-load.php';

$lean_admin = lean_admin_url();
if ( $lean_admin ) {
	nocache_headers();
	wp_safe_redirect( $lean_admin );
	exit;
}
wp_die( 'This site has no admin. An agent, WP-CLI or the REST API manages it, or you can add the lean-classic-admin plugin.', 'No admin', array( 'response' => 404 ) );
