<?php
/**
 * Stand-in: plugins suggest text for the privacy policy, but no screen shows it.
 */

final class WP_Privacy_Policy_Content {
	public static function __callStatic( $name, $arguments ) {
		return null;
	}
}
