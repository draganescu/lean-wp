<?php
/**
 * Configuration for the throwaway test sites. SQLite needs no database server, so they use it unless MYSQL_HOST is set.
 */

define( 'DB_NAME', getenv( 'LEAN_DATABASE' ) );
define( 'DB_USER', (string) getenv( 'MYSQL_USER' ) );
define( 'DB_PASSWORD', (string) getenv( 'MYSQL_PASSWORD' ) );
define( 'DB_HOST', getenv( 'MYSQL_HOST' ) ? getenv( 'MYSQL_HOST' ) . ':' . ( getenv( 'MYSQL_PORT' ) ?: 3306 ) : '' );
define( 'DB_CHARSET', 'utf8mb4' );
define( 'DB_COLLATE', '' );
if ( ! getenv( 'MYSQL_HOST' ) ) {
	define( 'DB_ENGINE', 'sqlite' );
}

foreach ( array( 'AUTH', 'SECURE_AUTH', 'LOGGED_IN', 'NONCE' ) as $lean_key ) {
	define( "{$lean_key}_KEY", "test-only-$lean_key-key" );
	define( "{$lean_key}_SALT", "test-only-$lean_key-salt" );
}

if ( is_file( __DIR__ . '/lean-network' ) ) {
	// tests/network.php turned the site into a network, with each site in its own directory.
	define( 'MULTISITE', true );
	define( 'SUBDOMAIN_INSTALL', false );
	define( 'DOMAIN_CURRENT_SITE', substr( getenv( 'LEAN_URL' ), strlen( 'http://' ) ) );
	define( 'PATH_CURRENT_SITE', '/' );
	define( 'SITE_ID_CURRENT_SITE', 1 );
	define( 'BLOG_ID_CURRENT_SITE', 1 );
} else {
	define( 'WP_HOME', getenv( 'LEAN_URL' ) );
	define( 'WP_SITEURL', getenv( 'LEAN_URL' ) );
}
define( 'WP_ENVIRONMENT_TYPE', 'local' );
define( 'DISABLE_WP_CRON', true );
define( 'WP_DEBUG', true );
define( 'WP_DEBUG_DISPLAY', false );
define( 'WP_DEBUG_LOG', getenv( 'LEAN_LOG' ) );

$table_prefix = 'wp_';

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/' );
}
require_once ABSPATH . 'wp-settings.php';
