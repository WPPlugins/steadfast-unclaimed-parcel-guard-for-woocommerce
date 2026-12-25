<?php
/**
 * Core logic: settings, status tracking, reminder emails, unclaimed counts.
 *
 * @package SteadfastUnclaimedParcelGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Core guard logic.
 */
class STUPG_Guard {

	const OPTION_SETTINGS = 'stupg_settings';
	const OPTION_COUNTS   = 'stupg_unclaimed_counts';
	const META_ARRIVED_AT = '_stupg_arrived_at';
	const META_REMINDER   = '_stupg_reminder_sent_at';
	const META_COUNTED    = '_stupg_return_counted';

	/**
	 * Singleton instance.
	 *
	 * @var STUPG_Guard|null
	 */
	private static $instance = null;

	/**
	 * Get the singleton instance.
	 *
	 * @return STUPG_Guard
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Register hooks.
	 */
	private function __construct() {
		add_action( 'stupg_daily_scan', array( $this, 'run_daily_scan' ) );
		add_action( 'woocommerce_order_status_changed', array( $this, 'on_status_changed' ), 10, 4 );
	}

	/**
	 * Default settings.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'arrived_status'       => '',
			'returned_status'      => '',
			'reminder_days'        => 3,
			'pickup_deadline_days' => 7,
			'sender_name'          => '',
			'email_subject'        => __( 'Reminder: your parcel is waiting for pickup (Order #{order_number})', 'steadfast-unclaimed-parcel-guard-for-woocommerce' ),
			'email_body'           => __(
				"Hi {customer_name},\n\nYour parcel for order #{order_number} has arrived at {store_name} and is waiting for you to pick it up.\n\nPlease pick it up within {days_left} day(s). Parcels not picked up in time are returned to us, and the order may be cancelled.\n\nThank you!",
				'steadfast-unclaimed-parcel-guard-for-woocommerce'
			),
		);
	}

	/**
	 * Get settings merged with defaults. Empty status settings fall back to
	 * a best-guess match against the registered order statuses.
	 *
	 * @return array
	 */
	public static function settings() {
		$saved    = get_option( self::OPTION_SETTINGS, array() );
		$settings = wp_parse_args( is_array( $saved ) ? $saved : array(), self::defaults() );

		if ( '' === $settings['arrived_status'] ) {
			$settings['arrived_status'] = self::guess_status( array( 'arriv', 'pickup', 'pick-up', 'at-store', 'store-arrived', '到店', '待取' ) );
		}
		if ( '' === $settings['returned_status'] ) {
			$settings['returned_status'] = self::guess_status( array( 'return', 'unclaimed', '退回', '未取' ) );
		}
		return $settings;
	}

	/**
	 * Guess an order status slug by keyword matching against registered
	 * statuses (slug and label). Returns '' when nothing matches.
	 *
	 * @param string[] $keywords Keywords to look for.
	 * @return string Status slug without the wc- prefix, or ''.
	 */
	public static function guess_status( $keywords ) {
		if ( ! function_exists( 'wc_get_order_statuses' ) ) {
			return '';
		}
		foreach ( wc_get_order_statuses() as $slug => $label ) {
			$haystack = strtolower( $slug . ' ' . $label );
			foreach ( $keywords as $keyword ) {
				if ( false !== strpos( $haystack, strtolower( $keyword ) ) ) {
					return str_replace( 'wc-', '', $slug );
				}
			}
		}
		return '';
	}

	/**
	 * Track arrival time and count unclaimed returns when an order changes status.
	 *
	 * @param int      $order_id   Order ID.
	 * @param string   $from       Previous status slug.
	 * @param string   $to         New status slug.
	 * @param WC_Order $order      Order object.
	 */
	public function on_status_changed( $order_id, $from, $to, $order ) {
		$settings = self::settings();

		if ( '' !== $settings['arrived_status'] && $to === $settings['arrived_status'] ) {
			$order->update_meta_data( self::META_ARRIVED_AT, time() );
			$order->delete_meta_data( self::META_REMINDER );
			$order->save();
		}

		if ( '' !== $settings['returned_status'] && $to === $settings['returned_status'] ) {
			$this->count_unclaimed( $order );
		}
	}

