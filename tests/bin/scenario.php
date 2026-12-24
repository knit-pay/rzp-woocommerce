<?php
/**
 * Subprocess scenario runner.
 *
 * Some plugin entry points end in exit()/wp_die() (capture_payment, process_webhook,
 * webhook_refund_order, the OAuth callback). Those cannot be unit tested in-process,
 * so each scenario runs in a fresh PHP process (CLI, or php-cgi when the code reads
 * php://input) and the resulting state is written to a JSON file from a shutdown
 * function, which still runs after exit().
 *
 * Usage: php scenario.php <scenario.json> <result.json>
 *
 * @package rzp-woocommerce
 */

// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped, WordPress.PHP.DevelopmentFunctions -- CLI test runner.

// CLI: argv. CGI (php-cgi, needed when the code reads php://input): environment.
$scenario_file = getenv( 'RZPWC_SCENARIO_FILE' ) ? getenv( 'RZPWC_SCENARIO_FILE' ) : ( isset( $argv[1] ) ? $argv[1] : '' );
$result_file   = getenv( 'RZPWC_RESULT_FILE' ) ? getenv( 'RZPWC_RESULT_FILE' ) : ( isset( $argv[2] ) ? $argv[2] : '' );

if ( ! $scenario_file || ! $result_file ) {
	fwrite( STDERR, "usage: scenario.php <scenario.json> <result.json>\n" );
	exit( 2 );
}

$scenario = json_decode( file_get_contents( $scenario_file ), true );
if ( ! is_array( $scenario ) ) {
	fwrite( STDERR, "bad scenario file\n" );
	exit( 2 );
}

$GLOBALS['rzpwc_scenario_exception'] = null;

require __DIR__ . '/../bootstrap.php';

register_shutdown_function(
	function () use ( $result_file ) {
		$output = '';
		while ( ob_get_level() > 0 ) {
			$output = ob_get_clean() . $output;
		}

		$state              = Rzpwc_Test_State::dump();
		$state['output']    = $output;
		$state['exception'] = $GLOBALS['rzpwc_scenario_exception'];
		file_put_contents( $result_file, json_encode( $state ) );
	}
);

set_exception_handler(
	function ( $throwable ) {
		$GLOBALS['rzpwc_scenario_exception'] = get_class( $throwable ) . ': ' . $throwable->getMessage();
	}
);

// --- state -----------------------------------------------------------------

if ( isset( $scenario['options'] ) && is_array( $scenario['options'] ) ) {
	foreach ( $scenario['options'] as $key => $value ) {
		update_option( $key, $value );
	}
}

// Deterministic site URL (a public IP literal: no DNS lookup) unless the scenario pins one.
if ( ! isset( $scenario['options']['home'] ) ) {
	update_option( 'home', 'http://8.8.8.8' );
}
if ( ! isset( $scenario['options']['siteurl'] ) ) {
	update_option( 'siteurl', 'http://8.8.8.8' );
}

if ( isset( $scenario['order_id_lookup_returns'] ) ) {
	Rzpwc_Test_State::$order_id_lookup_returns = $scenario['order_id_lookup_returns'];
}

if ( isset( $scenario['settings'] ) ) {
	update_option( 'woocommerce_wc-razorpay_settings', $scenario['settings'] );
}

if ( isset( $scenario['orders'] ) ) {
	foreach ( $scenario['orders'] as $definition ) {
		Rzpwc_Test_State::add_order( $definition );
	}
}

if ( isset( $scenario['orders_query'] ) ) {
	Rzpwc_Test_State::$orders_query_result = $scenario['orders_query'];
}

if ( isset( $scenario['refund_result'] ) ) {
	Rzpwc_Test_State::$refund_result = $scenario['refund_result'];
}

if ( isset( $scenario['http'] ) ) {
	Rzpwc_Test_State::queue_http( $scenario['http'] );
}

if ( isset( $scenario['capabilities'] ) ) {
	Rzpwc_Test_State::$capabilities = $scenario['capabilities'];
}

if ( ! empty( $scenario['user'] ) ) {
	wp_set_current_user( 1 );
}

foreach ( array( 'get', 'post' ) as $global ) {
	if ( isset( $scenario[ $global ] ) ) {
		foreach ( $scenario[ $global ] as $key => $value ) {
			$GLOBALS[ '_' . strtoupper( $global ) ][ $key ] = $value;
		}
	}
}

if ( isset( $scenario['server'] ) ) {
	foreach ( $scenario['server'] as $key => $value ) {
		$_SERVER[ $key ] = $value;
	}
}

// --- run -------------------------------------------------------------------

$call      = isset( $scenario['call'] ) ? $scenario['call'] : [];
$call_type = isset( $call['type'] ) ? $call['type'] : '';

switch ( $call_type ) {
	case 'capture_payment':
		$gateway = new RZP_WC_Payment_Gateway();
		$gateway->capture_payment();
		break;

	case 'process_webhook':
		// WooCommerce calls WC()->payment_gateways() before firing the wc-api hook
		// (src/Internal/Utilities/LegacyRestApiStub.php:153), which constructs the gateway
		// and registers the woocommerce_api_rzp-webhook callback.
		$gateway = new RZP_WC_Payment_Gateway();
		do_action( 'woocommerce_api_rzp-webhook' );
		break;

	case 'webhook_update_order':
	case 'webhook_refund_order':
		$gateway = new RZP_WC_Payment_Gateway();
		$method  = new ReflectionMethod( $gateway, $call_type );
		$method->setAccessible( true );
		$method->invoke( $gateway, $call['data'] );
		break;

	case 'oauth_callback':
		RZP_WC_Payment_Gateway::update_connection_status();
		break;

	case 'maybe_update_webhook_events':
		rzpwc()->maybe_update_webhook_events();
		break;

	default:
		fwrite( STDERR, "unknown call type: $call_type\n" );
		exit( 2 );
}
