<?php
/**
 * Runtime filters that keep the tests offline and observable.
 *
 * - pre_http_request: every outgoing HTTP request is recorded and answered from the
 *   queue in Rzpwc_Test_State. If nothing is queued the request fails with a test
 *   WP_Error, so no test can reach the network by accident.
 * - wp_redirect: recorded, redirect not performed (the plugin then exits).
 * - user_has_cap: grants the capabilities a test asked for.
 * - wp_die_handler: recorded and thrown instead of die().
 *
 * @package rzp-woocommerce
 */

/**
 * Thrown instead of wp_die().
 */
class Rzpwc_WpDie_Exception extends Exception {

	/** @var string */
	public $die_title = '';

	/**
	 * Build the exception.
	 *
	 * @param string $message Message.
	 * @param string $title   Title.
	 */
	public function __construct( $message, $title = '' ) {
		parent::__construct( (string) $message );
		$this->die_title = (string) $title;
	}
}

add_filter(
	'pre_http_request',
	function ( $preempt, $args, $url ) {
		Rzpwc_Test_State::$http_requests[] = [
			'url'     => $url,
			'method'  => isset( $args['method'] ) ? $args['method'] : 'GET',
			'body'    => isset( $args['body'] ) ? $args['body'] : null,
			'headers' => isset( $args['headers'] ) ? $args['headers'] : [],
			'timeout' => isset( $args['timeout'] ) ? $args['timeout'] : null,
		];

		if ( empty( Rzpwc_Test_State::$http_responses ) ) {
			return new WP_Error( 'rzpwc_test_no_response', 'No canned HTTP response queued for ' . $url );
		}

		$response = array_shift( Rzpwc_Test_State::$http_responses );

		if ( isset( $response['wp_error'] ) ) {
			return new WP_Error(
				$response['wp_error']['code'],
				$response['wp_error']['message']
			);
		}

		$code = isset( $response['code'] ) ? (int) $response['code'] : 200;

		if ( isset( $response['json'] ) ) {
			$body = wp_json_encode( $response['json'] );
		} elseif ( isset( $response['body'] ) ) {
			$body = is_string( $response['body'] ) ? $response['body'] : wp_json_encode( $response['body'] );
		} else {
			$body = '';
		}

		return [
			'headers'  => [],
			'body'     => $body,
			'response' => [
				'code'    => $code,
				'message' => 'OK',
			],
			'cookies'  => [],
			'filename' => null,
			'cached'   => false,
		];
	},
	10,
	3
);

add_filter(
	'wp_redirect',
	function ( $location ) {
		Rzpwc_Test_State::$redirects[] = $location;
		return false;
	}
);

add_filter(
	'user_has_cap',
	function ( $allcaps ) {
		foreach ( Rzpwc_Test_State::$capabilities as $cap => $grant ) {
			$allcaps[ $cap ] = (bool) $grant;
		}
		return $allcaps;
	}
);

add_filter(
	'wp_die_handler',
	function () {
		return function ( $message = '', $title = '', $args = [] ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Test double: the message is recorded and asserted on, never rendered.
			throw new Rzpwc_WpDie_Exception( is_string( $message ) ? $message : wp_json_encode( $message ), is_string( $title ) ? $title : '' );
		};
	}
);
