<?php
/**
 * Stand-in: a site without the link manager has no links to find.
 */

function get_bookmark( $bookmark, $output = OBJECT, $filter = 'raw' ) {
	return null;
}

function get_bookmarks( $args = '' ) {
	return array();
}

function clean_bookmark_cache( $bookmark_id ) {}
