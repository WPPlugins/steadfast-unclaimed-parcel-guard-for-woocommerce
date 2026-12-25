<?php
/**
 * Changelog and roadmap data shown on the Changelog tab.
 *
 * To release a new version: prepend an entry to releases() and keep
 * readme.txt's Changelog section in sync.
 *
 * @package SteadfastUnclaimedParcelGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Release history and planned features (informational only).
 */
class STUPG_Changelog {

	/**
	 * Released versions, newest first.
	 *
	 * @return array<int,array{version:string,date:string,items:string[]}>
	 */
	public static function releases() {
		return array(
			array(
				'version' => '1.0.0',
				'date'    => '2026-12-17',
				'items'   => array(
					__( 'Automatic pickup reminder emails: once a parcel has waited at the store for the number of days you choose (default 3), the customer gets one reminder email.', 'steadfast-unclaimed-parcel-guard-for-woocommerce' ),
					__( 'Parcel list: every parcel waiting for pickup or already returned on one screen, longest-waiting first, overdue parcels highlighted.', 'steadfast-unclaimed-parcel-guard-for-woocommerce' ),
					__( 'Repeat no-show flagging: customers with 2 or more past unclaimed parcels are flagged (guest checkout counted by billing email).', 'steadfast-unclaimed-parcel-guard-for-woocommerce' ),
					__( 'Customer links: member orders link to the customer profile; guest orders link to the order list filtered by that email.', 'steadfast-unclaimed-parcel-guard-for-woocommerce' ),
					__( 'Status mapping: works with your existing logistics plugin (for example ECPay or RY Tools) by reading WooCommerce order statuses — no logistics API integration.', 'steadfast-unclaimed-parcel-guard-for-woocommerce' ),
					__( 'Editable email template with {customer_name}, {order_number}, {store_name} and {days_left} placeholders.', 'steadfast-unclaimed-parcel-guard-for-woocommerce' ),
					__( 'WooCommerce HPOS compatibility. Translations are provided by the WordPress.org community.', 'steadfast-unclaimed-parcel-guard-for-woocommerce' ),
				),
			),
		);
	}

	/**
	 * Planned features, shown for information only.
	 *
	 * @return array<int,array{title:string,description:string}>
	 */
	public static function upcoming() {
		return array(
			array(
				'title'       => __( 'LINE pickup reminders', 'steadfast-unclaimed-parcel-guard-for-woocommerce' ),
				'description' => __( 'Notify customers through your LINE Official Account when a parcel arrives and before the pickup deadline, in addition to email.', 'steadfast-unclaimed-parcel-guard-for-woocommerce' ),
			),
			array(
				'title'       => __( 'Return reclaim deadline countdown', 'steadfast-unclaimed-parcel-guard-for-woocommerce' ),
				'description' => __( 'After a parcel is returned, count down the days left to reclaim it and remind you before it is destroyed or charged a fee.', 'steadfast-unclaimed-parcel-guard-for-woocommerce' ),
			),
			array(
				'title'       => __( 'LINE message quota routing', 'steadfast-unclaimed-parcel-guard-for-woocommerce' ),
				'description' => __( 'Send important notices via LINE and the rest by email, with a warning before your monthly LINE quota runs out.', 'steadfast-unclaimed-parcel-guard-for-woocommerce' ),
			),
			array(
				'title'       => __( 'Weekly unclaimed report', 'steadfast-unclaimed-parcel-guard-for-woocommerce' ),
				'description' => __( 'A weekly email summary for the store: unclaimed rate, repeat no-show customers, and parcels still waiting to be reclaimed.', 'steadfast-unclaimed-parcel-guard-for-woocommerce' ),
			),
		);
	}
}
