<?php
/**
 * Stand-in: the tables of WordPress belong to its admin screens.
 */

require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';

function _get_list_table( $class_name, $args = array() ) {
	return false;
}

function register_column_headers( $screen, $columns ) {}

function print_column_headers( $screen, $with_id = true ) {}
