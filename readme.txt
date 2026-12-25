=== Steadfast Unclaimed Parcel Guard for WooCommerce ===
Contributors: steadfastplugins
Tags: woocommerce, convenience store pickup, unclaimed parcel, pickup reminder, taiwan
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
WC requires at least: 7.0
WC tested up to: 11.3
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Reminds customers to pick up convenience-store parcels before they are returned, and flags repeat no-show customers.

== Description ==

Convenience-store pickup is the most popular delivery option for online shopping in Taiwan — and unclaimed parcels are a daily headache. The parcel sits at the store, the customer forgets, the store returns it, and you pay the round-trip shipping.

Steadfast Unclaimed Parcel Guard watches your WooCommerce order statuses and helps you act before the parcel comes back:

* **Automatic pickup reminders** — once a parcel has waited at the store for a number of days you choose (default 3), the customer gets a reminder email. Each order gets at most one reminder.
* **Parcel list** — one screen showing every parcel currently waiting for pickup or already returned, longest-waiting first, with overdue parcels highlighted in red.
* **Repeat no-show flagging** — when an order is returned unclaimed, the customer's unclaimed count goes up (works for guest checkout too, counted by billing email). Customers with 2 or more past unclaimed parcels are flagged in the list.
* **Editable email template** — subject and body with placeholders: `{customer_name}`, `{order_number}`, `{store_name}`, `{days_left}`.

**No logistics API integration.** This plugin does not connect to ECPay, NewebPay, or any carrier. It simply reads the order statuses your existing logistics plugin already sets. You map two statuses in the settings — "arrived at store" and "returned unclaimed" — and the guard does the rest. That keeps it compatible with whatever payment/logistics setup you already use, and it never touches your shipping workflow.

Compatible with WooCommerce High-Performance Order Storage (HPOS). Translations are provided by the WordPress.org community via translate.wordpress.org.

== Installation ==

1. Install and activate WooCommerce if you have not already.
2. Upload the plugin through **Plugins → Add New**, or unzip it into `/wp-content/plugins/`.
3. Activate **Steadfast Unclaimed Parcel Guard for WooCommerce**.
4. Go to **WooCommerce → Unclaimed Parcels → Settings** and map your order statuses (see FAQ).
5. Optionally click **Run scan now** to send any reminders that are already due.

== Frequently Asked Questions ==

= How do I map the order statuses? =

Go to **WooCommerce → Unclaimed Parcels → Settings**. The two dropdowns list every registered order status on your site, including custom statuses created by logistics plugins such as ECPay or RY Tools.

* **"Arrived at store" status** — the status your logistics plugin sets when the parcel reaches the convenience store and is waiting for pickup.
* **"Returned unclaimed" status** — the status set when the parcel is returned because the customer never picked it up.

Not sure which status your logistics plugin uses? Place a test order (or look at a recent convenience-store order) and check which status it sits in while the parcel is at the store, and which status a returned order ended in. If a matching custom status exists, the plugin pre-selects its best guess — please verify it before relying on reminders.

= Does this plugin connect to ECPay or other logistics APIs? =

No. It only reads WooCommerce order statuses. Your existing logistics plugin keeps handling shipping labels, store selection, and status updates exactly as before.

= When are reminder emails sent? =

A daily WP-Cron job scans orders in the "arrived at store" status. If a parcel has been waiting at least the number of days you configured (default 3) and no reminder has been sent for that order yet, the customer receives one reminder email. You can also run the scan manually from the settings page.

Note that WP-Cron runs when your site receives visits. On very low-traffic sites, reminders may be delayed; a real server cron hitting `wp-cron.php` fixes that.

= How is the pickup deadline used? =

Convenience stores typically hold parcels for 7 days. Set your store's holding period in the settings; it drives the `{days_left}` placeholder in the email and the red overdue highlighting in the parcel list.

= How are repeat no-show customers counted? =

When an order enters your "returned unclaimed" status, the count for that billing email increases by one (each order counted at most once). The parcel list shows the count and flags customers with 2 or more. Guest checkout orders are counted too, since counting is by email, not by user account.

= What happens when I uninstall the plugin? =

Plugin settings and unclaimed counts are deleted. Small markers stored on orders (arrival time, reminder sent time) are kept as part of the order record; they are harmless and let the plugin resume correctly if you reinstall.

== Screenshots ==

1. Parcel list — waiting and returned parcels, overdue highlighted, repeat no-shows flagged, member/guest customer links.
2. Settings — status mapping, reminder timing, and email template.
3. Changelog — release history and planned features, right in the plugin page.

== Changelog ==

= 1.0.0 =
* Initial release.
* Automatic pickup reminder emails (one per order, after a configurable number of days at the store).
* Parcel list with overdue highlighting and repeat no-show flagging (guest checkout counted by billing email).
* Customer links: member orders link to the customer profile, guest orders link to the order list filtered by email.
* Status mapping for your existing logistics plugin (for example ECPay or RY Tools) — no logistics API integration.
* Editable email template with {customer_name}, {order_number}, {store_name} and {days_left} placeholders.
* In-plugin changelog page with release history and planned features.
* WooCommerce HPOS compatibility. Translations are handled by the WordPress.org community (translate.wordpress.org).
* Note: internal option and meta key names use the `stupg_` prefix; no migration is needed for this first release.
