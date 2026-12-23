<?php
/**
 * Answers every request until WordPress is installed. The run then replaces this file with
 * the index.php of WordPress.
 */

require __DIR__ . '/lean-setup/setup.php';

Lean\Setup\serve( __DIR__ );
