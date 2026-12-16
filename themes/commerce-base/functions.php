<?php
/**
 * Commerce Base — Parent Theme Bootstrap
 *
 * Loads modular theme components using get_template_directory() so all
 * child themes inherit parent logic reliably.
 *
 * @package CommerceBase
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'CP_BASE_VERSION', '1.1.0' );
define( 'CP_BASE_DIR', get_template_directory() );
define( 'CP_BASE_URI', get_template_directory_uri() );

require_once CP_BASE_DIR . '/inc/helpers.php';
require_once CP_BASE_DIR . '/inc/setup.php';
require_once CP_BASE_DIR . '/inc/enqueue.php';
require_once CP_BASE_DIR . '/inc/woocommerce.php';
