<?php
/**
 * Plugin Name: Razorpay Payment Links for WooCommerce
 * Plugin URI: https://wordpress.org/plugins/rzp-woocommerce/
 * Description: The easiest and most secure solution to collect payments with WooCommerce. Allow customers to securely pay via Razorpay (Credit/Debit Cards, NetBanking, UPI, Wallets, QR Code).
 * Version: 2.5.0
 * Author: Team KnitPay
 * Author URI: https://www.knitpay.org/
 * License: GPLv3
 * Text Domain: rzp-woocommerce
 * Domain Path: /languages
 * Requires at least: 5.0
 * WC requires at least: 2.4
 * WC tested up to: 11.4
 * Requires Plugins: woocommerce
 * 
 * Razorpay Payment Links for WooCommerce is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * any later version.
 *
 * Razorpay Payment Links for WooCommerce is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with Razorpay Payment Links for WooCommerce plugin. If not, see <http://www.gnu.org/licenses/>.
 * 
 * @category WooCommerce
 * @package  Razorpay Payment Links for WooCommerce
 * @author   KnitPay
 * @license  http://www.gnu.org/licenses/ GNU General Public License
 * @link     https://wordpress.org/plugins/rzp-woocommerce/
 */

// If this file is called directly, abort!!!
defined( 'ABSPATH' ) || exit;

/**
 * RZPWC class.
 *
 * @class Main class of the plugin.
 */
final class RZPWC {

	/**
	 * Plugin version.
	 *
	 * @var string
	 */
	public $version = '2.5.0';

	/**
	 * Version of the webhook event list registered by the plugin.
	 * Bump it whenever the event list in auto_enable_webhook() changes.
	 *
	 * @var string
	 */
	const WEBHOOK_EVENTS_VERSION = '2';

	/**
	 * Minimum version of WordPress required to run RZPWC.
	 *
	 * @var string
	 */
	private $wordpress_version = '5.0';

	/**
	 * Minimum version of PHP required to run RZPWC.
	 *
	 * @var string
	 */
	private $php_version = '7.2';

	/**
	 * Hold install error messages.
	 *
	 * @var bool
	 */
	private $messages = [];

	/**
	 * The single instance of the class.
	 *
	 * @var RZPWC
	 */
	protected static $instance = null;

	/**
	 * Retrieve main RZPWC instance.
	 *
	 * Ensure only one instance is loaded or can be loaded.
	 *
	 * @see rzpwc()
	 * @return RZPWC
	 */
	public static function get() {
		if ( is_null( self::$instance ) && ! ( self::$instance instanceof RZPWC ) ) {
			self::$instance = new RZPWC();
			self::$instance->setup();
		}

		return self::$instance;
	}

	/**
	 * Instantiate the plugin.
	 */
	private function setup() {
		// Define plugin constants.
		$this->define_constants();

		if ( ! $this->is_requirements_meet() ) {
			return;
		}

		// Instantiate services.
		$this->instantiate();

		// Loaded action.
		do_action( 'rzpwc_loaded' );
	}

	/**
	 * Check that the WordPress and PHP setup meets the plugin requirements.
	 *
	 * @return bool
	 */
	private function is_requirements_meet() {

		// Check WordPress version.
		if ( version_compare( get_bloginfo( 'version' ), $this->wordpress_version, '<' ) ) {
			/* translators: WordPress Version */
			$this->messages[] = sprintf( esc_html__( 'You are using the outdated WordPress, please update it to version %s or higher.', 'rzp-woocommerce' ), $this->wordpress_version );
		}

		// Check PHP version.
		if ( version_compare( phpversion(), $this->php_version, '<' ) ) {
			/* translators: PHP Version */
			$this->messages[] = sprintf( esc_html__( 'Razorpay Payment Links for WooCommerce requires PHP version %s or above. Please update PHP to run this plugin.', 'rzp-woocommerce' ), $this->php_version );
		}

		if ( empty( $this->messages ) ) {
			return true;
		}

		// Auto-deactivate plugin.
		add_action( 'admin_init', [ $this, 'auto_deactivate' ] );
		add_action( 'admin_notices', [ $this, 'activation_error' ] );

		return false;
	}

