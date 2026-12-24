<?php
/**
 * Plugin Name:       Events
 * Description:       Events that visitors can book.
 * Version:           0.1.0
 * Requires at least: 7.2
 * Requires PHP:      8.1
 */

namespace Events;

defined( 'ABSPATH' ) || exit;

require __DIR__ . '/src/data.php';
require __DIR__ . '/src/actions.php';
require __DIR__ . '/src/abilities.php';
require __DIR__ . '/src/pages.php';

register_activation_hook(
	__FILE__,
	function () {
		register_data();
		flush_rewrite_rules();
	}
);
