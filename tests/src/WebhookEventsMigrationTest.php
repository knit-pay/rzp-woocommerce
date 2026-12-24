<?php
/**
 * RZPWC::maybe_update_webhook_events(): the one-off migration that re-registers the
 * Razorpay webhook after an update (runs on `init`).
 *
 * Covers the conditions that skip the update, the version compare, the 3-attempts /
 * one-day budget, the WP_Upgrader lock, and the admin notice when the attempts are
 * used up.
 *
 * @package rzp-woocommerce
 */

class WebhookEventsMigrationTest extends RzpwcTestCase {

	/**
	 * A successful registration: list webhooks, then create one.
	 *
	 * @return array
	 */
	private function successful_http() {
		return [
			[ 'json' => [ 'items' => [] ] ],
			[ 'json' => [ 'id' => 'wh_new' ] ],
		];
	}

	/**
	 * Run the migration and return the stored settings.
	 *
	 * @param array $setting_overrides Plugin settings overrides.
	 * @param array $http              Canned HTTP responses.
	 * @param array $options           Extra options.
	 * @return array
	 */
	private function run_migration( array $setting_overrides = [], array $http = [], array $options = [] ) {
		$this->store_settings( $setting_overrides );

		foreach ( $options as $key => $value ) {
			update_option( $key, $value );
		}

		Rzpwc_Test_State::queue_http( $http );

		rzpwc()->maybe_update_webhook_events();

		return get_option( 'woocommerce_wc-razorpay_settings' );
	}

	/**
	 * The migration is hooked to init.
	 *
	 * @return void
	 */
	public function test_migration_is_hooked_to_init() {
		$this->assertNotFalse( has_action( 'init', [ rzpwc(), 'maybe_update_webhook_events' ] ) );
	}

	/**
	 * No-op when the webhook is disabled.
	 *
	 * @return void
	 */
	public function test_does_nothing_when_webhook_is_disabled() {
		$settings = $this->run_migration( [ 'webhook_enabled' => 'no' ], $this->successful_http() );

		$this->assertSame( [], Rzpwc_Test_State::$http_requests );
		$this->assertArrayNotHasKey( 'webhook_events_update_attempt', $settings );
	}

	/**
	 * No-op when no webhook secret is stored.
	 *
	 * @return void
	 */
	public function test_does_nothing_when_webhook_secret_is_missing() {
		$settings = $this->run_migration( [ 'webhook_secret' => '' ], $this->successful_http() );

		$this->assertSame( [], Rzpwc_Test_State::$http_requests );
		$this->assertArrayNotHasKey( 'webhook_events_update_attempt', $settings );
	}

	/**
	 * No-op when the events were already registered for the current event list version.
	 *
	 * @return void
	 */
	public function test_does_nothing_when_events_version_is_current() {
		$this->run_migration( [ 'webhook_events_version' => RZPWC::WEBHOOK_EVENTS_VERSION ], $this->successful_http() );

		$this->assertSame( [], Rzpwc_Test_State::$http_requests );
	}

	/**
	 * Runs when the recorded events version is older than the current event list version.
	 *
	 * @return void
	 */
	public function test_runs_when_events_version_is_older() {
		$settings = $this->run_migration( [ 'webhook_events_version' => '0.0.1' ], $this->successful_http() );

		$this->assertCount( 2, Rzpwc_Test_State::$http_requests );
		$this->assertSame( 'GET', Rzpwc_Test_State::$http_requests[0]['method'] );
		$this->assertSame( 'POST', Rzpwc_Test_State::$http_requests[1]['method'] );

		$this->assertSame( RZPWC::WEBHOOK_EVENTS_VERSION, $settings['webhook_events_version'] );
		$this->assertSame( 1, $settings['webhook_events_update_attempt']['count'] );
		$this->assertSame( RZPWC_VERSION, $settings['webhook_events_update_attempt']['version'] );
		$this->assertGreaterThan( 0, $settings['webhook_events_update_attempt']['time'] );
	}

