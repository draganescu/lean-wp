<?php
/**
 * What visitors see on a site that has no theme, or a block theme without block templates.
 */

wp_die(
	esc_html__( 'This site has no public pages.' ),
	esc_html( get_bloginfo( 'name' ) ),
	array( 'response' => 404 )
);
