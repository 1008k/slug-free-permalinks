<?php
/**
 * Verify migration with the new plugin loaded.
 *
 * @package Slug_Free_Permalinks
 */

wp_set_current_user( 1 );
do_action( 'admin_init' );
if ( array( $expected_structure, home_url( $expected_route ) ) !== array( get_option( 'permalink_structure' ), get_permalink( 10001 ) ) ) {
	throw new RuntimeException( 'Legacy URL was not preserved by migration.' );
}
// The next request persists rewrite rules using the new native structure.
