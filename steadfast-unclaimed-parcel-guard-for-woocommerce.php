<?php
/**
 * Plugin Name:       Steadfast Unclaimed Parcel Guard for WooCommerce
 * Plugin URI:        https://plugins.getpermitpack.com/unclaimed-parcel-guard
 * Description:       Reminds customers to pick up convenience-store parcels before they are returned, lists parcels waiting at the store, and flags repeat no-show customers. Works by reading WooCommerce order statuses — no logistics API integration needed.
 * Version:           1.0.0
 * Author:            Steadfast Plugins
 * Author URI:        https://plugins.getpermitpack.com
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       steadfast-unclaimed-parcel-guard-for-woocommerce
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * WC requires at least: 7.0
 * WC tested up to:   11.3
 *
 * @package SteadfastUnclaimedParcelGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'STUPG_VERSION', '1.0.0' );
define( 'STUPG_PLUGIN_FILE', __FILE__ );
define( 'STUPG_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );

/**
 * Declare compatibility with WooCommerce High-Performance Order Storage.
 */
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', STUPG_PLUGIN_FILE, true );
		}
	}
);

require_once STUPG_PLUGIN_DIR . 'includes/class-stupg-guard.php';
require_once STUPG_PLUGIN_DIR . 'includes/class-stupg-changelog.php';
require_once STUPG_PLUGIN_DIR . 'includes/class-stupg-admin.php';

/**
 * Boot the plugin once all plugins are loaded so WooCommerce is available.
 */
function stupg_init() {
	if ( ! class_exists( 'WooCommerce' ) ) {
		add_action( 'admin_notices', 'stupg_woocommerce_missing_notice' );
		return;
	}

	STUPG_Guard::instance();
	STUPG_Admin::instance();
}
add_action( 'plugins_loaded', 'stupg_init' );

/**
 * Admin notice shown when WooCommerce is not active.
 */
function stupg_woocommerce_missing_notice() {
	if ( ! current_user_can( 'activate_plugins' ) ) {
		return;
	}
	echo '<div class="notice notice-error"><p>';
	echo esc_html__( 'Steadfast Unclaimed Parcel Guard requires WooCommerce to be installed and active.', 'steadfast-unclaimed-parcel-guard-for-woocommerce' );
	echo '</p></div>';
}

/**
 * Schedule the daily scan on activation.
 */
function stupg_activate() {
	if ( ! wp_next_scheduled( 'stupg_daily_scan' ) ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'stupg_daily_scan' );
	}
}
register_activation_hook( __FILE__, 'stupg_activate' );

/**
 * Clear the scheduled scan on deactivation.
 */
function stupg_deactivate() {
	$stupg_timestamp = wp_next_scheduled( 'stupg_daily_scan' );
	if ( $stupg_timestamp ) {
		wp_unschedule_event( $stupg_timestamp, 'stupg_daily_scan' );
	}
}
register_deactivation_hook( __FILE__, 'stupg_deactivate' );
