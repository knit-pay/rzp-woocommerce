=== Razorpay Payment Links for WooCommerce ===
Contributors: knitpay, gautammkgarg, infosatech
Tags: razorpay, qrcode, upi, payments, emi
Requires at least: 5.0
Tested up to: 7.2
Stable tag: 2.5.0
Requires PHP: 7.2
License: GPLv3
License URI: http://www.gnu.org/licenses/gpl.html

The easiest and most secure way to collect payments with WooCommerce via Razorpay (Cards, NetBanking, UPI, Wallets, QR Code, Apple Pay).

== Description ==

### Razorpay Payment Links for WooCommerce

This is the Razorpay Payment Gateway plugin for WooCommerce based on [Razorpay Payment Links](https://razorpay.com/payment-links/). Allows you to accept UPI, Credit Cards, Debit Cards, Netbanking, Wallets, EMI and Apple Pay payments with the WooCommerce plugin.

It uses a Razorpay's Payment Link API integration, allowing the customer to pay on your website being redirected to Razorpay's Secure Payment Page. This allows for refunds, works across all browsers, and is compatible with the latest WooCommerce.

#### Plugin Features

* WooCommerce High-Performance Order Storage (HPOS) Support.
* Collect Payments using Razorpay Payment Links.
* Supports OAuth Integration. Integrates without API keys in just 2 clicks.
* Apple Pay for international payments.
* WooCommerce Blocks based Checkout Support.
* Razorpay Affordability Widget support on product pages (EMI, Cardless EMI, Pay Later & Offers).
* Ability to send Payment Links via SMS and Email notification to customers.
* Automatic Webhook configuration with payment.captured, refund.created and payment_link.paid events.
* One time Payment for your website.
* Customized "Order Received" message.
* Mode of transaction Live and Test Mode.
* Reference Order ID & Transaction ID.
* Auto Refund from WooCommerce Order Details Section. Instant Refund supported.
* Ability to set payment link expiry time.
* Easily Collect Gateway Fees from Customer.
* Ability to send Payment Reminder automatically.
* Secure Payment Capture Mechanism.
* 94 [Razorpay Currency](https://razorpay.com/docs/international-payments/#supported-currencies) Support.
* Order note for every Transaction related process.
* Detailed Payment process Log via WooCommerce Logger.
* Lots of filters available to customize the output.

Like Razorpay Payment Links for WooCommerce plugin? Consider leaving a [5 star review](https://wordpress.org/support/plugin/rzp-woocommerce/reviews/?rate=5#new-post).

#### Compatibility

* This plugin is fully compatible with WordPress Version 4.6 and beyond and also compatible with any WordPress theme.

#### Support
* Community support via the [support forums](https://wordpress.org/support/plugin/rzp-woocommerce) at WordPress.org.

#### Contribute
* Active development of this plugin is handled [on GitHub](https://github.com/knit-pay/rzp-woocommerce).
* Feel free to [fork the project on GitHub](https://github.com/knit-pay/rzp-woocommerce) and submit your contributions via pull request.

== Installation ==

1. Visit 'Plugins > Add New'.
1. Search for 'Razorpay Payment Links for WooCommerce' and install it.
1. Or you can upload the `rzp-woocommerce` folder to the `/wp-content/plugins/` directory manually.
1. Activate Razorpay Payment Links for WooCommerce from your Plugins page.
1. After activation go to 'WooCommerce > Settings > Payments > Razorpay Payment Gateway'.
1. Connect your Razorpay account (two-click OAuth authentication), enable options as per your need and save changes.
1. Optional: to display the Affordability Widget on product pages, go to 'WooCommerce > Settings > Payments > Affordability Widget'.

== Frequently Asked Questions ==

= Is there any admin interface for this plugin? =

Yes. The payment gateway settings are available from 'WooCommerce > Settings > Payments > Razorpay Payment Gateway' and the Affordability Widget settings from 'WooCommerce > Settings > Payments > Affordability Widget'.

= How to use this plugin? =

Go to 'WooCommerce > Settings > Payments > Razorpay Payment Gateway', enable/disable options as per your need and save changes.

= How to display the Affordability Widget on product pages? =

Go to 'WooCommerce > Settings > Payments > Affordability Widget', enable the "Affordability Widget" option and save changes. The widget lists EMI, Cardless EMI, Pay Later and offer based payment options to your customers on product pages. Please note that the widget appears only if the Affordability feature is enabled on your Razorpay account, which is verified automatically whenever the settings are saved.

= How to use webhook? What webhooks are supported? =

When you enable the webhook in the plugin settings, the plugin generates the webhook secret automatically (if the secret field is left empty) and attempts to register the webhook when the settings are saved. It subscribes to "payment.captured", "refund.created" and "payment_link.paid" events.

If the webhook does not appear in Razorpay 'Dashboard > Settings > Webhooks' - for example, because the automatic registration failed due to API permissions, a localhost or unreachable site URL, or a missing secret key - create it manually: enter the webhook URL shown on the plugin settings page, use the same secret in both places (you may enter any value in the plugin's webhook secret field), and select the three events mentioned above. If you want any other webhook supported, please feel free to contact us at https://www.knitpay.org/contact-us/ as it needs custom development.

= How to send automatic payment reminder to customer, if customer does not make payment after initiating the payment procedure? =

Enable the "Payment Reminder" option in the plugin settings. The plugin requests Razorpay to send automatic reminders for its payment links; reminder schedules are managed from your Razorpay Dashboard.

= I want to use Razorpay Web Integration like Automatic Checkout/Manual Checkout (On site Checkout - No Redirection) with webhooks? =

It needs custom development. Please contact us at https://www.knitpay.org/contact-us/.

= I want to customize the look of the default Razorpay Gateway like colors/text etc. How can I get this? =

It needs custom development. Please contact us at https://www.knitpay.org/contact-us/.

= Which Razorpay API Type should I select? =

Select 'Standard API' (Payment Links API) - it is the only option for new installations and the recommended option for all accounts. 'Legacy API' (Invoices API) is shown only for existing installations that already use it; switching to Standard API removes the legacy option.

= Does this plugin support partial payments? =

No. Payment links are always created for the full order amount, and WooCommerce has no built-in way to record a remaining balance. Please keep partial payments disabled for links created by this plugin (including from the Razorpay Dashboard); payments for less than the full amount cannot be tracked and may need manual review.

= How is this plugin different from the official Razorpay WooCommerce plugin? =

This is an independent community-driven plugin built around Razorpay Payment Links: it connects to your Razorpay account over OAuth in two clicks, keeps your store light and fast, and collects payments by redirecting customers to Razorpay's secure hosted payment page. It also ships features like the Razorpay Affordability Widget on product pages.

= Is this plugin compatible with any themes? =

Yes, this plugin is compatible with any theme.

= The plugin isn't working or have a bug? =

Post detailed information about the issue in the [support forum](https://wordpress.org/support/plugin/rzp-woocommerce) and we will work to fix it.

= Where do I report security bugs found in this plugin? =

Please report security bugs found in the source code of the plugin through the [Patchstack Vulnerability Disclosure Program](https://patchstack.com/database/vdp/48961c5c-6f65-4e71-b740-2913a1170d08). The Patchstack team will assist you with verification, CVE assignment, and notify the developers of this plugin.

== Screenshots ==

1. Admin Dashboard
2. Checkout Page
3. Payment Page
4. Payment Success Page
5. Order History
6. Refund Area
7. Affordability Widget on Product Page

== Upgrade Notice ==

= 2.3.0 =

New: Razorpay Affordability Widget on product pages and a redesigned connection setup. Manual API-key configuration is deprecated; please reconnect your Razorpay account using OAuth.

== Changelog ==

If you like Razorpay Payment Links for WooCommerce, please take a moment to [give a 5-star rating](https://wordpress.org/support/plugin/rzp-woocommerce/reviews/?rate=5#new-post). It helps to keep development and support going strong. Thank you!

= 2.5.0 =
Release Date: Dec 24, 2026

* Fix: Payments could be marked as failed on stores using legacy (posts) order storage. The order ID is now compared as an integer.
* Fix: If fetching a payment from Razorpay fails, the order is marked as failed only when it is still awaiting payment through this gateway.
* Fix: Payments are confirmed only after they are captured. The webhook now subscribes to the "payment.captured" and "payment_link.paid" events. Existing webhooks are updated automatically once after this update.
* Fix: If WooCommerce refuses a refund, it is no longer recorded as refunded. The refund ID is saved only after WooCommerce accepts the refund. The recorded amount cannot exceed the remaining refundable amount, and the Razorpay amount is added as a note.
* Fix: Refund amounts received from the Razorpay webhook keep their decimals instead of being truncated.
* Fix: The order-received page no longer shows an error if the order cannot be loaded.
* Fix: Shop managers can now finish the Razorpay connection they started.
* Improvement: Webhook setup now recognises sites with only an IPv6 address as publicly reachable.
* Improvement: If the automatic webhook update fails, the plugin tries again up to 3 times, with one day between attempts. An admin notice is shown if the update still cannot be completed.

= 2.4.0 =
Release Date: Nov 3, 2026

* Fix: Stale payment links are now invalidated when an unpaid order's amount changes, and the payment link amount is verified when a payment is received - payments made through an outdated link are not processed automatically and are left for manual review.
* Improvement: Increased the API request timeout and added automatic access-token refresh with retry on authentication failures, for better compatibility with slow servers.
* Improvement: The Razorpay webhook is now also subscribed to the "payment_link.paid" event, to support payment verification improvements in upcoming releases.
* Improvement: The webhook secret is generated automatically when the secret field is left empty.
* Improvement: The Legacy API option is now shown only to existing installations that already use it; new installations use the Standard API.

= 2.3.1 =
Release Date: Oct 23, 2026

* NEW: The Affordability Widget settings page and verification notice explain that the widget does not work with Test Mode; Razorpay provides no EMI/Pay Later/Offer data for test accounts.
* Fix: Plugin Check compliance - nonce verification for connect/disconnect actions, unslashed input handling, output escaping, translators comments, explicit script footer loading and a prefixed block filter name (the old `upiwc_order_button_text` filter stays functional for backward compatibility).
* Changed: Minimum WordPress version raised to 5.0 (required by the blocks integration's script translation API).

= 2.3.0 =
Release Date: Oct 22, 2026

* NEW: Added Razorpay Affordability Widget feature on product pages with Offers, Card EMI, Cardless EMI and Pay Later options. The widget verifies feature availability on your Razorpay account and works with both OAuth and API key connections.
* Improved: Deprecated-configuration notice now reaches all remaining legacy-key merchants within 25 weeks.
* Improved: Redesigned the Razorpay connection setup with per-mode connection status cards, automatic token information, an explicit migration state for deprecated API keys and confirmed disconnect actions.
* Security: Fixed fatal error in Webhook when a refund event arrives for a payment not created by the plugin.
* Improved: Webhook now always responds with a clean 200 acknowledgement.

= 2.2.0 =
Release Date: Sep 28, 2026

* Security hardening in the OAuth connect flow.
* Migrated "Connect with Razorpay" to the Knit Pay OAuth server. Existing connected merchants are unaffected; no action required.

= 2.1.5 =
Release Date: Jun 19, 2026

* Security: Hardened payment verification and order processing.

= 2.1.4 =
Release Date: Jun 06, 2026

* Tested upto WP 7.0

= 2.1.3 =
Release Date: Jan 12, 2026

* Fixed Fatal Error in case of missing order.
* Tested upto WP 6.9

= 2.1.2 =
Release Date: Oct 30, 2024

* Fix Save button issue while connect and disconnect.

= 2.1.0 =
Release Date: Aug 25, 2024

* Tested upto WordPress 6.6.
* Start Showing notice about deprecated settings.

= 2.0.1 =
Release Date: June 15, 2024

* Fixed Fatal errors on PHP 8.
* Made phone number optional.

= 2.0.0 =
Release Date: June 08, 2024

* Added Support for Connect with Razorpay (2 Clicks - Fast Integration).

= 1.2.2 =
Release Date: March 13, 2024

* Plugin ownership transferred from Sayan Datta to Knit Pay (Logic Bridge Techno Mart LLP).

= 1.2.1 =
Release Date: January 8, 2024

* Tweak: PHP 8.3 Support.

= 1.2.0 =
Release Date: January 6, 2024

* Added: Support for WooCommerce Block-based checkout.
* WordPress tested up to v6.4.
* WC Tested up to v8.6.

= 1.1.9 =
Release Date: July 22, 2023

* WordPress tested up to v6.3.
* WC Tested up to v7.9.

= 1.1.8 =
Release Date: June 10, 2023

* WordPress tested up to v6.2.
* WC Tested up to v7.8.

= 1.1.7 =
Release Date: December 10, 2022

* Tweak: Default API is now set as Standard Mode.
* WordPress tested up to v6.1.
* WC Tested up to v7.1.

= 1.1.6 =
Release Date: July 15, 2022

* Improved: Code Quality.
* WordPress tested up to v6.0.
* WC Tested up to v6.7.

= 1.1.5 =
Release Date: July 25, 2021

* Improved: Localhost check.
* Support for old WC Version (2.0 to 3.1)
* WC Tested up to v5.5 and v5.6.

= 1.1.4 =
Release Date: June 16, 2021

* Added: Order Number instead of Order ID.
* WC Tested up to v5.4.

= 1.1.3 =
Release Date: May 23, 2021

* Added: Auto Enable Webhook on plugin settings save.
* Fixed: Bug related to new API.

= 1.1.2 =
Release Date: January 11, 2021

* Added: Option to switch between Standard and Legacy Payment Links API. If your Razorpay Account was created on or after 1 September 2020 and Legacy API is not working for you, please use Standrard API. Legacy API will be officially deprecated by Razorpay on 31st March, 2021.

= 1.1.1 =
Release Date: December 14, 2020

* WordPress tested up to v5.6.
* WC Tested up to v4.8.

= 1.1.0 =
Release Date: November 7, 2020

* Fixed: Partial refund from Razorpay Dashbaord causing multiple refund events.
* WC Tested up to v4.6.

= 1.0.9 =
Release Date: August 15, 2020

* Fixed: Webhook Issue.
* WC Tested up to v4.4.

= 1.0.8 =
Release Date: July 24, 2020

* Fixed: Redirection issue due to recent Razorpay API Chnages.

= 1.0.7 =
Release Date: July 20, 2020

* WC Tested up to v4.3.

= 1.0.6 =
Release Date: June 9, 2020

* Tweak: Cart will not be cleared if payment is not actually made.
* Fixed: Redirection issue.
* WC Tested up to v4.2.0

= 1.0.5 =
Release Date: May 24, 2020

* Improved: Webhook Handler.

= 1.0.4 =
Release Date: May 18, 2020

* Improved: Payment verfication mechanism.
* Improved: Webhook mechanism.
* Tweak: It is now possible to use any other payment method to make payment when payment initialized at first through the Razoypay Gateway method.

= 1.0.3 =
Release Date: May 12, 2020

* NEW: Added Razorpay Webhook feature.
* NEW: Added Instant Refund option.
* Fixed: Email notification is not working properly.
* Improved: Reduced icon image size to adapt the width properly.
* Compatibilty with WooCommerce 4.1.

= 1.0.2 =
Release Date: April 26, 2020

* Compatibilty with WordPress 5.4 and WooCommerce 4.0.

= 1.0.1 =
Release Date: January 30, 2020

* Added: A filter `rzpwc_charge_custom_tax_amount` to set custom tax amount on cart total.
* Added: A filter `rzpwc_payment_success_redirect` to set custom redirect url after successful payment verification.
* Improved: Payment verfication mechanism.
* Tweak: API Secret Key fields are now password type fields.
* Fixed: Minor bugs.

= 1.0.0 =
Release Date: January 25, 2020

* Initial release.