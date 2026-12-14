<?php
/**
 * Front controller for the isolated native PHP integration server.
 *
 * @package Slug_Free_Permalinks
 */

// phpcs:disable WordPress.Security.ValidatedSanitizedInput -- This router supplies the fixed front-controller environment for local test requests.
// phpcs:disable WordPress.WP.GlobalVariablesOverride -- Simulate the web server's front-controller variables.
$_SERVER['SCRIPT_NAME']     = '/index.php';
$_SERVER['PHP_SELF']        = '/index.php';
$_SERVER['SCRIPT_FILENAME'] = getcwd() . '/index.php';
require $_SERVER['SCRIPT_FILENAME'];
// phpcs:enable WordPress.WP.GlobalVariablesOverride
// phpcs:enable WordPress.Security.ValidatedSanitizedInput
