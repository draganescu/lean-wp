<?php
/**
 * Configuration for the throwaway test sites. SQLite needs no database server.
 */

define( 'DB_NAME', 'lean' );
define( 'DB_USER', '' );
define( 'DB_PASSWORD', '' );
define( 'DB_HOST', '' );
define( 'DB_CHARSET', 'utf8mb4' );
define( 'DB_COLLATE', '' );
define( 'DB_ENGINE', 'sqlite' );

foreach ( array( 'AUTH', 'SECURE_AUTH', 'LOGGED_IN', 'NONCE' ) as $lean_key ) {
	define( "{$lean_key}_KEY", "test-only-$lean_key-key" );
	define( "{$lean_key}_SALT", "test-only-$lean_key-salt" );
}

define( 'WP_HOME', getenv( 'LEAN_URL' ) );
define( 'WP_SITEURL', getenv( 'LEAN_URL' ) );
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
