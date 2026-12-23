<?php
/**
 * Core without the comment form handler: themes show no form that leads nowhere.
 */

add_filter(
	'comments_open',
	static fn( $open ) => $open && ! did_action( 'template_redirect' )
);
