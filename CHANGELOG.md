# Changelog
All notable changes to this project will be documented in this file.

## 2.5.0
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

## 2.4.0
Release Date: Nov 3, 2026

* Fix: Stale payment links are now invalidated when an unpaid order's amount changes, and the payment link amount is verified when a payment is received - payments made through an outdated link are not processed automatically and are left for manual review.
* Improvement: Increased the API request timeout and added automatic access-token refresh with retry on authentication failures, for better compatibility with slow servers.
* Improvement: The Razorpay webhook is now also subscribed to the "payment_link.paid" event, to support payment verification improvements in upcoming releases.
* Improvement: The webhook secret is generated automatically when the secret field is left empty.
* Improvement: The Legacy API option is now shown only to existing installations that already use it; new installations use the Standard API.

## 2.3.1
Release Date: Oct 23, 2026

* Warning: The Affordability Widget settings page and its verification notice now explain that the widget does not work with Test Mode (Razorpay provides no EMI/Offer data for test accounts).
* Fix: Plugin Check compliance — nonce verification for connect/disconnect actions, unslashed input handling, output escaping, translators comments, explicit script footer loading, and a prefixed block filter name (`upiwc_order_button_text` kept functional via deprecation).
* Changed: Minimum WordPress version raised to 5.0 (required by the blocks integration's script translation API).

## 2.3.0
Release Date: Oct 22, 2026

* NEW: Added Razorpay Affordability Widget on product pages with Offers, Card EMI, Cardless EMI and Pay Later options. Feature availability on the connected Razorpay account is verified automatically (supports both OAuth and API key connections).
* Fix: Deprecation notice was shown to OAuth-connected merchants instead of merchants still using the deprecated manual API-key configuration.
* Improved: Deprecated-configuration notice now reaches all remaining legacy-key merchants within 25 weeks of the v2.2.0 release.
* Improved: Redesigned the Razorpay connection setup with per-mode connection status cards, automatic token information, an explicit migration state for deprecated API keys and confirmed disconnect actions.
* Security: Fixed fatal error in Webhook when a refund event arrives for a payment not created by the plugin.
* Improved: Webhook now always responds with a clean 200 acknowledgement.

## 2.1.5
Release Date: Jun 19, 2026

* Security: Hardened payment verification and order processing.

## 2.1.4
Release Date: Jun 06, 2026

* Tested upto WP 7.0

## 2.1.3
Release Date: Jan 12, 2026

* Fixed Fatal Error in case of missing order.
* Tested upto WP 6.9

## 2.1.2
Release Date: Oct 30, 2024

* Fix Save button issue while connect and disconnect.

## 2.1.0
Release Date: Aug 25, 2024

* Tested upto WordPress 6.6.
* Start Showing notice about deprecated settings.

## 2.0.1
Release Date: June 15, 2024

* Fixed Fatal errors on PHP 8.
* Made phone number optional.

## 2.0.0
Release Date: June 08, 2024

* Added Support for Connect with Razorpay (2 Clicks - Fast Integration).

## 1.2.2
Release Date: March 13, 2024

* Plugin ownership transferred from Sayan Datta to Knit Pay (Logic Bridge Techno Mart LLP).

## 1.2.1
Release Date: January 8, 2024

* Tweak: PHP 8.3 Support.

## 1.2.0
Release Date: January 6, 2024

* Added: Support for WooCommerce Block-based checkout.
* WordPress tested up to v6.4.
* WC Tested up to v8.6.

## 1.1.9
Release Date: July 22, 2023

* WordPress tested upto v6.3.
* WC Tested upto v7.9.

## 1.1.8
Release Date: June 10, 2023

* WordPress tested upto v6.2.
* WC Tested upto v7.8.

## 1.1.7
Release Date: December 10, 2022

* Tweak: Default API is now set as Standard Mode.
* WordPress tested upto v6.1.
* WC Tested upto v7.1.

## 1.1.6
Release Date: July 15, 2022

* Improved: Code Quality.
* WordPress tested upto v6.0.
* WC Tested upto v6.7.

## 1.1.5
Release Date: July 25, 2021

* Improved: Localhost check.
* Support for old WC Version (2.0 to 3.1)
* WC Tested upto v5.5 and v5.6.

## 1.1.4
Release Date: June 16, 2021

* Added: Order Number instead of Order ID.
* WC Tested upto v5.4.

## 1.1.3
Release Date: May 23, 2021

* Added: Auto Enable Webhook on plugin settings save.
* Fixed: Bug related to new API.

## 1.1.2
Release Date: January 11, 2021

* Added: Option to switch between Standard and Legacy Payment Links API. If your Razorpay Account was created on or after 1 September 2020 and Legacy API is not working for you, please use Standrard API. Legacy API will be officially deprecated by Razorpay on 31st March, 2021.

## 1.1.1
Release Date: December 14, 2020

* WordPress tested upto v5.6.
* WC Tested upto v4.8.

## 1.1.0
Release Date: November 7, 2020

* Fixed: Partial refund from Razorpay Dashbaord causing multiple refund events.
* WC Tested upto v4.6.

## 1.0.9
Release Date: August 15, 2020

* Fixed: Webhook Issue.
* WC Tested upto v4.4.

## 1.0.8
Release Date: July 24, 2020

* Fixed: Redirection issue due to recent Razorpay API Chnages.

## 1.0.7
Release Date: July 20, 2020

* WC Tested upto v4.3.

## 1.0.6
Release Date: June 9, 2020

* Tweak: Cart will not be cleared if payment is not actually made.
* Fixed: Redirection issue.
* WC Tested upto v4.2.0

## 1.0.5
Release Date: May 24, 2020

* Improved: Webhook Handler.

## 1.0.4
Release Date: May 18, 2020

* Improved: Payment verfication mechanism.
* Improved: Webhook mechanism.
* Tweak: It is now possible to use any other payment method to make payment when payment initialized at first through the Razoypay Gateway method.

## 1.0.3
Release Date: May 12, 2020

* NEW: Added Razorpay Webhook feature.
* NEW: Added Instant Refund option.
* Fixed: Email notification is not working properly.
* Improved: Reduced icon image size to adapt the width properly.
* Compatibilty with WooCommerce 4.1.

## 1.0.2
Release Date: April 26, 2020

* Compatibilty with WordPress 5.4 and WooCommerce 4.0.

## 1.0.1
Release Date: January 30, 2020

* Added: A filter `rzpwc_charge_custom_tax_amount` to set custom tax amount on cart total.
* Added: A filter `rzpwc_payment_success_redirect` to set custom redirect url after successful payment verification.
* Improved: Payment verfication mechanism.
* Tweak: API Secret Key fields are now password type fields.
* Fixed: Minor bugs.

## 1.0.0
Release Date: January 25, 2020

* Initial release.