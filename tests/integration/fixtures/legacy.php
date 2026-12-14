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
$id = wp_insert_post(
	array(
		'import_id'    => 10001,
		'post_title'   => 'SFP upgrade fixture',
		'post_content' => 'SFP upgrade fixture',
		'post_status'  => 'publish',
	),
	true
);
if ( 10001 !== $id || home_url( '/post/10001/' ) !== get_permalink( $id ) ) {
	throw new RuntimeException( 'Legacy fixture URL mismatch.' );
}
flush_rewrite_rules( false );
