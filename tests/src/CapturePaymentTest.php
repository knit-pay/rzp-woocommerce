<?php
/**
 * capture_payment() (the /wc-api/rzp-payment callback).
 *
 * Covers RZP-02 (API error only fails orders that are still awaiting payment with this
 * gateway), RZP-03 (callback accepts 'captured' only), the payment-id reuse guard,
 * the payment-link amount check and the legacy-link amount lookup.
 *
 * @package rzp-woocommerce
 */

class CapturePaymentTest extends RzpwcTestCase {

	/**
	 * A captured payment completes the order.
	 *
	 * @return void
	 */
	public function test_captured_payment_marks_the_order_paid() {
		$result = $this->run_scenario( $this->capture_scenario() );

		$this->assert_order_paid( $result );
		$this->assertSame( [ 123 ], $result['stock_reductions'] );
		$this->assert_order_note_contains( $result['orders'][123], 'Payment is Successful against this order.' );
		$this->assertArrayNotHasKey( '_rzp_payment_url', $result['orders'][123]['meta'] );
		$this->assertSame( 'http://8.8.8.8/checkout/order-received/123/', $result['redirects'][0] );
	}

	/**
	 * RZP-03: an authorised (not yet captured) payment must not complete the order.
	 *
	 * @return void
	 */
	public function test_authorized_payment_does_not_complete_the_order() {
		$result = $this->run_scenario(
			$this->capture_scenario(
				[
					'http' => [ [ 'json' => $this->payment_entity( [ 'status' => 'authorized' ] ) ] ],
				]
			)
		);

		$this->assert_order_not_paid( $result );
		$this->assertSame( [], $result['stock_reductions'] );
		$this->assertSame( 'http://8.8.8.8/checkout/order-received/123/', $result['redirects'][0] );
	}

	/**
	 * A failed payment at Razorpay does not complete the order.
	 *
	 * @return void
	 */
	public function test_failed_payment_status_does_not_complete_the_order() {
		$result = $this->run_scenario(
			$this->capture_scenario(
				[
					'http' => [ [ 'json' => $this->payment_entity( [ 'status' => 'failed' ] ) ] ],
				]
			)
		);

		$this->assert_order_not_paid( $result );
	}

	/**
	 * RZP-02: an API error fails the order while it is still awaiting payment.
	 *
	 * @return void
	 */
	public function test_api_error_fails_order_awaiting_payment_with_this_gateway() {
		$result = $this->run_scenario(
			$this->capture_scenario(
				[
					'http' => [
						[
							'wp_error' => [
								'code'    => 'http_request_failed',
								'message' => 'cURL error 28: Operation timed out',
							],
						],
					],
				]
			)
		);

		$this->assert_order_not_paid( $result, 123, 'failed' );
		$this->assertSame( [ 'failed' ], $result['orders'][123]['status_updates'] );
	}

	/**
	 * RZP-02: an API error must not fail an order that was paid with another gateway.
	 *
	 * @return void
	 */
	public function test_api_error_does_not_fail_order_paid_with_another_gateway() {
		$result = $this->run_scenario(
			$this->capture_scenario(
				[
					'orders' => [ $this->capture_order_definition( [ 'payment_method' => 'cod' ] ) ],
					'http'   => [
						[
							'wp_error' => [
								'code'    => 'http_request_failed',
								'message' => 'cURL error 28: Operation timed out',
							],
						],
					],
				]
			)
		);

		$this->assert_order_not_paid( $result, 123, 'pending' );
		$this->assertSame( [], $result['orders'][123]['status_updates'] );
	}

	/**
	 * RZP-02: an API error must not fail an order that no longer needs payment.
	 *
	 * @return void
	 */
	public function test_api_error_does_not_fail_order_that_no_longer_needs_payment() {
		$result = $this->run_scenario(
			$this->capture_scenario(
				[
					'orders' => [ $this->capture_order_definition( [ 'status' => 'processing' ] ) ],
					'http'   => [
						[
							'wp_error' => [
								'code'    => 'http_request_failed',
								'message' => 'cURL error 28: Operation timed out',
							],
						],
					],
				]
			)
		);

		$this->assert_order_not_paid( $result, 123, 'processing' );
		$this->assertSame( [], $result['orders'][123]['status_updates'] );
	}

	/**
	 * A payment id already stored on another order is rejected.
	 *
	 * @return void
	 */
	public function test_payment_id_already_used_on_another_order_fails_this_order() {
		$result = $this->run_scenario(
			$this->capture_scenario( [ 'orders_query' => [ 55 ] ] )
		);

		$this->assert_order_not_paid( $result, 123, 'failed' );
		$this->assertSame( [ 'failed' ], $result['orders'][123]['status_updates'] );
	}