	/**
	 * No-op when the three attempts for this version are used up.
	 *
	 * @return void
	 */
	public function test_does_nothing_when_attempt_budget_is_used_up() {
		$this->run_migration(
			[
				'webhook_events_update_attempt' => [
					'version' => RZPWC_VERSION,
					'count'   => 3,
					'time'    => time() - ( 2 * DAY_IN_SECONDS ),
				],
			],
			$this->successful_http()
		);

		$this->assertSame( [], Rzpwc_Test_State::$http_requests );
	}

	/**
	 * No-op when the last attempt was less than a day ago.
	 *
	 * @return void
	 */
	public function test_does_nothing_when_last_attempt_was_less_than_a_day_ago() {
		$this->run_migration(
			[
				'webhook_events_update_attempt' => [
					'version' => RZPWC_VERSION,
					'count'   => 1,
					'time'    => time() - HOUR_IN_SECONDS,
				],
			],
			$this->successful_http()
		);

		$this->assertSame( [], Rzpwc_Test_State::$http_requests );
	}

	/**
	 * Runs again when the last attempt is more than a day old, and counts the attempt.
	 *
	 * @return void
	 */
	public function test_runs_again_when_last_attempt_was_more_than_a_day_ago() {
		$settings = $this->run_migration(
			[
				'webhook_events_update_attempt' => [
					'version' => RZPWC_VERSION,
					'count'   => 1,
					'time'    => time() - DAY_IN_SECONDS - 60,
				],
			],
			$this->successful_http()
		);

		$this->assertCount( 2, Rzpwc_Test_State::$http_requests );
		$this->assertSame( 2, $settings['webhook_events_update_attempt']['count'] );
	}

	/**
	 * The budget belongs to a plugin version: a new version starts at zero again.
	 *
	 * @return void
	 */
	public function test_attempt_budget_resets_for_a_new_plugin_version() {
		$settings = $this->run_migration(
			[
				'webhook_events_update_attempt' => [
					'version' => '0.0.1',
					'count'   => 3,
					'time'    => time(),
				],
			],
			$this->successful_http()
		);

		$this->assertCount( 2, Rzpwc_Test_State::$http_requests );
		$this->assertSame( 1, $settings['webhook_events_update_attempt']['count'] );
		$this->assertSame( RZPWC_VERSION, $settings['webhook_events_update_attempt']['version'] );
	}

	/**
	 * A site without a public address is skipped: no API call, no attempt recorded.
	 *
	 * @return void
	 */
	public function test_does_nothing_when_host_is_not_public() {
		update_option( 'home', 'http://127.0.0.1' );

		$settings = $this->run_migration( [], $this->successful_http() );

		$this->assertSame( [], Rzpwc_Test_State::$http_requests );
		$this->assertArrayNotHasKey( 'webhook_events_update_attempt', $settings );
	}

	/**
	 * The lock is taken with a five-minute timeout and released afterwards.
	 *
	 * @return void
	 */
	public function test_acquires_and_releases_the_lock_with_a_five_minute_timeout() {
		$this->run_migration( [], $this->successful_http() );

		$this->assertSame(
			[
				[ 'create', 'rzpwc_webhook_events_update', 5 * MINUTE_IN_SECONDS ],
				[ 'release', 'rzpwc_webhook_events_update', null ],
			],
			WP_Upgrader::$calls
		);
	}

	/**
	 * A held lock stops the update, and the attempt is not counted.
	 *
	 * @return void
	 */
	public function test_does_nothing_when_the_lock_is_held() {
		$settings = $this->run_migration(
			[],
			$this->successful_http(),
			[ 'rzpwc_webhook_events_update.lock' => time() ]
		);

		$this->assertSame( [], Rzpwc_Test_State::$http_requests );
		$this->assertArrayNotHasKey( 'webhook_events_update_attempt', $settings );
	}

	/**
	 * The lock is released after the update attempt.
	 *
	 * @return void
	 */
	public function test_releases_the_lock_after_the_attempt() {
		$this->run_migration( [], $this->successful_http() );

		$this->assertCount( 2, Rzpwc_Test_State::$http_requests );
		$this->assertFalse( get_option( 'rzpwc_webhook_events_update.lock' ) );
	}

