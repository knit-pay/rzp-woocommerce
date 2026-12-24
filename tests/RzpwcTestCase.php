<?php
/**
 * Base test case: resets the test doubles, builds a gateway with sane test settings,
 * and runs exit()-terminated entry points in a subprocess.
 *
 * @package rzp-woocommerce
 */

abstract class RzpwcTestCase extends \WorDBless\BaseTestCase {

	/**
	 * Settings used unless a test overrides them.
	 *
	 * @return array
	 */
	protected function default_settings() {
		return [
			'enabled'            => 'yes',
			'title'              => 'Pay with Razorpay',
			'description'        => 'Pay via Razorpay.',
			'thank_you'          => 'Thank you for your Razorpay payment.',
			'api_type'           => 'standard',
			'testmode'           => 'yes',
			'test_key_id'        => 'rzp_test_keyid',
			'test_key_secret'    => 'test_secret',
			'test_access_token'  => 'test_access_token',
			'test_refresh_token' => 'test_refresh_token',
			'test_expires_at'    => (string) ( time() + 3600 ),
			'key_id'             => 'rzp_live_keyid',
			'key_secret'         => 'live_secret',
			'access_token'       => 'live_access_token',
			'refresh_token'      => 'live_refresh_token',
			'expires_at'         => (string) ( time() + 3600 ),
			'webhook_enabled'    => 'yes',
			'webhook_secret'     => 'whsec_test_secret',
			'gateway_fee'        => 'no',
			'instant_refund'     => 'no',
			'debug_mode'         => 'no',
		];
	}

	/**
	 * Reset doubles before each test.
	 *
	 * @return void
	 */
	protected function set_up() {
		parent::set_up();
		Rzpwc_Test_State::reset();
		$_GET     = [];
		$_POST    = [];
		$_REQUEST = [];
		wp_set_current_user( 0 );
		WP_Upgrader::$calls = [];

		// WorDBless keeps options in memory and can serve a stale cached "alloptions"
		// after the previous test's teardown, so write the site URL straight into the
		// store and drop the cache instead of relying on update_option().
		$store = \WorDBless\Options::init();
		$store->clear_options();
		$store->options['home']    = 'http://8.8.8.8';
		$store->options['siteurl'] = 'http://8.8.8.8';
		$store->clear_cache_group();
	}

	/**
	 * Reset doubles after each test.
	 *
	 * @return void
	 */
	protected function tear_down() {
		Rzpwc_Test_State::reset();
		parent::tear_down();
	}

	/**
	 * Store gateway settings.
	 *
	 * @param array $overrides Settings overrides.
	 * @return array The stored settings.
	 */
	protected function store_settings( array $overrides = [] ) {
		$settings = array_merge( $this->default_settings(), $overrides );
		update_option( 'woocommerce_wc-razorpay_settings', $settings );
		return $settings;
	}

	/**
	 * Build the gateway with the given settings.
	 *
	 * @param array $overrides Settings overrides.
	 * @return RZP_WC_Payment_Gateway
	 */
	protected function make_gateway( array $overrides = [] ) {
		$this->store_settings( $overrides );
		return new RZP_WC_Payment_Gateway();
	}

	/**
	 * Call a private/protected method.
	 *
	 * @param object $object Object.
	 * @param string $method Method name.
	 * @param array  $args   Arguments.
	 * @return mixed
	 */
	protected function call_private( $object, $method, array $args = [] ) {
		$reflection = new ReflectionMethod( $object, $method );
		$reflection->setAccessible( true );
		return $reflection->invokeArgs( $object, $args );
	}

