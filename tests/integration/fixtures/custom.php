<?php
/**
 * Configure a custom field route in an isolated site.
 *
 * @package Slug_Free_Permalinks
 */

update_option(
	'ptid_permalink_settings',
	array(
		'post_structures' => array( 'sfp_book' => '/%post_type%/%custom_field%' ),
		'term_structures' => array(),
		'custom_fields'   => array(
			'post'     => array(
				'key'      => '_sfp_identifier',
				'fallback' => 'id',
			),
			'sfp_book' => array(
				'key'      => '_sfp_identifier',
				'fallback' => 'id',
			),
		),
	)
);
$fixture_id = wp_insert_post(
	array(
		'import_id'    => 10001,
		'post_title'   => 'SFP custom fixture',
		'post_content' => 'SFP custom route content',
		'post_type'    => 'sfp_book',
		'post_status'  => 'publish',
	),
	true
);
if ( 10001 !== $fixture_id ) {
	throw new RuntimeException( 'Could not create custom route fixture.' );
}
update_post_meta( $fixture_id, '_sfp_identifier', 'abc-10001' );

$fixture_post = wp_insert_post(
	array(
		'import_id'    => 10002,
		'post_title'   => 'SFP native fixture',
		'post_content' => 'SFP native route content',
		'post_status'  => 'publish',
	),
	true
);
if ( 10002 !== $fixture_post ) {
	throw new RuntimeException( 'Could not create native route fixture.' );
}
update_post_meta( $fixture_post, '_sfp_identifier', '00010002' );
