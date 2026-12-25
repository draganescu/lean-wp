<?php
/**
 * Stand-in: there is no theme.json to read.
 */

class WP_Theme_JSON_Resolver {
	public static function __callStatic( $name, $arguments ) {
		return null;
	}
}
