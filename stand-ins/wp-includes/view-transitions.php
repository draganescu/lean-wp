<?php
/**
 * Stand-in: only the classic admin and themes use view transitions.
 */

function wp_get_view_transitions_admin_css(): string {
	return '';
}
