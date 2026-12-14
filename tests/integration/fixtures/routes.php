<?php
/**
 * Create fixtures for post and taxonomy routes.
 *
 * @package Slug_Free_Permalinks
 */

$fixture_post = wp_insert_post(
	array(
		'import_id'   => 10001,
		'post_title'  => 'SFP post',
		'post_status' => 'publish',
	),
	true
);
$fixture_book = wp_insert_post(
	array(
		'import_id'    => 10002,
		'post_title'   => 'SFP book',
		'post_content' => 'SFP book content',
		'post_type'    => 'smoke_book',
		'post_status'  => 'publish',
	),
	true
);
$fixture_term = wp_insert_term( 'SFP genre', 'smoke_genre', array( 'slug' => 'sfp-genre' ) );
if ( 10001 !== $fixture_post || 10002 !== $fixture_book || is_wp_error( $fixture_term ) ) {
	throw new RuntimeException( 'Could not create route fixtures.' );
}
wp_set_object_terms( $fixture_book, (int) $fixture_term['term_id'], 'smoke_genre' );
update_option( 'sfp_test_term_id', (int) $fixture_term['term_id'] );
