<?php
/**
 * The admin-facing functionality of the plugin.
 *
 * @package    Razorpay Payment Links for WooCommerce
 * @subpackage Includes
 * @author     KnitPay
 * @license    http://www.gnu.org/licenses/ GNU General Public License
 */

// If this file is called directly, abort!!!
defined( 'ABSPATH' ) || exit;

/**
 * RZP_WC_Payment_Gateway class.
 *
 * @class Main payment gateway class of the plugin.
 */
class RZP_WC_Payment_Gateway extends \WC_Payment_Gateway {

	/**
	 * Whether or not logging is enabled
	 *
	 * @var bool
	 */
	public static $log_enabled = false;

	/**
	 * Logger instance
	 *
	 * @var WC_Logger
	 */
	public static $log = false;

	protected $thank_you;
	protected $api_type;
	protected $test_mode;
	protected $key_id;
	protected $key_secret;
	protected $access_token;
	protected $refresh_token;
	protected $webhook_enabled;
	protected $webhook_secret;
	protected $expires_at;
	protected $sms_notification;
	protected $email_notification;
	protected $reminder;
	protected $link_expire;
	protected $gateway_fee;
	protected $instant_refund;
	protected $debug;
	protected $api_mode;
	protected $ref;
	protected $status;

	const KNIT_PAY_OAUTH_SERVER_URL        = 'https://oauth-server.knitpay.org/api/';
	const GATEWAY_ID                       = 'rzp-woocommerce';
	const RENEWAL_TIME_BEFORE_TOKEN_EXPIRE = 15 * MINUTE_IN_SECONDS; // 15 minutes.

	/**
	 * Class constructor
	 */
	public function __construct() {

		$this->id                 = 'wc-razorpay'; // payment gateway plugin ID
		$this->icon               = apply_filters( 'rzpwc_custom_gateway_icon', RZPWC_URL . 'includes/images/logo.png' ); // URL of the icon that will be displayed on checkout page near your gateway name
		$this->has_fields         = false; // in case need a custom credit card form
		$this->method_title       = __( 'Razorpay Payment Gateway', 'rzp-woocommerce' );
		$this->method_description = __( 'Allow customers to securely pay using Credit/Debit Cards, NetBanking, UPI, Wallets, QR Codes via Razorpay Payment Links.', 'rzp-woocommerce' ); // will be displayed on the options page
		$this->order_button_text  = __( 'Proceed to Payment', 'rzp-woocommerce' );
		$this->supports           = [
			'products',
			'refunds',
		];

		// Method with all the options fields
		$this->init_form_fields();

		// Load the settings.
		$this->init_settings();

		$this->enabled            = $this->get_option( 'enabled' );
		$this->title              = $this->get_option( 'title' );
		$this->description        = $this->get_option( 'description' );
		$this->thank_you          = $this->get_option( 'thank_you' );
		$this->api_type           = $this->get_saved_api_type();
		$this->test_mode          = 'yes' === $this->get_option( 'testmode' );
		$setting_prefix           = $this->test_mode ? 'test_' : '';
		$this->key_id             = $this->get_option( $setting_prefix . 'key_id' );
		$this->key_secret         = $this->get_option( $setting_prefix . 'key_secret' );
		$this->access_token       = $this->get_option( $setting_prefix . 'access_token' );
		$this->refresh_token      = $this->get_option( $setting_prefix . 'refresh_token' );
		$this->expires_at         = $this->get_option( $setting_prefix . 'expires_at' );
		$this->webhook_enabled    = $this->get_option( 'webhook_enabled' );
		$this->webhook_secret     = $this->get_option( 'webhook_secret' );
		$this->sms_notification   = $this->get_option( 'sms_notification' );
		$this->email_notification = $this->get_option( 'email_notification' );
		$this->reminder           = $this->get_option( 'reminder' );
		$this->link_expire        = $this->get_option( 'link_expire' );
		$this->gateway_fee        = $this->get_option( 'gateway_fee' );
		$this->instant_refund     = $this->get_option( 'instant_refund' );
		$this->debug              = 'yes' === $this->get_option( 'debug_mode', 'no' );
		self::$log_enabled        = $this->debug;

		if ( $this->test_mode ) {
			$this->title .= ' ' . __( '(Test Mode)', 'rzp-woocommerce' );
			/* translators: %s: Link to Razorpay testing guide page */
			$this->description .= ' ' . sprintf( __( 'TESTING MODE ENABLED. You can use Razorpay testing accounts only. See the <a href="%s" target="_blank">Razorpay Testing Guide</a> for more details.', 'rzp-woocommerce' ), 'https://razorpay.com/docs/payment-gateway/test-card-details/' );
			$this->description  = trim( $this->description );
		}

		$this->api_mode = 'invoice';
		$this->ref      = 'receipt';
		$this->status   = 'issued';
		if ( $this->api_type === 'standard' ) {
			$this->api_mode = 'payment_link';
			$this->ref      = 'reference_id';
			$this->status   = 'created';
		}

		// This action hook saves the settings
		if ( version_compare( WOOCOMMERCE_VERSION, '2.0.0', '>=' ) ) {
			add_action( 'woocommerce_update_options_payment_gateways_' . $this->id, [ $this, 'process_admin_options' ] );
		} else {
			add_action( 'woocommerce_update_options_payment_gateways', [ $this, 'process_admin_options' ] );
		}

		// Connection Redirect Listener.
		self::update_connection_status();

		// Schedule next refresh token if not done before.
		self::schedule_next_refresh_access_token( 'test', $this->get_option( 'test_expires_at' ) );
		self::schedule_next_refresh_access_token( 'live', $this->get_option( 'expires_at' ) );

		// verify payment from redirection
		add_action( 'woocommerce_api_rzp-payment', [ $this, 'capture_payment' ] );
		
		// verify payment from webhook
		add_action( 'woocommerce_api_rzp-webhook', [ $this, 'process_webhook' ] );
		
		// cancel invoice if order paid via other payment gateways
		add_action( 'woocommerce_order_status_processing', [ $this, 'cancel_payment_link' ], 10, 1 );
		
		// cancel invoice if order cancelled
		add_action( 'woocommerce_order_status_cancelled', [ $this, 'cancel_payment_link' ], 10, 1 );
		
		// add custom text on thankyou page
		add_filter( 'woocommerce_thankyou_order_received_text', [ $this, 'order_received_text' ], 10, 2 );
		
		// change wc payment link if exists razorpay link
		add_filter( 'woocommerce_get_checkout_payment_url', [ $this, 'custom_checkout_url' ], 10, 2 );
		
		// Get new access token if it's about to get expired.
		add_action( 'rzp_woocommerce_refresh_access_token', [ $this, 'refresh_access_token' ], 10, 1 );
		
		if ( ! $this->is_valid_for_use() ) {
			$this->enabled = 'no';
		}
	}

	/**
	 * Get the API type stored for this installation.
	 *
	 * @return string
	 */
	private function get_saved_api_type() {
		$settings = get_option( 'woocommerce_wc-razorpay_settings', [] );

		if ( ! isset( $settings['api_type'] ) ) {
			return 'standard';
		}

		return 'standard' === $settings['api_type'] ? 'standard' : 'legacy';
	}
	
	/**
	 * Logging method.
	 *
	 * @param string $message Log message.
	 * @param string $level Optional. Default 'info'. Possible values:
	 *                      emergency|alert|critical|error|warning|notice|info|debug.
	 */
	public static function log( $message, $level = 'info' ) {
		if ( self::$log_enabled ) {
			if ( empty( self::$log ) ) {
				self::$log = wc_get_logger();
			}
			self::$log->log( $level, $message, [ 'source' => 'razorpay' ] );
		}
	}
	
