<?php
/**
 * Minimal WooCommerce test doubles.
 *
 * WooCommerce is not loaded in this test environment. These doubles implement
 * exactly the surface RZP_WC_Payment_Gateway uses, with WooCommerce semantics
 * mirrored from WC_Payment_Gateway / WC_Abstract_Order / wc_create_refund.
 *
 * @package rzp-woocommerce
 */

/**
 * Stand-in for WC_Payment_Gateway.
 */
class WC_Payment_Gateway {

	/** @var string */
	public $id = '';

	/** @var string */
	public $enabled = 'no';

	/** @var string */
	public $title = '';

	/** @var string */
	public $description = '';

	/** @var array */
	public $supports = [];

	/** @var array */
	public $settings = [];

	/** @var array */
	public $form_fields = [];

	/** @var bool */
	public $has_fields = false;

	/** @var string */
	public $icon = '';

	/** @var string */
	public $method_title = '';

	/** @var string */
	public $method_description = '';

	/** @var string */
	public $order_button_text = '';

	/**
	 * Load the settings from the option, as WooCommerce does.
	 *
	 * @return array
	 */
	public function init_settings() {
		$this->settings = get_option( $this->get_option_key(), [] );
		if ( ! is_array( $this->settings ) ) {
			$this->settings = [];
		}
		return $this->settings;
	}

	/**
	 * Option key.
	 *
	 * @return string
	 */
	public function get_option_key() {
		return 'woocommerce_' . $this->id . '_settings';
	}

	/**
	 * Read a setting.
	 *
	 * @param string $key         Setting key.
	 * @param mixed  $empty_value Value when unset.
	 * @return mixed
	 */
	public function get_option( $key, $empty_value = null ) {
		if ( empty( $this->settings ) ) {
			$this->init_settings();
		}
		if ( ! isset( $this->settings[ $key ] ) ) {
			return $empty_value;
		}
		return $this->settings[ $key ];
	}

	/**
	 * Write a setting (persists the full settings array, as WooCommerce does).
	 *
	 * @param string $key   Setting key.
	 * @param mixed  $value Value.
	 * @return bool
	 */
	public function update_option( $key, $value = '' ) {
		if ( empty( $this->settings ) ) {
			$this->init_settings();
		}
		$this->settings[ $key ] = $value;
		return update_option( $this->get_option_key(), $this->settings, 'yes' );
	}

	/**
	 * Form fields (overridden by the plugin).
	 *
	 * @return void
	 */
	public function init_form_fields() {
		$this->form_fields = [];
	}

	/**
	 * Save handler (overridden by the plugin).
	 *
	 * @return bool
	 */
	public function process_admin_options() {
		return true;
	}

	/**
	 * Return URL of an order.
	 *
	 * @param WC_Order|null $order Order.
	 * @return string
	 */
	public function get_return_url( $order = null ) {
		$id = ( $order && method_exists( $order, 'get_id' ) ) ? $order->get_id() : 0;
		return home_url( '/checkout/order-received/' . $id . '/' );
	}

	/**
	 * Admin options screen (overridden by the plugin).
	 *
	 * @return void
	 */
	public function admin_options() {
	}
}

/**
 * Stand-in for WC_Order / WC_Abstract_Order.
 */
class WC_Order {

	/** @var int */
	public $id = 0;

	/** @var string */
	public $status = 'pending';

	/** @var string */
	public $payment_method = 'wc-razorpay';

	/** @var string */
	public $total = '0.00';

	/** @var string */
	public $transaction_id = '';

	/** @var string */
	public $order_key = '';

	/** @var string */
	public $currency = 'INR';

	/** @var array */
	public $meta = [];

	/** @var array */
	public $notes = [];

	/** @var array */
	public $status_updates = [];

	/** @var array */
	public $payment_complete_calls = [];

	/** @var int */
	public $save_calls = 0;

	/** @var float|null Remaining refundable amount, when a test needs to pin it. */
	public $remaining_refund_amount = null;

	/** @var string */
	public $billing_email = 'buyer@example.org';

