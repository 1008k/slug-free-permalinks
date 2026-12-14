<?php
/**
 * Prepare data using the installed v1 plugin.
 *
 * @package Slug_Free_Permalinks
 */

update_option(
	'ptid_permalink_settings',
	array(
		'structure'       => 'slash',
		'post_types'      => array( 'post' ),
		'taxonomies'      => array(),
		'custom_fields'   => array(),
		'redirect_legacy' => true,
	)
);
$GLOBALS['wp_rewrite']->set_permalink_structure( '/%postname%/' );
$fixture_id = wp_insert_post(
	array(
		'import_id'    => 10001,
		'post_title'   => 'SFP upgrade fixture',
		'post_content' => 'SFP upgrade fixture',
		'post_status'  => 'publish',
	),
	true
);
if ( 10001 !== $fixture_id ) {
	throw new RuntimeException( 'Could not create legacy fixture.' );
}
flush_rewrite_rules( false );
