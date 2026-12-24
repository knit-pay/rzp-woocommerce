<?php
/**
 * RZP-06: the OAuth connection callback requires manage_woocommerce.
 *
 * The capability check runs at the top of update_connection_status(), which the gateway
 * constructor calls on every request.
 *
 * @package rzp-woocommerce
 */

class OAuthCallbackTest extends RzpwcTestCase {

	/**
	 * $_GET values of a returning OAuth connection.
	 *
	 * @param array $overrides Overrides.
	 * @return array
	 */
	private function callback_query( array $overrides = [] ) {
		return array_merge(
			[
				'knitpay_oauth_auth_status' => 'success',
				'code'                      => 'CODE123',
				'state'                     => 'st1',
				'gateway_id'                => 'rzp-woocommerce',
			],
			$overrides
		);
	}

	/**
	 * Store a connect-flow state transient.
	 *
	 * @param string $state State.
	 * @param string $mode  Mode.
	 * @return string Option name of the transient.
	 */
	private function seed_state( $state = 'st1', $mode = 'test' ) {
		set_transient( 'rzp_woocommerce_oauth_state_' . $state, $mode, HOUR_IN_SECONDS );
		return '_transient_rzp_woocommerce_oauth_state_' . $state;
	}

	/**
	 * A user without manage_woocommerce cannot complete the connection.
	 *
	 * @return void
	 */
	public function test_user_without_capability_cannot_complete_the_connection() {
		$this->store_settings();
		$_GET = $this->callback_query();

		// wp_set_current_user(0): no capability at all.
		new RZP_WC_Payment_Gateway();

		$this->assertSame( [], Rzpwc_Test_State::$http_requests );
		$this->assertSame( [], Rzpwc_Test_State::$redirects );
	}

	/**
	 * manage_options is not enough: the callback needs manage_woocommerce.
	 *
	 * @return void
	 */
	public function test_manage_options_without_manage_woocommerce_cannot_complete_the_connection() {
		$this->store_settings();
		$_GET = $this->callback_query();
		wp_set_current_user( 1 );
		Rzpwc_Test_State::$capabilities = [ 'manage_options' => true ];

		new RZP_WC_Payment_Gateway();

		$this->assertSame( [], Rzpwc_Test_State::$http_requests );
		$this->assertSame( [], Rzpwc_Test_State::$redirects );
	}

	/**
	 * Without the capability the single-use state is left alone.
	 *
	 * @return void
	 */
	public function test_state_transient_is_not_consumed_without_capability() {
		$this->store_settings();
		$option = $this->seed_state( 'st1' );
		$_GET   = $this->callback_query();

		new RZP_WC_Payment_Gateway();

		$this->assertSame( 'test', get_transient( 'rzp_woocommerce_oauth_state_st1' ) );
		$this->assertNotFalse( get_option( $option ) );
	}

	/**
	 * A callback that belongs to another plugin is ignored.
	 *
	 * @return void
	 */
	public function test_callback_for_another_gateway_is_ignored() {
		$this->store_settings();
		$this->seed_state( 'st1' );
		$_GET = $this->callback_query( [ 'gateway_id' => 'knit-pay' ] );
		wp_set_current_user( 1 );
		Rzpwc_Test_State::$capabilities = [ 'manage_woocommerce' => true ];

		new RZP_WC_Payment_Gateway();

		$this->assertSame( [], Rzpwc_Test_State::$http_requests );
		$this->assertSame( [], Rzpwc_Test_State::$redirects );
	}

	/**
	 * A user with manage_woocommerce exchanges the code for tokens and is redirected
	 * back to the settings page.
	 *
	 * @return void
	 */
	public function test_user_with_manage_woocommerce_completes_the_connection() {
		$result = $this->run_scenario(
			[
				'settings'     => $this->default_settings(),
				'options'      => [
					'_transient_rzp_woocommerce_oauth_state_st1'         => 'test',
					'_transient_timeout_rzp_woocommerce_oauth_state_st1' => time() + 3600,
				],
				'get'          => $this->callback_query(),
				'user'         => 1,
				'capabilities' => [ 'manage_woocommerce' => true ],
				'http'         => [
					[
						'json' => [
							'success' => true,
							'data'    => [
								'expires_in'    => 3600,
								'key_id'        => 'rzp_test_newkey',
								'access_token'  => 'new_test_access_token',
								'refresh_token' => 'new_test_refresh_token',
								'merchant_id'   => 'm_1',
							],
						],
					],
				],
				'call'         => [ 'type' => 'oauth_callback' ],
			]
		);

		$this->assertCount( 1, $result['http_requests'] );
		$this->assertSame( 'POST', $result['http_requests'][0]['method'] );
		$this->assertSame( 'https://oauth-server.knitpay.org/api/razorpay/oauth/token', $result['http_requests'][0]['url'] );

		$body = json_decode( $result['http_requests'][0]['body'], true );
		$this->assertSame( 'CODE123', $body['code'] );
		$this->assertSame( 'st1', $body['state'] );
		$this->assertSame( 'rzp-woocommerce', $body['gateway_id'] );
		$this->assertSame( 'test', $body['mode'] );

		$this->assertSame(
			'http://8.8.8.8/wp-admin/admin.php?page=wc-settings&tab=checkout&section=wc-razorpay',
			$result['redirects'][0]
		);

		$this->assertArrayNotHasKey( '_transient_rzp_woocommerce_oauth_state_st1', $result['options'], 'The single-use state must be deleted.' );
		$this->assertSame( 'rzp_test_newkey', $result['options']['woocommerce_wc-razorpay_settings']['test_key_id'] );
		$this->assertSame( 'new_test_access_token', $result['options']['woocommerce_wc-razorpay_settings']['test_access_token'] );
	}

	/**
	 * An unknown state is rejected without calling the OAuth server.
	 *
	 * @return void
	 */
	public function test_unknown_state_redirects_without_calling_the_oauth_server() {
		$result = $this->run_scenario(
			[
				'settings'     => $this->default_settings(),
				'get'          => $this->callback_query( [ 'state' => 'never-issued' ] ),
				'user'         => 1,
				'capabilities' => [ 'manage_woocommerce' => true ],
				'call'         => [ 'type' => 'oauth_callback' ],
			]
		);

		$this->assertSame( [], $result['http_requests'] );
		$this->assertStringContainsString( 'section=wc-razorpay', $result['redirects'][0] );
	}

	/**
	 * A missing state redirects without calling the OAuth server.
	 *
	 * @return void
	 */
	public function test_missing_state_redirects_without_calling_the_oauth_server() {
		$query = $this->callback_query();
		unset( $query['state'] );

		$result = $this->run_scenario(
			[
				'settings'     => $this->default_settings(),
				'get'          => $query,
				'user'         => 1,
				'capabilities' => [ 'manage_woocommerce' => true ],
				'call'         => [ 'type' => 'oauth_callback' ],
			]
		);

		$this->assertSame( [], $result['http_requests'] );
		$this->assertStringContainsString( 'section=wc-razorpay', $result['redirects'][0] );
	}
}
