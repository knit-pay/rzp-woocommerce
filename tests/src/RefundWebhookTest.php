<?php
/**
 * webhook_refund_order(): the refund.created handler.
 *
 * Covers RZP-04 (a WP_Error from wc_create_refund is not recorded as a refund, a note
 * is added; the recorded amount is capped at the remaining refundable amount and the
 * actual Razorpay amount is noted) and RZP-05 (paise are converted to a decimal amount
 * with round(), not truncated with (int)).
 *
 * webhook_refund_order() ends in exit(), so it runs in a subprocess.
 *
 * @package rzp-woocommerce
 */

class RefundWebhookTest extends RzpwcTestCase {

	/**
	 * RZP-05: 25050 paise must be recorded as 250.5, not 250.
	 *
	 * @return void
	 */
	public function test_paise_amount_is_converted_to_decimals() {
		$result = $this->run_scenario( $this->refund_scenario( 25050 ) );

		$this->assertCount( 1, $result['refund_calls'] );
		$this->assertSame( 250.5, $result['refund_calls'][0]['amount'] );
	}

	/**
	 * A refund within the order total is recorded as-is, without a cap note.
	 *
	 * @return void
	 */
	public function test_refund_within_order_total_is_recorded_without_a_cap_note() {
		$result = $this->run_scenario( $this->refund_scenario( 25050 ) );
		$order  = $result['orders'][123];

		$this->assertSame( 'rfnd_A', $order['meta']['_rzp_refund_id'] );
		$this->assertStringContainsString( 'rfnd_A', $order['meta']['_rzp_refund_ids'] );
		$this->assert_order_note_contains( $order, 'Order amount is refunded.' );

		foreach ( $order['notes'] as $note ) {
			$this->assertStringNotContainsString( 'capped at the order total', $note );
		}
	}

	/**
	 * RZP-04b: a refund larger than the remaining refundable amount is capped, and the
	 * actual Razorpay amount is noted.
	 *
	 * @return void
	 */
	public function test_refund_is_capped_at_remaining_refundable_amount() {
		// Order total 250.50; Razorpay refunded 300.00 (e.g. gateway fee was collected).
		$result = $this->run_scenario( $this->refund_scenario( 30000 ) );
		$order  = $result['orders'][123];

		$this->assertCount( 1, $result['refund_calls'] );
		$this->assertSame( 250.5, $result['refund_calls'][0]['amount'] );
		$this->assert_order_note_contains( $order, 'capped at the order total' );
		$this->assert_order_note_contains( $order, '₹300.00' );
		$this->assert_order_note_contains( $order, '₹250.50' );
	}

	/**
	 * The cap uses the remaining refundable amount, not the order total.
	 *
	 * @return void
	 */
	public function test_cap_uses_remaining_refundable_amount() {
		$result = $this->run_scenario(
			$this->refund_scenario(
				30000,
				[ 'remaining_refund_amount' => 40.0 ]
			)
		);

		$this->assertEqualsWithDelta( 40.0, $result['refund_calls'][0]['amount'], 0.0001 );
		$this->assert_order_note_contains( $result['orders'][123], 'capped at the order total' );
	}

	/**
	 * RZP-04: when WooCommerce refuses the refund, the refund id is not stored.
	 *
	 * @return void
	 */
	public function test_wp_error_from_wc_create_refund_adds_note_and_does_not_record_refund_id() {
		$result = $this->run_scenario(
			$this->refund_scenario(
				25050,
				[],
				[ 'wp_error' => 'Refund amount is greater than the order total.' ]
			)
		);
		$order  = $result['orders'][123];

		$this->assertCount( 1, $result['refund_calls'] );
		$this->assertArrayNotHasKey( '_rzp_refund_id', $order['meta'] );
		$this->assertArrayNotHasKey( '_rzp_refund_ids', $order['meta'] );
		$this->assert_order_note_contains( $order, 'could not be recorded in WooCommerce' );
		$this->assert_order_note_contains( $order, 'Refund amount is greater than the order total.' );

		foreach ( $order['notes'] as $note ) {
			$this->assertStringNotContainsString( 'Order amount is refunded.', $note );
		}
	}