	/** @var string */
	public $billing_phone = '9999999999';

	/** @var string */
	public $billing_first_name = 'Test';

	/** @var string */
	public $billing_last_name = 'Buyer';

	/**
	 * Build an order from a definition array.
	 *
	 * @param array $definition Definition.
	 */
	public function __construct( array $definition = [] ) {
		foreach ( $definition as $key => $value ) {
			if ( 'meta' === $key || 'notes' === $key ) {
				$this->{$key} = is_array( $value ) ? $value : [];
				continue;
			}
			if ( property_exists( $this, $key ) ) {
				$this->{$key} = $value;
			}
		}
	}

	/** @return int */
	public function get_id() {
		return (int) $this->id;
	}

	/** @return string */
	public function get_total() {
		return (string) $this->total;
	}

	/** @return string */
	public function get_status() {
		return $this->status;
	}

	/**
	 * Status check with or without the wc- prefix.
	 *
	 * @param string|array $statuses Status(es).
	 * @return bool
	 */
	public function has_status( $statuses ) {
		$statuses = is_array( $statuses ) ? $statuses : [ $statuses ];
		$statuses = array_map(
			function ( $status ) {
				return 0 === strpos( $status, 'wc-' ) ? substr( $status, 3 ) : $status;
			},
			$statuses
		);
		return in_array( $this->status, $statuses, true );
	}

	/**
	 * Whether WooCommerce considers the order payable (pending or failed).
	 *
	 * @return bool
	 */
	public function needs_payment() {
		return $this->has_status( [ 'pending', 'failed' ] );
	}

	/**
	 * Change status, recording the transition.
	 *
	 * @param string $status New status.
	 * @return void
	 */
	public function update_status( $status ) {
		$this->status_updates[] = $status;
		$this->status           = 0 === strpos( $status, 'wc-' ) ? substr( $status, 3 ) : $status;
	}

	/**
	 * Mark the order paid.
	 *
	 * @param string $transaction_id Transaction id.
	 * @return void
	 */
	public function payment_complete( $transaction_id = '' ) {
		$this->payment_complete_calls[] = $transaction_id;
		$this->transaction_id           = (string) $transaction_id;
		$this->status                   = 'processing';
	}

	/** @return string */
	public function get_transaction_id() {
		return $this->transaction_id;
	}

	/** @return string */
	public function get_payment_method() {
		return $this->payment_method;
	}

	/** @return string */
	public function get_order_number() {
		return (string) $this->id;
	}

	/** @return string */
	public function get_order_key() {
		return $this->order_key;
	}

	/** @return string */
	public function get_currency() {
		return $this->currency;
	}

	/** @return string */
	public function get_formatted_billing_full_name() {
		return trim( $this->billing_first_name . ' ' . $this->billing_last_name );
	}

	/** @return string */
	public function get_billing_email() {
		return $this->billing_email;
	}

	/** @return string */
	public function get_billing_phone() {
		return $this->billing_phone;
	}

	/**
	 * Read meta.
	 *
	 * @param string $key    Meta key.
	 * @param bool   $single Unused; this double is single-value only.
	 * @return string
	 */
	public function get_meta( $key, $single = true ) {
		return isset( $this->meta[ $key ] ) ? $this->meta[ $key ] : '';
	}

	/**
	 * Set meta.
	 *
	 * @param string $key   Meta key.
	 * @param mixed  $value Value.
	 * @return void
	 */
	public function update_meta_data( $key, $value ) {
		$this->meta[ $key ] = $value;
	}

	/**
	 * Delete meta.
	 *
	 * @param string $key Meta key.
	 * @return void
	 */
	public function delete_meta_data( $key ) {
		unset( $this->meta[ $key ] );
	}

	/**
	 * Add an order note.
	 *
	 * @param string $note            Note.
	 * @param bool   $customer_note   Whether the customer sees it.
	 * @return void
	 */
	public function add_order_note( $note, $customer_note = false ) {
		$this->notes[] = (string) $note;
	}

