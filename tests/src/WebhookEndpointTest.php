<?php
/**
 * The webhook endpoint: /wc-api/rzp-webhook/ -> process_webhook().
 *
 * process_webhook() reads php://input and ends in exit(), so each case runs through
 * php-cgi in a subprocess with the raw body on stdin, exactly as a POST arrives.
 * Covers the HMAC check (hash_equals), the event switch (RZP-03: payment.captured and
 * payment_link.paid only; payment.authorized dropped) and the refund event.
 *
 * @package rzp-woocommerce
 */

class WebhookEndpointTest extends RzpwcTestCase {

	/**
	 * The endpoint is hooked where WooCommerce expects it.
	 *
	 * @return void
	 */
	public function test_webhook_hook_is_registered() {
		$gateway = $this->make_gateway();

		$this->assertNotFalse( has_action( 'woocommerce_api_rzp-webhook', [ $gateway, 'process_webhook' ] ) );
	}

	/**
	 * payment.captured with a valid signature marks the order paid.
	 *
	 * @return void
	 */
	public function test_payment_captured_event_with_valid_signature_marks_order_paid() {
		$result = $this->post_webhook( $this->payment_event( 'payment.captured' ) );

		$this->assertSame( [ 'pay_WH1' ], $result['orders'][123]['payment_complete_calls'] );
		$this->assertSame( 'processing', $result['orders'][123]['status'] );
	}

	/**
	 * payment_link.paid with a valid signature marks the order paid.
	 *
	 * @return void
	 */
	public function test_payment_link_paid_event_with_valid_signature_marks_order_paid() {
		$result = $this->post_webhook( $this->payment_event( 'payment_link.paid' ) );

		$this->assertSame( [ 'pay_WH1' ], $result['orders'][123]['payment_complete_calls'] );
		$this->assertSame( 'processing', $result['orders'][123]['status'] );
	}

	/**
	 * RZP-03: payment.authorized is not a handled event, even when the payment entity
	 * already reports status captured.
	 *
	 * @return void
	 */
	public function test_payment_authorized_event_is_not_handled() {
		$result = $this->post_webhook( $this->payment_event( 'payment.authorized' ) );

		$this->assertSame( [], $result['orders'][123]['payment_complete_calls'] );
		$this->assertSame( 'pending', $result['orders'][123]['status'] );
	}

	/**
	 * RZP-03: a payment entity that is only authorised does not complete the order.
	 *
	 * @return void
	 */
	public function test_payment_captured_event_with_authorized_entity_is_ignored() {
		$result = $this->post_webhook(
			$this->payment_event( 'payment.captured', [ 'status' => 'authorized' ] )
		);

		$this->assertSame( [], $result['orders'][123]['payment_complete_calls'] );
		$this->assertSame( 'pending', $result['orders'][123]['status'] );
	}

	/**
	 * A signature that does not match the payload is rejected.
	 *
	 * @return void
	 */
	public function test_invalid_signature_is_rejected() {
		$result = $this->post_webhook( $this->payment_event( 'payment.captured' ), 'not-the-right-signature' );

		$this->assertSame( [], $result['orders'][123]['payment_complete_calls'] );
		$this->assertSame( 'pending', $result['orders'][123]['status'] );
	}

	/**
	 * A signature computed with a different secret is rejected.
	 *
	 * @return void
	 */
	public function test_signature_from_another_secret_is_rejected() {
		$body = $this->payment_event( 'payment.captured' );
		$result = $this->post_webhook( $body, hash_hmac( 'sha256', $body, 'some_other_secret' ) );

		$this->assertSame( [], $result['orders'][123]['payment_complete_calls'] );
	}

	/**
	 * A payload with no signature header is rejected.
	 *
	 * @return void
	 */
	public function test_missing_signature_is_rejected() {
		$result = $this->post_webhook( $this->payment_event( 'payment.captured' ), null );

		$this->assertSame( [], $result['orders'][123]['payment_complete_calls'] );
		$this->assertSame( 'pending', $result['orders'][123]['status'] );
	}

	/**
	 * refund.created creates the refund for the order.
	 *
	 * @return void
	 */
	public function test_refund_created_event_records_a_refund() {
		$result = $this->post_webhook(
			$this->refund_event(),
			'auto',
			null,
			$this->capture_order_definition( [ 'status' => 'processing' ] )
		);

		$this->assertCount( 1, $result['refund_calls'] );
		$this->assertSame( 250.5, $result['refund_calls'][0]['amount'] );
		$this->assertSame( 'rfnd_WH1', $result['refund_calls'][0]['refund_id'] );
		$this->assertStringContainsString( 'rfnd_WH1', $result['orders'][123]['meta']['_rzp_refund_ids'] );
	}

