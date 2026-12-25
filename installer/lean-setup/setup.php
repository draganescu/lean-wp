<?php
/**
 * The setup program: routes requests to the screen, its API and the MCP server.
 */

namespace Lean\Setup;

const VERSION = '0.1.0';

require_once __DIR__ . '/class-state.php';
require_once __DIR__ . '/class-database.php';
require_once __DIR__ . '/class-release.php';
require_once __DIR__ . '/class-plan.php';
require_once __DIR__ . '/class-tools.php';
require_once __DIR__ . '/class-mcp.php';
require_once __DIR__ . '/class-screen.php';

/** A mistake by the caller. Its message is safe to show. */
class Setup_Error extends \Exception {}

function config(): array {
	static $config;
	return $config ??= require __DIR__ . '/config.php';
}

/** Sends a response and ends the request. */
function respond( int $status, ?array $data = null ): void {
	http_response_code( $status );
	header( 'Cache-Control: no-store' );
	if ( null !== $data ) {
		header( 'Content-Type: application/json; charset=utf-8' );
		echo json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE );
	}
	exit;
}

/** Whether WordPress should hand this request to setup, once WordPress is in place but has no owner. */
function wants_request(): bool {
	return request_path() === base_path()
		&& ( isset( $_GET['setup-mcp'] ) || isset( $_GET['setup-api'] ) || isset( $_GET['setup-key'] ) || isset( $_GET['setup-claim'] ) || isset( $_COOKIE[ Screen::COOKIE ] ) );
}

function request_path(): string {
	return encode_path( rawurldecode( (string) parse_url( $_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH ) ) );
}

/** The folder of the site in its address: "/" or "/blog/". */
function base_path(): string {
	return encode_path( rtrim( str_replace( '\\', '/', dirname( $_SERVER['SCRIPT_NAME'] ?? '/index.php' ) ), '/' ) . '/' );
}

/** Writes a path the one way that addresses and cookies need it, because servers and browsers differ. */
function encode_path( string $path ): string {
	return implode( '/', array_map( 'rawurlencode', explode( '/', $path ) ) );
}

/** The scheme that a proxy in front of this server says it got. */
function forwarded_scheme(): string {
	return strtolower( (string) strtok( $_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '', ', ' ) );
}

function is_https(): bool {
	return ! in_array( strtolower( $_SERVER['HTTPS'] ?? '' ), array( '', 'off' ), true ) || '443' === (string) ( $_SERVER['SERVER_PORT'] ?? '' );
}

/** Whether two addresses have the same scheme, host and port. */
function same_origin( string $one, string $other ): bool {
	$parts = fn( $url ) => array_intersect_key( (array) parse_url( strtolower( $url ) ), array_flip( array( 'scheme', 'host', 'port' ) ) );
	return '' !== $one && $parts( $one ) == $parts( $other );
}

/** @return array{State, Tools, Screen} */
function program( string $root ): array {
	$state = new State( __DIR__ );
	$tools = new Tools( $state, new Plan( new Release( $state ) ), $root );
	return array( $state, $tools, new Screen( $state, $tools ) );
}

function serve( string $root ): void {
	header( 'X-Robots-Tag: noindex' );
	header( 'Referrer-Policy: no-referrer' );

	if ( ! in_array( request_path(), array( base_path(), base_path() . 'index.php' ), true ) ) {
		respond( 404, array( 'error' => 'This site is not set up yet.' ) );
	}

	list( $state, $tools, $screen ) = program( $root );
	if ( isset( $_GET['setup-mcp'] ) ) {
		( new Mcp( $state, $tools ) )->serve( (string) $_GET['setup-mcp'] );
	}
	if ( isset( $_GET['setup-new'] ) ) {
		$screen->start_for_agent();
	}
	isset( $_GET['setup-api'] ) ? $screen->api( (string) $_GET['setup-api'] ) : $screen->page();
	exit;
}
