<?php
/**
 * Stand-in: core and plugins create this client, and it never reaches the other site.
 */

class IXR_Client {
	public $timeout   = 0;
	public $useragent = '';
	public $debug     = false;

	public function __construct( $server = '', $path = false, $port = false, $timeout = 15 ) {}

	public function query( ...$args ) {
		return false;
	}

	public function isError() {
		return true;
	}

	public function getErrorCode() {
		return -1;
	}

	public function getErrorMessage() {
		return 'This needs the lean-xml-rpc plugin.';
	}

	public function getResponse() {
		return null;
	}
}