	/**
	 * Run an entry point in a fresh PHP process and return the recorded state.
	 *
	 * @param array  $scenario Scenario definition (see tests/bin/scenario.php).
	 * @param string $mode     'cli' or 'cgi' (cgi is required when php://input is read).
	 * @return array
	 */
	protected function run_scenario( array $scenario, $mode = 'cli' ) {
		$dir = $this->tmp_dir();
		$id  = str_replace( '.', '', uniqid( 'sc', true ) );
		$in  = $dir . '/' . $id . '-in.json';
		$out = $dir . '/' . $id . '-out.json';
		$log = $dir . '/' . $id . '-stdout.log';
		$err = $dir . '/' . $id . '-stderr.log';

		$runner = dirname( __DIR__ ) . '/tests/bin/scenario.php';

		if ( 'cgi' === $mode ) {
			$binary = dirname( PHP_BINARY ) . '/php-cgi.exe';
			if ( ! file_exists( $binary ) ) {
				$this->markTestSkipped( 'php-cgi.exe not available next to ' . PHP_BINARY );
			}

			$raw_body = isset( $scenario['raw_body'] ) ? (string) $scenario['raw_body'] : '';
			unset( $scenario['raw_body'] );
			file_put_contents( $in, wp_json_encode( $scenario ) );

			$env = [
				'PATH'                => (string) getenv( 'PATH' ),
				'SystemRoot'          => (string) getenv( 'SystemRoot' ),
				'TEMP'                => $dir,
				'TMP'                 => $dir,
				'REDIRECT_STATUS'     => '200',
				'SCRIPT_FILENAME'     => $runner,
				'REQUEST_METHOD'      => isset( $scenario['server']['REQUEST_METHOD'] ) ? $scenario['server']['REQUEST_METHOD'] : 'POST',
				'CONTENT_TYPE'        => 'application/json',
				'CONTENT_LENGTH'      => (string) strlen( $raw_body ),
				'SERVER_NAME'         => 'example.org',
				'HTTP_HOST'           => 'example.org',
				'RZPWC_SCENARIO_FILE' => $in,
				'RZPWC_RESULT_FILE'   => $in . '.out',
			];
			if ( isset( $scenario['server']['HTTP_X_RAZORPAY_SIGNATURE'] ) ) {
				$env['HTTP_X_RAZORPAY_SIGNATURE'] = $scenario['server']['HTTP_X_RAZORPAY_SIGNATURE'];
			}

			$command = [ $binary, '-q', '-d', 'display_errors=0', '-d', 'error_log=' . $err ];
			$stdin   = $raw_body;
		} else {
			file_put_contents( $in, wp_json_encode( $scenario ) );

			$env = [
				'PATH'       => (string) getenv( 'PATH' ),
				'SystemRoot' => (string) getenv( 'SystemRoot' ),
				'TEMP'       => $dir,
				'TMP'        => $dir,
			];

			$command = [ PHP_BINARY, '-d', 'display_errors=0', '-d', 'error_log=' . $err, $runner, $in, $out ];
			$stdin   = '';
		}

		$descriptors = [
			0 => [ 'pipe', 'r' ],
			1 => [ 'file', $log, 'w' ],
			2 => [ 'file', $err, 'a' ],
		];

		$process = proc_open( $command, $descriptors, $pipes, dirname( __DIR__ ), $env );
		if ( ! is_resource( $process ) ) {
			$this->fail( 'Could not start the scenario process.' );
		}

		if ( '' !== $stdin ) {
			fwrite( $pipes[0], $stdin );
		}
		fclose( $pipes[0] );

		$exit_code = proc_close( $process );

		if ( 'cgi' === $mode ) {
			// Result file name is passed through the scenario: the CGI binary gets no argv.
			$out = $in . '.out';
		}

		if ( ! file_exists( $out ) ) {
			$this->fail(
				"Scenario produced no result (exit {$exit_code}).\nSTDERR:\n" . file_get_contents( $err ) .
				"\nSTDOUT:\n" . file_get_contents( $log )
			);
		}

		$result = json_decode( file_get_contents( $out ), true );
		unlink( $in );
		unlink( $out );

		if ( ! is_array( $result ) ) {
			$this->fail( 'Scenario result is not valid JSON: ' . file_get_contents( $out ) );
		}

		return $result;
	}

	/**
	 * A writable directory for scenario files.
	 *
	 * @return string
	 */
	protected function tmp_dir() {
		$dir = sys_get_temp_dir() . '/rzpwc-tests';
		if ( ! is_dir( $dir ) ) {
			mkdir( $dir, 0777, true );
		}
		return rtrim( str_replace( '\\', '/', $dir ), '/' );
	}

