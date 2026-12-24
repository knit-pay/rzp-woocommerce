<?php
/**
 * auto_enable_webhook(): registers the webhook with Razorpay for the current event list.
 *
 * Covers the events list (RZP-03: payment.captured, refund.created, payment_link.paid),
 * the POST/PUT decision, the generated secret being stored only after a successful
 * registration, webhook_events_version, and the silent/non-silent notice behaviour.
 *
 * @author  KnitPay
 * @package rzp-woocommerce
 */

class AutoEnableWebhookTest extends RzpwcTestCase {

	/**
	 * The Razorpay webhook URL used by the tests.
	 */
	const WEBHOOK_URL = 'http://8.8.8.8/wc-api/rzp-webhook/';

	/**
	 * Run auto_enable_webhook() and capture anything it prints.
	 *
	 * @param RZP_WC_Payment_Gateway $gateway Gateway.
	 * @param bool                   $silent  Silent flag.
	 * @return string Printed output.
	 */
	private function run_auto_enable( $gateway, $silent = true ) {
		ob_start();
		try {
			$gateway->auto_enable_webhook( $silent );
		} finally {
			$output = ob_get_clean();
		}
		return $output;
	}

	/**
	 * A successful registration posts the full event list.
	 *
	 * @return void
	 */
	public function test_registration_posts_the_current_event_list() {
		$gateway = $this->make_gateway();
		Rzpwc_Test_State::queue_http(
			[
				[ 'json' => [ 'items' => [] ] ],
				[ 'json' => [ 'id' => 'wh_new' ] ],
			]
		);

		$this->run_auto_enable( $gateway );

		$this->assertCount( 2, Rzpwc_Test_State::$http_requests );

		$list = Rzpwc_Test_State::$http_requests[0];
		$this->assertSame( 'GET', $list['method'] );
		$this->assertSame( 'https://api.razorpay.com/v1/webhooks/', $list['url'] );

		$create = Rzpwc_Test_State::$http_requests[1];
		$this->assertSame( 'POST', $create['method'] );
		$this->assertSame( 'https://api.razorpay.com/v1/webhooks/', $create['url'] );

		$body = json_decode( $create['body'], true );

		$this->assertSame(
			[
				'payment.captured'  => true,
				'refund.created'    => true,
				'payment_link.paid' => true,
			],
			$body['events']
		);
		$this->assertSame( self::WEBHOOK_URL, $body['url'] );
		$this->assertSame( true, $body['active'] );
		$this->assertSame( 'whsec_test_secret', $body['secret'] );
	}

	/**
	 * An existing webhook for the same URL is updated, not duplicated.
	 *
	 * @return void
	 */
	public function test_existing_webhook_is_updated_with_put() {
		$gateway = $this->make_gateway();
		Rzpwc_Test_State::queue_http(
			[
				[
					'json' => [
						'items' => [
							[
								'id'  => 'wh_42',
								'url' => self::WEBHOOK_URL,
							],
						],
					],
				],
				[ 'json' => [ 'id' => 'wh_42' ] ],
			]
		);

		$this->run_auto_enable( $gateway );

		$update = Rzpwc_Test_State::$http_requests[1];
		$this->assertSame( 'PUT', $update['method'] );
		$this->assertSame( 'https://api.razorpay.com/v1/webhooks/wh_42', $update['url'] );
	}

	/**
	 * A webhook registered for another URL does not stop a new one being created.
	 *
	 * @return void
	 */
	public function test_webhook_for_another_url_is_not_reused() {
		$gateway = $this->make_gateway();
		Rzpwc_Test_State::queue_http(
			[
				[
					'json' => [
						'items' => [
							[
								'id'  => 'wh_42',
								'url' => 'https://other.example.org/wc-api/rzp-webhook/',
							],
						],
					],
				],
				[ 'json' => [ 'id' => 'wh_new' ] ],
			]
		);

		$this->run_auto_enable( $gateway );

		$this->assertSame( 'POST', Rzpwc_Test_State::$http_requests[1]['method'] );
	}

	/**
	 * A generated secret is stored only after the webhook was created, together with
	 * the events version.
	 *
	 * @return void
	 */
	public function test_generated_secret_and_events_version_are_stored_after_success() {
		$gateway = $this->make_gateway( [ 'webhook_secret' => '' ] );
		Rzpwc_Test_State::queue_http(
			[
				[ 'json' => [ 'items' => [] ] ],
				[ 'json' => [ 'id' => 'wh_new' ] ],
			]
		);

		$output = $this->run_auto_enable( $gateway );

		$body   = json_decode( Rzpwc_Test_State::$http_requests[1]['body'], true );
		$secret = $body['secret'];
		$this->assertSame( 32, strlen( $secret ) );

		$settings = get_option( 'woocommerce_wc-razorpay_settings' );
		$this->assertSame( $secret, $settings['webhook_secret'] );
		$this->assertSame( RZPWC::WEBHOOK_EVENTS_VERSION, $settings['webhook_events_version'] );
		$this->assertSame( '', $output );
	}

