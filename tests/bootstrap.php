<?php
/**
 * PHPUnit bootstrap for rzp-woocommerce.
 *
 * Boots WordPress through WorDBless (in-memory options/users/posts, no database),
 * installs the WooCommerce test doubles, then loads the plugin itself so the tests
 * exercise the real plugin bootstrap and the real RZP_WC_Payment_Gateway class.
 *
 * @package rzp-woocommerce
 */

define( 'ABSPATH', dirname( __DIR__ ) . '/wordpress/' );

require_once dirname( __DIR__ ) . '/vendor/autoload.php';

define( 'WP_DEBUG', false );

\WorDBless\Load::load();

if ( ! defined( 'WOOCOMMERCE_VERSION' ) ) {
	define( 'WOOCOMMERCE_VERSION', '11.4.1' );
}

require_once __DIR__ . '/stubs/state.php';
require_once __DIR__ . '/stubs/wc-stubs.php';
require_once __DIR__ . '/stubs/wp-upgrader.php';
require_once __DIR__ . '/stubs/runtime.php';

// Load the plugin exactly as WordPress does, then the gateway class
// (RZPWC::load_gateway() normally requires it on plugins_loaded).
require_once dirname( __DIR__ ) . '/rzp-woocommerce.php';
require_once dirname( __DIR__ ) . '/includes/class-payment.php';

require_once __DIR__ . '/RzpwcTestCase.php';
