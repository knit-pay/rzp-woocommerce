<?php
/**
 * RZP-08: order_received_text() guards the missing/invalid order.
 *
 * @package rzp-woocommerce
 */

class OrderReceivedTextTest extends RzpwcTestCase {

	/**
	 * Order received text is replaced for an order paid with this gateway.
	 *
	 * @return void
	 */
	public function test_returns_thank_you_text_for_this_gateway_order() {
		$gateway = $this->make_gateway();
		$order   = new WC_Order(
			[
				'id'             => 101,
				'payment_method' => 'wc-razorpay',
			]
		);

		$this->assertSame( 'Thank you for your Razorpay payment.', $gateway->order_received_text( 'Default text.', $order ) );
	}

	/**
	 * The configured text is escaped.
	 *
	 * @return void
	 */
	public function test_thank_you_text_is_escaped() {
		$gateway = $this->make_gateway( [ 'thank_you' => 'Thanks & <b>bye</b>' ] );
		$order   = new WC_Order(
			[
				'id'             => 102,
				'payment_method' => 'wc-razorpay',
			]
		);

		$this->assertSame( 'Thanks &amp; &lt;b&gt;bye&lt;/b&gt;', $gateway->order_received_text( 'Default text.', $order ) );
	}

	/**
	 * A missing order falls back to the default text instead of fataling.
	 *
	 * @dataProvider provide_non_orders
	 *
	 * @param mixed $order Value that is not a WC_Order.
	 * @return void
	 */
	public function test_returns_default_text_when_order_is_not_an_order_object( $order ) {
		$gateway = $this->make_gateway();

		$this->assertSame( 'Default text.', $gateway->order_received_text( 'Default text.', $order ) );
	}

	/**
	 * Values passed as $order by the template when the order cannot be loaded.
	 *
	 * @return array
	 */
	public function provide_non_orders() {
		return [
			'null'         => [ null ],
			'false'        => [ false ],
			'empty text'   => [ '' ],
			'other object' => [ new stdClass() ],
		];
	}

	/**
	 * An order paid with another gateway keeps the default text.
	 *
	 * @return void
	 */
	public function test_returns_default_text_for_another_gateway() {
		$gateway = $this->make_gateway();
		$order   = new WC_Order(
			[
				'id'             => 103,
				'payment_method' => 'cod',
			]
		);

		$this->assertSame( 'Default text.', $gateway->order_received_text( 'Default text.', $order ) );
	}

	/**
	 * A disabled gateway keeps the default text.
	 *
	 * @return void
	 */
	public function test_returns_default_text_when_gateway_is_disabled() {
		$gateway = $this->make_gateway( [ 'enabled' => 'no' ] );
		$order   = new WC_Order(
			[
				'id'             => 104,
				'payment_method' => 'wc-razorpay',
			]
		);

		$this->assertSame( 'Default text.', $gateway->order_received_text( 'Default text.', $order ) );
	}

	/**
	 * An empty thank-you message keeps the default text.
	 *
	 * @return void
	 */
	public function test_returns_default_text_when_message_is_empty() {
		$gateway = $this->make_gateway( [ 'thank_you' => '' ] );
		$order   = new WC_Order(
			[
				'id'             => 105,
				'payment_method' => 'wc-razorpay',
			]
		);

		$this->assertSame( 'Default text.', $gateway->order_received_text( 'Default text.', $order ) );
	}
}
