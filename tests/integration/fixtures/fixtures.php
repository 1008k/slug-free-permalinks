<?php
/**
 * Fixtures for the isolated HTTP integration tests.
 *
 * @package Slug_Free_Permalinks
 */

foreach ( array(
	array(
		'import_id'    => 10001,
		'post_title'   => 'SFP public fixture',
		'post_content' => 'SFP public fixture',
		'post_name'    => 'sfp-previous',
		'post_status'  => 'publish',
	),
	array(
		'import_id'    => 10002,
		'post_title'   => 'SFP page fixture',
		'post_content' => 'SFP page fixture',
		'post_name'    => 'sfp-page',
		'post_type'    => 'page',
		'post_status'  => 'publish',
	),
	array(
		'import_id'   => 10003,
		'post_title'  => 'SFP private fixture',
		'post_name'   => 'sfp-private',
		'post_status' => 'private',
	),
) as $fixture ) {
	$fixture_id = wp_insert_post( $fixture, true );
	if ( $fixture['import_id'] !== $fixture_id ) {
		throw new RuntimeException( 'Could not create HTTP fixture.' );
	}
}
$updated_id = wp_update_post(
	array(
		'ID'        => 10001,
		'post_name' => 'sfp-current',
	),
	true
);
if ( 10001 !== $updated_id ) {
	throw new RuntimeException( 'Could not rename the HTTP fixture.' );
}
flush_rewrite_rules( false );