	/**
	 * Assert that one of the order's notes contains a string.
	 *
	 * @param array  $order  Order dump.
	 * @param string $needle Needle.
	 * @return void
	 */
	protected function assert_order_note_contains( array $order, $needle ) {
		$found = false;
		foreach ( $order['notes'] as $note ) {
			if ( false !== strpos( $note, $needle ) ) {
				$found = true;
			}
		}
		$this->assertTrue( $found, "No order note contains: {$needle}\nNotes:\n" . implode( "\n", $order['notes'] ) );
	}

	/**
	 * Order definition used by the capture-callback scenarios: pending, payable,
	 * 250.50 INR, with a stored payment link of the same amount.
	 *
	 * @param array $overrides Definition overrides.
	 * @return array
	 */
	protected function capture_order_definition( array $overrides = [] ) {
		$definition = [
			'id'             => 123,
			'status'         => 'pending',
			'payment_method' => 'wc-razorpay',
			'total'          => '250.50',
			'order_key'      => 'wc_order_TESTKEY',
			'meta'           => [
				'_rzp_payment_link_amount' => 25050,
				'_rzp_invoice_id'          => 'plink_TEST123',
				'_rzp_payment_url'         => 'https://rzp.io/i/TEST123',
			],
		];

		foreach ( $overrides as $key => $value ) {
			$definition[ $key ] = $value;
		}

		return $definition;
	}

	/**
	 * $_GET values Razorpay appends to the callback URL for a Standard API payment link.
	 *
	 * @param array $overrides Value overrides.
	 * @return array
	 */
	protected function capture_query( array $overrides = [] ) {
		return array_merge(
			[
				'razorpay_payment_id'                => 'pay_TEST123',
				'razorpay_payment_link_id'           => 'plink_TEST123',
				'razorpay_payment_link_reference_id' => 'wc_order_TESTKEY',
				'razorpay_payment_link_status'       => 'paid',
				'razorpay_signature'                 => 'signature',
			],
			$overrides
		);
	}

	/**
	 * Razorpay's payment entity as returned by GET /v1/payments/{id}.
	 *
	 * @param array $overrides Value overrides.
	 * @return array
	 */
	protected function payment_entity( array $overrides = [] ) {
		return array_merge(
			[
				'id'     => 'pay_TEST123',
				'status' => 'captured',
				'amount' => 25050,
				'notes'  => [ 'wc_order_id' => '123' ],
			],
			$overrides
		);
	}

	/**
	 * A complete capture_payment scenario.
	 *
	 * @param array $overrides Top-level scenario overrides.
	 * @return array
	 */
	protected function capture_scenario( array $overrides = [] ) {
		$scenario = [
			'settings' => $this->default_settings(),
			'orders'   => [ $this->capture_order_definition() ],
			'get'      => $this->capture_query(),
			'server'   => [ 'REQUEST_METHOD' => 'GET' ],
			'http'     => [ [ 'json' => $this->payment_entity() ] ],
			'call'     => [ 'type' => 'capture_payment' ],
		];

		foreach ( $overrides as $key => $value ) {
			$scenario[ $key ] = $value;
		}

		return $scenario;
	}

	/**
	 * Assert a scenario result reports the order as paid.
	 *
	 * @param array $result Scenario result.
	 * @param int   $id     Order id.
	 * @return void
	 */
	protected function assert_order_paid( array $result, $id = 123 ) {
		$order = $result['orders'][ $id ];
		$this->assertSame( [ 'pay_TEST123' ], $order['payment_complete_calls'], 'payment_complete() should have been called once.' );
		$this->assertSame( 'processing', $order['status'] );
		$this->assertSame( 'pay_TEST123', $order['transaction_id'] );
	}

	/**
	 * Assert a scenario result reports the order untouched by payment handling.
	 *
	 * @param array  $result Scenario result.
	 * @param int    $id     Order id.
	 * @param string $status Expected status.
	 * @return void
	 */
	protected function assert_order_not_paid( array $result, $id = 123, $status = 'pending' ) {
		$order = $result['orders'][ $id ];
		$this->assertSame( [], $order['payment_complete_calls'], 'payment_complete() must not be called.' );
		$this->assertSame( $status, $order['status'] );
		$this->assertSame( '', $order['transaction_id'] );
	}
}
