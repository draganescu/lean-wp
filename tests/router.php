<?php
/**
 * Lets PHP's own web server hand /.well-known/ addresses to WordPress, as other servers do.
 * It takes the dot in them for the start of a file extension.
 */

if ( ! str_starts_with( $_SERVER['REQUEST_URI'], '/.well-known/' ) ) {
	return false;
}
$_SERVER['SCRIPT_NAME']     = '/index.php';
$_SERVER['PHP_SELF']        = '/index.php';
$_SERVER['SCRIPT_FILENAME'] = $_SERVER['DOCUMENT_ROOT'] . '/index.php';
require $_SERVER['SCRIPT_FILENAME'];
