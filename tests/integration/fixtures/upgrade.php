<?php
/**
 * Verify migration with the new plugin loaded.
 *
 * @package Slug_Free_Permalinks
 */

wp_set_current_user( 1 );
do_action( 'admin_init' );
if ( '/%post_type%/%post_id%/' !== get_option( 'permalink_structure' ) || home_url( '/post/10001/' ) !== get_permalink( 10001 ) ) {
	throw new RuntimeException( 'Legacy URL was not preserved by migration.' );
}
flush_rewrite_rules( false );
