<?php
/**
 * Uninstall cleanup.
 *
 * Removes plugin options. Order meta (_stupg_arrived_at, _stupg_reminder_sent_at,
 * _stupg_return_counted) is intentionally kept: it is part of the order record,
 * deleting it would require scanning every order (slow and risky on large
 * stores), and it is harmless if the plugin is reinstalled later.
 *
 * @package SteadfastUnclaimedParcelGuard
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'stupg_settings' );
delete_option( 'stupg_unclaimed_counts' );

$stupg_timestamp = wp_next_scheduled( 'stupg_daily_scan' );
if ( $stupg_timestamp ) {
	wp_unschedule_event( $stupg_timestamp, 'stupg_daily_scan' );
}
