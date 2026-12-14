<?php
/**
 * Shared assertions for PHP integration cases.
 *
 * @package Slug_Free_Permalinks
 */

if ( ! defined( 'ABSPATH' ) ) {
	fwrite( STDERR, "Run this file with WordPress loaded by the integration runner.\n" );
	exit( 1 );
}

/**
 * Fails the smoke test when two values are not identical.
 *
 * @param mixed  $expected Expected value.
 * @param mixed  $actual   Actual value.
 * @param string $message  Failure message.
 */
function ptid_smoke_assert_same( $expected, $actual, string $message ): void {
	// Associative option maps have no ordering contract; lists remain order-sensitive.
	if ( is_array( $expected ) && is_array( $actual ) && ! array_is_list( $expected ) && ! array_is_list( $actual ) ) {
		ksort( $expected );
		ksort( $actual );
	}
	if ( $expected === $actual ) {
		return;
	}

	fwrite(
		STDERR,
		$message . "\nExpected: " . var_export( $expected, true ) . "\nActual: " . var_export( $actual, true ) . "\n"
	);
	exit( 1 );
}
