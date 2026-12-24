=== ZestCart Payture ===
Contributors: zestcart
Tags: zestcart, payments, payment gateway, russia, payture
Requires at least: 6.7
Tested up to: 7.1
Requires PHP: 8.1
Stable tag: 1.0.0
Requires Plugins: zestcart
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Take card payments in Russia with Payture, on Payture’s secure payment page.

== Description ==

A free add-on for [ZestCart](https://zestcart.io). Take card payments in Russia with Payture, on Payture’s secure payment page. Card details are entered on Payture’s side, never on your store.



Settings are in **ZestCart → Settings → Payments → Payture**. Setup steps are on [zestcart.io](https://zestcart.io/docs/payments/more-providers/).

== External services ==

This add-on connects your store to **Payture**, the payment provider you choose to use. It does nothing until you enter your Payture account details and switch the payment method on in Settings → Payments.

* **When a shopper pays:** the store sends the order number, amount, currency, and the shopper’s name, email address to Payture to create the payment, then sends the shopper to Payture’s payment page. Payment details are entered there.
* **To confirm a payment:** when the shopper returns, and when Payture sends a payment notification to the store’s webhook address, the store asks Payture for the payment’s status. A notification alone never marks an order paid.
* **Refunds:** when you refund an order from the order screen, the store asks Payture to send the money back.

Hosts contacted: secure.payture.com and sandbox3.payture.com (or the host Payture gave you).

Payture’s terms: https://payture.com/
Payture’s privacy policy: https://payture.com/privacy-policy

== Installation ==

1. Install and activate ZestCart.
2. Install this add-on and activate it.
3. Go to ZestCart → Settings → Payments → Payture, enter your account details, and switch it on.

== Changelog ==

= 1.0.0 =
* First release.