	/**
	 * A failed registration still counts as an attempt and leaves the events version
	 * unset, so the next run (a day later) retries.
	 *
	 * @return void
	 */
	public function test_failed_registration_counts_the_attempt_and_keeps_the_version_unset() {
		$settings = $this->run_migration(
			[],
			[
				[ 'json' => [ 'items' => [] ] ],
				[
					'wp_error' => [
						'code'    => 'http_request_failed',
						'message' => 'cURL error 28',
					],
				],
			]
		);

		$this->assertCount( 2, Rzpwc_Test_State::$http_requests );
		$this->assertSame( 1, $settings['webhook_events_update_attempt']['count'] );
		$this->assertArrayNotHasKey( 'webhook_events_version', $settings );
		$this->assertFalse( get_option( 'rzpwc_webhook_events_update.lock' ) );
	}

	/**
	 * The migration does not print anything (it runs silently).
	 *
	 * @return void
	 */
	public function test_runs_silently() {
		$this->store_settings();
		Rzpwc_Test_State::queue_http(
			[
				[ 'json' => [ 'items' => [] ] ],
				[
					'wp_error' => [
						'code'    => 'http_request_failed',
						'message' => 'cURL error 28',
					],
				],
			]
		);

		ob_start();
		try {
			rzpwc()->maybe_update_webhook_events();
		} finally {
			$output = ob_get_clean();
		}

		$this->assertSame( '', $output );
	}

	/**
	 * An admin with manage_woocommerce is warned once the attempts are used up.
	 *
	 * @return void
	 */
	public function test_admin_notice_warns_when_attempts_are_used_up() {
		$this->admin_user( [ 'manage_woocommerce' => true ] );
		$this->store_settings(
			[
				'webhook_events_update_attempt' => [
					'version' => RZPWC_VERSION,
					'count'   => 3,
					'time'    => time() - ( 2 * DAY_IN_SECONDS ),
				],
			]
		);

		$output = $this->capture_admin_notice();

		$this->assertStringContainsString( 'could not be updated automatically', $output );
	}

	/**
	 * No warning without manage_woocommerce.
	 *
	 * @return void
	 */
	public function test_admin_notice_is_not_shown_without_capability() {
		$this->store_settings(
			[
				'webhook_events_update_attempt' => [
					'version' => RZPWC_VERSION,
					'count'   => 3,
					'time'    => time() - ( 2 * DAY_IN_SECONDS ),
				],
			]
		);

		$output = $this->capture_admin_notice();

		$this->assertSame( '', $output );
	}

	/**
	 * No warning once the events version is current.
	 *
	 * @return void
	 */
	public function test_admin_notice_is_not_shown_when_events_version_is_current() {
		$this->admin_user( [ 'manage_woocommerce' => true ] );
		$this->store_settings(
			[
				'webhook_events_version'        => RZPWC::WEBHOOK_EVENTS_VERSION,
				'webhook_events_update_attempt' => [
					'version' => RZPWC_VERSION,
					'count'   => 3,
					'time'    => time() - ( 2 * DAY_IN_SECONDS ),
				],
			]
		);

		$output = $this->capture_admin_notice();

		$this->assertStringNotContainsString( 'could not be updated automatically', $output );
	}

	/**
	 * No warning while attempts are still available.
	 *
	 * @return void
	 */
	public function test_admin_notice_is_not_shown_while_attempts_remain() {
		$this->admin_user( [ 'manage_woocommerce' => true ] );
		$this->store_settings(
			[
				'webhook_events_update_attempt' => [
					'version' => RZPWC_VERSION,
					'count'   => 2,
					'time'    => time(),
				],
			]
		);

		$output = $this->capture_admin_notice();

		$this->assertStringNotContainsString( 'could not be updated automatically', $output );
	}

	/**
	 * Make the current user an administrator with the given capabilities.
	 *
	 * @param array $capabilities Capabilities.
	 * @return void
	 */
	private function admin_user( array $capabilities ) {
		wp_set_current_user( 1 );
		Rzpwc_Test_State::$capabilities = $capabilities;
	}

	/**
	 * Capture rzpwc()->admin_notice() output.
	 *
	 * @return string
	 */
	private function capture_admin_notice() {
		ob_start();
		try {
			rzpwc()->admin_notice();
		} finally {
			$output = ob_get_clean();
		}
		return $output;
	}
}
