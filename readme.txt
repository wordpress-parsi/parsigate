=== Parsigate | درگاه پرداخت ووکامرس و وردپرس ===
Contributors: saeedfard, wordpress-parsi, mehrshaddarzi, man4toman
Donate link: https://wp-parsi.com/support/
Tags: woocommerce, payment, gateway, درگاه, ووکامرس
Requires at least: 5.6
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.2.3
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Support for Iranian banking, installment, and intermediary payment gateways for WooCommerce. Requires the Parsidate plugin to be installed and active.

== Description ==

ParsiGate is a professional WooCommerce payment gateway plugin designed for Iranian online stores. With ParsiGate, you can easily connect your WooCommerce store to Iranian payment providers and offer your customers a simple, secure, and reliable online payment experience.

Built with WordPress and WooCommerce standards in mind, ParsiGate focuses on performance, compatibility, and ease of use. Whether you run a small online shop, a digital product store, an educational website, or a growing ecommerce business, ParsiGate helps you manage your online payments with confidence.

## Features
- Connect WooCommerce stores to Iranian payment gateways
- Easy gateway configuration from WordPress dashboard
- Secure transaction verification
- Automatic customer redirection after payment
- Lightweight and performance-friendly architecture
- Compatible with modern WooCommerce stores
- Developer-friendly structure with WordPress standards
- Regular updates and improvements

## Supported Gateways:
* Bank gateways: Mellat, Parsian, Pasargad, Sadaad, Melli, Behpardakht, Asan Pardakht, Saman, Saderat, Eghtesad Novin, Iran Kish, Sepehr
* Installment gateways: SnappPay, Tara, Digipay, Azki, ZarinPlus
* Intermediary gateways: Zibal, Zarinpal, PayPing, ParsPal, Jibit, Vandar, Aghayepardakht, Shepa, IranDargah
* Offline gateways: Card to Card (customer uploads the payment receipt, the order is put on hold for manual review)
* Test gateway for simulating purchases without a bank account
* Unified settings interface integrated with the Parsidate plugin

