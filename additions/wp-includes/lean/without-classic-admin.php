<?php
/**
 * Core without the classic-admin package: no toolbar on the front end, and no settings for its screens.
 */

_lean_remove_hooks(
	array(
		'activate_header'                                  => array( '_wp_admin_bar_init' ),
		'admin_enqueue_scripts'                            => array( 'wp_enqueue_admin_bar_header_styles' ),
		'admin_footer'                                     => array( '_wp_add_entity_action_modules_to_editor_script', '_wp_add_entity_field_modules_to_editor_script' ),
		'admin_init'                                       => array( '_wp_admin_bar_init' ),
		'before_signup_header'                             => array( '_wp_admin_bar_init' ),
		'block_editor_rest_api_preload_paths'              => array( '_wp_preload_entity_actions', '_wp_preload_entity_fields' ),
		'get_entity_view_config_posttype_attachment'       => array( '_wp_get_entity_view_config_posttype_attachment' ),
		'get_entity_view_config_posttype_page'             => array( '_wp_get_entity_view_config_posttype_page' ),
		'get_entity_view_config_posttype_wp_block'         => array( '_wp_get_entity_view_config_posttype_wp_block' ),
		'get_entity_view_config_posttype_wp_template'      => array( '_wp_get_entity_view_config_posttype_wp_template' ),
		'get_entity_view_config_posttype_wp_template_part' => array( '_wp_get_entity_view_config_posttype_wp_template_part' ),
		'get_entity_view_config_root_site'                 => array( '_wp_get_entity_view_config_root_site' ),
		'in_admin_header'                                  => array( 'wp_admin_bar_render' ),
		'template_redirect'                                => array( '_wp_admin_bar_init' ),
		'wp_body_open'                                     => array( 'wp_admin_bar_render' ),
		'wp_enqueue_scripts'                               => array( 'wp_enqueue_admin_bar_bump_styles', 'wp_enqueue_admin_bar_header_styles' ),
		'wp_footer'                                        => array( 'wp_admin_bar_render' ),
	)
);
_lean_remove_routes( '#^/wp/v2/(entity-actions|entity-fields|view-config)(/|$)|^/wp-site-health/#' );

// Taxonomies add an action to admin-ajax.php, whose code only the admin has.
$_lean_remove_ajax = static function ( $taxonomy ) {
	remove_action( "wp_ajax_add-$taxonomy", '_wp_ajax_add_hierarchical_term' );
};
array_map( $_lean_remove_ajax, get_taxonomies() );
add_action( 'registered_taxonomy', $_lean_remove_ajax );
unset( $_lean_remove_ajax );

/** Stand-in: there is no toolbar to show or hide. */
function show_admin_bar( $show ) {}

/** Stand-in: the toolbar never shows, so the show_admin_bar filter does not run. */
function is_admin_bar_showing() {
	return false;
}

// The media library uploads to a file of the classic admin. admin-ajax.php takes the same request.
add_filter(
	'plupload_default_settings',
	static function ( $settings ) {
		$settings['url'] = admin_url( 'admin-ajax.php', 'relative' );
		return $settings;
	}
);

/** The actions of admin-ajax.php that work without the screens of the classic admin. The others need files that are missing. */
const _LEAN_EDITOR_ACTIONS = array(
	'ajax-tag-search',
	'crop-image',
	'delete-post',
	'get-attachment',
	'get-post-thumbnail-html',
	'heartbeat',
	'image-editor',
	'imgedit-preview',
	'media-create-image-subsizes',
	'oembed-cache',
	'parse-embed',
	'parse-media-shortcode',
	'query-attachments',
	'rest-nonce',
	'save-attachment',
	'save-attachment-compat',
	'save-attachment-order',
	'send-attachment-to-editor',
	'send-link-to-editor',
	'set-attachment-thumbnail',
	'set-post-thumbnail',
	'upload-attachment',
	'wp-link-ajax',
	'wp-remove-post-lock',
);