	/**
	 * An event the plugin does not subscribe to is ignored.
	 *
	 * @return void
	 */
	public function test_unknown_event_is_ignored() {
		$result = $this->post_webhook( $this->payment_event( 'order.paid' ) );

		$this->assertSame( [], $result['orders'][123]['payment_complete_calls'] );
		$this->assertSame( [], $result['refund_calls'] );
	}

	/**
	 * With the webhook disabled the payload is not acted on.
	 *
	 * @return void
	 */
	public function test_webhook_disabled_ignores_the_event() {
		$settings                    = $this->default_settings();
		$settings['webhook_enabled'] = 'no';

		$result = $this->post_webhook( $this->payment_event( 'payment.captured' ), null, $settings );

		$this->assertSame( [], $result['orders'][123]['payment_complete_calls'] );
		$this->assertSame( 'pending', $result['orders'][123]['status'] );
	}

	/**
	 * A payment.captured payload without notes is ignored.
	 *
	 * @return void
	 */
	public function test_payment_captured_event_without_notes_is_ignored() {
		$result = $this->post_webhook( $this->payment_event( 'payment.captured', [ 'notes' => [] ] ) );

		$this->assertSame( [], $result['orders'][123]['payment_complete_calls'] );
		$this->assertSame( 'pending', $result['orders'][123]['status'] );
	}

	/**
	 * A webhook body over the 1 MB cap is ignored before it is decoded.
	 *
	 * @return void
	 */
	public function test_oversized_body_is_ignored() {
		$body = $this->payment_event(
			'payment.captured',
			[ 'notes' => [ 'wc_order_id' => '123', 'pad' => str_repeat( 'a', 1048576 ) ] ]
		);
		$this->assertGreaterThan( 1048576, strlen( $body ) );

		$result = $this->post_webhook( $body );

		$this->assertSame( [], $result['orders'][123]['payment_complete_calls'] );
		$this->assertSame( 'pending', $result['orders'][123]['status'] );
	}

	/**
	 * POST a webhook body to the endpoint and return the recorded state.
	 *
	 * @param string      $body             Raw request body.
	 * @param string|null $signature        Signature header; null omits the header; 'auto' derives it.
	 * @param array|null  $settings         Gateway settings override.
	 * @param array|null  $order_definition Order definition override.
	 * @return array
	 */
	private function post_webhook( $body, $signature = 'auto', $settings = null, $order_definition = null ) {
		$settings = null === $settings ? $this->default_settings() : $settings;
		$order    = null === $order_definition ? $this->capture_order_definition() : $order_definition;

		if ( 'auto' === $signature ) {
			$signature = hash_hmac( 'sha256', $body, $settings['webhook_secret'] );
		}

		$server = [ 'REQUEST_METHOD' => 'POST' ];
		if ( null !== $signature ) {
			$server['HTTP_X_RAZORPAY_SIGNATURE'] = $signature;
		}

		return $this->run_scenario(
			[
				'settings' => $settings,
				'orders'   => [ $order ],
				'server'   => $server,
				'raw_body' => $body,
				'call'     => [ 'type' => 'process_webhook' ],
			],
			'cgi'
		);
	}

	/**
	 * A payment webhook body.
	 *
	 * @param string $event            Event name.
	 * @param array  $entity_overrides Payment entity overrides.
	 * @return string
	 */
	private function payment_event( $event, array $entity_overrides = [] ) {
		$entity = array_merge(
			[
				'id'     => 'pay_WH1',
				'status' => 'captured',
				'notes'  => [ 'wc_order_id' => '123' ],
			],
			$entity_overrides
		);

		return wp_json_encode(
			[
				'event'   => $event,
				'payload' => [ 'payment' => [ 'entity' => $entity ] ],
			]
		);
	}

	/**
	 * A refund.created webhook body (25050 paise = 250.50).
	 *
	 * @param int $amount Refund amount in paise.
	 * @return string
	 */
	private function refund_event( $amount = 25050 ) {
		return wp_json_encode(
			[
				'event'   => 'refund.created',
				'payload' => [
					'refund'  => [
						'entity' => [
							'id'         => 'rfnd_WH1',
							'payment_id' => 'pay_WH1',
							'amount'     => $amount,
							'notes'      => [ 'comment' => 'Customer request' ],
						],
					],
					'payment' => [
						'entity' => [ 'notes' => [ 'wc_order_id' => '123' ] ],
					],
				],
			]
		);
	}
}
