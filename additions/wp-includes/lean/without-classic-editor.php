<?php
/**
 * Core without the classic editor: wp_editor() shows a plain text field.
 */

final class _WP_Editors {
	/** Stand-in: a text field with the same name, so that the form around it still saves. */
	public static function editor( $content, $editor_id, $settings = array() ) {
		$settings = wp_parse_args(
			$settings,
			array(
				'textarea_name' => $editor_id,
				'textarea_rows' => 20,
				'editor_class'  => '',
			)
		);
		printf(
			'<textarea class="wp-editor-area %s" rows="%d" cols="40" name="%s" id="%s">%s</textarea>',
			esc_attr( $settings['editor_class'] ),
			(int) $settings['textarea_rows'],
			esc_attr( $settings['textarea_name'] ),
			esc_attr( $editor_id ),
			esc_textarea( (string) $content )
		);
	}

	/** Stand-in: a plain text field needs no scripts or settings. */
	public static function __callStatic( $name, $arguments ) {
		return null;
	}
}
