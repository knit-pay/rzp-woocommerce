<?php
/**
 * Shared in-memory state for the rzp-woocommerce test doubles.
 *
 * Everything the plugin talks to outside its own code (WooCommerce order storage,
 * the Razorpay HTTP API) is routed through this object so the tests are
 * deterministic and never touch the network.
 *
 * @package rzp-woocommerce
 */

/**
 * Test state container.
 */
class Rzpwc_Test_State {

	/**
	 * Orders by id.
	 *
	 * @var WC_Order[]
	 */
	public static $orders = [];

	/**
	 * Result returned by wc_get_orders() (list of order ids).
	 *
	 * @var array
	 */
	public static $orders_query_result = [];

	/**
	 * Result returned by wc_create_refund(): 'ok' or ['wp_error' => message].
	 *
	 * @var array|string
	 */
	public static $refund_result = 'ok';

	/**
	 * Recorded wc_create_refund() calls.
	 *
	 * @var array
	 */
	public static $refund_calls = [];

	/**
	 * Recorded wc_reduce_stock_levels() calls.
	 *
	 * @var array
	 */
	public static $stock_reductions = [];

	/**
	 * Recorded wc_add_notice() calls.
	 *
	 * @var array
	 */
	public static $notices = [];

	/**
	 * Recorded outgoing HTTP requests.
	 *
	 * @var array
	 */
	public static $http_requests = [];

	/**
	 * Queued canned HTTP responses (FIFO).
	 *
	 * @var array
	 */
	public static $http_responses = [];

	/**
	 * Recorded redirects (wp_redirect filter).
	 *
	 * @var array
	 */
	public static $redirects = [];

	/**
	 * Recorded logger messages.
	 *
	 * @var array
	 */
	public static $logs = [];

	/**
	 * Capabilities granted to the current user (cap => bool).
	 *
	 * @var array
	 */
	public static $capabilities = [];

	/**
	 * Type returned by wc_get_order_id_by_order_key(): 'string' mirrors the
	 * CPT data store ($wpdb->get_var), 'int' mirrors an absint()-style store.
	 *
	 * @var string
	 */
	public static $order_id_lookup_returns = 'string';

	/**
	 * Recorded WC_Admin_Settings::add_error() messages.
	 *
	 * @var array
	 */
	public static $admin_errors = [];

	/**
	 * Reset all state.
	 *
	 * @return void
	 */
	public static function reset() {
		self::$orders              = [];
		self::$orders_query_result = [];
		self::$refund_result       = 'ok';
		self::$refund_calls        = [];
		self::$stock_reductions    = [];
		self::$notices             = [];
		self::$http_requests       = [];
		self::$http_responses      = [];
		self::$redirects           = [];
		self::$logs                = [];
		self::$capabilities        = [];
		self::$admin_errors        = [];
	}

	/**
	 * Register an order from a plain array definition.
	 *
	 * @param array $definition Order definition.
	 * @return WC_Order
	 */
	public static function add_order( array $definition ) {
		$order = new WC_Order( $definition );
		self::$orders[ $order->get_id() ] = $order;
		return $order;
	}

	/**
	 * Fetch a registered order.
	 *
	 * @param int $id Order id.
	 * @return WC_Order|null
	 */
	public static function get_order( $id ) {
		$id = absint( $id );
		return isset( self::$orders[ $id ] ) ? self::$orders[ $id ] : null;
	}

	/**
	 * Queue a canned HTTP response.
	 *
	 * Supported shapes:
	 *   ['json' => [...]]                       200 with JSON body
	 *   ['json' => [...], 'code' => 401]        any status with JSON body
	 *   ['body' => 'raw', 'code' => 200]        raw body
	 *   ['wp_error' => ['code' => .., 'message' => ..]]  WP_Error
	 *
	 * @param array $responses Responses.
	 * @return void
	 */
	public static function queue_http( array $responses ) {
		foreach ( $responses as $response ) {
			self::$http_responses[] = $response;
		}
	}

	/**
	 * Requests that reached the HTTP layer, as method + url.
	 *
	 * @return array
	 */
	public static function request_summary() {
		$summary = [];
		foreach ( self::$http_requests as $request ) {
			$summary[] = [
				'method'  => $request['method'],
				'url'     => $request['url'],
				'body'    => $request['body'],
				'headers' => $request['headers'],
			];
		}
		return $summary;
	}

	/**
	 * Dump everything a test may want to assert on. Used by the subprocess runner.
	 *
	 * @return array
	 */
	public static function dump() {
		$orders = [];
		foreach ( self::$orders as $id => $order ) {
			$orders[ $id ] = $order->dump();
		}

		return [
			'orders'           => $orders,
			'refund_calls'     => self::$refund_calls,
			'stock_reductions' => self::$stock_reductions,
			'notices'          => self::$notices,
			'http_requests'    => self::request_summary(),
			'redirects'        => self::$redirects,
			'logs'             => self::$logs,
			'options'          => \WorDBless\Options::init()->get_all_options(),
		];
	}
}
