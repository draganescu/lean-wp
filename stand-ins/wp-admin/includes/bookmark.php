<?php
/**
 * Stand-in: deleting a user deletes their links too.
 */

function wp_delete_link( $link_id ) {
	global $wpdb;
	return (bool) $wpdb->delete( $wpdb->links, array( 'link_id' => $link_id ) );
}