	/**
	 * Auto-deactivate plugin if requirements are not met, and display a notice.
	 */
	public function auto_deactivate() {
		deactivate_plugins( RZPWC_BASENAME );
        if ( isset( $_GET['activate'] ) ) { // phpcs:ignore
            unset( $_GET['activate'] ); // phpcs:ignore
		}
	}

	/**
	 * Error notice on plugin activation.
	 */
	public function activation_error() {
		?>
		<div class="notice rzpwc-notice notice-error">
			<p>
                <?php echo join( '<br>', $this->messages ); // phpcs:ignore ?>
			</p>
		</div>
		<?php
	}

	/**
	 * Define the plugin constants.
	 */
	private function define_constants() {
		define( 'RZPWC_VERSION', $this->version );
		define( 'RZPWC_FILE', __FILE__ );
		define( 'RZPWC_PATH', dirname( RZPWC_FILE ) . '/' );
		define( 'RZPWC_URL', plugins_url( '', RZPWC_FILE ) . '/' );
		define( 'RZPWC_BASENAME', plugin_basename( RZPWC_FILE ) );
	}

	/**
	 * Instantiate services.
	 */
	private function instantiate() {
		// Activation hook.
		register_activation_hook(
			RZPWC_FILE, 
			function () {
				set_transient( 'rzpwc-admin-notice-on-activation', true, 5 );
			} 
		);

		// Deactivation hook.
		register_deactivation_hook(
			RZPWC_FILE, 
			function () {
				delete_option( 'rzpwc_plugin_dismiss_rating_notice' );
				delete_option( 'rzpwc_plugin_no_thanks_rating_notice' );
				delete_option( 'rzpwc_plugin_installed_time' );
				delete_option( 'rzpwc_plugin_dismiss_donate_notice' );
				delete_option( 'rzpwc_plugin_no_thanks_donate_notice' );
				delete_option( 'rzpwc_plugin_dismissed_time' );
				delete_option( 'rzpwc_plugin_dismissed_time_donate' );
			} 
		);

		// Initialize the action and filter hooks.
		$this->init_actions();
	}

	/**
	 * Initialize WordPress action and filter hooks.
	 */
	private function init_actions() {
		// Add plugin action links.
		add_filter( 'plugin_row_meta', [ $this, 'plugin_row_meta' ], 10, 2 );
		add_filter( 'plugin_action_links_' . RZPWC_BASENAME, [ $this, 'action_links' ] );

		// Declaring HPOS compatibility.
		add_action( 'before_woocommerce_init', [ $this, 'declare_compatibility' ] );

		// Register payment gateway.
		add_filter( 'woocommerce_payment_gateways', [ $this, 'register_gateway' ] );

		// Load payment gateway.
		add_action( 'plugins_loaded', [ $this, 'load_gateway' ] );
		add_action( 'init', [ $this, 'maybe_update_webhook_events' ] );
		add_action( 'woocommerce_blocks_loaded', [ $this, 'block_support' ] );
		
		// Invalidate stale payment links on every order update, in every save path, even where the gateway instance is not constructed.
		add_action( 'woocommerce_update_order', [ 'RZP_WC_Payment_Gateway', 'maybe_invalidate_payment_link' ], 20, 2 );
		
		// Load admin notices.
		add_action( 'admin_notices', [ $this, 'admin_notice' ] );
		add_action( 'admin_init', [ $this, 'dismiss_notice' ] );

		add_action(
			'admin_enqueue_scripts',
			function ( $hook ) {
				if ( 'woocommerce_page_wc-settings' !== $hook ) {
					return;
				}

				$dev_suffix = ( defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG ? (string) time() : RZPWC_VERSION );

				wp_enqueue_script( 'rzp-woocommerce-admin-script', RZPWC_URL . 'assets/js/admin.js', [ 'jquery' ], $dev_suffix, true );
				wp_localize_script(
					'rzp-woocommerce-admin-script',
					'rzpwcAdmin',
					[
						'confirm_disconnect' => __( 'Disconnect your Razorpay account in this mode? Payments in this mode will stop working.', 'rzp-woocommerce' ),
						'confirm_live'       => __( 'Razorpay is not connected in Live Mode yet. Would you like to connect it now?', 'rzp-woocommerce' ),
						'confirm_test'       => __( 'Razorpay is not connected in Test Mode yet. Would you like to connect it now?', 'rzp-woocommerce' ),
					]
				);
				wp_enqueue_style( 'rzp-woocommerce-admin-style', RZPWC_URL . 'assets/css/admin.css', [], $dev_suffix );
			}
		);
	}