	/** @return void */
	public function save() {
		++$this->save_calls;
	}

	/**
	 * Remaining refundable amount.
	 *
	 * @return float|int
	 */
	public function get_remaining_refund_amount() {
		if ( null !== $this->remaining_refund_amount ) {
			return $this->remaining_refund_amount;
		}
		return (float) $this->total;
	}

	/**
	 * Snapshot for subprocess assertions.
	 *
	 * @return array
	 */
	public function dump() {
		return [
			'id'                     => $this->id,
			'status'                 => $this->status,
			'payment_method'         => $this->payment_method,
			'transaction_id'         => $this->transaction_id,
			'meta'                   => $this->meta,
			'notes'                  => $this->notes,
			'status_updates'         => $this->status_updates,
			'payment_complete_calls' => $this->payment_complete_calls,
			'save_calls'             => $this->save_calls,
		];
	}
}

/**
 * Stand-in for WC_Admin_Settings.
 */
class WC_Admin_Settings {

	/**
	 * Add an error notice.
	 *
	 * @param string $message Message.
	 * @return void
	 */
	public static function add_error( $message ) {
		Rzpwc_Test_State::$admin_errors[] = $message;
	}

	/**
	 * Add a success/info message.
	 *
	 * @param string $message Message.
	 * @return void
	 */
	public static function add_message( $message ) {
		Rzpwc_Test_State::$logs[] = 'admin_message: ' . $message;
	}
}

// ---------------------------------------------------------------------------
// WooCommerce functions.
// ---------------------------------------------------------------------------

if ( ! function_exists( 'wc_get_order' ) ) {
	/**
	 * Get an order by id.
	 *
	 * @param int|WC_Order $id Order id.
	 * @return WC_Order|false
	 */
	function wc_get_order( $id ) {
		if ( $id instanceof WC_Order ) {
			return $id;
		}
		$order = Rzpwc_Test_State::get_order( $id );
		return $order ? $order : false;
	}
}

if ( ! function_exists( 'wc_get_order_id_by_order_key' ) ) {
	/**
	 * Look up an order id by order key.
	 *
	 * @param string $key Order key.
	 * @return int
	 */
	function wc_get_order_id_by_order_key( $key ) {
		foreach ( Rzpwc_Test_State::$orders as $id => $order ) {
			if ( $order->get_order_key() === $key ) {
				// The CPT data store returns $wpdb->get_var() directly: a string.
				return 'string' === Rzpwc_Test_State::$order_id_lookup_returns ? (string) $id : (int) $id;
			}
		}
		return 0;
	}
}

if ( ! function_exists( 'wc_get_orders' ) ) {
	/**
	 * Order query. Returns whatever the test pinned in $orders_query_result.
	 *
	 * @param array $args Query args (recorded for inspection).
	 * @return array
	 */
	function wc_get_orders( $args = [] ) {
		Rzpwc_Test_State::$logs[] = 'wc_get_orders: ' . wp_json_encode( $args );
		return Rzpwc_Test_State::$orders_query_result;
	}
}

if ( ! function_exists( 'wc_create_refund' ) ) {
	/**
	 * Create a refund.
	 *
	 * @param array $args Refund args (recorded).
	 * @return object|WP_Error
	 */
	function wc_create_refund( $args ) {
		Rzpwc_Test_State::$refund_calls[] = $args;

		if ( is_array( Rzpwc_Test_State::$refund_result ) && isset( Rzpwc_Test_State::$refund_result['wp_error'] ) ) {
			return new WP_Error( 'wc_refund_error', Rzpwc_Test_State::$refund_result['wp_error'] );
		}

		return (object) [
			'id'     => isset( $args['refund_id'] ) ? $args['refund_id'] : 'refund-test',
			'amount' => isset( $args['amount'] ) ? $args['amount'] : 0,
		];
	}
}

