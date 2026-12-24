<?php
/**
 * RZP-01: the order id returned by wc_get_order_id_by_order_key() (a string from the
 * CPT data store) is compared with the wc_order_id note on the Razorpay payment.
 *
 * @package rzp-woocommerce
 */

class OrderIdComparisonTest extends RzpwcTestCase {

	/**
	 * Before the fix, "123" !== intval( "123" ) rejected every valid payment.
	 *
	 * @return void
	 */
	public function test_string_order_id_from_order_key_lookup_is_accepted() {
		// Default scenario: wc_get_order_id_by_order_key() returns "123" (string),
		// notes.wc_order_id is "123".
		$result = $this->run_scenario( $this->capture_scenario() );

		$this->assert_order_paid( $result );
	}

	/**
	 * Integer note (Razorpay returns the note as stored: an int when the order id was an int).
	 *
	 * @return void
	 */
	public function test_integer_order_id_in_notes_is_accepted() {
		$result = $this->run_scenario(
			$this->capture_scenario(
				[
					'http' => [ [ 'json' => $this->payment_entity( [ 'notes' => [ 'wc_order_id' => 123 ] ] ) ] ],
				]
			)
		);

		$this->assert_order_paid( $result );
	}

	/**
	 * A data store that returns an int works the same way.
	 *
	 * @return void
	 */
	public function test_integer_order_id_lookup_result_is_accepted() {
		$result = $this->run_scenario(
			$this->capture_scenario( [ 'order_id_lookup_returns' => 'int' ] )
		);

		$this->assert_order_paid( $result );
	}

	/**
	 * A payment that belongs to another order is not applied.
	 *
	 * @return void
	 */
	public function test_mismatched_order_id_fails_the_order() {
		$result = $this->run_scenario(
			$this->capture_scenario(
				[
					'http' => [ [ 'json' => $this->payment_entity( [ 'notes' => [ 'wc_order_id' => '999' ] ] ) ] ],
				]
			)
		);

		$this->assert_order_not_paid( $result, 123, 'failed' );
		$this->assertSame( [ 'failed' ], $result['orders'][123]['status_updates'] );
	}

	/**
	 * A note that carries a different order id as a string is also rejected.
	 *
	 * @return void
	 */
	public function test_mismatched_string_order_id_fails_the_order() {
		$result = $this->run_scenario(
			$this->capture_scenario(
				[
					'http' => [ [ 'json' => $this->payment_entity( [ 'notes' => [ 'wc_order_id' => '1234' ] ] ) ] ],
				]
			)
		);

		$this->assert_order_not_paid( $result, 123, 'failed' );
	}

	/**
	 * A payment without a wc_order_id note is not applied to the order.
	 *
	 * @return void
	 */
	public function test_payment_without_notes_fails_the_order() {
		$result = $this->run_scenario(
			$this->capture_scenario(
				[
					'http' => [ [ 'json' => $this->payment_entity( [ 'notes' => [] ] ) ] ],
				]
			)
		);

		$this->assert_order_not_paid( $result, 123, 'failed' );
		$this->assertSame( [ 'failed' ], $result['orders'][123]['status_updates'] );
	}
}