	/**
	 * Processes and saves options.
	 * If there is an error thrown, will continue to save and validate fields, but will leave the erroring field out.
	 *
	 * @return bool was anything saved?
	 */
	public function process_admin_options() {
		$saved = parent::process_admin_options();

		// Take action if Connect/Disconnect button is clicked..
		$rzp_woocommerce_connect_action = array_key_exists( 'rzp-woocommerce-connect-action', $_POST ) ? \sanitize_text_field( \wp_unslash( $_POST['rzp-woocommerce-connect-action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified immediately below before the action is acted upon.
		$rzp_woocommerce_connect_mode   = array_key_exists( 'rzp-woocommerce-connect-mode', $_POST ) ? \sanitize_text_field( \wp_unslash( $_POST['rzp-woocommerce-connect-mode'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified immediately below.

		if ( '' !== $rzp_woocommerce_connect_action ) {
			$connect_nonce_verified = isset( $_POST['rzpwc-connect-nonce'] ) && wp_verify_nonce( \sanitize_text_field( \wp_unslash( $_POST['rzpwc-connect-nonce'] ) ), 'rzpwc-connect-action' );
			if ( ! $connect_nonce_verified ) {
				\WC_Admin_Settings::add_error( __( 'Razorpay connection action could not be verified. Please try again.', 'rzp-woocommerce' ) );
				return $saved;
			}

			if ( ! in_array( $rzp_woocommerce_connect_mode, [ 'live', 'test' ], true ) ) {
				return $saved;
			}
		}

		if ( 'connect' === $rzp_woocommerce_connect_action ) {
			return $this->connect( $rzp_woocommerce_connect_mode );
		} elseif ( 'disconnect' === $rzp_woocommerce_connect_action ) {
			return $this->clear_config( $rzp_woocommerce_connect_mode );
		}
		
		// auto enable webhook
		$this->auto_enable_webhook();
		
		// Maybe clear logs.
		if ( 'yes' !== $this->get_option( 'debug_mode', 'no' ) ) {
			if ( empty( self::$log ) ) {
				self::$log = wc_get_logger();
			}
			self::$log->clear( 'razorpay' );
		}
		
		return $saved;
	}
	
	/**
	 * Check if this gateway is enabled and available in the user's country.
	 *
	 * @return bool
	 */
	public function is_valid_for_use() {
		return in_array(
			get_woocommerce_currency(),
			apply_filters(
				'rzpwc_gateway_supported_currencies',
				[ 'AED', 'ALL', 'AMD', 'ARS', 'AUD', 'AWG', 'BBD', 'BDT', 'BMD', 'BND', 'BOB', 'BSD', 'BWP', 'BZD', 'CAD', 'CHF', 'CNY', 'COP', 'CRC', 'CUP', 'CZK', 'DKK', 'DOP', 'DZD', 'EGP', 'ETB', 'EUR', 'FJD', 'GBP', 'GIP', 'GHS', 'GMD', 'GTQ', 'GYD', 'HKD', 'HNL', 'HRK', 'HTG', 'HUF', 'IDR', 'ILS', 'INR', 'JMD', 'KES', 'KGS', 'KHR', 'KYD', 'KZT', 'LAK', 'LBP', 'LKR', 'LRD', 'LSL', 'MAD', 'MDL', 'MKD', 'MMK', 'MNT', 'MOP', 'MUR', 'MVR', 'MWK', 'MXN', 'MYR', 'NAD', 'NGN', 'NIO', 'NOK', 'NPR', 'NZD', 'PEN', 'PGK', 'PHP', 'PKR', 'QAR', 'RUB', 'SAR', 'SCR', 'SEK', 'SGD', 'SLL', 'SOS', 'SSP', 'SVC', 'SZL', 'THB', 'TTD', 'TZS', 'USD', 'UYU', 'UZS', 'YER', 'ZAR' ]
			),
			true
		);
	}
	
	/**
	 * Admin Panel Options.
	 * - Options for bits like 'title' and availability on a country-by-country basis.
	 *
	 * @since 1.0.0
	 */
	public function admin_options() {
		if ( $this->is_valid_for_use() ) {
			parent::admin_options();

			// Affordability Widget status row below the gateway settings table.
			if ( class_exists( 'RZP_WC_Affordability_Widget' ) ) {
				RZP_WC_Affordability_Widget::gateway_page_footer();
			}
		} else {
			?>
			<div class="inline error">
				<p>
					<strong><?php esc_html_e( 'Gateway disabled', 'rzp-woocommerce' ); ?></strong>: 
							<?php 
							/* translators: %s: Link to Razorpay currency page */
							printf( wp_kses_post( __( 'Razorpay does not support your store currency. Please check the supported currency list from <a href="%s" target="_blank">here</a>.', 'rzp-woocommerce' ) ), esc_url( 'https://razorpay.com/docs/international-payments/#supported-currencies' ) );
							?>
				</p>
			</div>
			<?php
		}
	}

	/**
	 * Initialise Gateway Settings Form Fields.
	 */
	public function init_form_fields() {
		// Show only connect button if not connected.
		$test_access_token = $this->get_option( 'test_access_token' );
		$live_access_token = $this->get_option( 'access_token' );
		if ( empty( $test_access_token ) && empty( $live_access_token ) ) {
			$this->form_fields = [
				'razorpay_connect_button' => [
					'type' => 'razorpay_connect_button',
				],
			];
			return;
		}

		$this->form_fields = [
			'enabled'                 => [
				'title'       => __( 'Enable/Disable:', 'rzp-woocommerce' ),
				'label'       => __( 'Enable Razorpay Payment Gateway', 'rzp-woocommerce' ),
				'type'        => 'checkbox',
				'description' => __( 'Enable Razorpay Payment Gateway for this website.', 'rzp-woocommerce' ),
				'default'     => 'yes',
				'desc_tip'    => false,
			],
			'razorpay_connect_button' => [
				'type' => 'razorpay_connect_button',
			],
			'title'                   => [
				'title'       => __( 'Title:', 'rzp-woocommerce' ),
				'type'        => 'text',
				'description' => __( 'This controls the title which the user sees during checkout.', 'rzp-woocommerce' ),
				'default'     => __( 'Pay with Razorpay', 'rzp-woocommerce' ),
				'desc_tip'    => false,
			],
			'description'             => [
				'title'       => __( 'Description:', 'rzp-woocommerce' ),
				'type'        => 'textarea',
				'description' => __( 'This controls the description which the user sees during checkout.', 'rzp-woocommerce' ),
				'desc_tip'    => false,
				'default'     => __( 'Pay securely by Credit or Debit card or Internet Banking or UPI or QR Code or Wallets through Razorpay.', 'rzp-woocommerce' ),
			],
			'thank_you'               => [
				'title'       => __( 'Thank You Message:', 'rzp-woocommerce' ),
				'type'        => 'textarea',
				'description' => __( 'This displays a message to customer after a successful payment is made.', 'rzp-woocommerce' ),
				'desc_tip'    => false,
				'default'     => __( 'Thank you for shopping with us. Your account has been charged and your transaction is successful. We will be processing your order soon.', 'rzp-woocommerce' ),
			],
			'api_details'             => [
				'title'       => __( 'Razorpay Connection', 'rzp-woocommerce' ),
				'type'        => 'title',
				'description' => '',
			],
			'api_type'                => [
				'title'       => __( 'Razorpay API Type:', 'rzp-woocommerce' ),
				'type'        => 'select',
				'description' => sprintf( '%s <a href="https://razorpay.com/docs/payments/payment-links/apis/#which-api-version-to-use" target="_blank">%s</a>', __( 'Select the Razorpay API Type here.', 'rzp-woocommerce' ), __( 'Check which API Version to Use', 'rzp-woocommerce' ) ),
				'desc_tip'    => false,
				'default'     => 'standard',
				'options'     => [
					'standard' => __( 'Standard API', 'rzp-woocommerce' ),
					'legacy'   => __( 'Legacy API', 'rzp-woocommerce' ),
				],
			],
			'testmode'                => [
				'title'       => __( 'Test Mode:', 'rzp-woocommerce' ),
				'label'       => __( 'Enable Test Mode', 'rzp-woocommerce' ),
				'type'        => 'checkbox',
				'description' => __( 'Run the Razorpay Payment Gateway in test mode.', 'rzp-woocommerce' ),
				'default'     => 'yes',
				'desc_tip'    => false,
			],
			'webhook_details'         => [
				'title'       => __( 'Razorpay Webhook', 'rzp-woocommerce' ),
				'type'        => 'title',
				// translators: 1: Webhook URL of the store, 2: Captured payment event name, 3: Refund created event name, 4: Payment link paid event name.
				'description' => sprintf( __( 'Webhook URL: %1$sWhen you save these settings, the plugin attempts to register this webhook automatically for the "%2$s", "%3$s" and "%4$s" events. If it is not listed under Razorpay "Settings > Webhooks", add it manually with the same URL and events.', 'rzp-woocommerce' ), '<span style="color: #0073aa;">' . get_home_url() . '/wc-api/rzp-webhook/</span><br>', 'payment.captured', 'refund.created', 'payment_link.paid' ),
			],
			'webhook_enabled'         => [
				'title'       => __( 'Razorpay Webhook:', 'rzp-woocommerce' ),
				'label'       => __( 'Enable Razorpay Webhook', 'rzp-woocommerce' ),
				'type'        => 'checkbox',
				'description' => __( 'Use the above webhook URL in Razorpay "Settings > Webhooks".', 'rzp-woocommerce' ),
				'default'     => 'no',
				'desc_tip'    => false,
			],
			'webhook_secret'          => [
				'title'       => __( 'Webhook Secret Key:', 'rzp-woocommerce' ),
				'type'        => 'password',
				'description' => __( 'Leave this field empty to let the plugin generate the webhook secret automatically. If you configure the webhook manually in the Razorpay Dashboard, enter the same secret here and there.', 'rzp-woocommerce' ),
				'desc_tip'    => false,
			],
			'configure'               => [
				'title'       => __( 'Razorpay Settings', 'rzp-woocommerce' ),
				'type'        => 'title',
				'description' => '',
			],
			'sms_notification'        => [
				'title'       => __( 'SMS Notification:', 'rzp-woocommerce' ),
				'label'       => __( 'Enable/Disable', 'rzp-woocommerce' ),
				'type'        => 'checkbox',
				'description' => __( 'Enable this option to send payment links to your customer\'s Mobile Number as a SMS.', 'rzp-woocommerce' ),
				'default'     => 'no',
				'desc_tip'    => false,
			],
			'email_notification'      => [
				'title'       => __( 'Email Notification:', 'rzp-woocommerce' ),
				'label'       => __( 'Enable/Disable', 'rzp-woocommerce' ),
				'type'        => 'checkbox',
				'description' => __( 'Enable this option to send payment links to your customer\'s Email Address as a Email.', 'rzp-woocommerce' ),
				'default'     => 'no',
				'desc_tip'    => false,
			],
			'reminder'                => [
				'title'       => __( 'Payment Reminder:', 'rzp-woocommerce' ),
				'label'       => __( 'Enable/Disable', 'rzp-woocommerce' ),
				'type'        => 'checkbox',
				'description' => __( 'Enable this option to send payment reminder alerts to your customers if they do not completed their payment yet. It only works when you will enable Payment Reminder from your Razorpay Account.', 'rzp-woocommerce' ),
				'default'     => 'no',
				'desc_tip'    => false,
			],
			'link_expire'             => [
				'title'       => __( 'Payment Link Auto Expire:', 'rzp-woocommerce' ),
				'label'       => __( 'Enable/Disable', 'rzp-woocommerce' ),
				'type'        => 'checkbox',
				'description' => __( 'Enable this option to auto expire payment links depending on hold stock duration. It will work only when Stock Management is enabled in WooCommerce Settings.', 'rzp-woocommerce' ),
				'default'     => 'no',
				'desc_tip'    => false,
			],
			'gateway_fee'             => [
				'title'       => __( 'Payment Gateway Fees:', 'rzp-woocommerce' ),
				'label'       => __( 'Collect Gateway Fees from Customer', 'rzp-woocommerce' ),
				'type'        => 'checkbox',
				'description' => __( 'Enable this option to collect the Razorpay Gateway Fee from your customers for the payments they make. Gateway fees will be automatically excluded if a refund is made from WordPress dashboard.', 'rzp-woocommerce' ),
				'default'     => 'no',
				'desc_tip'    => false,
			],
			'instant_refund'          => [
				'title'       => __( 'Instant Refund:', 'rzp-woocommerce' ),
				'label'       => __( 'Enable/Disable', 'rzp-woocommerce' ),
				'type'        => 'checkbox',
				'description' => __( 'Enable this option to refund instantly. It will only work if Instant Refund is enabled on your Razorpay account.', 'rzp-woocommerce' ),
				'default'     => 'no',
				'desc_tip'    => false,
			],
			'debug_mode'              => [
				'title'       => __( 'Debug Mode:', 'rzp-woocommerce' ),
				'label'       => __( 'Enable/Disable', 'rzp-woocommerce' ),
				'type'        => 'checkbox',
				'description' => __( 'Enable this option to view the detailed communication between the Gateway API and WooCommerce in a WooCommerce log file.', 'rzp-woocommerce' ),
				'default'     => 'no',
				'desc_tip'    => false,
			],
		];

		if ( 'legacy' !== $this->get_saved_api_type() ) {
			unset( $this->form_fields['api_type'] );
		}
	}
		
	/*
		* Processing the payments
		*/
	public function process_payment( $order_id ) {
		$this->log( "Creating Razorpay Payment Link for Order ID: $order_id" );
		
		// we need it to get any order details
		$order = wc_get_order( $order_id );

		// get order meta
		$pay_url = $order->get_meta( '_rzp_payment_url', true );

		// the stored amount (in paise) tells us whether the payable amount changed since the link was created
		$link_amount = $order->get_meta( '_rzp_payment_link_amount', true );

		$amount_paise = self::calculate_payment_link_amount( $order, $this->gateway_fee );

		if ( ! empty( $pay_url ) && (int) $link_amount === $amount_paise ) {
			// add details to log
			$this->log( 'Payment Link already exists: ' . esc_url( $pay_url ) );
			// Redirect to the the payment page
			return [
				'result'   => 'success',
				'redirect' => apply_filters( 'rzpwc_payment_init_redirect', esc_url( $pay_url ), $order ),
			];
		} elseif ( ! empty( $pay_url ) ) {
			// the stored link no longer matches the payable amount - cancel it before creating a fresh one
			self::maybe_invalidate_payment_link( $order->get_id(), $order );
		}

		/**
		 * Array with parameters for API interaction
		 */
		$args = [
			'type'            => 'link',
			'view_less'       => 1,
			'amount'          => $amount_paise,
			'currency'        => $this->get_wc_order_currency( $order ),
			'description'     => 'Order ID: ' . $order->get_order_number(),
			$this->ref        => substr( $order->get_order_key(), 0, 40 ),
			'customer'        => $this->get_wc_customer_info( $order ),
			'reminder_enable' => ( $this->reminder === 'yes' ) ? true : false,
			'sms_notify'      => ( $this->sms_notification === 'yes' ) ? 1 : 0,
			'email_notify'    => ( $this->email_notification === 'yes' ) ? 1 : 0,
			'notes'           => array_merge(
				$this->get_wc_customer_info( $order ),
				[
					'wc_order_id'       => $order_id,
					'wc_order_number'   => $order->get_order_number(),
					'knitpay_extension' => 'rzp-wc',
					'rzp_wc_version'    => RZPWC_VERSION,
					'php_version'       => PHP_VERSION,
					'website_url'       => home_url( '/' ),
				] 
			),
			'callback_url'    => trailingslashit( get_home_url( null, 'wc-api/rzp-payment' ) ),
			'callback_method' => 'get',
		];

		if ( 'standard' === $this->api_type ) {
			unset( $args['type'] );
			unset( $args['view_less'] );
			unset( $args['sms_notify'] );
			unset( $args['email_notify'] );
			
			$args['notify']['sms']   = ( $this->sms_notification === 'yes' ) ? true : false;
			$args['notify']['email'] = ( $this->email_notification === 'yes' ) ? true : false;
			$args['upi_link']        = false;
		}

		$held_duration = apply_filters( 'rzpwc_payment_link_expire_duration', get_option( 'woocommerce_hold_stock_minutes' ) );
		if ( $this->link_expire === 'yes' && 'yes' === get_option( 'woocommerce_manage_stock' ) && $held_duration >= 1 ) { 
			$args['expire_by'] = time() + ( absint( $held_duration ) * 60 ); 
		} 

		$args = apply_filters( 'rzpwc_payment_init_payload', $args, $order, $this->test_mode );

		$this->log( 'Data sent for creating Payment Link: ' . wc_print_r( $args, true ) );

		do_action( 'rzpwc_after_payment_init', $order_id, $order );

		// make api request
		$response = $this->api_data( $this->api_mode . 's/', wp_json_encode( $args ) );

		// check is not error
		if ( is_wp_error( $response ) ) {
			// log
			$this->log( 'Payment Link Generation Failed: ' . $response->get_error_message(), 'error' );
				
			// add error notice
			wc_add_notice( __( 'Error Occured! Please change API Type form plugin settings or contact with Site Administrator to resolve this issue.', 'rzp-woocommerce' ), 'error' );

			return [
				'result'       => 'failure',
				'redirect'     => wc_get_checkout_url(),
				'errorMessage' => __( 'Error Occured! Please change API Type form plugin settings or contact with Site Administrator to resolve this issue.', 'rzp-woocommerce' ),
			];

		} else {
			// get data
			$body = json_decode( wp_remote_retrieve_body( $response ), true );
			
			$this->log( 'Razorpay response on creating Payment Link: ' . wc_print_r( $body, true ) );

			// check the json response from Razorpay payment processor
			if ( isset( $body['status'] ) && $this->status === $body['status'] ) {
				// we received the payment init request
				$order->update_status( apply_filters( 'rzpwc_order_status_on_payment_init', 'pending' ) );

				// update post metas
				$order->update_meta_data( '_rzp_invoice_id', esc_attr( $body['id'] ) );
				$order->update_meta_data( '_rzp_payment_url', esc_url( $body['short_url'] ) );
				$order->update_meta_data( '_rzp_payment_link_amount', $amount_paise );

				// add some order notes
				$order->add_order_note( __( 'Payment is Pending against this order. URL: ', 'rzp-woocommerce' ) . esc_url( $body['short_url'] ), false );
				$order->save();
				
				if ( apply_filters( 'rzpwc_payment_empty_cart', false ) ) {
					// Empty cart
					WC()->cart->empty_cart();
				}

				// Redirect to the the payment page
				return [
					'result'   => 'success',
					'redirect' => apply_filters( 'rzpwc_payment_init_redirect', esc_url( $body['short_url'] ), $order ),
				];
			} elseif ( isset( $body['error'] ) ) {
				// log
				$this->log( __( 'Error Occured: ', 'rzp-woocommerce' ) . esc_attr( $body['error']['code'] ) . ' : ' . esc_attr( $body['error']['description'] ) );
				
				// add order note
				$order->add_order_note( esc_attr( $body['error']['code'] ) . ' : ' . esc_attr( $body['error']['description'] ), false );
	
				// add error notice
				wc_add_notice( esc_attr( $body['error']['code'] ) . ' : ' . esc_attr( $body['error']['description'] ), 'error' );

				return [
					'result'       => 'failure',
					'redirect'     => wc_get_checkout_url(),
					'errorMessage' => esc_attr( $body['error']['code'] ) . ' : ' . esc_attr( $body['error']['description'] ),
				];
			}                
		}
	}

	/**
	 * Can the order be refunded via Razorpay?
	 *
	 * @param  WC_Order $order Order object.
	 * @return bool
	 */
	public function can_refund_order( $order ) {
		$has_api_creds = false;

		if ( $this->test_mode ) {
			$has_api_creds = $this->get_option( 'test_key_id' );
		} else {
			$has_api_creds = $this->get_option( 'key_id' );
		}

		return $order && $order->get_transaction_id() && $has_api_creds;
	}
	
	/**
	 * Process a refund if supported.
	 *
	 * @param  int    $order_id Order ID.
	 * @param  float  $amount Refund amount.
	 * @param  string $reason Refund reason.
	 * @return bool|WP_Error
	 */
	public function process_refund( $order_id, $amount = null, $reason = '' ) {
		// we need it to get any order details
		$order = wc_get_order( $order_id );

		if ( ! $this->can_refund_order( $order ) ) {
			$this->log( 'Refund can\'t be initiated. Please check your plugin settings. Order ID: ' . $order->get_id() );

			return new WP_Error( 'error', __( 'Refund can\'t be initiated. Please check your plugin settings.', 'rzp-woocommerce' ) );
		}
	
		// get order meta
		$payment_id = $order->get_transaction_id();
		$refund_ids = maybe_unserialize( $order->get_meta( '_rzp_refund_ids', true ) );
		if ( empty( $refund_ids ) ) {
			$refund_ids = [];
		}
		
		// build array
		$args = [];

		// amount
		if ( ! is_null( $amount ) ) {
			$args['amount'] = (int) round( $amount * 100 );
		}

		$args['speed'] = ( $this->instant_refund === 'yes' ) ? 'optimum' : 'normal';

		// add notes to array
		$args['notes']['comment']             = ! empty( $reason ) ? $reason : __( 'No reason specified!', 'rzp-woocommerce' );
		$args['notes']['wc_order_id']         = $order->get_id();
		$args['notes']['wc_order_number']     = $order->get_order_number();
		$args['notes']['refund_from_website'] = true;
		$args['notes']['source']              = 'woocommerce';

		$args = apply_filters( 'rzpwc_payment_refund_payload', $args, $order );

		$this->log( 'Data sent for Refund: ' . wc_print_r( $args, true ) );

		// make api request
		$response = $this->api_data( 'payments/' . $payment_id . '/refund', wp_json_encode( $args ) );

		if ( is_wp_error( $response ) ) {
			$this->log( 'Refund Capture Failed: ' . $response->get_error_message(), 'error' );
				
			/* translators: %s: Razorpay gateway error message */
			$order->add_order_note( sprintf( __( 'Refund could not be captured: %s', 'rzp-woocommerce' ), $response->get_error_message() ) );
			
			return new WP_Error( 'error', $response->get_error_message() );
		} else {
				
			$body = json_decode( wp_remote_retrieve_body( $response ), true );

			$this->log( 'Response from server on Refund: ' . wc_print_r( $body, true ) );

			// check the json response from Razorpay payment processor
			if ( isset( $body['entity'] ) && $body['entity'] === 'refund' ) {
				$refund_ids[] = esc_attr( $body['id'] );
				
				// add order note
				// translators: 1: Refunded amount, 2: Refund id, 3: Refund reason.
				$order->add_order_note( sprintf( __( 'Amount Refunded. Rs. %1$s<br>Refund ID: %2$s<br>Reason: %3$s', 'rzp-woocommerce' ), esc_attr( round( $body['amount'] / 100 ) ), esc_attr( $body['id'] ), esc_attr( $body['notes']['comment'] ?? '' ) ), false );
				
				// store refund id to meta
				$order->update_meta_data( '_rzp_refund_id', esc_attr( $body['id'] ) );
				$order->update_meta_data( '_rzp_refund_ids', maybe_serialize( $refund_ids ) );
				$order->delete_meta_data( '_rzp_payment_url' );
				$order->save();

				return true;
			} elseif ( isset( $body['error'] ) ) {
				// refund note
				$this->log( __( 'Refund Error Occured: ', 'rzp-woocommerce' ) . esc_attr( $body['error']['code'] ) . ' : ' . esc_attr( $body['error']['description'] ) );
	
				return new WP_Error( 'error', esc_attr( $body['error']['code'] ) . ' : ' . esc_attr( $body['error']['description'] ) );
			}
		}
			
		return false;
	}

	/**
	 * Process a payment capture.
	 */
	public function capture_payment() {
		// check server request method
		if ( empty( $_SERVER['REQUEST_METHOD'] ) || 'GET' !== $_SERVER['REQUEST_METHOD'] ) {
			// create redirect
			wp_safe_redirect( home_url() );
			exit;
		}

		// check GET veriables
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Razorpay hosted page redirect callback; request validity is authenticated below by verifying the razorpay_signature HMAC against the stored credentials.
		if ( ! isset( $_GET['razorpay_payment_id'], $_GET[ 'razorpay_' . $this->api_mode . '_id' ], $_GET[ 'razorpay_' . $this->api_mode . '_' . $this->ref ], $_GET[ 'razorpay_' . $this->api_mode . '_status' ], $_GET['razorpay_signature'] ) ) {
			$this->log( 'Missing the nessesary GET variables.' );
			// create redirect
			wp_safe_redirect( home_url() );
			exit;
		}

		$ref        = sanitize_text_field( wp_unslash( $_GET[ 'razorpay_' . $this->api_mode . '_' . $this->ref ] ) );
		$payment_id = sanitize_text_field( wp_unslash( $_GET['razorpay_payment_id'] ) );
		$link_id    = sanitize_text_field( wp_unslash( $_GET[ 'razorpay_' . $this->api_mode . '_id' ] ) );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		// get wc order id
		$order_id = wc_get_order_id_by_order_key( $ref );

		// generate order
		$order = wc_get_order( $order_id );

		// check if it an order
		if ( ! is_a( $order, 'WC_Order' ) ) {
			$title = __( 'Order can\'t be found against this payment. If the money deducted from your account, please contact with Site Administrator for further action. Thanks for your understanding.', 'rzp-woocommerce' );
					
			wp_die( esc_html( $title ), esc_html( get_bloginfo( 'name' ) ) );
			exit;
		}

		// the payment must belong to the link stored for this order - the callback may report a different (older/stale) link id
		$stored_link_id = (string) $order->get_meta( '_rzp_invoice_id', true );

		if ( $stored_link_id !== $link_id ) {
			$this->log( 'Payment Link ID mismatch! Stored: ' . $stored_link_id . ' | Received: ' . $link_id );

			/* translators: 1: Payment ID. */
			$order->add_order_note( sprintf( __( 'Payment (Transaction ID: %1$s) was received through a different payment link than the one stored for this order and was not processed automatically - review it manually before fulfilling the order.', 'rzp-woocommerce' ), esc_html( $payment_id ) ), false );

			wp_safe_redirect( apply_filters( 'rzpwc_after_payment_redirect', $this->get_return_url( $order ), $order ) );
			exit;
		}

		// the payment link amount must match the current order amount - otherwise the customer paid an outdated link
		if ( ! $this->is_payment_link_amount_valid( $order, $payment_id ) ) {
			wp_safe_redirect( apply_filters( 'rzpwc_after_payment_redirect', $this->get_return_url( $order ), $order ) );
			exit;
		}

		// make api request
		$response = $this->api_data( 'payments/' . $payment_id, null, 'GET' );

		if ( is_wp_error( $response ) ) {
			$this->log( 'Error Occured while fetching payment.' );

			// update the order status only while this gateway is still awaiting payment
			if ( $this->id === $order->get_payment_method() && true === $order->needs_payment() ) {
				$order->update_status( 'failed' );
			}
		} elseif ( $this->id === $order->get_payment_method() && true === $order->needs_payment() ) {
			$body = json_decode( wp_remote_retrieve_body( $response ), true );
			if ( (int) $order_id !== intval( $body['notes']['wc_order_id'] ?? 0 ) ) {
				$this->log( 'Order ID mismatch!' );

				// update the order status
				$order->update_status( 'failed' );

				wp_safe_redirect( apply_filters( 'rzpwc_after_payment_redirect', $this->get_return_url( $order ), $order ) );
				exit;
			} elseif ( 'captured' === ( $body['status'] ?? '' ) ) {
				// Prevent payment-ID reuse.
				$existing_order_id = wc_get_orders(
					[
						'limit'          => 1,
						'transaction_id' => $payment_id,
						// phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- Single-id exclusion with a bounded limit and an indexed transaction_id lookup, guarding payment-ID reuse.
						'exclude'        => [ $order_id ],
						'paginate'       => false,
						'return'         => 'ids',
					]
				);
				if ( ! empty( $existing_order_id ) ) {
					$this->log( 'Payment ID reused: ' . $payment_id . ' already applied to order ' . implode( ',', $existing_order_id ) );

					$order->update_status( 'failed' );

					wp_safe_redirect( apply_filters( 'rzpwc_after_payment_redirect', $this->get_return_url( $order ), $order ) );
					exit;
				}

				// Note: We intentionally do NOT verify the payment amount against the
				// order total here. Razorpay offers/discounts configured at the
				// dashboard (or via options.order.offers) can legitimately reduce the
				// customer-paid amount below the WooCommerce order total, which would
				// cause valid discounted payments to be rejected as failed. The order
				// binding is enforced by the wc_order_id notes check above and the
				// payment-ID reuse guard.

				// update the payment reference
				$order->payment_complete( $payment_id );

				// reduce stock
				wc_reduce_stock_levels( $order->get_id() );

				// add some order notes
				$order->add_order_note( __( 'Payment is Successful against this order.<br/>Transaction ID: ', 'rzp-woocommerce' ) . $payment_id, false );

				// remove old payment link
				$order->delete_meta_data( '_rzp_payment_url' );
				$order->save();

				$this->log( 'Order marked as paid successfully. Redirecting...' );
			}
		}

		// create redirect
		wp_safe_redirect( apply_filters( 'rzpwc_after_payment_redirect', $this->get_return_url( $order ), $order ) );
		exit;
	}

	/**
	 * Cancel payment link if supported.
	 *
	 * @param  int $order_id Order ID.
	 */
	public function cancel_payment_link( $order_id ) {
		// we need it to get any order details
		$order = wc_get_order( $order_id );
	
		// get order meta
		$inv_id  = $order->get_meta( '_rzp_invoice_id', true );
		$pay_url = $order->get_meta( '_rzp_payment_url', true );
	
		if ( 'yes' === $this->enabled && ( ( $this->id !== $order->get_payment_method() && $order->has_status( 'processing' ) ) || $order->has_status( 'cancelled' ) ) && ! empty( $pay_url ) && ! empty( $inv_id ) ) {
			// make api request
			$response = $this->api_data( $this->api_mode . 's/' . $inv_id . '/cancel' );
	
			if ( is_wp_error( $response ) ) {

				$this->log( 'Link Cancellation Failed: ' . $response->get_error_message(), 'error' );
					
				/* translators: %s: Razorpay gateway error message */
				$order->add_order_note( sprintf( __( 'Link Cancellation could not be captured: %s', 'rzp-woocommerce' ), $response->get_error_message() ) );
				return;

			} else {
					
				$body = json_decode( wp_remote_retrieve_body( $response ), true );
				
				$this->log( 'Response from server on Link Cancellation: ' . wc_print_r( $body, true ) );
	
				// check the json response from Razorpay payment processor
				if ( isset( $body['status'] ) && $body['status'] === 'cancelled' ) {
					// add order note
					$order->add_order_note( __( 'Invoice Link Cancelled.', 'rzp-woocommerce' ), false );
					
					// remove old payment link
					$order->delete_meta_data( '_rzp_payment_url' );
					$order->save();
					
				} elseif ( isset( $body['error'] ) ) {
					$this->log( __( 'Link Cancellation falied: ', 'rzp-woocommerce' ) . esc_attr( $body['error']['code'] ) . ' : ' . esc_attr( $body['error']['description'] ) );
		
					// add order note
					$order->add_order_note( $body['error']['code'] . ' : ' . $body['error']['description'], false );
				} 
			}
		}
	}

	/**
	 * Custom Razorpay order received text.
	 *
	 * @param string   $text Default text.
	 * @param WC_Order $order Order data.
	 * @return string
	 */
	public function order_received_text( $text, $order ) {
		if ( 'yes' === $this->enabled && is_a( $order, 'WC_Order' ) && $this->id === $order->get_payment_method() && ! empty( $this->thank_you ) ) {
			return esc_html( $this->thank_you );
		}

		return $text;
	}

	/**
	 * Compute the payable amount (in paise) for the payment link, including gateway fee adjustments.
	 *
	 * @param WC_Order $order       Order object.
	 * @param string   $gateway_fee Whether gateway fees are collected from the customer.
	 * @return int
	 */
	private static function calculate_payment_link_amount( $order, $gateway_fee ) {
		$amount = $order->get_total();

		if ( 'yes' === $gateway_fee ) {
			$amount = apply_filters( 'rzpwc_charge_custom_tax_amount', ( $amount / 97.64 ) * 100, $amount, $order );
		}

		return (int) round( $amount * 100 );
	}

	/**
	 * Check whether the stored payment link amount still matches the current order amount.
	 *
	 * When the amounts differ (or the link cannot be verified), a review note is added to the
	 * order and false is returned so the caller can leave the order unprocessed.
	 *
	 * @param WC_Order $order      Order object.
	 * @param string   $payment_id Payment ID used in the review note.
	 * @return bool
	 */
	private function is_payment_link_amount_valid( $order, $payment_id ) {
		$expected_amount = self::calculate_payment_link_amount( $order, $this->gateway_fee );
		$stored_amount   = $order->get_meta( '_rzp_payment_link_amount', true );
		$link_amount     = null;

		if ( '' !== (string) $stored_amount ) {
			// the amount recorded when the link was created - no API call is needed
			$link_amount = (int) $stored_amount;
		} else {
			// legacy link without a recorded amount - fetch it from Razorpay once
			$stored_link_id = (string) $order->get_meta( '_rzp_invoice_id', true );

			if ( empty( $stored_link_id ) ) {
				return true;
			}

			$link_response = $this->api_data( $this->api_mode . 's/' . $stored_link_id, null, 'GET' );
			$link_body     = is_wp_error( $link_response ) ? null : json_decode( wp_remote_retrieve_body( $link_response ), true );

			$this->log( 'Razorpay response on fetching the Payment Link: ' . wc_print_r( $link_body, true ) );

			$link_amount = isset( $link_body['amount'] ) ? (int) $link_body['amount'] : null;
		}

		if ( null !== $link_amount && $link_amount === $expected_amount ) {
			return true;
		}

		$this->log( 'Payment amount mismatch! Link amount: ' . ( null !== $link_amount ? $link_amount : 'unknown' ) . ' | Expected: ' . $expected_amount );

		/* translators: 1: Payment ID. */
		$order->add_order_note( sprintf( __( 'Payment (Transaction ID: %1$s) was received against a payment link whose amount does not match the current order amount and was not processed automatically. Please review this order manually.', 'rzp-woocommerce' ), esc_html( $payment_id ) ), false );

		return false;
	}

	/**
	 * Cancel the stored payment link when the order amount no longer matches it.
	 *
	 * Hooked to woocommerce_update_order. When the Razorpay cancellation fails, the link is
	 * still removed from the order so a fresh link is generated on the next payment attempt.
	 *
	 * @param int|string $order_id Order ID.
	 * @param WC_Order   $order    Order object.
	 * @return void
	 */
	public static function maybe_invalidate_payment_link( $order_id, $order = null ) {
		if ( ! $order instanceof WC_Order ) {
			$order = wc_get_order( $order_id );
		}

		if ( ! $order instanceof WC_Order || ! $order->needs_payment() || 'wc-razorpay' !== $order->get_payment_method() ) {
			return;
		}

		$pay_url = $order->get_meta( '_rzp_payment_url', true );
		$inv_id  = $order->get_meta( '_rzp_invoice_id', true );

		if ( empty( $pay_url ) || empty( $inv_id ) ) {
			return;
		}

		// the stored amount (in paise) tells us whether the payable amount changed since the link was created - no API call is needed.
		// links created before the amount was recorded are treated as stale and regenerated.
		$link_amount = $order->get_meta( '_rzp_payment_link_amount', true );

		$settings    = get_option( 'woocommerce_wc-razorpay_settings', [] );
		$gateway_fee = isset( $settings['gateway_fee'] ) ? $settings['gateway_fee'] : 'no';

		if ( (int) $link_amount === self::calculate_payment_link_amount( $order, $gateway_fee ) ) {
			return;
		}

		$gateway = new self();

		$cancelled = false;

		// cancel the old link - retry up to 3 times on transport errors; the local metas are removed regardless of the result
		$cancel_response = null;

		for ( $attempt = 1; $attempt <= 3; $attempt++ ) {
			$cancel_response = $gateway->api_data( $gateway->api_mode . 's/' . $inv_id . '/cancel' );

			if ( ! is_wp_error( $cancel_response ) ) {
				break;
			}

			sleep( 1 );
		}

		$cancel_body = is_wp_error( $cancel_response ) ? null : json_decode( wp_remote_retrieve_body( $cancel_response ), true );
		$cancelled   = isset( $cancel_body['status'] ) && 'cancelled' === $cancel_body['status'];

		// Razorpay reports "cannot cancel or expire a cancelled link" (or an expired link) - that is the outcome we want.
		// Generic failures ("Cannot be cancelled due to unknown reason", "... already paid link") must not match.
		$cancel_description = isset( $cancel_body['error']['description'] ) ? $cancel_body['error']['description'] : '';

		foreach ( [ 'cancelled link', 'canceled link', 'expired link', 'already cancelled', 'already canceled', 'already expired' ] as $unusable_phrase ) {
			if ( ! $cancelled && false !== stripos( $cancel_description, $unusable_phrase ) ) {
				$cancelled = true;
			}
		}

		// the URL is always removed so a fresh link is generated on the next payment attempt;
		// the link id is kept when the cancellation failed so payments through the old link are held for review
		$order->delete_meta_data( '_rzp_payment_url' );
		$order->delete_meta_data( '_rzp_payment_link_amount' );

		if ( $cancelled ) {
			$order->delete_meta_data( '_rzp_invoice_id' );
		}
		$order->save();

		$order->add_order_note( __( 'Old payment link was removed because it no longer matched the order amount (or could not be verified). A new link will be generated on the next payment attempt.', 'rzp-woocommerce' ), false );

		if ( ! $cancelled ) {
			if ( is_wp_error( $cancel_response ) ) {
				$reason = $cancel_response->get_error_message();
			} elseif ( isset( $cancel_body['error']['description'] ) ) {
				$reason = $cancel_body['error']['description'];
			} else {
				$reason = __( 'Unknown error', 'rzp-woocommerce' );
			}

			/* translators: %s: error message returned by Razorpay. */
			$order->add_order_note( sprintf( __( 'The old payment link could not be cancelled on Razorpay: %s', 'rzp-woocommerce' ), esc_html( $reason ) ), false );
		}
	}
	
	/**
	 * Custom Razorpay checkout URL.
	 *
	 * @param string   $url Default URL.
	 * @param WC_Order $order Order data.
	 * @return string
	 */
	public function custom_checkout_url( $url, $order ) {
		$pay_url = $order->get_meta( '_rzp_payment_url', true );
		if ( 'yes' === $this->enabled && $this->id === $order->get_payment_method() && ! empty( $pay_url ) && apply_filters( 'rzpwc_custom_checkout_url', false ) ) {
			return esc_url( $pay_url );
		}

		return $url;
	}

	/**
	 * Process webhook payloads.
	 */
	public function process_webhook() {
		// Catch php input.
		$post = file_get_contents( 'php://input' );
		// Real Razorpay payloads are a few KB; ignore anything over 1 MB before decoding.
		if ( strlen( $post ) > 1048576 ) {
			return;
		}
		$data = json_decode( $post, true );
		if ( json_last_error() !== 0 ) {
			return;
		}
	
		if ( 'yes' === $this->webhook_enabled && ! empty( $this->webhook_secret ) && ! empty( $data['event'] ) ) {
			if ( ! empty( $_SERVER['HTTP_X_RAZORPAY_SIGNATURE'] ) ) {
				// generate hash
				$expected_signature = hash_hmac( 'sha256', $post, $this->webhook_secret );
				// check signatures
				if ( hash_equals( $expected_signature, \wp_unslash( $_SERVER['HTTP_X_RAZORPAY_SIGNATURE'] ) ) ) {
					switch ( $data['event'] ) {
						case 'payment.captured':
						case 'payment_link.paid':
							$this->webhook_update_order( $data );
							break;
						case 'refund.created':
							$this->webhook_refund_order( $data ); // exits internally after processing.
							break;
					}
				}
			}
		}

		status_header( 200 );
		exit;
	}

	/**
	 * Process order update.
	 *
	 * @param array $data
	 */
	private function webhook_update_order( $data ) {
		// get payloads
		$rzp_payment_id = $data['payload']['payment']['entity']['id'] ?? '';
		$rzp_status     = $data['payload']['payment']['entity']['status'] ?? '';
		$wc_order_id    = $data['payload']['payment']['entity']['notes']['wc_order_id'] ?? 0;
		$order          = wc_get_order( absint( $wc_order_id ) );
		
		// check if it an order
		if ( is_a( $order, 'WC_Order' ) ) {
			if ( ! empty( $rzp_status ) && 'captured' === $rzp_status && $order->needs_payment() === true ) {
				// the payment link amount must match the current order amount - otherwise the customer paid an outdated link
				if ( ! $this->is_payment_link_amount_valid( $order, sanitize_text_field( $rzp_payment_id ) ) ) {
					return;
				}

				// update the payment reference
				$order->payment_complete( sanitize_text_field( $rzp_payment_id ) );
				
				// reduce stock
				wc_reduce_stock_levels( $order->get_id() );
						
				// add some order notes
				$order->add_order_note( __( 'Payment is Successful against this order.<br/>Transaction ID: ', 'rzp-woocommerce' ) . sanitize_text_field( $rzp_payment_id ), false );
			}
		}
	}

	/**
	 * Process order refund.
	 *
	 * @param array $data 
	 */
	private function webhook_refund_order( $data ) {
		// get payloads
		$rzp_refund_id  = $data['payload']['refund']['entity']['id'] ?? '';
		$rzp_payment_id = $data['payload']['refund']['entity']['payment_id'] ?? '';
		$rzp_refund_amount = round( ( ( $data['payload']['refund']['entity']['amount'] ?? 0 ) / 100 ), 2 );
		$refund_amount     = $rzp_refund_amount;
		$refund_reason     = $data['payload']['refund']['entity']['notes']['comment'] ?? '';

		$wc_order_id = $data['payload']['payment']['entity']['notes']['wc_order_id'] ?? 0;
		$order       = wc_get_order( absint( $wc_order_id ) );

		// check if it an order
		if ( is_a( $order, 'WC_Order' ) ) {
			$refund_ids = maybe_unserialize( $order->get_meta( '_rzp_refund_ids', true ) );
			if ( empty( $refund_ids ) ) {
				$refund_ids = [];
			}
			// If it is already marked as unpaid, ignore the event
			if ( $order->needs_payment() === false && ! $order->has_status( 'refunded' ) && ! in_array( $rzp_refund_id, $refund_ids ) ) {
				// The Razorpay refund can be larger than the order total when the gateway fee is
				// collected from the customer. Record the remaining refundable amount so the order
				// is marked refunded; the actual Razorpay amount is noted below.
				$remaining_refund = (float) $order->get_remaining_refund_amount();
				if ( $remaining_refund > 0 && $refund_amount > $remaining_refund ) {
					$refund_amount = $remaining_refund;
				}

				// create refund
				$refund = wc_create_refund(
					[
						'amount'         => $refund_amount,
						'reason'         => $refund_reason,
						'order_id'       => $order->get_id(),
						'refund_id'      => $rzp_refund_id,
						'line_items'     => [],
						'refund_payment' => false,
						'restock_items'  => true,
					] 
				);

				// Do not record the refund as done when WooCommerce refused it.
				if ( is_wp_error( $refund ) ) {
					$order->add_order_note(
						sprintf(
							/* translators: 1: Razorpay refund id, 2: WooCommerce error message. */
							__( 'Razorpay refund %1$s could not be recorded in WooCommerce: %2$s', 'rzp-woocommerce' ),
							esc_html( $rzp_refund_id ),
							esc_html( $refund->get_error_message() )
						),
						false
					);
					return;
				}

				$refund_ids[] = esc_attr( $rzp_refund_id );

				if ( $refund_amount < $rzp_refund_amount ) {
					$rzp_amount_text      = html_entity_decode( wp_strip_all_tags( wc_price( $rzp_refund_amount ) ), ENT_QUOTES, 'UTF-8' );
					$recorded_amount_text = html_entity_decode( wp_strip_all_tags( wc_price( $refund_amount ) ), ENT_QUOTES, 'UTF-8' );
					$order->add_order_note(
						sprintf(
							/* translators: 1: Razorpay refund id, 2: amount refunded at Razorpay, 3: amount recorded in the order. */
							__( 'Razorpay refund %1$s was %2$s; %3$s recorded against this order (capped at the order total).', 'rzp-woocommerce' ),
							esc_html( $rzp_refund_id ),
							esc_html( $rzp_amount_text ),
							esc_html( $recorded_amount_text )
						),
						false
					);
				}

				// add some order notes
				// translators: %s: Refund id.
				$order->add_order_note( sprintf( __( 'Order amount is refunded.<br/>Refund ID: %s', 'rzp-woocommerce' ), esc_attr( $rzp_refund_id ) ), false );
				
				// store refund id to meta
				$order->update_meta_data( '_rzp_refund_id', esc_attr( $rzp_refund_id ) );
				$order->update_meta_data( '_rzp_refund_ids', maybe_serialize( $refund_ids ) );
				$order->save();
			}
		}
	
		// Graceful exit since refund is now processed.
		exit;
	}
	
	/**
	 * Check whether the URL host resolves to a public IP address (IPv4 or IPv6).
	 *
	 * @param string $url URL to check.
	 * @return bool
	 */
	public static function is_public_host( $url ) {
		$host = wp_parse_url( $url, PHP_URL_HOST );
		if ( empty( $host ) ) {
			return false;
		}

		$host = trim( $host, '[]' );
		if ( filter_var( $host, FILTER_VALIDATE_IP ) ) {
			return (bool) filter_var( $host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE );
		}

		$domain_ips = [ gethostbyname( $host ) ];
		if ( function_exists( 'dns_get_record' ) ) {
			$domain_aaaa = @dns_get_record( $host, DNS_AAAA ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			if ( is_array( $domain_aaaa ) ) {
				foreach ( $domain_aaaa as $domain_record ) {
					if ( ! empty( $domain_record['ipv6'] ) ) {
						$domain_ips[] = $domain_record['ipv6'];
					}
				}
			}
		}

		foreach ( $domain_ips as $domain_ip ) {
			if ( filter_var( $domain_ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
				return true;
			}
		}

		return false;
	}

	public function auto_enable_webhook( $silent = false ) {
		$webhook_url        = esc_url( get_home_url( null, '/wc-api/rzp-webhook/' ) );
		$is_webhook_enabled = 'no' !== $this->get_option( 'webhook_enabled' );
		$webhook_secret     = $this->get_option( 'webhook_secret' );
		$webhook_events     = [
			'payment.captured'  => true,
			'refund.created'    => true,
			'payment_link.paid' => true,
		];

		$new_secret = '';
		if ( $is_webhook_enabled ) {
			if ( ! self::is_public_host( $webhook_url ) ) {
				$this->update_option( 'webhook_enabled', 'no' );
				if ( ! $silent ) {
					?>
					<div class="notice error is-dismissible">
						<p><b><?php esc_html_e( 'Could not enable webhook for localhost.', 'rzp-woocommerce' ); ?></b></p>
					</div>
					<?php
				}
				return;
			}

			// generate the secret automatically when it is not set - it is stored only after the webhook is registered
			if ( empty( $webhook_secret ) ) {
				$new_secret     = wp_generate_password( 32, true );
				$webhook_secret = $new_secret;
			}
		} elseif ( empty( $webhook_secret ) ) {
			// the plugin stores a secret when it registers a webhook - nothing to deactivate otherwise
			return;
		}

		$webhook    = $this->webhook_data( 'GET', 'webhooks/' );
		$webhook_id = '';

		if ( is_array( $webhook ) && ! empty( $webhook['items'] ) ) {
			foreach ( $webhook['items'] as $value ) {
				if ( isset( $value['url'], $value['id'] ) && $value['url'] === $webhook_url ) {
					$webhook_id = $value['id'];
				}
			}
		}

		// nothing to deactivate when the option is disabled and no webhook exists
		if ( ! $is_webhook_enabled && empty( $webhook_id ) ) {
			return;
		}

		$data = [
			'url'    => $webhook_url,
			'active' => $is_webhook_enabled,
			'events' => $webhook_events,
			'secret' => $webhook_secret,
		];

		$result = $webhook_id
			? $this->webhook_data( 'PUT', 'webhooks/' . $webhook_id, wp_json_encode( $data ) )
			: $this->webhook_data( 'POST', 'webhooks/', wp_json_encode( $data ) );

		// log HTTP-level deactivation failures; transport errors are already logged by webhook_data()
		if ( ! $is_webhook_enabled ) {
			if ( false !== $result && ( ! is_array( $result ) || empty( $result['id'] ) ) ) {
				$this->log( 'Webhook deactivation failed: ' . wc_print_r( $result, true ), 'error' );
			}

			return;
		}

		if ( is_array( $result ) && ! empty( $result['id'] ) ) {
			if ( ! empty( $new_secret ) ) {
				$this->update_option( 'webhook_secret', $new_secret );
				$this->webhook_secret = $new_secret;
			}
			$this->update_option( 'webhook_events_version', RZPWC::WEBHOOK_EVENTS_VERSION );
		} else {
			$this->log( 'Webhook Action Failed: ' . wc_print_r( $result, true ), 'error' );
			if ( ! $silent ) {
				?>
				<div class="notice error is-dismissible">
					<p><b><?php esc_html_e( 'Could not register the Razorpay webhook automatically. Please check the connection or configure the webhook manually from the Razorpay Dashboard.', 'rzp-woocommerce' ); ?></b></p>
				</div>
				<?php
			}
		}
	}

	/**
	 * Alter Webhook Data using API.
	 *
	 * @param string $method cURL Method
	 * @param string $url API URL
	 * @param string $data Body Data
	 */
	private function webhook_data( $method, $url, $data = null ) {
		// make api request
		$response = $this->api_data( $url, $data, $method );

		if ( is_wp_error( $response ) ) {
			$this->log( 'Webhook Action Failed: ' . $response->get_error_message(), 'error' );
				
			return false;

		} else {
			$body = json_decode( wp_remote_retrieve_body( $response ), true );
			
			return $body;
		}
	}

	/**
	 * Interact with Razorpay API.
	 *
	 * @param string $url API URL
	 * @param string $data Body Data
	 * @param string $method cURL Method
	 */
	public function api_data( $url, $data = null, $method = 'POST' ) {
		// api url
		$api_endpoint = 'https://api.razorpay.com/v1/' . $url;

		if ( empty( $this->access_token ) ) {
			$auth = 'Basic ' . base64_encode( $this->key_id . ':' . $this->key_secret ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- HTTP Basic auth header required by the Razorpay API.
		} else {
			// Refresh Access Token if already expired.
			if ( time() >= $this->expires_at ) {
				$mode           = 'yes' === $this->get_option( 'testmode' ) ? 'test' : 'live';
				$setting_prefix = 'test' === $mode ? 'test_' : '';

				$this->refresh_access_token( $mode );
				$this->init_settings();

				$this->access_token = $this->get_option( $setting_prefix . 'access_token' );
				$this->expires_at   = (int) $this->get_option( $setting_prefix . 'expires_at' );
			}

			$auth = 'Bearer ' . $this->access_token;
		}
		
		if ( ! is_null( $data ) && is_array( $data ) ) {
			$data = wp_json_encode( $data );
		}

		/*
			* Build API interaction
			*/
		$request_args = [
			'body'    => $data,
			'method'  => $method,
			'timeout' => 30,
			'headers' => [
				'Content-Type'  => 'application/json',
				'Authorization' => $auth,
			],
		];

		$response = wp_remote_request( $api_endpoint, $request_args );

		// Retry once with a refreshed access token when Razorpay rejects it.
		if ( ! empty( $this->access_token ) && ! is_wp_error( $response ) && 401 === (int) wp_remote_retrieve_response_code( $response ) ) {
			$mode           = 'yes' === $this->get_option( 'testmode' ) ? 'test' : 'live';
			$setting_prefix = 'test' === $mode ? 'test_' : '';
			$old_token      = (string) $this->get_option( $setting_prefix . 'access_token' );

			$this->refresh_access_token( $mode );
			$this->init_settings();

			$new_token = (string) $this->get_option( $setting_prefix . 'access_token' );

			// retry only when a fresh token was actually obtained
			if ( '' !== $new_token && $new_token !== $old_token ) {
				$this->access_token                       = $new_token;
				$this->expires_at                         = (int) $this->get_option( $setting_prefix . 'expires_at' );
				$request_args['headers']['Authorization'] = 'Bearer ' . $new_token;

				$response = wp_remote_request( $api_endpoint, $request_args );
			}
		}

		return $response;
	}

	/**
	 * Get Cutomer Info.
	 *
	 * @param string $order WC_Order Object
	 */
	private function get_wc_customer_info( $order ) {
		if ( version_compare( WOOCOMMERCE_VERSION, '2.7.0', '>=' ) ) {
			$args = [
				'name'    => html_entity_decode( $order->get_formatted_billing_full_name(), ENT_QUOTES, 'UTF-8' ),
				'email'   => $order->get_billing_email(),
				'contact' => preg_replace( '/[^+\d]/', '', $order->get_billing_phone() ),
			];
		} else {
			$args = [
				'name'    => $order->billing_first_name . ' ' . $order->billing_last_name,
				'email'   => $order->billing_email,
				'contact' => preg_replace( '/[^+\d]/', '', $order->billing_phone ),
			];
		}

		return $args;
	}

	/**
	 * Get WC Order Key
	 *
	 * @param WC_Order $order
	 * @return string Order Key
	 */
	private function get_wc_order_key( $order ) {
		if ( version_compare( WOOCOMMERCE_VERSION, '3.0.0', '>=' ) ) {
			return $order->get_order_key();
		}

		return $order->order_key;
	}

	/**
	 * @param WC_Order $order
	 * @return string Currency
	 */
	private function get_wc_order_currency( $order ) {
		if ( version_compare( WOOCOMMERCE_VERSION, '2.7.0', '>=' ) ) {
			return $order->get_currency();
		}

		return $order->get_order_currency();
	}

	private function connect( $mode ) {
		// Clear Old config before creating new connection.
		$this->clear_config( $mode );

		$response = wp_remote_post(
			self::KNIT_PAY_OAUTH_SERVER_URL . 'razorpay/oauth/authorize',
			[
				'headers' => [ 'Content-Type' => 'application/json' ],
				'body'    => wp_json_encode(
					[
						'admin_url'       => admin_url(),
						'gateway_id'      => self::GATEWAY_ID,
						'mode'            => $mode,
						'knitpay_version' => RZPWC_VERSION,
					]
				),
				'timeout' => 60,
			]
		);
		$result   = wp_remote_retrieve_body( $response );
		$result   = json_decode( $result );

		if ( ! ( isset( $result->success ) && $result->success ) ) {
			// Server rejected the request or returned an error. Stop execution.
			echo isset( $result->data->message ) ? esc_html( $result->data->message ) : 'Not receiving a valid response from the Knit Pay OAuth Server. Please try again after some time or report the issue to the support team.';
			exit;
		}

		$oauth_state = isset( $result->data->state ) ? sanitize_text_field( $result->data->state ) : '';
		if ( empty( $oauth_state ) || empty( $result->data->auth_url ) ) {
			// Fail closed: without a state or auth URL the connection cannot proceed.
			echo 'The Knit Pay OAuth server did not return the required parameters. Please try again after some time or report the issue to the support team.';
			exit;
		}

		// Bind the state to this site (CSRF protection): only a state
		// issued by a connect flow of THIS site may complete a connection.
		set_transient( 'rzp_woocommerce_oauth_state_' . $oauth_state, $mode, HOUR_IN_SECONDS );

		add_filter(
			'allowed_redirect_hosts',
			function ( $hosts ) {
				$hosts[] = 'auth.razorpay.com';
				return $hosts;
			}
		);
		wp_safe_redirect( $result->data->auth_url );
		exit;
	}

	public static function update_connection_status() {
		if ( ! ( isset( $_GET['knitpay_oauth_auth_status'] ) && current_user_can( 'manage_woocommerce' ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- External OAuth callback; CSRF validated below by binding the `state` parameter to a transient created during the connection initiated by THIS site.
			return;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- External OAuth callback; CSRF is validated below by binding the `state` parameter to a transient created during the connection initiated by THIS site.
		$code                      = isset( $_GET['code'] ) ? \sanitize_text_field( \wp_unslash( $_GET['code'] ) ) : null;
		$state                     = isset( $_GET['state'] ) ? \sanitize_text_field( \wp_unslash( $_GET['state'] ) ) : null;
		$gateway_id                = isset( $_GET['gateway_id'] ) ? \sanitize_text_field( \wp_unslash( $_GET['gateway_id'] ) ) : null;
		$knitpay_oauth_auth_status = isset( $_GET['knitpay_oauth_auth_status'] ) ? \sanitize_text_field( \wp_unslash( $_GET['knitpay_oauth_auth_status'] ) ) : null;
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		// Don't interfere with callbacks of other plugins (e.g. Knit Pay) sharing the same OAuth server.
		if ( self::GATEWAY_ID !== $gateway_id ) {
			return;
		}

		// CSRF protection: only honour states issued by a connect flow of this
		// site, and only once. A state minted on any other site fails here.
		if ( empty( $state ) ) {
			self::redirect_to_config();
		}

		$state_transient_key = 'rzp_woocommerce_oauth_state_' . $state;
		$mode                = get_transient( $state_transient_key );
		if ( false === $mode ) {
			self::redirect_to_config();
		}

		// Single-use state.
		delete_transient( $state_transient_key );

		if ( empty( $code ) || 'failed' === $knitpay_oauth_auth_status ) {
			self::clear_config( $mode );
			self::redirect_to_config();
		}

		// GET keys.
		$response = wp_remote_post(
			self::KNIT_PAY_OAUTH_SERVER_URL . 'razorpay/oauth/token',
			[
				'headers' => [ 'Content-Type' => 'application/json' ],
				'body'    => wp_json_encode(
					[
						'code'            => $code,
						'state'           => $state,
						'gateway_id'      => self::GATEWAY_ID,
						'mode'            => $mode,
						'knitpay_version' => RZPWC_VERSION,
					]
				),
				'timeout' => 90,
			]
		);
		$result   = wp_remote_retrieve_body( $response );
		$result   = json_decode( $result );

		if ( JSON_ERROR_NONE !== json_last_error() ) {
			self::redirect_to_config();
			return;
		}

		// Don't refresh before 1 minute.
		set_transient( 'rzp_woocommerce_refreshing_access_token_' . $mode, true, MINUTE_IN_SECONDS );

		self::save_token( $result, $mode, true );

		self::redirect_to_config();
	}

	private static function redirect_to_config() {
		wp_safe_redirect( admin_url( 'admin.php?page=wc-settings&tab=checkout&section=wc-razorpay' ) );
		exit;
	}

	public function refresh_access_token( $mode ) {
		// Don't refresh again if already refreshing.
		if ( get_transient( 'rzp_woocommerce_refreshing_access_token_' . $mode ) ) {
			return;
		}
		set_transient( 'rzp_woocommerce_refreshing_access_token_' . $mode, true, MINUTE_IN_SECONDS );

		$setting_prefix = 'test' === $mode ? 'test_' : '';
		$key_secret     = $this->get_option( $setting_prefix . 'key_secret' );
		$refresh_token  = $this->get_option( $setting_prefix . 'refresh_token' );
		$expires_at     = $this->get_option( $setting_prefix . 'expires_at' );

		// Don't proceed further if it's API key connection.
		if ( ! empty( $key_secret ) && empty( $refresh_token ) ) {
			return;
		}

		if ( empty( $refresh_token ) ) {
			// Clear All configurations if Refresh Token is missing.
			self::clear_config( $mode );
			return;
		}

		// GET keys.
		$response = wp_remote_post(
			self::KNIT_PAY_OAUTH_SERVER_URL . 'razorpay/oauth/token',
			[
				'headers' => [ 'Content-Type' => 'application/json' ],
				'body'    => wp_json_encode(
					[
						'refresh_token'   => $refresh_token,
						'gateway_id'      => self::GATEWAY_ID,
						'mode'            => $mode,
						'knitpay_version' => RZPWC_VERSION,
					]
				),
				'timeout' => 90,
			]
		);
		$result   = wp_remote_retrieve_body( $response );
		$result   = json_decode( $result );

		if ( JSON_ERROR_NONE !== json_last_error() ) {
			$this->inc_refresh_token_fail_counter( $mode );
			self::schedule_next_refresh_access_token( $mode, $expires_at );
			return;
		}

		if ( isset( $result->success ) && ! $result->success ) {
			$this->inc_refresh_token_fail_counter( $mode );

			// Clear client config if access is revoked or token expired.
			$error_message = isset( $result->data ) ? (string) $result->data : '';
			if ( false !== strpos( $error_message, 'revoked' ) || false !== strpos( $error_message, 'expired' ) ) {
				self::clear_config( $mode );
				return;
			}

			self::schedule_next_refresh_access_token( $mode, $expires_at );
			return;
		}

		self::save_token( $result, $mode );
	}

	private static function save_token( $token_data, $mode, $new_connection = false ) {
		if ( ! ( isset( $token_data->success ) && $token_data->success ) || ! isset( $token_data->data ) || empty( $token_data->data->expires_in ) ) {
			return;
		}

		$token_data = $token_data->data;
		$expires_at = time() + $token_data->expires_in - 45;
		$options    = get_option( 'woocommerce_wc-razorpay_settings', [] );

		$setting_prefix = 'test' === $mode ? 'test_' : '';

		$options[ $setting_prefix . 'key_id' ]        = $token_data->key_id;
		$options[ $setting_prefix . 'access_token' ]  = $token_data->access_token;
		$options[ $setting_prefix . 'refresh_token' ] = $token_data->refresh_token;
		$options[ $setting_prefix . 'expires_at' ]    = $expires_at;
		$options[ $setting_prefix . 'is_connected' ]  = true;

		// Reset Connection Fail Counter.
		$options[ $setting_prefix . 'connection_fail_count' ] = 0;

		if ( $new_connection ) {
			$options[ $setting_prefix . 'connected_at' ] = time();
		}

		if ( isset( $token_data->merchant_id ) ) {
			$options[ $setting_prefix . 'merchant_id' ] = $token_data->merchant_id;
		}

		update_option( 'woocommerce_wc-razorpay_settings', $options );

		self::schedule_next_refresh_access_token( $mode, $expires_at );
	}

	private static function schedule_next_refresh_access_token( $mode, $expires_at ) {
		if ( empty( $expires_at ) ) {
			return;
		}

		// Don't set next refresh cron if already refreshing.
		if ( get_transient( 'rzp_woocommerce_refreshing_access_token_' . $mode ) ) {
			return;
		}

		$next_schedule_time = as_next_scheduled_action( 'rzp_woocommerce_refresh_access_token', [ 'mode' => $mode ], 'rzp-woocommerce' );
		if ( $next_schedule_time && $next_schedule_time < $expires_at ) {
			return;
		}

		$next_schedule_time = $expires_at - self::RENEWAL_TIME_BEFORE_TOKEN_EXPIRE + wp_rand( 0, MINUTE_IN_SECONDS );
		$current_time       = time();
		if ( $next_schedule_time <= $current_time ) {
			$next_schedule_time = $current_time + wp_rand( 0, MINUTE_IN_SECONDS );
		}

		\as_schedule_single_action(
			$next_schedule_time,
			'rzp_woocommerce_refresh_access_token',
			[ 'mode' => $mode ],
			'rzp-woocommerce'
		);
	}

	public static function clear_config( $mode ) {
		$options = get_option( 'woocommerce_wc-razorpay_settings', [] );

		$setting_prefix = 'test' === $mode ? 'test_' : '';

		unset( $options[ $setting_prefix . 'key_id' ] );
		unset( $options[ $setting_prefix . 'key_secret' ] );
		unset( $options[ $setting_prefix . 'is_connected' ] );
		unset( $options[ $setting_prefix . 'expires_at' ] );
		unset( $options[ $setting_prefix . 'access_token' ] );
		unset( $options[ $setting_prefix . 'refresh_token' ] );
		unset( $options[ $setting_prefix . 'merchant_id' ] );
		unset( $options[ $setting_prefix . 'connection_fail_count' ] );
		unset( $options[ $setting_prefix . 'connected_at' ] );

		update_option( 'woocommerce_wc-razorpay_settings', $options );
	}

	/*
	 * Increse the refresh token fail counter.
	 */
	private function inc_refresh_token_fail_counter( $mode ) {
		$setting_prefix = 'test' === $mode ? 'test_' : '';

		$connection_fail_count = $this->get_option( $setting_prefix . 'connection_fail_count' );

		++$connection_fail_count;

		// Kill connection after 30 fail attempts
		if ( 30 < $connection_fail_count ) {
			self::clear_config( $mode );
			return;
		}

		// Count how many times refresh token attempt is failed.
		$this->update_option( $setting_prefix . 'connection_fail_count', $connection_fail_count );
	}

	public function generate_razorpay_connect_button_html( $k, $v ) {
		$testmode    = 'yes' === $this->get_option( 'testmode', 'yes' );
		$active_mode = $testmode ? 'test' : 'live';

		$modes = [
			'live' => [
				'label'       => __( 'Live Server', 'rzp-woocommerce' ),
				'description' => __( 'Processes real payments to your bank account.', 'rzp-woocommerce' ),
				'primary'     => true,
				'cta'         => __( 'Connect Razorpay (Live)', 'rzp-woocommerce' ),
			],
			'test' => [
				'label'       => __( 'Test Server', 'rzp-woocommerce' ),
				'description' => __( 'Processes demo transactions using Razorpay test accounts.', 'rzp-woocommerce' ),
				'cta'         => __( 'Connect Razorpay (Test)', 'rzp-woocommerce' ),
			],
		];

		// Precompute connection states to decide what the panel needs to show.
		$states = [];
		foreach ( $modes as $mode => $meta ) {
			$prefix       = ( 'test' === $mode ) ? 'test_' : '';
			$access_key   = $this->get_option( $prefix . 'key_id' );
			$access_token = $this->get_option( $prefix . 'access_token' );
			$connected    = ! empty( $access_token ) || ( ! empty( $access_key ) && ! empty( $this->get_option( $prefix . 'key_secret' ) ) );

			$states[ $mode ] = [
				'access_key' => $access_key,
				'connected'  => $connected,
				'token'      => ! empty( $access_token ),
				'legacy'     => $connected && empty( $access_token ),
				'expires_at' => (int) $this->get_option( $prefix . 'expires_at' ),
			];
		}
		$states['live']['expired'] = $states['live']['token'] && 0 < $states['live']['expires_at'] && time() >= $states['live']['expires_at'];
		$states['test']['expired'] = $states['test']['token'] && 0 < $states['test']['expires_at'] && time() >= $states['test']['expires_at'];

		$all_connected = ! empty( $states['live']['connected'] ) && ! empty( $states['test']['connected'] );

		ob_start();
		?>
		<div class="rzpwc-connection-panel" role="group" aria-label="<?php esc_attr_e( 'Razorpay Account Connection', 'rzp-woocommerce' ); ?>">
			<?php if ( ! $all_connected ) : ?>
				<p class="rzpwc-connection-note"><?php esc_html_e( 'Connect your Razorpay account below. You will be redirected to Razorpay to authorize the connection and return here automatically.', 'rzp-woocommerce' ); ?></p>
			<?php endif; ?>
			<div class="rzpwc-connection-modes">
			<?php
			foreach ( $modes as $mode => $meta ) :
				$state      = $states[ $mode ];
				$connected  = $state['connected'];
				$access_key = $state['access_key'];
				$expires_at = $state['expires_at'];
				$expired    = $state['expired'];
				?>
				<div class="rzpwc-mode rzpwc-mode-<?php echo esc_attr( $mode ); ?> <?php echo esc_attr( $active_mode === $mode ? 'rzpwc-mode-in-use' : '' ); ?>">
					<div class="rzpwc-mode-head">
						<span class="rzpwc-mode-name"><?php echo esc_html( $meta['label'] ); ?></span>
						<?php if ( $active_mode === $mode ) : ?>
							<span class="rzpwc-in-use-badge"><?php echo esc_html( __( 'Currently in use', 'rzp-woocommerce' ) ); ?></span>
						<?php endif; ?>
					</div>
					<p class="rzpwc-mode-desc"><?php echo esc_html( $meta['description'] ); ?></p>

					<?php if ( $connected ) : ?>
						<p class="rzpwc-status rzpwc-status-connected <?php echo esc_attr( $state['legacy'] ? 'rzpwc-status-legacy' : '' ); ?>">
							<span class="rzpwc-status-dot" aria-hidden="true"></span>
							<span class="rzpwc-status-label">
							<?php
							if ( $state['legacy'] ) {
								esc_html_e( 'Connected (Deprecated API Keys)', 'rzp-woocommerce' );
							} else {
								esc_html_e( 'Connected', 'rzp-woocommerce' );
							}
							?>
							</span>
							<?php if ( ! empty( $access_key ) ) : ?>
								<code class="rzpwc-key"><?php echo esc_html( ( strlen( $access_key ) > 16 ? substr( $access_key, 0, 16 ) . '...' : $access_key ) ); ?></code>
							<?php endif; ?>
						</p>
						<?php if ( $state['legacy'] ) : ?>
							<p class="rzpwc-legacy-note"><?php esc_html_e( 'Manual API keys are deprecated. Reconnect your Razorpay account to complete the migration and keep collecting payments in this mode.', 'rzp-woocommerce' ); ?></p>
						<?php elseif ( $state['token'] && 0 < $expires_at ) : ?>
							<p class="rzpwc-token-info <?php echo esc_attr( $expired ? 'rzpwc-token-expired' : '' ); ?>">
								<?php
								if ( $expired ) {
									esc_html_e( 'The access token is pending refresh; it renews automatically.', 'rzp-woocommerce' );
								} else {
									// translators: %s: Token expiry date and time.
									printf( esc_html__( 'Access token is valid till %s. It refreshes automatically.', 'rzp-woocommerce' ), esc_html( date_i18n( 'M j, Y H:i', $expires_at ) ) );
								}
								?>
							</p>
						<?php endif; ?>
						<div class="rzpwc-actions">
							<?php if ( $state['legacy'] ) : ?>
								<a href="#" class="button button-primary button-large rzpwc-connect" data-rzpwc-mode="<?php echo esc_attr( $mode ); ?>" role="button"><?php esc_html_e( 'Reconnect with Razorpay', 'rzp-woocommerce' ); ?></a>
							<?php endif; ?>
							<a href="#" class="rzpwc-disconnect" data-rzpwc-mode="<?php echo esc_attr( $mode ); ?>" role="button"><?php esc_html_e( 'Disconnect', 'rzp-woocommerce' ); ?></a>
						</div>
					<?php else : ?>
						<p class="rzpwc-status rzpwc-status-disconnected">
							<span class="rzpwc-status-dot" aria-hidden="true"></span>
							<span class="rzpwc-status-label"><?php echo esc_html( __( 'Not connected', 'rzp-woocommerce' ) ); ?></span>
						</p>
						<a href="#" class="button button-large rzpwc-connect <?php echo esc_attr( ! empty( $meta['primary'] ) ? 'button-primary' : 'button' ); ?>" data-rzpwc-mode="<?php echo esc_attr( $mode ); ?>" role="button"><?php echo esc_html( $meta['cta'] ); ?></a>
					<?php endif; ?>
				</div>
			<?php endforeach; ?>
			</div>
			<?php wp_nonce_field( 'rzpwc-connect-action', 'rzpwc-connect-nonce' ); // Authorizes connect/disconnect actions submitted by this panel. ?>
		</div>
		<?php

		return ob_get_clean();
	}
}