if ( ! function_exists( 'wc_price' ) ) {
	/**
	 * Format a price (mirrors the HTML shape WooCommerce produces).
	 *
	 * @param float $amount Amount.
	 * @return string
	 */
	function wc_price( $amount ) {
		return '<span class="woocommerce-Price-amount amount"><bdi><span class="woocommerce-Price-currencySymbol">&#8377;</span>' . number_format( (float) $amount, 2, '.', ',' ) . '</bdi></span>';
	}
}

if ( ! function_exists( 'wc_reduce_stock_levels' ) ) {
	/**
	 * Reduce stock levels.
	 *
	 * @param int $order_id Order id.
	 * @return void
	 */
	function wc_reduce_stock_levels( $order_id ) {
		Rzpwc_Test_State::$stock_reductions[] = (int) $order_id;
	}
}

if ( ! function_exists( 'wc_add_notice' ) ) {
	/**
	 * Add a store notice.
	 *
	 * @param string $message Message.
	 * @param string $type    Type.
	 * @return void
	 */
	function wc_add_notice( $message, $type = 'success' ) {
		Rzpwc_Test_State::$notices[] = [ $type, $message ];
	}
}

if ( ! function_exists( 'wc_get_checkout_url' ) ) {
	/**
	 * Checkout URL.
	 *
	 * @return string
	 */
	function wc_get_checkout_url() {
		return 'http://example.org/checkout/';
	}
}

if ( ! function_exists( 'wc_get_logger' ) ) {
	/**
	 * Logger double.
	 *
	 * @return object
	 */
	function wc_get_logger() {
		return new class() {
			/**
			 * Log a message.
			 *
			 * @param string $level   Level.
			 * @param string $message Message.
			 * @param array  $context Context.
			 * @return void
			 */
			public function log( $level, $message, $context = [] ) {
				Rzpwc_Test_State::$logs[] = $level . ': ' . $message;
			}

			/**
			 * Clear a log.
			 *
			 * @param string $source Source.
			 * @return void
			 */
			public function clear( $source ) {
				Rzpwc_Test_State::$logs[] = 'clear: ' . $source;
			}
		};
	}
}

if ( ! function_exists( 'wc_print_r' ) ) {
	/**
	 * print_r wrapper.
	 *
	 * @param mixed $expression Expression.
	 * @param bool  $return     Return instead of echo.
	 * @return string|void
	 */
	function wc_print_r( $expression, $return = false ) {
		$result = print_r( $expression, true ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_print_r -- test double.
		if ( $return ) {
			return $result;
		}
		echo $result; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- test double.
	}
}

if ( ! function_exists( 'get_woocommerce_currency' ) ) {
	/**
	 * Store currency.
	 *
	 * @return string
	 */
	function get_woocommerce_currency() {
		return 'INR';
	}
}

if ( ! function_exists( 'WC' ) ) {
	/**
	 * WooCommerce container.
	 *
	 * @return object
	 */
	function WC() { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.FunctionNameInvalid -- WooCommerce core function name.
		static $instance = null;
		if ( null === $instance ) {
			$instance       = new stdClass();
			$instance->cart = new class() {
				/** @var int */
				public $emptied = 0;

				/** @return void */
				public function empty_cart() {
					++$this->emptied;
				}
			};
		}
		return $instance;
	}
}

if ( ! function_exists( 'as_next_scheduled_action' ) ) {
	/**
	 * Action Scheduler: next scheduled action.
	 *
	 * @param string $hook   Hook.
	 * @param array  $args   Args.
	 * @param string $group  Group.
	 * @return int|false
	 */
	function as_next_scheduled_action( $hook, $args = null, $group = '' ) {
		return false;
	}
}

if ( ! function_exists( 'as_schedule_single_action' ) ) {
	/**
	 * Action Scheduler: schedule a single action.
	 *
	 * @param int    $timestamp Timestamp.
	 * @param string $hook      Hook.
	 * @param array  $args      Args.
	 * @param string $group     Group.
	 * @return int
	 */
	function as_schedule_single_action( $timestamp, $hook, $args = [], $group = '' ) {
		Rzpwc_Test_State::$logs[] = 'as_schedule_single_action: ' . $hook . ' @ ' . $timestamp;
		return 1;
	}
}