	/**
	 * When registration fails the generated secret is not stored and the events
	 * version is not set; the silent call prints nothing.
	 *
	 * @return void
	 */
	public function test_failed_registration_does_not_store_secret_or_version() {
		$gateway = $this->make_gateway( [ 'webhook_secret' => '' ] );
		Rzpwc_Test_State::queue_http(
			[
				[ 'json' => [ 'items' => [] ] ],
				[
					'wp_error' => [
						'code'    => 'http_request_failed',
						'message' => 'cURL error 28',
					],
				],
			]
		);

		$output = $this->run_auto_enable( $gateway, true );

		$settings = get_option( 'woocommerce_wc-razorpay_settings' );
		$this->assertSame( '', $settings['webhook_secret'] );
		$this->assertArrayNotHasKey( 'webhook_events_version', $settings );
		$this->assertSame( '', $output );
	}

	/**
	 * A non-silent failure prints the registration error notice.
	 *
	 * @return void
	 */
	public function test_non_silent_failure_prints_the_registration_notice() {
		$gateway = $this->make_gateway();
		Rzpwc_Test_State::queue_http(
			[
				[ 'json' => [ 'items' => [] ] ],
				[
					'wp_error' => [
						'code'    => 'http_request_failed',
						'message' => 'cURL error 28',
					],
				],
			]
		);

		$output = $this->run_auto_enable( $gateway, false );

		$this->assertStringContainsString( 'Could not register the Razorpay webhook automatically.', $output );
	}

	/**
	 * A site without a public address cannot receive webhooks: the option is switched
	 * off and nothing is sent to Razorpay.
	 *
	 * @return void
	 */
	public function test_local_site_disables_the_webhook_option_without_an_api_call() {
		update_option( 'home', 'http://127.0.0.1' );
		$gateway = $this->make_gateway();

		$output = $this->run_auto_enable( $gateway, false );

		$this->assertSame( [], Rzpwc_Test_State::$http_requests );
		$this->assertSame( 'no', get_option( 'woocommerce_wc-razorpay_settings' )['webhook_enabled'] );
		$this->assertStringContainsString( 'Could not enable webhook for localhost.', $output );
	}

	/**
	 * The silent call does not print the localhost notice either.
	 *
	 * @return void
	 */
	public function test_silent_local_site_prints_nothing() {
		update_option( 'home', 'http://127.0.0.1' );
		$gateway = $this->make_gateway();

		$output = $this->run_auto_enable( $gateway, true );

		$this->assertSame( '', $output );
		$this->assertSame( 'no', get_option( 'woocommerce_wc-razorpay_settings' )['webhook_enabled'] );
	}

	/**
	 * Turning the webhook off deactivates the existing registration.
	 *
	 * @return void
	 */
	public function test_disabled_webhook_is_deactivated_on_razorpay() {
		$gateway = $this->make_gateway( [ 'webhook_enabled' => 'no' ] );
		Rzpwc_Test_State::queue_http(
			[
				[
					'json' => [
						'items' => [
							[
								'id'  => 'wh_42',
								'url' => self::WEBHOOK_URL,
							],
						],
					],
				],
				[ 'json' => [ 'id' => 'wh_42' ] ],
			]
		);

		$this->run_auto_enable( $gateway );

		$update = Rzpwc_Test_State::$http_requests[1];
		$this->assertSame( 'PUT', $update['method'] );

		$body = json_decode( $update['body'], true );
		$this->assertSame( false, $body['active'] );

		$settings = get_option( 'woocommerce_wc-razorpay_settings' );
		$this->assertArrayNotHasKey( 'webhook_events_version', $settings );
	}

	/**
	 * Nothing to deactivate when the option is off and no webhook exists.
	 *
	 * @return void
	 */
	public function test_disabled_webhook_without_registration_makes_no_api_call() {
		$gateway = $this->make_gateway( [ 'webhook_enabled' => 'no' ] );
		Rzpwc_Test_State::queue_http( [ [ 'json' => [ 'items' => [] ] ] ] );

		$this->run_auto_enable( $gateway );

		$this->assertCount( 1, Rzpwc_Test_State::$http_requests );
		$this->assertSame( 'GET', Rzpwc_Test_State::$http_requests[0]['method'] );
	}

	/**
	 * A disabled webhook with no stored secret has nothing to do.
	 *
	 * @return void
	 */
	public function test_disabled_webhook_without_secret_makes_no_api_call() {
		$gateway = $this->make_gateway(
			[
				'webhook_enabled' => 'no',
				'webhook_secret'  => '',
			]
		);

		$this->run_auto_enable( $gateway );

		$this->assertSame( [], Rzpwc_Test_State::$http_requests );
	}
}
