<?php
// Pages and actions for tests/kit.mjs.
namespace MyApp;

page(
	'notes',
	'everyone',
	function () {
		echo form( 'add' ) . '<input name="title"></form>';
		foreach ( (array) get_option( 'n', array() ) as $note ) {
			echo '<li>' . e( $note ) . '</li>';
		}
		return 'Notes & "more"';
	}
);
page( 'notes/{id}', 'everyone', fn( int $id ) => 7 === $id ? 'Seven' : null );
page(
	'boss',
	'manage_options',
	function () {
		echo button( 'wipe', array( 'x' => 5 ), 'Wipe' );
		return 'Boss';
	}
);
// Shows the button to everyone, so that a person without the permission has a valid token.
page(
	'open',
	'everyone',
	function () {
		echo button( 'wipe', array( 'x' => 5 ), 'Wipe' );
		return 'Open';
	}
);

action(
	'add',
	'everyone',
	array( 'title' => 'text', 'mail' => 'email?', 'day' => 'date?', 'n' => 'number?' ),
	function ( array $in ) {
		if ( 'bad' === $in['title'] ) {
			return new \WP_Error( 'bad', 'Not <b>that</b>' );
		}
		update_option( 'n', array_merge( (array) get_option( 'n', array() ), array( $in['title'] ) ) );
		return 'Saved ' . $in['title'];
	}
);
action(
	'wipe',
	'manage_options',
	array( 'x' => 'number' ),
	function () {
		delete_option( 'n' );
		return 'Wiped';
	}
);
