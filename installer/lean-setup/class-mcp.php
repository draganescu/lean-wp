<?php

namespace Lean\Setup;

/**
 * An MCP server over Streamable HTTP, without sessions.
 *
 * It speaks 2026-07-28, where each request stands alone, and the older versions that begin
 * with initialize. The key in the address is the only credential, so any agent can connect.
 */
class Mcp {
	const MODERN = '2026-07-28';
	const LEGACY = array( '2025-11-25', '2025-06-18' );

	private bool $modern = false;

	public function __construct( private State $state, private Tools $tools ) {}

	public function serve( string $key ): void {
		$state    = $this->state->get();
		$expected = $state['agent_key'];
		if ( ! $expected || ! hash_equals( $expected, $key ) ) {
			respond( 404, array( 'error' => 'This setup address is not valid. Copy it again from the setup screen.' ) );
		}
		// A page on another site must not reach a setup server on this machine or network.
		$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
		if ( $origin && ! same_origin( $origin, $state['site_url'] ) ) {
			respond( 403, array( 'error' => 'Requests from other web pages are not allowed.' ) );
		}
		if ( 'POST' !== $_SERVER['REQUEST_METHOD'] ) {
			header( 'Allow: POST' );
			respond( 405, array( 'error' => 'This is an MCP server. Add this address to an AI agent as a connector.' ) );
		}

		$message = json_decode( (string) file_get_contents( 'php://input' ) );
		if ( ! $message instanceof \stdClass || ! is_string( $message->method ?? null ) || '2.0' !== ( $message->jsonrpc ?? '' ) ) {
			$this->error( null, -32600, 'The body must be one JSON-RPC request.', 400 );
		}
		if ( ! property_exists( $message, 'id' ) ) {
			respond( 202 );
		}
		if ( ! is_string( $message->id ) && ! is_int( $message->id ) ) {
			$this->error( null, -32600, 'The request id must be text or a whole number.', 400 );
		}

		$params = json_decode( json_encode( $message->params ?? array() ), true );
		$params = is_array( $params ) ? $params : array();
		$this->check_version( $message, $params );
		$this->answer( $message->id, $message->method, $params );
	}

	private function check_version( \stdClass $message, array $params ): void {
		$header = $_SERVER['HTTP_MCP_PROTOCOL_VERSION'] ?? '';
		$body   = $params['_meta']['io.modelcontextprotocol/protocolVersion'] ?? '';
		if ( '' === $body && 'initialize' === $message->method ) {
			return;
		}
		$version = $body ? $body : $header;
		if ( $version && self::MODERN !== $version && ! in_array( $version, self::LEGACY, true ) ) {
			$this->error(
				$message->id,
				-32022,
				'Unsupported protocol version',
				400,
				array( 'supported' => array_merge( array( self::MODERN ), self::LEGACY ), 'requested' => $version )
			);
		}
		if ( self::MODERN !== $version ) {
			return;
		}

		$this->modern = true;
		$expected     = array( 'MCP-Protocol-Version' => array( $header, $body ), 'Mcp-Method' => array( $_SERVER['HTTP_MCP_METHOD'] ?? '', $message->method ) );
		if ( 'tools/call' === $message->method ) {
			$name = $_SERVER['HTTP_MCP_NAME'] ?? '';
			if ( preg_match( '/^=\?base64\?(.*)\?=$/', $name, $match ) ) {
				$name = (string) base64_decode( $match[1], true );
			}
			$expected['Mcp-Name'] = array( $name, $params['name'] ?? '' );
		}
		foreach ( $expected as $name => list( $sent, $wanted ) ) {
			if ( $sent !== $wanted ) {
				$this->error( $message->id, -32020, "Header mismatch: $name does not match the body.", 400 );
			}
		}
		if ( ! is_array( $params['_meta']['io.modelcontextprotocol/clientCapabilities'] ?? null ) ) {
			$this->error( $message->id, -32602, 'The request does not say what the client can do (io.modelcontextprotocol/clientCapabilities).', 400 );
		}
	}

	private function answer( string|int $id, string $method, array $params ): void {
		$this->remember( $params['_meta']['io.modelcontextprotocol/clientInfo'] ?? $params['clientInfo'] ?? array() );
		$cache = array( 'ttlMs' => 60000, 'cacheScope' => 'private' );

		if ( 'server/discover' === $method && $this->modern ) {
			$this->result(
				$id,
				array(
					'supportedVersions' => array_merge( array( self::MODERN ), self::LEGACY ),
					'capabilities'      => array( 'tools' => new \stdClass() ),
					'instructions'      => Tools::instructions(),
				) + $cache
			);
		}
		if ( 'initialize' === $method && ! $this->modern ) {
			$asked = $params['protocolVersion'] ?? '';
			$this->result(
				$id,
				array(
					'protocolVersion' => in_array( $asked, self::LEGACY, true ) ? $asked : self::LEGACY[0],
					'capabilities'    => array( 'tools' => new \stdClass() ),
					'serverInfo'      => $this->info(),
					'instructions'    => Tools::instructions(),
				)
			);
		}
		if ( 'ping' === $method && ! $this->modern ) {
			$this->result( $id, array() );
		}
		if ( 'tools/list' === $method ) {
			$this->result( $id, array( 'tools' => Tools::definitions() ) + ( $this->modern ? $cache : array() ) );
		}
		if ( 'tools/call' === $method ) {
			$name = $params['name'] ?? '';
			if ( ! in_array( $name, array_column( Tools::definitions(), 'name' ), true ) ) {
				$this->error( $id, -32602, 'Unknown tool' );
			}
			try {
				$data  = $this->tools->call( $name, (array) ( $params['arguments'] ?? array() ) );
				$error = false;
			} catch ( Setup_Error $refusal ) {
				$data  = array( 'error' => $refusal->getMessage() );
				$error = true;
			}
			$this->result(
				$id,
				array(
					'content'           => array( array( 'type' => 'text', 'text' => json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE ) ) ),
					'structuredContent' => $data,
					'isError'           => $error,
				)
			);
		}
		$this->error( $id, -32601, 'Method not found', $this->modern ? 404 : 200 );
	}

	/** Lets the setup screen show that an agent is connected. */
	private function remember( mixed $client ): void {
		$name  = is_array( $client ) ? ( $client['title'] ?? $client['name'] ?? '' ) : '';
		$name  = is_string( $name ) ? preg_replace( '/^(.{60}).*$/su', '$1', $name ) : '';
		$state = $this->state->get();
		if ( time() - $state['agent_seen'] > 20 || ( $name && $name !== $state['agent_name'] ) ) {
			$this->state->update(
				function ( $state ) use ( $name ) {
					$state['agent_seen'] = time();
					$state['agent_name'] = $name ? $name : $state['agent_name'];
					return $state;
				}
			);
		}
	}

	private function info(): array {
		return array( 'name' => 'lean-wp-setup', 'title' => 'WordPress setup', 'version' => VERSION );
	}

	private function result( string|int $id, array $result ): void {
		if ( $this->modern ) {
			$result += array( 'resultType' => 'complete', '_meta' => array( 'io.modelcontextprotocol/serverInfo' => $this->info() ) );
		}
		respond( 200, array( 'jsonrpc' => '2.0', 'id' => $id, 'result' => (object) $result ) );
	}

	private function error( string|int|null $id, int $code, string $message, int $status = 200, ?array $data = null ): void {
		$error = array( 'code' => $code, 'message' => $message ) + ( $data ? array( 'data' => $data ) : array() );
		respond( $status, array( 'jsonrpc' => '2.0', 'id' => $id, 'error' => $error ) );
	}
}
