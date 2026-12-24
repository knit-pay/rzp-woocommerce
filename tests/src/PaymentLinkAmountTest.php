<?php
/**
 * is_payment_link_amount_valid(): the payment link amount must match the current
 * order total before a payment is applied.
 *
 * @package rzp-woocommerce
 */

class PaymentLinkAmountTest extends RzpwcTestCase {

	/**
	 * Build an order with the given meta.
	 *
	 * @param array $meta Meta.
	 * @return WC_Order
	 */
	private function order( array $meta = [] ) {
		return new WC_Order(
			[
				'id'    => 123,
				'total' => '250.50',
				'meta'  => $meta,
			]
		);
	}

	/**
	 * A stored amount equal to the order total is valid and needs no API call.
	 *
	 * @return void
	 */
	public function test_matching_stored_amount_is_valid() {
		$gateway = $this->make_gateway();
		$order   = $this->order( [ '_rzp_payment_link_amount' => 25050 ] );

		$valid = $this->call_private( $gateway, 'is_payment_link_amount_valid', [ $order, 'pay_X' ] );

		$this->assertTrue( $valid );
		$this->assertSame( [], Rzpwc_Test_State::$http_requests );
		$this->assertSame( [], $order->notes );
	}

	/**
	 * A stale stored amount is invalid and leaves a review note.
	 *
	 * @return void
	 */
	public function test_different_stored_amount_is_invalid_and_adds_a_review_note() {
		$gateway = $this->make_gateway();
		$order   = $this->order( [ '_rzp_payment_link_amount' => 10000 ] );

		$valid = $this->call_private( $gateway, 'is_payment_link_amount_valid', [ $order, 'pay_X' ] );

		$this->assertFalse( $valid );
		$this->assertSame( [], Rzpwc_Test_State::$http_requests );
		$this->assertCount( 1, $order->notes );
		$this->assertStringContainsString( 'does not match the current order amount', $order->notes[0] );
		$this->assertStringContainsString( 'pay_X', $order->notes[0] );
	}

	/**
	 * With neither a recorded amount nor a link id there is nothing to compare.
	 *
	 * @return void
	 */
	public function test_no_stored_amount_and_no_link_id_cannot_be_verified() {
		$gateway = $this->make_gateway();
		$order   = $this->order();

		$valid = $this->call_private( $gateway, 'is_payment_link_amount_valid', [ $order, 'pay_X' ] );

		$this->assertTrue( $valid );
		$this->assertSame( [], Rzpwc_Test_State::$http_requests );
	}

	/**
	 * A legacy link without a stored amount is fetched once and compared.
	 *
	 * @return void
	 */
	public function test_missing_stored_amount_fetches_the_link_amount() {
		$gateway = $this->make_gateway();
		$order   = $this->order( [ '_rzp_invoice_id' => 'plink_TEST123' ] );
		Rzpwc_Test_State::queue_http( [
			[
				'json' => [
					'id'     => 'plink_TEST123',
					'amount' => 25050,
				],
			],
		] );

		$valid = $this->call_private( $gateway, 'is_payment_link_amount_valid', [ $order, 'pay_X' ] );

		$this->assertTrue( $valid );
		$this->assertCount( 1, Rzpwc_Test_State::$http_requests );
		$this->assertSame( 'GET', Rzpwc_Test_State::$http_requests[0]['method'] );
		$this->assertStringContainsString( 'payment_links/plink_TEST123', Rzpwc_Test_State::$http_requests[0]['url'] );
	}

	/**
	 * A fetched link amount that differs from the order total is invalid.
	 *
	 * @return void
	 */
	public function test_fetched_link_amount_mismatch_is_invalid() {
		$gateway = $this->make_gateway();
		$order   = $this->order( [ '_rzp_invoice_id' => 'plink_TEST123' ] );
		Rzpwc_Test_State::queue_http( [
			[
				'json' => [
					'id'     => 'plink_TEST123',
					'amount' => 19900,
				],
			],
		] );

		$valid = $this->call_private( $gateway, 'is_payment_link_amount_valid', [ $order, 'pay_X' ] );

		$this->assertFalse( $valid );
		$this->assertCount( 1, $order->notes );
		$this->assertStringContainsString( 'does not match the current order amount', $order->notes[0] );
	}

	/**
	 * When the link cannot be fetched the payment is held for review.
	 *
	 * @return void
	 */
	public function test_link_fetch_failure_is_invalid() {
		$gateway = $this->make_gateway();
		$order   = $this->order( [ '_rzp_invoice_id' => 'plink_TEST123' ] );
		Rzpwc_Test_State::queue_http(
			[
				[
					'wp_error' => [
						'code'    => 'http_request_failed',
						'message' => 'cURL error 28',
					],
				],
			]
		);

		$valid = $this->call_private( $gateway, 'is_payment_link_amount_valid', [ $order, 'pay_X' ] );

		$this->assertFalse( $valid );
		$this->assertStringContainsString( 'does not match the current order amount', $order->notes[0] );
	}

	/**
	 * With gateway fees collected from the customer, the expected link amount is
	 * grossed up (250.50 -> 25655 paise).
	 *
	 * @return void
	 */
	public function test_expected_amount_includes_the_gateway_fee() {
		$gateway = $this->make_gateway( [ 'gateway_fee' => 'yes' ] );

		$valid = $this->call_private(
			$gateway,
			'is_payment_link_amount_valid',
			[ $this->order( [ '_rzp_payment_link_amount' => 25655 ] ), 'pay_X' ]
		);
		$this->assertTrue( $valid );

		$stale = $this->call_private(
			$gateway,
			'is_payment_link_amount_valid',
			[ $this->order( [ '_rzp_payment_link_amount' => 25050 ] ), 'pay_X' ]
		);
		$this->assertFalse( $stale );
	}
}
