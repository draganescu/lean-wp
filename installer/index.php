<?php
/**
 * Answers every request until WordPress is installed. The run then replaces this file with
 * the index.php of WordPress.
 */

if ( PHP_VERSION_ID < 80100 ) {
	http_response_code( 500 );
	exit( 'WordPress setup needs PHP 8.1 or later. This server runs PHP ' . PHP_VERSION . '.' );
}

require __DIR__ . '/lean-setup/setup.php';

Lean\Setup\serve( __DIR__ );
