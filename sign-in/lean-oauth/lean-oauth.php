<?php
/**
 * Plugin Name:       Local OAuth
 * Description:       Lets agents and other apps connect to this site after you approve them in the browser. The site itself is the OAuth server.
 * Version:           0.1.0
 * Update URI:        https://github.com/draganescu/lean-wp
 * Requires at least: 7.2
 * Requires PHP:      7.4
 * License:           GPL-2.0-or-later
 *
 * The oauth/ folder is the server that is proposed for the MCP Adapter in https://github.com/WordPress/mcp-adapter/pull/437.
 * bin/package-sign-in.sh adds it, unchanged. This plugin can go once the MCP Adapter ships that server.
 */

namespace Lean\OAuth;

defined( 'ABSPATH' ) || exit;

// The server starts only once, so a copy in the MCP Adapter does no harm.
require_once __DIR__ . '/oauth/load.php';

add_filter( 'oauth_server_protected_resources', __NAMESPACE__ . '\add_mcp_servers' );

/**
 * Tells the OAuth server which addresses belong to MCP servers, as the MCP Adapter will do itself.
 *
 * @param string[] $routes REST routes.
 * @return string[]
 */
function add_mcp_servers( $routes ) {
	if ( ! class_exists( 'WP\MCP\Core\McpAdapter' ) ) {
		return $routes;
	}
	// A plugin may ask who the user is before the adapter can start. No agent has a token before the first
	// look at the addresses, which saves them.
	$saved = (array) get_option( 'lean_oauth_routes', array() );
	if ( ! did_action( 'wp_loaded' ) ) {
		return array_merge( $routes, $saved );
	}

	if ( ! did_action( 'rest_api_init' ) ) {
		rest_get_server(); // The adapter creates its servers when the REST API starts.
	}
	$found = array();
	foreach ( \WP\MCP\Core\McpAdapter::instance()->get_servers() as $server ) {
		$found[] = '/' . $server->get_server_route_namespace() . '/' . $server->get_server_route();
	}
	if ( $found && $found !== $saved ) {
		update_option( 'lean_oauth_routes', $found );
	}
	return array_merge( $routes, $found );
}