	/**
	 * The refund payload carries the refund id, the reason and WooCommerce's own
	 * flags (no payment gateway call, restock items).
	 *
	 * @return void
	 */
	public function test_refund_payload_passed_to_wc_create_refund() {
		$result = $this->run_scenario( $this->refund_scenario( 25050 ) );
		$call   = $result['refund_calls'][0];

		$this->assertSame( 123, $call['order_id'] );
		$this->assertSame( 'rfnd_A', $call['refund_id'] );
		$this->assertSame( 'Customer request', $call['reason'] );
		$this->assertSame( false, $call['refund_payment'] );
		$this->assertSame( true, $call['restock_items'] );
		$this->assertSame( [], $call['line_items'] );
	}

	/**
	 * A refund id that was already recorded is ignored.
	 *
	 * @return void
	 */
	public function test_duplicate_refund_event_is_ignored() {
		$result = $this->run_scenario(
			$this->refund_scenario(
				25050,
				[ 'meta' => [ '_rzp_refund_ids' => maybe_serialize( [ 'rfnd_A' ] ) ] ]
			)
		);

		$this->assertSame( [], $result['refund_calls'] );
	}

	/**
	 * An order that is still awaiting payment is not refunded from a webhook.
	 *
	 * @return void
	 */
	public function test_refund_is_ignored_while_the_order_still_needs_payment() {
		$result = $this->run_scenario(
			$this->refund_scenario( 25050, [ 'status' => 'pending' ] )
		);

		$this->assertSame( [], $result['refund_calls'] );
		$this->assertSame( [], $result['orders'][123]['notes'] );
	}

	/**
	 * An order that is already marked refunded is not refunded again.
	 *
	 * @return void
	 */
	public function test_refund_is_ignored_for_an_already_refunded_order() {
		$result = $this->run_scenario(
			$this->refund_scenario( 25050, [ 'status' => 'refunded' ] )
		);

		$this->assertSame( [], $result['refund_calls'] );
	}

	/**
	 * A refund event for an order that does not exist does nothing.
	 *
	 * @return void
	 */
	public function test_refund_for_unknown_order_does_nothing() {
		$result = $this->run_scenario( $this->refund_scenario( 25050, [], null, 999 ) );

		$this->assertSame( [], $result['refund_calls'] );
	}

	/**
	 * Build a webhook_refund_order scenario.
	 *
	 * @param int      $amount_paise     Razorpay refund amount in paise.
	 * @param array    $order_overrides  Order definition overrides.
	 * @param mixed    $refund_result    wc_create_refund result override.
	 * @param int|null $payload_order_id Order id sent in the payment notes (defaults to the order's).
	 * @return array
	 */
	private function refund_scenario( $amount_paise, array $order_overrides = [], $refund_result = null, $payload_order_id = null ) {
		$order_definition = $this->capture_order_definition(
			array_merge( [ 'status' => 'processing' ], $order_overrides )
		);

		$payload_order_id = null === $payload_order_id ? $order_definition['id'] : $payload_order_id;

		$scenario = [
			'settings' => $this->default_settings(),
			'orders'   => [ $order_definition ],
			'call'     => [
				'type' => 'webhook_refund_order',
				'data' => $this->refund_data( $amount_paise, $payload_order_id ),
			],
		];

		if ( null !== $refund_result ) {
			$scenario['refund_result'] = $refund_result;
		}

		return $scenario;
	}

	/**
	 * A refund.created payload as Razorpay sends it.
	 *
	 * @param int $amount_paise Amount in paise.
	 * @param int $order_id     WooCommerce order id in the payment notes.
	 * @return array
	 */
	private function refund_data( $amount_paise, $order_id ) {
		return [
			'event'   => 'refund.created',
			'payload' => [
				'refund'  => [
					'entity' => [
						'id'         => 'rfnd_A',
						'payment_id' => 'pay_TEST123',
						'amount'     => $amount_paise,
						'notes'      => [ 'comment' => 'Customer request' ],
					],
				],
				'payment' => [
					'entity' => [
						'id'    => 'pay_TEST123',
						'notes' => [ 'wc_order_id' => (string) $order_id ],
					],
				],
			],
		];
	}
}