	/**
	 * Add extra links as row meta on the plugin screen.
	 *
	 * @param  mixed $links Plugin Row Meta.
	 * @param  mixed $file  Plugin Base file.
	 * @return array
	 */
	public function plugin_row_meta( $links, $file ) {
		if ( RZPWC_BASENAME !== $file ) {
			return $links;
		}

		$more = [
			'<a href="https://wordpress.org/support/plugin/rzp-woocommerce/" target="_blank">' . esc_html__( 'Support', 'rzp-woocommerce' ) . '</a>',
			'<a href="https://wordpress.org/plugins/rzp-woocommerce/#faq" target="_blank">' . esc_html__( 'FAQ', 'rzp-woocommerce' ) . '</a>',
		];

		return array_merge( $links, $more );
	}

	/**
	 * Show action links on the plugin screen.
	 *
	 * @param  mixed $links Plugin Action links.
	 * @return array
	 */
	public function action_links( $links ) {
		$links[] = '<a href="' . admin_url( 'admin.php?page=wc-settings&tab=checkout&section=wc-razorpay' ) . '">' . esc_html__( 'Settings', 'rzp-woocommerce' ) . '</a>';
		
		return $links;
	}

	/**
	 * Declaring HPOS compatibility
	 */
	public function declare_compatibility() {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', RZPWC_FILE, true );
		}
	}

	/**
	 * Register WooCommerce gateway.
	 *
	 * @param  mixed $links Plugin Action links.
	 * @return array
	 */
	public function register_gateway( $gateways ) {
		$gateways[] = 'RZP_WC_Payment_Gateway'; // class name

		return $gateways;
	}

	/**
	 * Load Payment Gateway.
	 */
	public function load_gateway() {
		if ( class_exists( '\WC_Payment_Gateway' ) ) {
			require_once RZPWC_PATH . 'includes/class-payment.php';
			require_once RZPWC_PATH . 'includes/class-affordability-widget.php';
			RZP_WC_Affordability_Widget::init();
		}
	}

	/**
	 * Re-register the Razorpay webhook once after a plugin update so existing
	 * installations pick up the current event list without saving the settings.
	 *
	 * TODO (remove after 2027-12-31, at the latest by 2028-12-31): delete this
	 * migration - this method and its init hook, lock_webhook_events_update(),
	 * webhook_events_update_failed() with the admin notice it drives, and the
	 * webhook_events_version write in auto_enable_webhook().
	 */
	public function maybe_update_webhook_events() {
		if ( ! class_exists( 'RZP_WC_Payment_Gateway' ) ) {
			return;
		}

		$settings = get_option( 'woocommerce_wc-razorpay_settings', [] );
		if ( ! is_array( $settings ) || 'yes' !== ( $settings['webhook_enabled'] ?? '' ) || empty( $settings['webhook_secret'] ) ) {
			return;
		}

		$events_version = $settings['webhook_events_version'] ?? '';
		if ( $events_version && version_compare( $events_version, self::WEBHOOK_EVENTS_VERSION, '>=' ) ) {
			return;
		}

		// Retry at most 3 times per plugin version, one day apart.
		$attempt = $settings['webhook_events_update_attempt'] ?? [];
		if ( ! is_array( $attempt ) || ( $attempt['version'] ?? '' ) !== RZPWC_VERSION ) {
			$attempt = [
				'version' => RZPWC_VERSION,
				'count'   => 0,
				'time'    => 0,
			];
		}
		if ( (int) $attempt['count'] >= 3 || ( ! empty( $attempt['time'] ) && time() - (int) $attempt['time'] < DAY_IN_SECONDS ) ) {
			return;
		}

		// A site without a public address cannot receive webhooks - do not attempt the update.
		if ( ! RZP_WC_Payment_Gateway::is_public_host( get_home_url( null, '/wc-api/rzp-webhook/' ) ) ) {
			return;
		}

		if ( ! $this->lock_webhook_events_update() ) {
			return;
		}

		$attempt['count'] = (int) $attempt['count'] + 1;
		$attempt['time']  = time();
		$settings['webhook_events_update_attempt'] = $attempt;
		update_option( 'woocommerce_wc-razorpay_settings', $settings );

		$gateway = new RZP_WC_Payment_Gateway();
		$gateway->auto_enable_webhook( true );

		WP_Upgrader::release_lock( 'rzpwc_webhook_events_update' );
	}

	/**
	 * Acquire a short-lived lock so concurrent requests do not run the webhook
	 * event update at the same time.
	 *
	 * @return bool
	 */
	private function lock_webhook_events_update() {
		if ( ! class_exists( 'WP_Upgrader' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		}

		return WP_Upgrader::create_lock( 'rzpwc_webhook_events_update', 5 * MINUTE_IN_SECONDS );
	}

	/**
	 * Whether the automatic webhook event update has used all its attempts for
	 * the current plugin version without succeeding.
	 *
	 * @return bool
	 */
	private function webhook_events_update_failed() {
		$settings = get_option( 'woocommerce_wc-razorpay_settings', [] );
		if ( ! is_array( $settings ) || 'yes' !== ( $settings['webhook_enabled'] ?? '' ) || empty( $settings['webhook_secret'] ) ) {
			return false;
		}

		$events_version = $settings['webhook_events_version'] ?? '';
		if ( $events_version && version_compare( $events_version, self::WEBHOOK_EVENTS_VERSION, '>=' ) ) {
			return false;
		}

		$attempt = $settings['webhook_events_update_attempt'] ?? [];

		return is_array( $attempt ) && ( $attempt['version'] ?? '' ) === RZPWC_VERSION && (int) ( $attempt['count'] ?? 0 ) >= 3;
	}

	/**
	 * Registers WooCommerce Blocks integration.
	 */
	public function block_support() {
		if ( class_exists( '\Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType' ) ) {
			require_once RZPWC_PATH . 'includes/blocks/class-blocks-support.php';
			add_action(
				'woocommerce_blocks_payment_method_type_registration',
				function ( \Automattic\WooCommerce\Blocks\Payments\PaymentMethodRegistry $payment_method_registry ) {
					$payment_method_registry->register( new RZP_WC_Payment_Gateway_Blocks_Support() );
				}
			);
		}
	}

	/**
	 * Show internal admin notices.
	 */
	public function admin_notice() {
		if ( current_user_can( 'manage_woocommerce' ) && $this->webhook_events_update_failed() ) {
			$settings_url = admin_url( 'admin.php?page=wc-settings&tab=checkout&section=wc-razorpay' );
			?>
			<div class="notice notice-warning">
				<p><?php echo wp_kses_post( sprintf( /* translators: %s: URL of the Razorpay settings page. */ __( 'Razorpay webhook events could not be updated automatically. Please open the <a href="%s">Razorpay settings</a> page and save the settings once to update the webhook.', 'rzp-woocommerce' ), esc_url( $settings_url ) ) ); ?></p>
			</div>
			<?php
		}

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		// Check transient, if available display notice
		if ( get_transient( 'rzpwc-admin-notice-on-activation' ) ) {
			?>
			<div class="notice notice-success">
				<p><strong>
				<?php 
				/* translators: %s: Plugin Details. 1. Plugin Name, 2. Plugin Version, 3. Plugin Settings */
				printf( wp_kses_post( __( 'Thanks for installing %1$s v%2$s plugin. Click <a href="%3$s">here</a> to configure plugin settings.', 'rzp-woocommerce' ) ), 'Razorpay Payment Links for WooCommerce', esc_html( RZPWC_VERSION ), esc_url( admin_url( 'admin.php?page=wc-settings&tab=checkout&section=wc-razorpay' ) ) );
				?>
				</strong></p>
			</div> 
			<?php
			delete_transient( 'rzpwc-admin-notice-on-activation' );
		}

		$show_rating = true;
		if ( $this->calculate_time() > strtotime( '-7 days' )
			|| '1' === get_option( 'rzpwc_plugin_dismiss_rating_notice' )
			|| apply_filters( 'rzpwc_hide_sticky_rating_notice', false ) ) {
			$show_rating = false;
		}
	
		if ( $show_rating ) {
			$dismiss   = wp_nonce_url( add_query_arg( 'rzpwc_notice_action', 'dismiss_rating' ), 'rzpwc_notice_nonce' );
			$no_thanks = wp_nonce_url( add_query_arg( 'rzpwc_notice_action', 'no_thanks_rating' ), 'rzpwc_notice_nonce' );
			?>
			
			<div class="notice notice-success">
				<p><?php echo wp_kses_post( 'Hey, I noticed you\'ve been using Razorpay Payment Links for WooCommerce for more than 1 week – that’s awesome! Could you please do me a BIG favor and give it a <strong>5-star</strong> rating on WordPress? Just to help us spread the word and boost my motivation.', 'rzp-woocommerce' ); ?></p>
				<p><a href="https://wordpress.org/support/plugin/rzp-woocommerce/reviews/#new-post" target="_blank" class="button button-secondary" rel="noopener"><?php esc_html_e( 'Ok, you deserve it', 'rzp-woocommerce' ); ?></a>&nbsp;
				<a href="<?php echo esc_url( $dismiss ); ?>" class="already-did"><strong><?php esc_html_e( 'I already did', 'rzp-woocommerce' ); ?></strong></a>&nbsp;<strong>|</strong>
				<a href="<?php echo esc_url( $no_thanks ); ?>" class="later"><strong><?php esc_html_e( 'Nope&#44; maybe later', 'rzp-woocommerce' ); ?></strong></a></p>
			</div>
			<?php
		}
	
		$show_donate = false;
		if ( $this->calculate_time() > strtotime( '-10 days' )
			|| '1' === get_option( 'rzpwc_plugin_dismiss_donate_notice' )
			|| apply_filters( 'rzpwc_hide_sticky_donate_notice', false ) ) {
			$show_donate = false;
		}
	
		if ( $show_donate ) {
			$dismiss   = wp_nonce_url( add_query_arg( 'rzpwc_notice_action', 'dismiss_donate' ), 'rzpwc_notice_nonce' );
			$no_thanks = wp_nonce_url( add_query_arg( 'rzpwc_notice_action', 'no_thanks_donate' ), 'rzpwc_notice_nonce' );
			?>
			
			<div class="notice notice-success">
				<p><?php echo wp_kses_post( 'Hey, I noticed you\'ve been using Razorpay Payment Links for WooCommerce for more than 2 week – that’s awesome! If you like Razorpay Payment Links for WooCommerce and you are satisfied with the plugin, isn’t that worth a coffee or two? Please consider donating. Donations help me to continue support and development of this free plugin! Thank you very much!', 'rzp-woocommerce' ); ?></p>
				<p><a href="https://www.sayandatta.co.in/donate" target="_blank" class="button button-secondary" rel="noopener"><?php esc_html_e( 'Donate Now', 'rzp-woocommerce' ); ?></a>&nbsp;
				<a href="<?php echo esc_url( $dismiss ); ?>" class="already-did"><strong><?php esc_html_e( 'I already donated', 'rzp-woocommerce' ); ?></strong></a>&nbsp;<strong>|</strong>
				<a href="<?php echo esc_url( $no_thanks ); ?>" class="later"><strong><?php esc_html_e( 'Nope&#44; maybe later', 'rzp-woocommerce' ); ?></strong></a></p>
			</div>
			<?php
		}

		// Show Deprecate Settings Notice with rising frequency, completing the migration in 25 weeks.
		$rzpwc_settings         = get_option( 'woocommerce_wc-razorpay_settings', [] );
		$legacy_live_connection = ! empty( $rzpwc_settings['key_secret'] ) && empty( $rzpwc_settings['access_token'] );
		$legacy_test_connection = ! empty( $rzpwc_settings['test_key_secret'] ) && empty( $rzpwc_settings['test_access_token'] );
		if ( $legacy_live_connection || $legacy_test_connection ) {
			$deprecate_setting_notice_random_priority = get_transient( 'rzpwc_plugin_deprecate_setting_notice_random_priority' );
			if ( empty( $deprecate_setting_notice_random_priority ) ) {
				$from_date          = new DateTime( '2026-10-20' );
				$current_date       = new DateTime();
				$from_date_interval = $current_date->diff( $from_date );
				$weeks_passed       = floor( $from_date_interval->days / 7 );
				$weeks_passed       = ( $weeks_passed > 24 ) ? 24 : $weeks_passed;

				$deprecate_setting_notice_random_priority = strval( wp_rand( 1, 25 - $weeks_passed ) );
				set_transient( 'rzpwc_plugin_deprecate_setting_notice_random_priority', $deprecate_setting_notice_random_priority, WEEK_IN_SECONDS );
			}
			if ( '1' === $deprecate_setting_notice_random_priority ) {
				$deprecate_setting_message = sprintf(
					'%1$s You are using deprecated configurations for Razorpay Gateway. Kindly configure it again on the %2$s page. The deprecated setting will stop working in the future.',
					'<strong>Razorpay Payment Links for WooCommerce</strong> —',
					'<a target="_blank" href="' . admin_url( 'admin.php?page=wc-settings&tab=checkout&section=wc-razorpay' ) . '">WooCommerce Payment Setting</a>'
				);
				?>

			<div class="notice notice-info">
				<p><?php echo wp_kses_post( $deprecate_setting_message ); ?></p>
			</div>
				<?php
			}
		}
	}

	/**
	 * Dismiss admin notices.
	 */
	public function dismiss_notice() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		// Check for Rating Notice
		if ( get_option( 'rzpwc_plugin_no_thanks_rating_notice' ) === '1'
			&& get_option( 'rzpwc_plugin_dismissed_time' ) <= strtotime( '-10 days' ) ) {
			delete_option( 'rzpwc_plugin_dismiss_rating_notice' );
			delete_option( 'rzpwc_plugin_no_thanks_rating_notice' );
		}

		// Check for Donate Notice
		if ( get_option( 'rzpwc_plugin_no_thanks_donate_notice' ) === '1'
			&& get_option( 'rzpwc_plugin_dismissed_time_donate' ) <= strtotime( '-14 days' ) ) {
			delete_option( 'rzpwc_plugin_dismiss_donate_notice' );
			delete_option( 'rzpwc_plugin_no_thanks_donate_notice' );
		}

		if ( ! isset( $_REQUEST['rzpwc_notice_action'] ) || empty( $_REQUEST['rzpwc_notice_action'] ) ) {
			return;
		}

		check_admin_referer( 'rzpwc_notice_nonce' );

		$notice      = sanitize_text_field( wp_unslash( $_REQUEST['rzpwc_notice_action'] ) );
		$notice      = explode( '_', $notice );
		$notice_type = end( $notice );
		array_pop( $notice );
		$notice_action = join( '_', $notice );

		if ( 'dismiss' === $notice_action ) {
			update_option( 'rzpwc_plugin_dismiss_' . $notice_type . '_notice', '1' );
		}

		if ( 'no_thanks' === $notice_action ) {
			update_option( 'rzpwc_plugin_no_thanks_' . $notice_type . '_notice', '1' );
			update_option( 'rzpwc_plugin_dismiss_' . $notice_type . '_notice', '1' );
			if ( 'donate' === $notice_type ) {
				update_option( 'rzpwc_plugin_dismissed_time_donate', time() );
			} else {
				update_option( 'rzpwc_plugin_dismissed_time', time() );
			}
		}

		wp_safe_redirect( remove_query_arg( [ 'rzpwc_notice_action', '_wpnonce' ] ) );
		exit;
	}

	/**
	 * Calculate install time.
	 */
	private function calculate_time() {
		$installed_time = get_option( 'rzpwc_plugin_installed_time' );
		if ( ! $installed_time ) {
			$installed_time = time();
			update_option( 'rzpwc_plugin_installed_time', $installed_time );
		}
		return $installed_time;
	}
}

/**
 * Returns the main instance of RZPWC to prevent the need to use globals.
 *
 * @return RZPWC
 */
function rzpwc() {
	return RZPWC::get();
}

// Start it.
rzpwc();