## Requirements:
* [Parsidate plugin](https://wordpress.org/plugins/wp-parsidate/) must be installed and active
* WooCommerce version 4.0 or higher

== Installation ==

1. Ensure that the "Parsidate" plugin is installed and active.
2. Upload the Parsigate plugin files to the `/wp-content/plugins/` directory, or install it via the WordPress plugins screen.
3. Activate the plugin through the 'Plugins' screen in WordPress.
4. Go to Parsidate settings → "Payment Gateways" tab, configure your desired gateways, and save.

= External Services =

Parsigate connects to third-party payment providers to process and verify online payments.

External requests are made only when:
* A site administrator enables a payment gateway.
* A customer selects that payment gateway during checkout.
* A payment request, verification, inquiry, or confirmation is required by the payment provider.

Depending on the selected gateway, the plugin may transmit the following information:

* Order ID
* Order amount
* Currency
* Callback URL
* Merchant credentials configured by the site administrator
* Payment token or authority code
* Transaction reference
* Other payment parameters required by the selected payment provider

No payment-related data is transmitted unless a customer initiates a payment.

The Card to Card and Test gateways do not contact any external service. Card to Card payment receipts uploaded by customers are stored privately on your own server (in `wp-content/uploads/parsigate-receipts`, outside the Media Library) and are only shown to shop managers on the order screen.

= IranDargah =

Online payments through IranDargah API v2. Configure separate production and sandbox credentials.

Production: https://ipg.irandargah.com/
Sandbox: https://sandbox.irandargah.com/
Documentation: https://docs.irandargah.com/
Website: https://irandargah.com/
Terms: https://irandargah.com/policy/
Privacy: https://irandargah.com/privacy/

The integration sends the order ID, amount in rial, callback URL, API credential and payment authority for verification. No affiliate identifier or customer phone is sent. If a payment attempt expires, its terminal credentials change, or WooCommerce cannot confirm completion, review the order and matching transaction in the IranDargah panel. Do not retry under a different terminal, clear the stored attempt, or request a new payment until the previous transaction has been reconciled. The integration does not automatically replace an unresolved attempt.

= AqayePardakht =

Used to process online payments through the AqayePardakht payment gateway.

Payment requests are sent to:
https://panel.aqayepardakht.ir/

The plugin sends the order amount, order ID, callback URL, merchant credentials and other payment parameters required to create and verify the transaction.

Website: https://aqayepardakht.ir/
Terms: https://aqayepardakht.ir/terms/
Privacy: https://aqayepardakht.ir/terms/

= Asan Pardakht =

Used to process online payments through the Asan Pardakht payment gateway.

Payment requests are sent to:
https://ipgrest.asanpardakht.ir/

The plugin sends the order amount, order ID, callback URL, merchant credentials and other payment parameters required to create and verify the transaction.

Website: https://asanpardakht.ir/
Terms: https://asanpardakht.ir/faq
Privacy: https://asanpardakht.ir/privacy

= Azki Loan =

Used to process installment payments through Azki Loan.

Payment requests are sent to:
https://api.azkiloan.com/

The plugin sends the order amount, order ID, callback URL and other payment parameters required to create and verify the transaction.

Website: https://www.azki.com/
Terms: https://www.azki.com/terms
Privacy: https://www.azki.com/terms

= Beh Pardakht Mellat =

Used to process online payments through Beh Pardakht Mellat.

Payment requests are sent to:
https://bpm.shaparak.ir/

The plugin sends payment request and verification data required by the gateway.

Website: https://behpardakht.com/
Terms: https://pep.co.ir/shaparak-requirements/
Privacy: https://pep.co.ir/shaparak-requirements/

= DigiPay =

Used to process installment payments through DigiPay.

Payment requests are sent to:
https://api.mydigipay.com/

The plugin sends the order amount, order ID, callback URL and other payment parameters required to create and verify the transaction.

Website: https://www.mydigipay.com/
Terms: https://www.mydigipay.com/rules/
Privacy: https://www.mydigipay.com/privacy-policy

= Iran Kish =

Used to process online payments through Iran Kish.

Payment requests are sent to:
https://ikc.shaparak.ir/

The plugin sends payment request and payment confirmation data required by the gateway.

Website: https://www.irankish.com/
Terms: https://www.irankish.com/Page/buyers
Privacy: https://www.irankish.com/Page/buyers

= Jibit =

Used to process online payments through Jibit.

Payment requests are sent to:
https://napi.jibit.ir/

The plugin sends the API key and secret key (to obtain an access token), the order amount, order ID, callback URL, order description, and — when available — the customer's mobile number and username, as required to create and verify the transaction.

Website: https://jibit.ir/
Terms: https://jibit.ir/
Privacy: https://jibit.ir/

= Melli (Sadad) =

Used to process online payments through Bank Melli Sadad.

Payment requests are sent to:
https://sadad.shaparak.ir/

The plugin sends payment request and payment verification data required by the gateway.

Website: https://sadadpsp.ir/
Terms: https://sadadpsp.ir/admission-rules
Privacy: https://sadadpsp.ir/admission-rules

= Parsian (PEC) =

Used to process online payments through Parsian Electronic Commerce.

Payment requests are sent to:
https://pec.shaparak.ir/

The plugin sends the order amount, order ID, callback URL, merchant credentials and other payment parameters required to create and verify the transaction.

Website: https://pec.ir/
Terms: https://pep.co.ir/shaparak-requirements/
Privacy: https://pep.co.ir/shaparak-requirements/

= Pasargad (PEP) =

Used to process online payments through Pasargad Electronic Payment.

Payment requests are sent to:
https://pep.shaparak.ir/

The plugin sends payment request and payment inquiry data required by the gateway.

Website: https://pep.co.ir/
Terms: https://pep.co.ir/shaparak-requirements/
Privacy: https://pep.co.ir/shaparak-requirements/

= PayPing =

Used to process online payments through PayPing.

Payment requests are sent to:
https://api.payping.ir/

The plugin sends the order amount, order ID, callback URL, merchant credentials and other payment parameters required to create and verify the transaction.

Website: https://payping.ir/
Terms: https://payping.ir/terms/
Privacy: https://payping.ir/terms/

= ParsPal =

Used to process online payments through ParsPal.

Payment requests are sent to:
https://api.parspal.com/
Sandbox: https://sandbox.api.parspal.com/

The plugin sends the order amount (Rial), order ID, callback URL, API Key and payer details required to create and verify the transaction.

Website: https://parspal.com/
Terms: https://parspal.com/
Privacy: https://parspal.com/

= Saman Electronic Payment (SEP) =

Used to process online payments through Saman Electronic Payment.

Payment requests are sent to:
https://sep.shaparak.ir/

The plugin sends payment request and payment verification data required by the gateway.

Website: https://sep.ir/
Terms: https://www.sep.ir/
Privacy: https://www.sep.ir/

= Sepehr =

Used to process online payments through Sepehr Payment.

Payment requests are sent to:
https://sepehr.shaparak.ir/

The plugin sends the order amount, order ID, callback URL, merchant credentials and other payment parameters required to create and verify the transaction.

Website: https://sepehrpay.com/
Terms: https://pep.co.ir/shaparak-requirements/
Privacy: https://pep.co.ir/shaparak-requirements/

= Shepa =

Used to process online payments through Shepa.

Payment requests are sent to:
https://merchant.shepa.com/

The plugin sends the order amount, order ID, callback URL and other payment parameters required to create and verify the transaction.

Website: https://shepa.com/
Terms: https://shepa.com/shepa_rules/
Privacy: https://shepa.com/privacy-policy

= SnappPay =

Used to process installment payments through SnappPay.

Payment requests are sent to:
https://api.snapppay.ir/

The plugin sends the order amount, order ID, callback URL, merchant credentials and payment status requests required to create and verify installment payments.

Website: https://snapppay.ir/
Terms: https://snapppay.ir/merchant-acquisition/
Privacy: https://snapppay.ir/merchant-acquisition/

= Tara =

Used to process installment payments through Tara.

Payment requests are sent to:
https://pay.tara360.ir/

The plugin sends the order amount, order ID, callback URL and other payment parameters required to create and verify the transaction.

Website: https://tara360.ir/
Terms: https://tara360.ir/termscondition/
Privacy: https://tara360.ir/termscondition/

= Vandar =

Used to process online payments through Vandar.

Payment requests are sent to:
https://ipg.vandar.io/

The plugin sends the API key, order amount, order ID, callback URL, order description and the customer's mobile number required to create and verify the transaction.

Website: https://vandar.io/
Terms: https://vandar.io/
Privacy: https://vandar.io/

= ZarinPal =

Used to process online payments through ZarinPal.

Payment requests are sent to:
https://api.zarinpal.com/

The plugin sends the order amount, order ID, callback URL, merchant credentials and other payment parameters required to create and verify the transaction.

Website: https://www.zarinpal.com/
Terms: https://www.zarinpal.com/terms
Privacy: https://www.zarinpal.com/policy

= ZarinPlus =

Used to process installment payments through ZarinPlus.

Payment requests are sent to:
https://api.zarinplus.com/

The plugin sends the merchant token (also used to fetch the list of gateways available to the merchant when settings are saved), the order amount, order description, callback URL and the customer's mobile number and email required to create and verify the transaction.

Website: https://zarinplus.com/
Terms: https://zarinplus.com/
Privacy: https://zarinplus.com/

= Zibal =

Used to process online payments through Zibal.

Payment requests are sent to:
https://gateway.zibal.ir/

The plugin sends the order amount, order ID, callback URL, merchant credentials and other payment parameters required to create and verify the transaction.

Website: https://zibal.ir/
Terms: https://zibal.ir/privacy-policy
Privacy: https://zibal.ir/privacy-policy

== Frequently Asked Questions ==

= Does Parsigate work without Parsidate? =
No. Parsigate is an extension module and requires the Parsidate plugin to be installed and active.

= Can I use multiple payment gateways at the same time? =
Yes. You can enable and configure multiple gateways from the Parsidate settings.

= Is there a test gateway for development purposes? =
Yes. Parsigate includes a test gateway so you can simulate the checkout process without a real bank account.

= Which currencies are supported? =
Parsigate is designed for Iranian Rials (IRR) and Tomans (IRT). Make sure your WooCommerce currency setting matches your desired usage.

= How do I add new gateways in the future? =
Parsigate has a modular structure. Developers can add new gateways by creating a new gateway class in the `inc/gateways/` folder and registering it in the main plugin class.

= How does the Card to Card gateway work? =
The customer sees your bank account / card details after placing the order and uploads an image of the payment receipt (JPG, PNG or WebP). The order is set to "On hold" so you can check the receipt from the order page and complete it manually.

= Are Card to Card receipts private? =
Yes. Receipts are not added to the Media Library. They are saved with random file names in `wp-content/uploads/parsigate-receipts`, and only users who can manage orders can view them from the order screen. On Apache and LiteSpeed the folder is blocked by an `.htaccess` file. On Nginx, add this rule to your server configuration to block direct access as well:

`location ^~ /wp-content/uploads/parsigate-receipts/ { deny all; }`

= Is Parsigate free? =
Yes. Parsigate is open-source and free to use under the GPLv2 license.

== Screenshots ==

1. Enable the gateways you need from the Parsidate settings, grouped into bank, intermediary, installment and offline gateways.
2. Each gateway's WooCommerce settings: title, description, merchant code, test mode, failure message and display rules (user roles, minimum cart total, categories, products).
3. Enabled gateways with their logos on the checkout page.
4. Card to Card: the customer sees your bank details and uploads the payment receipt.
5. Card to Card: the uploaded receipt on the order screen; the order is put on hold for your review.

== Changelog ==

= 1.2.3 =
* Fix: SnappPay: the payment request was rejected with "couldn't deserialize the request body because of wrong JSON structure" (HTTP 400). The request now follows SnappPay's official structure: the cart is sent as a list, amounts are whole Rials (without double currency conversion), product categories are included and the mobile number is sent as +98XXXXXXXXXX.
* Fix: SnappPay: payments are now settled after verification, as SnappPay requires.
* Fix: Melli: an invalid (non-JSON) response from the bank during verification no longer causes a fatal error.
* Fix: Saderat: unknown error codes from the bank no longer cause a PHP warning.

= 1.2.2 =
* Security: Pasargad, Saman, Iran Kish, ZarinPal, ZarinPlus, PayPing, Aqaye Pardakht, Shepa, DigiPay, Azkivam and Tara payments are now verified only for the order they were started for.
* Security: Gateway callback URLs no longer reveal the order key or change the order status for visitors who are not the order's customer (legacy Parsi Date Pasargad callback, already paid orders, Card to Card).
* Security: Credentials (API keys, passwords, merchant IDs, Parsian LoginAccount) are no longer stored in the gateway log, and card numbers are masked.
* Fix: Card to Card: uploading a receipt no longer marks the order as paid; the order goes on-hold until the shop manager approves it.

= 1.2.1 =
* Security: Fixed a stored cross-site scripting (XSS) issue in the Gateway Log page. Values received from bank callbacks (such as the Zibal `trackId`) are now fully escaped when the log is displayed.
* Security: Zibal payments are now verified only for the order they were started for.

= 1.2.0 =
* Add: Takes over the Parsian, Pasargad, Mellat and Melli gateways of Parsi Date. Their settings are kept and the gateway is switched on in ParsiGate automatically (Pasargad needs the username and password of the bank's new API). Payments started with the old gateways are still completed.
* Security: Parsian, Melli and Mellat payments are now verified only for the order they were started for.

= 1.1.1 =
* Security: Card to Card receipts are no longer stored in the public media library. They are saved with random file names in a protected folder (`uploads/parsigate-receipts`) and can only be viewed by shop managers from the order screen
* Security: Receipts uploaded with earlier versions are moved to the protected folder automatically and removed from the media library
* Security: Uploaded receipts must be real JPG, PNG or WebP images, and can only be submitted while the order is awaiting payment
* Fixed: Deleting an order now always removes its receipt file

= 1.1.0 =
* New: Vandar payment gateway
* New: Jibit payment gateway
* New: ParsPal payment gateway (with sandbox mode)
* New: ZarinPlus installment gateway, including the merchant's sub-gateways
* New: Card to Card offline gateway with receipt upload and admin review
* New: Gateway logos on the settings page and a new "Offline" gateway category
* New: Custom default description per gateway
* New: Admin notice detects missing, inactive or outdated (below 6.0) Parsidate and offers install / activate / update buttons
* New: Developer hooks `parsigate_enable_gateway`, `parsigate_before_woocommerce_gateway_loaded`, `parsigate_after_woocommerce_gateway_loaded`; `parsigate_gateway_set_completed` now receives the gateway object
* Fixed: Azki successful payments were treated as failed
* Fixed: Asan Pardakht token parsing, request parameter types and error messages
* Fixed: Mellat error message handling
* Fixed: ParsPal sandbox mode
* Fixed: Payment verification continued after an invalid callback
* Fixed: PHP notice in WooCommerce Blocks when a gateway had no saved settings
* Security: Payment callbacks are rejected when the order was not placed with that gateway, and already-paid orders are never processed again
* Security: Jibit callbacks must match the purchase created for the order
* Security: Card to Card callbacks can no longer change the status of orders that are not awaiting payment
* Security: The test gateway page is only available while the test gateway is enabled

= 1.0.1 =
* Update readme
* Fixed: parsigate icon

= 1.0.0 =
* Initial release with Zarinpal and Zibal support
* Modular structure for easy gateway expansion
* Integrated with Parsidate settings

== Upgrade Notice ==

= 1.1.1 =
Security update: Card to Card payment receipts were publicly accessible through the media library. Receipts are now stored privately; existing receipts are moved automatically. Update immediately if you use Card to Card.

= 1.1.0 =
Adds Vandar, Jibit, ParsPal, ZarinPlus and Card to Card gateways, fixes Azki payments and includes security hardening for payment callbacks. Requires Parsidate 6.0 or later for full functionality.