	/**
	 * A payment against a payment link whose amount is stale is held for manual review.
	 *
	 * @return void
	 */
	public function test_stale_link_amount_adds_review_note_and_does_not_complete() {
		$result = $this->run_scenario(
			$this->capture_scenario(
				[
					'orders' => [
						$this->capture_order_definition(
							[
								'meta' => [
									'_rzp_payment_link_amount' => 10000,
									'_rzp_invoice_id' => 'plink_TEST123',
								],
							]
						),
					],
				]
			)
		);

		$this->assert_order_not_paid( $result );
		$this->assertSame( [], $result['http_requests'], 'The payment must not be fetched when the link amount is stale.' );
		$this->assert_order_note_contains( $result['orders'][123], 'does not match the current order amount' );
	}

	/**
	 * A payment made through a different payment link than the stored one is held for review.
	 *
	 * @return void
	 */
	public function test_payment_through_a_different_link_is_held_for_review() {
		$result = $this->run_scenario(
			$this->capture_scenario(
				[
					'orders' => [
						$this->capture_order_definition(
							[
								'meta' => [
									'_rzp_payment_link_amount' => 25050,
									'_rzp_invoice_id' => 'plink_OTHER',
								],
							]
						),
					],
				]
			)
		);

		$this->assert_order_not_paid( $result );
		$this->assertSame( [], $result['http_requests'] );
		$this->assert_order_note_contains( $result['orders'][123], 'different payment link' );
	}

	/**
	 * Legacy link without a recorded amount: the link amount is fetched from Razorpay
	 * before the payment is processed.
	 *
	 * @return void
	 */
	public function test_legacy_link_without_recorded_amount_fetches_link_amount_then_payment() {
		$result = $this->run_scenario(
			$this->capture_scenario(
				[
					'orders' => [
						$this->capture_order_definition(
							[
								'meta' => [ '_rzp_invoice_id' => 'plink_TEST123' ],
							]
						),
					],
					'http'   => [
						[
							'json' => [
								'id'     => 'plink_TEST123',
								'amount' => 25050,
							],
						],
						[ 'json' => $this->payment_entity() ],
					],
				]
			)
		);

		$this->assert_order_paid( $result );
		$this->assertCount( 2, $result['http_requests'] );
		$this->assertSame( 'GET', $result['http_requests'][0]['method'] );
		$this->assertStringContainsString( 'payment_links/plink_TEST123', $result['http_requests'][0]['url'] );
		$this->assertStringContainsString( 'payments/pay_TEST123', $result['http_requests'][1]['url'] );
	}

	/**
	 * A legacy link whose fetched amount differs from the order total holds the payment.
	 *
	 * @return void
	 */
	public function test_legacy_link_with_different_fetched_amount_adds_review_note() {
		$result = $this->run_scenario(
			$this->capture_scenario(
				[
					'orders' => [
						$this->capture_order_definition(
							[
								'meta' => [ '_rzp_invoice_id' => 'plink_TEST123' ],
							]
						),
					],
					'http'   => [
						[
							'json' => [
								'id'     => 'plink_TEST123',
								'amount' => 19900,
							],
						],
					],
				]
			)
		);

		$this->assert_order_not_paid( $result );
		$this->assertCount( 1, $result['http_requests'] );
		$this->assert_order_note_contains( $result['orders'][123], 'does not match the current order amount' );
	}

	/**
	 * A callback that is not a GET is ignored.
	 *
	 * @return void
	 */
	public function test_non_get_callback_is_ignored() {
		$result = $this->run_scenario(
			$this->capture_scenario( [ 'server' => [ 'REQUEST_METHOD' => 'POST' ] ] )
		);

		$this->assert_order_not_paid( $result );
		$this->assertSame( [], $result['http_requests'] );
	}

	/**
	 * A reference id that belongs to no order stops with the "order can't be found" page.
	 *
	 * @return void
	 */
	public function test_unknown_order_reference_aborts_with_order_not_found() {
		$result = $this->run_scenario(
			$this->capture_scenario(
				[
					'get' => $this->capture_query( [ 'razorpay_payment_link_reference_id' => 'wc_order_UNKNOWN' ] ),
				]
			)
		);

		$this->assertNotNull( $result['exception'] );
		$this->assertStringContainsString( 'found against this payment', $result['exception'] );
		$this->assertSame( [], $result['http_requests'] );
	}

	/**
	 * Payment links created with the gateway fee enabled expect the grossed-up amount.
	 *
	 * @return void
	 */
	public function test_gateway_fee_is_part_of_the_expected_link_amount() {
		// 250.50 grossed up by the 2.36% fee: round( ( 250.50 / 97.64 ) * 100 * 100 ) = 25655 paise.
		$settings                         = $this->default_settings();
		$settings['gateway_fee']          = 'yes';

		$result = $this->run_scenario(
			$this->capture_scenario(
				[
					'settings' => $settings,
					'orders'   => [
						$this->capture_order_definition(
							[
								'meta' => [
									'_rzp_payment_link_amount' => 25655,
									'_rzp_invoice_id' => 'plink_TEST123',
								],
							]
						),
					],
				]
			)
		);

		$this->assert_order_paid( $result );
	}
}