	/**
	 * Increment the unclaimed counter for the order's billing email.
	 * Each order is counted at most once.
	 *
	 * @param WC_Order $order Order object.
	 */
	public function count_unclaimed( $order ) {
		if ( $order->get_meta( self::META_COUNTED ) ) {
			return;
		}
		$email = strtolower( trim( $order->get_billing_email() ) );
		if ( '' === $email ) {
			return;
		}
		$counts = get_option( self::OPTION_COUNTS, array() );
		if ( ! is_array( $counts ) ) {
			$counts = array();
		}
		$counts[ $email ] = isset( $counts[ $email ] ) ? absint( $counts[ $email] ) + 1 : 1;
		update_option( self::OPTION_COUNTS, $counts, false );

		$order->update_meta_data( self::META_COUNTED, time() );
		$order->save();
	}

	/**
	 * How many times this email has failed to pick up a parcel.
	 *
	 * @param string $email Billing email.
	 * @return int
	 */
	public static function unclaimed_count( $email ) {
		$counts = get_option( self::OPTION_COUNTS, array() );
		$email  = strtolower( trim( $email ) );
		return ( is_array( $counts ) && isset( $counts[ $email ] ) ) ? absint( $counts[ $email ] ) : 0;
	}

	/**
	 * Timestamp the parcel arrived at the store. Falls back to the order's
	 * last-modified time for orders that entered the status before this
	 * plugin was installed.
	 *
	 * @param WC_Order $order Order object.
	 * @return int Unix timestamp.
	 */
	public static function arrived_at( $order ) {
		$arrived = absint( $order->get_meta( self::META_ARRIVED_AT ) );
		if ( $arrived > 0 ) {
			return $arrived;
		}
		$modified = $order->get_date_modified();
		return $modified ? $modified->getTimestamp() : time();
	}

	/**
	 * Whole days the parcel has been waiting at the store.
	 *
	 * @param WC_Order $order Order object.
	 * @return int
	 */
	public static function days_waiting( $order ) {
		return max( 0, (int) floor( ( time() - self::arrived_at( $order ) ) / DAY_IN_SECONDS ) );
	}

	/**
	 * Daily cron: email customers whose parcel has waited too long.
	 *
	 * @return int Number of reminder emails sent.
	 */
	public function run_daily_scan() {
		$settings = self::settings();
		if ( '' === $settings['arrived_status'] ) {
			return 0;
		}

		$orders = wc_get_orders(
			array(
				'status' => $settings['arrived_status'],
				'limit'  => 200,
				'return' => 'objects',
			)
		);

		$sent = 0;
		foreach ( $orders as $order ) {
			if ( $this->maybe_send_reminder( $order, $settings ) ) {
				$sent++;
			}
		}
		return $sent;
	}

	/**
	 * Send the pickup reminder for one order if it is due and not yet sent.
	 *
	 * @param WC_Order $order    Order object.
	 * @param array    $settings Plugin settings.
	 * @return bool Whether an email was sent.
	 */
	public function maybe_send_reminder( $order, $settings ) {
		if ( $order->get_meta( self::META_REMINDER ) ) {
			return false;
		}
		$days = self::days_waiting( $order );
		if ( $days < absint( $settings['reminder_days'] ) ) {
			return false;
		}
		$email = $order->get_billing_email();
		if ( ! is_email( $email ) ) {
			return false;
		}

		$replacements = array(
			'{customer_name}' => trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() ),
			'{order_number}'  => $order->get_order_number(),
			'{store_name}'    => self::store_name( $order ),
			'{days_left}'     => max( 0, absint( $settings['pickup_deadline_days'] ) - $days ),
		);

		$subject = strtr( $settings['email_subject'], $replacements );
		$body    = strtr( $settings['email_body'], $replacements );

		$headers = array();
		if ( '' !== trim( $settings['sender_name'] ) ) {
			$from_email = get_option( 'admin_email' );
			$headers[]  = 'From: ' . sanitize_text_field( $settings['sender_name'] ) . ' <' . sanitize_email( $from_email ) . '>';
		}

		$sent = wp_mail( $email, $subject, $body, $headers );
		if ( $sent ) {
			$order->update_meta_data( self::META_REMINDER, time() );
			$order->save();
		}
		return $sent;
	}

	/**
	 * Best-effort pickup store name from common logistics-plugin order meta.
	 *
	 * @param WC_Order $order Order object.
	 * @return string
	 */
	public static function store_name( $order ) {
		$meta_keys = array(
			'_shipping_store_name',
			'_ecpay_store_name',
			'_store_name',
			'StoreName',
			'_ry_store_name',
			'_pickup_store_name',
		);
		foreach ( $meta_keys as $key ) {
			$value = $order->get_meta( $key );
			if ( is_string( $value ) && '' !== trim( $value ) ) {
				return trim( $value );
			}
		}
		return __( 'the pickup store', 'steadfast-unclaimed-parcel-guard-for-woocommerce' );
	}
}
