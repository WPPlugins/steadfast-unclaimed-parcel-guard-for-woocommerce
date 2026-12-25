<?php
/**
 * Admin UI: unclaimed-parcel list and settings page under WooCommerce menu.
 *
 * @package SteadfastUnclaimedParcelGuard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin pages.
 */
class STUPG_Admin {

	/**
	 * Singleton instance.
	 *
	 * @var STUPG_Admin|null
	 */
	private static $instance = null;

	/**
	 * Hook suffix of this plugin's admin page, for scoping asset enqueue.
	 *
	 * @var string
	 */
	private $page_hook = '';

	/**
	 * Get the singleton instance.
	 *
	 * @return STUPG_Admin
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
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_post_stupg_run_scan', array( $this, 'handle_run_scan' ) );
		// Allow shop managers (manage_woocommerce) to save settings, not only administrators.
		add_filter(
			'option_page_capability_stupg_settings_group',
			function () {
				return $this->capability();
			}
		);
	}

	/**
	 * Capability required to view and manage this plugin.
	 *
	 * @return string
	 */
	private function capability() {
		return current_user_can( 'manage_woocommerce' ) ? 'manage_woocommerce' : 'manage_options';
	}

	/**
	 * Add the submenu page under WooCommerce.
	 */
	public function register_menu() {
		$this->page_hook = add_submenu_page(
			'woocommerce',
			__( 'Unclaimed Parcels', 'steadfast-unclaimed-parcel-guard-for-woocommerce' ),
			__( 'Unclaimed Parcels', 'steadfast-unclaimed-parcel-guard-for-woocommerce' ),
			$this->capability(),
			'steadfast-unclaimed-parcel-guard-for-woocommerce',
			array( $this, 'render_page' )
		);
	}

	/**
	 * Enqueue the admin stylesheet, only on this plugin's page.
	 *
	 * @param string $hook_suffix Current admin page hook suffix.
	 */
	public function enqueue_assets( $hook_suffix ) {
		if ( $hook_suffix !== $this->page_hook ) {
			return;
		}
		wp_enqueue_style(
			'stupg-admin',
			plugins_url( 'assets/css/admin.css', STUPG_PLUGIN_FILE ),
			array(),
			STUPG_VERSION
		);
	}

	/**
	 * Register the settings option with a sanitize callback.
	 */
	public function register_settings() {
		register_setting(
			'stupg_settings_group',
			STUPG_Guard::OPTION_SETTINGS,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize_settings' ),
				'default'           => STUPG_Guard::defaults(),
			)
		);
	}

	/**
	 * Sanitize submitted settings.
	 *
	 * @param mixed $input Raw input.
	 * @return array
	 */
	public function sanitize_settings( $input ) {
		$defaults = STUPG_Guard::defaults();
		$input    = is_array( $input ) ? $input : array();
		$statuses = array_keys( wc_get_order_statuses() );
		$statuses = array_map(
			function ( $slug ) {
				return str_replace( 'wc-', '', $slug );
			},
			$statuses
		);

		$clean = array();
		foreach ( array( 'arrived_status', 'returned_status' ) as $key ) {
			$value         = isset( $input[ $key ] ) ? sanitize_key( $input[ $key ] ) : '';
			$clean[ $key ] = in_array( $value, $statuses, true ) ? $value : '';
		}
		$clean['reminder_days']        = isset( $input['reminder_days'] ) ? min( 30, absint( $input['reminder_days'] ) ) : $defaults['reminder_days'];
		$clean['pickup_deadline_days'] = isset( $input['pickup_deadline_days'] ) ? max( 1, min( 60, absint( $input['pickup_deadline_days'] ) ) ) : $defaults['pickup_deadline_days'];
		$clean['sender_name']          = isset( $input['sender_name'] ) ? sanitize_text_field( $input['sender_name'] ) : '';
		$clean['email_subject']        = isset( $input['email_subject'] ) && '' !== trim( $input['email_subject'] )
			? sanitize_text_field( $input['email_subject'] )
			: $defaults['email_subject'];
		$clean['email_body']           = isset( $input['email_body'] ) && '' !== trim( $input['email_body'] )
			? sanitize_textarea_field( $input['email_body'] )
			: $defaults['email_body'];

		return $clean;
	}

	/**
	 * Handle the "Run scan now" button.
	 */
	public function handle_run_scan() {
		if ( ! current_user_can( $this->capability() ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'steadfast-unclaimed-parcel-guard-for-woocommerce' ) );
		}
		check_admin_referer( 'stupg_run_scan' );

		$sent = STUPG_Guard::instance()->run_daily_scan();

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'       => 'steadfast-unclaimed-parcel-guard-for-woocommerce',
					'tab'        => 'settings',
					'stupg_sent'   => $sent,
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Orders currently in the mapped arrived/returned statuses, longest-waiting first.
	 *
	 * @param array $settings Plugin settings.
	 * @return WC_Order[]
	 */
	private function tracked_orders( $settings ) {
		$statuses = array_filter( array( $settings['arrived_status'], $settings['returned_status'] ) );
		if ( empty( $statuses ) ) {
			return array();
		}
		$orders = wc_get_orders(
			array(
				'status' => $statuses,
				'limit'  => 200,
				'return' => 'objects',
			)
		);
		usort(
			$orders,
			function ( $a, $b ) {
				return STUPG_Guard::days_waiting( $b ) <=> STUPG_Guard::days_waiting( $a );
			}
		);
		return $orders;
	}

	/**
	 * Headline numbers for the header stat cards.
	 *
	 * @param WC_Order[] $orders   Tracked orders.
	 * @param array      $settings Plugin settings.
	 * @return array{waiting:int,overdue:int,repeat:int}
	 */
	private function stats( $orders, $settings ) {
		$waiting = 0;
		$overdue = 0;
		foreach ( $orders as $order ) {
			if ( $order->get_status() === $settings['arrived_status'] ) {
				$waiting++;
				if ( STUPG_Guard::days_waiting( $order ) >= absint( $settings['pickup_deadline_days'] ) ) {
					$overdue++;
				}
			}
		}
		$counts = get_option( STUPG_Guard::OPTION_COUNTS, array() );
		$repeat = 0;
		if ( is_array( $counts ) ) {
			foreach ( $counts as $count ) {
				if ( absint( $count ) >= 2 ) {
					$repeat++;
				}
			}
		}
		return array(
			'waiting' => $waiting,
			'overdue' => $overdue,
			'repeat'  => $repeat,
		);
	}

	/**
	 * Render the plugin page: header with stat cards, then List / Settings tabs.
	 */
	public function render_page() {
		if ( ! current_user_can( $this->capability() ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- tab switch is a read-only view.
		$tab      = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'list';
		$settings = STUPG_Guard::settings();
		$orders   = $this->tracked_orders( $settings );
		$stats    = $this->stats( $orders, $settings );
		?>
		<div class="wrap stupg-wrap">
			<div class="stupg-header">
				<h1>
					<?php echo esc_html__( 'Steadfast Unclaimed Parcel Guard', 'steadfast-unclaimed-parcel-guard-for-woocommerce' ); ?>
					<span class="stupg-version">v<?php echo esc_html( STUPG_VERSION ); ?></span>
				</h1>
				<p class="stupg-subtitle">
					<?php echo esc_html__( 'Remind customers before their parcels are returned, and keep an eye on repeat no-shows.', 'steadfast-unclaimed-parcel-guard-for-woocommerce' ); ?>
				</p>
				<div class="stupg-stats">
					<div class="stupg-stat">
						<span class="stupg-stat-value"><?php echo esc_html( $stats['waiting'] ); ?></span>
						<span class="stupg-stat-label"><?php echo esc_html__( 'Waiting for pickup', 'steadfast-unclaimed-parcel-guard-for-woocommerce' ); ?></span>
					</div>
					<div class="stupg-stat<?php echo $stats['overdue'] > 0 ? ' stupg-stat--alert' : ''; ?>">
						<span class="stupg-stat-value"><?php echo esc_html( $stats['overdue'] ); ?></span>
						<span class="stupg-stat-label"><?php echo esc_html__( 'Overdue', 'steadfast-unclaimed-parcel-guard-for-woocommerce' ); ?></span>
					</div>
					<div class="stupg-stat<?php echo $stats['repeat'] > 0 ? ' stupg-stat--warn' : ''; ?>">
						<span class="stupg-stat-value"><?php echo esc_html( $stats['repeat'] ); ?></span>
						<span class="stupg-stat-label"><?php echo esc_html__( 'Repeat no-show customers', 'steadfast-unclaimed-parcel-guard-for-woocommerce' ); ?></span>
					</div>
				</div>
			</div>
			<nav class="nav-tab-wrapper">
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=steadfast-unclaimed-parcel-guard-for-woocommerce&tab=list' ) ); ?>"
					class="nav-tab <?php echo 'list' === $tab ? 'nav-tab-active' : ''; ?>">
					<?php echo esc_html__( 'Parcel List', 'steadfast-unclaimed-parcel-guard-for-woocommerce' ); ?>
				</a>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=steadfast-unclaimed-parcel-guard-for-woocommerce&tab=settings' ) ); ?>"
					class="nav-tab <?php echo 'settings' === $tab ? 'nav-tab-active' : ''; ?>">
					<?php echo esc_html__( 'Settings', 'steadfast-unclaimed-parcel-guard-for-woocommerce' ); ?>
				</a>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=steadfast-unclaimed-parcel-guard-for-woocommerce&tab=changelog' ) ); ?>"
					class="nav-tab <?php echo 'changelog' === $tab ? 'nav-tab-active' : ''; ?>">
					<?php echo esc_html__( 'Changelog', 'steadfast-unclaimed-parcel-guard-for-woocommerce' ); ?>
				</a>
			</nav>
			<?php
			if ( 'settings' === $tab ) {
				$this->render_settings_tab( $settings );
			} elseif ( 'changelog' === $tab ) {
				$this->render_changelog_tab();
			} else {
				$this->render_list_tab( $settings, $orders );
			}
			?>
		</div>
		<?php
	}

	/**
	 * Customer cell: name linked to the member profile or to the order list
	 * filtered by billing email, with a Member/Guest badge. The link is only
	 * shown to users who may open the target screen.
	 *
	 * @param WC_Order $order Order.
	 * @param string   $name  Billing name (may be empty).
	 */
	private function render_customer_cell( $order, $name ) {
		$email       = $order->get_billing_email();
		$display     = '' !== $name ? $name : $email;
		$customer_id = absint( $order->get_customer_id() );

		if ( $customer_id > 0 ) {
			$badge_class = 'stupg-badge--member';
			$badge_label = __( 'Member', 'steadfast-unclaimed-parcel-guard-for-woocommerce' );
			// user-edit.php is stable across WooCommerce versions and its
			// permission model is clear; the WooCommerce analytics customer
			// screen needs WooCommerce Admin and a less stable URL format.
			$url = current_user_can( 'edit_users' )
				? admin_url( 'user-edit.php?user_id=' . $customer_id )
				: '';
		} else {
			$badge_class = 'stupg-badge--guest';
			$badge_label = __( 'Guest', 'steadfast-unclaimed-parcel-guard-for-woocommerce' );
			$url         = ( '' !== $email && current_user_can( 'edit_shop_orders' ) )
				? $this->orders_by_email_url( $email )
				: '';
		}

		if ( '' !== $url ) {
			printf(
				'<a class="stupg-customer-name stupg-customer-link" href="%s">%s</a>',
				esc_url( $url ),
				esc_html( $display )
			);
		} else {
			printf( '<span class="stupg-customer-name">%s</span>', esc_html( $display ) );
		}
		printf(
			' <span class="stupg-badge %s">%s</span>',
			esc_attr( $badge_class ),
			esc_html( $badge_label )
		);
	}

	/**
	 * Order list URL filtered by a billing email, for both HPOS and the
	 * legacy posts-based order list. Both screens search billing email.
	 *
	 * @param string $email Billing email.
	 * @return string
	 */
	private function orders_by_email_url( $email ) {
		$hpos = class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' )
			&& \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
		if ( $hpos ) {
			return add_query_arg(
				array(
					'page' => 'wc-orders',
					's'    => $email,
				),
				admin_url( 'admin.php' )
			);
		}
		return add_query_arg(
			array(
				'post_type' => 'shop_order',
				's'         => $email,
			),
			admin_url( 'edit.php' )
		);
	}

	/**
	 * Render the changelog tab: release history plus planned features.
	 * The roadmap block is informational only — nothing here is locked
	 * or gated in this version.
	 */
	private function render_changelog_tab() {
		?>
		<div class="stupg-card">
			<h2>
				<?php echo esc_html__( 'Changelog', 'steadfast-unclaimed-parcel-guard-for-woocommerce' ); ?>
				<span class="stupg-badge stupg-badge--current">
					<?php
					/* translators: %s: current plugin version. */
					echo esc_html( sprintf( __( 'Current version: %s', 'steadfast-unclaimed-parcel-guard-for-woocommerce' ), STUPG_VERSION ) );
					?>
				</span>
			</h2>
			<?php foreach ( STUPG_Changelog::releases() as $release ) : ?>
				<div class="stupg-release">
					<h3>
						<?php echo esc_html( $release['version'] ); ?>
						<?php if ( $release['version'] === STUPG_VERSION ) : ?>
							<span class="stupg-badge stupg-badge--member"><?php echo esc_html__( 'Installed', 'steadfast-unclaimed-parcel-guard-for-woocommerce' ); ?></span>
						<?php endif; ?>
						<span class="stupg-release-date"><?php echo esc_html( $release['date'] ); ?></span>
					</h3>
					<ul class="stupg-changelog-list">
						<?php foreach ( $release['items'] as $item ) : ?>
							<li><?php echo esc_html( $item ); ?></li>
						<?php endforeach; ?>
					</ul>
				</div>
			<?php endforeach; ?>
		</div>

		<div class="stupg-card stupg-card--upcoming">
			<h2><?php echo esc_html__( 'Coming soon', 'steadfast-unclaimed-parcel-guard-for-woocommerce' ); ?></h2>
			<p class="stupg-card-intro">
				<?php echo esc_html__( 'Features currently in development. They are not part of this version yet; this list is here so you know what is on the way.', 'steadfast-unclaimed-parcel-guard-for-woocommerce' ); ?>
			</p>
			<ul class="stupg-upcoming-list">
				<?php foreach ( STUPG_Changelog::upcoming() as $feature ) : ?>
					<li>
						<span class="stupg-upcoming-title"><?php echo esc_html( $feature['title'] ); ?></span>
						<span class="stupg-badge stupg-badge--planned"><?php echo esc_html__( 'Planned', 'steadfast-unclaimed-parcel-guard-for-woocommerce' ); ?></span>
						<span class="stupg-muted"><?php echo esc_html( $feature['description'] ); ?></span>
					</li>
				<?php endforeach; ?>
			</ul>
		</div>
		<?php
	}

	/**
	 * Render the parcel list tab.
	 *
	 * @param array      $settings Plugin settings.
	 * @param WC_Order[] $orders   Tracked orders, longest-waiting first.
	 */
	private function render_list_tab( $settings, $orders ) {
		if ( '' === $settings['arrived_status'] && '' === $settings['returned_status'] ) {
			echo '<div class="notice notice-warning"><p>';
			echo esc_html__( 'Please map your order statuses first: go to the Settings tab and choose which status means "arrived at store, waiting for pickup" and which means "returned unclaimed".', 'steadfast-unclaimed-parcel-guard-for-woocommerce' );
			echo '</p></div>';
			return;
		}

		if ( empty( $orders ) ) {
			?>
			<div class="stupg-card stupg-empty">
				<span class="dashicons dashicons-yes-alt" aria-hidden="true"></span>
				<h2><?php echo esc_html__( 'All clear', 'steadfast-unclaimed-parcel-guard-for-woocommerce' ); ?></h2>
				<p><?php echo esc_html__( 'No parcels are currently waiting for pickup or returned. Nice and quiet.', 'steadfast-unclaimed-parcel-guard-for-woocommerce' ); ?></p>
			</div>
			<?php
			return;
		}
		?>
		<div class="stupg-card">
			<div class="stupg-table-wrap">
				<table class="stupg-table">
					<thead>
						<tr>
							<th><?php echo esc_html__( 'Order', 'steadfast-unclaimed-parcel-guard-for-woocommerce' ); ?></th>
							<th><?php echo esc_html__( 'Customer', 'steadfast-unclaimed-parcel-guard-for-woocommerce' ); ?></th>
							<th><?php echo esc_html__( 'Total', 'steadfast-unclaimed-parcel-guard-for-woocommerce' ); ?></th>
							<th><?php echo esc_html__( 'Status', 'steadfast-unclaimed-parcel-guard-for-woocommerce' ); ?></th>
							<th><?php echo esc_html__( 'Days at Store', 'steadfast-unclaimed-parcel-guard-for-woocommerce' ); ?></th>
							<th><?php echo esc_html__( 'Reminder Sent', 'steadfast-unclaimed-parcel-guard-for-woocommerce' ); ?></th>
							<th><?php echo esc_html__( 'Past Unclaimed', 'steadfast-unclaimed-parcel-guard-for-woocommerce' ); ?></th>
						</tr>
					</thead>
					<tbody>
					<?php foreach ( $orders as $order ) : ?>
						<?php
						$days       = STUPG_Guard::days_waiting( $order );
						$is_arrived = $order->get_status() === $settings['arrived_status'];
						$overdue    = $is_arrived && $days >= absint( $settings['pickup_deadline_days'] );
						$count      = STUPG_Guard::unclaimed_count( $order->get_billing_email() );
						$name       = trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() );
						if ( $overdue ) {
							$badge_class = 'stupg-badge--overdue';
							$badge_label = __( 'Overdue', 'steadfast-unclaimed-parcel-guard-for-woocommerce' );
						} elseif ( $is_arrived ) {
							$badge_class = 'stupg-badge--waiting';
							$badge_label = __( 'Waiting', 'steadfast-unclaimed-parcel-guard-for-woocommerce' );
						} else {
							$badge_class = 'stupg-badge--returned';
							$badge_label = __( 'Returned', 'steadfast-unclaimed-parcel-guard-for-woocommerce' );
						}
						?>
						<tr<?php echo $overdue ? ' class="stupg-row-overdue"' : ''; ?>>
							<td>
								<a class="stupg-order-link" href="<?php echo esc_url( $order->get_edit_order_url() ); ?>">
									#<?php echo esc_html( $order->get_order_number() ); ?>
								</a>
							</td>
							<td>
								<?php $this->render_customer_cell( $order, $name ); ?>
								<?php if ( $count >= 2 ) : ?>
									<span class="stupg-badge stupg-badge--repeat"><?php echo esc_html__( '⚠ Repeat no-show', 'steadfast-unclaimed-parcel-guard-for-woocommerce' ); ?></span>
								<?php endif; ?>
								<?php if ( '' !== $name ) : ?>
									<span class="stupg-muted"><?php echo esc_html( $order->get_billing_email() ); ?></span>
								<?php endif; ?>
							</td>
							<td><?php echo wp_kses_post( $order->get_formatted_order_total() ); ?></td>
							<td>
								<span class="stupg-badge <?php echo esc_attr( $badge_class ); ?>"><?php echo esc_html( $badge_label ); ?></span>
								<span class="stupg-muted"><?php echo esc_html( wc_get_order_status_name( $order->get_status() ) ); ?></span>
							</td>
							<td>
								<?php if ( $is_arrived ) : ?>
									<span class="stupg-days"><?php echo esc_html( $days ); ?></span>
								<?php else : ?>
									—
								<?php endif; ?>
							</td>
							<td>
								<?php
								$sent_at = absint( $order->get_meta( STUPG_Guard::META_REMINDER ) );
								echo $sent_at ? esc_html( wp_date( get_option( 'date_format' ), $sent_at ) ) : '—';
								?>
							</td>
							<td><?php echo esc_html( $count ); ?></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			</div>
			<p class="description stupg-table-note">
				<?php echo esc_html__( 'Showing up to 200 orders, longest-waiting first. Rows highlighted in red have passed the pickup deadline.', 'steadfast-unclaimed-parcel-guard-for-woocommerce' ); ?>
			</p>
		</div>
		<?php
	}

	/**
	 * Render the settings tab.
	 *
	 * @param array $settings Plugin settings.
	 */
	private function render_settings_tab( $settings ) {
		$statuses = wc_get_order_statuses();

		if ( isset( $_GET['stupg_sent'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only result of the nonce-checked scan action.
			$sent = absint( wp_unslash( $_GET['stupg_sent'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only count from the nonce-checked scan redirect.
			echo '<div class="notice notice-success is-dismissible"><p>';
			/* translators: %d: number of reminder emails sent. */
			echo esc_html( sprintf( __( 'Scan complete. %d reminder email(s) sent.', 'steadfast-unclaimed-parcel-guard-for-woocommerce' ), $sent ) );
			echo '</p></div>';
		}
		?>
		<form method="post" action="options.php">
			<?php settings_fields( 'stupg_settings_group' ); ?>

			<div class="stupg-card">
				<h2><?php echo esc_html__( 'Status mapping', 'steadfast-unclaimed-parcel-guard-for-woocommerce' ); ?></h2>
				<p class="stupg-card-intro">
					<?php echo esc_html__( 'This plugin does not connect to any logistics API. It watches your WooCommerce order statuses: tell it which status your logistics plugin (for example ECPay or RY Tools) sets when a parcel arrives at the convenience store, and which status it sets when a parcel is returned unclaimed.', 'steadfast-unclaimed-parcel-guard-for-woocommerce' ); ?>
				</p>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="stupg_arrived_status"><?php echo esc_html__( '"Arrived at store" status', 'steadfast-unclaimed-parcel-guard-for-woocommerce' ); ?></label></th>
						<td>
							<select id="stupg_arrived_status" name="<?php echo esc_attr( STUPG_Guard::OPTION_SETTINGS ); ?>[arrived_status]">
								<option value=""><?php echo esc_html__( '— Not set —', 'steadfast-unclaimed-parcel-guard-for-woocommerce' ); ?></option>
								<?php foreach ( $statuses as $slug => $label ) : ?>
									<?php $value = str_replace( 'wc-', '', $slug ); ?>
									<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $settings['arrived_status'], $value ); ?>>
										<?php echo esc_html( $label ); ?>
									</option>
								<?php endforeach; ?>
							</select>
							<p class="description"><?php echo esc_html__( 'The status an order gets when the parcel reaches the pickup store. If your logistics plugin uses a custom status, it will appear in this list.', 'steadfast-unclaimed-parcel-guard-for-woocommerce' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="stupg_returned_status"><?php echo esc_html__( '"Returned unclaimed" status', 'steadfast-unclaimed-parcel-guard-for-woocommerce' ); ?></label></th>
						<td>
							<select id="stupg_returned_status" name="<?php echo esc_attr( STUPG_Guard::OPTION_SETTINGS ); ?>[returned_status]">
								<option value=""><?php echo esc_html__( '— Not set —', 'steadfast-unclaimed-parcel-guard-for-woocommerce' ); ?></option>
								<?php foreach ( $statuses as $slug => $label ) : ?>
									<?php $value = str_replace( 'wc-', '', $slug ); ?>
									<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $settings['returned_status'], $value ); ?>>
										<?php echo esc_html( $label ); ?>
									</option>
								<?php endforeach; ?>
							</select>
							<p class="description"><?php echo esc_html__( 'The status an order gets when the parcel comes back because the customer never picked it up. Orders entering this status increase that customer\'s unclaimed count.', 'steadfast-unclaimed-parcel-guard-for-woocommerce' ); ?></p>
						</td>
					</tr>
				</table>
			</div>

			<div class="stupg-card">
				<h2><?php echo esc_html__( 'Reminder timing', 'steadfast-unclaimed-parcel-guard-for-woocommerce' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="stupg_reminder_days"><?php echo esc_html__( 'Send reminder after (days)', 'steadfast-unclaimed-parcel-guard-for-woocommerce' ); ?></label></th>
						<td>
							<input type="number" id="stupg_reminder_days" min="0" max="30"
								name="<?php echo esc_attr( STUPG_Guard::OPTION_SETTINGS ); ?>[reminder_days]"
								value="<?php echo esc_attr( $settings['reminder_days'] ); ?>" class="small-text">
							<p class="description"><?php echo esc_html__( 'Days at the store before the reminder email is sent. Each order gets at most one reminder.', 'steadfast-unclaimed-parcel-guard-for-woocommerce' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="stupg_deadline_days"><?php echo esc_html__( 'Pickup deadline (days)', 'steadfast-unclaimed-parcel-guard-for-woocommerce' ); ?></label></th>
						<td>
							<input type="number" id="stupg_deadline_days" min="1" max="60"
								name="<?php echo esc_attr( STUPG_Guard::OPTION_SETTINGS ); ?>[pickup_deadline_days]"
								value="<?php echo esc_attr( $settings['pickup_deadline_days'] ); ?>" class="small-text">
							<p class="description"><?php echo esc_html__( 'How long the store holds the parcel before returning it (commonly 7 days). Used for the {days_left} placeholder and overdue highlighting.', 'steadfast-unclaimed-parcel-guard-for-woocommerce' ); ?></p>
						</td>
					</tr>
				</table>
			</div>

			<div class="stupg-card">
				<h2><?php echo esc_html__( 'Email template', 'steadfast-unclaimed-parcel-guard-for-woocommerce' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="stupg_sender_name"><?php echo esc_html__( 'Sender name', 'steadfast-unclaimed-parcel-guard-for-woocommerce' ); ?></label></th>
						<td>
							<input type="text" id="stupg_sender_name" class="regular-text"
								name="<?php echo esc_attr( STUPG_Guard::OPTION_SETTINGS ); ?>[sender_name]"
								value="<?php echo esc_attr( $settings['sender_name'] ); ?>"
								placeholder="<?php echo esc_attr( get_bloginfo( 'name' ) ); ?>">
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="stupg_email_subject"><?php echo esc_html__( 'Email subject', 'steadfast-unclaimed-parcel-guard-for-woocommerce' ); ?></label></th>
						<td>
							<input type="text" id="stupg_email_subject" class="large-text"
								name="<?php echo esc_attr( STUPG_Guard::OPTION_SETTINGS ); ?>[email_subject]"
								value="<?php echo esc_attr( $settings['email_subject'] ); ?>">
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="stupg_email_body"><?php echo esc_html__( 'Email body', 'steadfast-unclaimed-parcel-guard-for-woocommerce' ); ?></label></th>
						<td>
							<textarea id="stupg_email_body" rows="8" class="large-text"
								name="<?php echo esc_attr( STUPG_Guard::OPTION_SETTINGS ); ?>[email_body]"><?php echo esc_textarea( $settings['email_body'] ); ?></textarea>
							<p class="description">
								<?php echo esc_html__( 'Placeholders: {customer_name}, {order_number}, {store_name}, {days_left}.', 'steadfast-unclaimed-parcel-guard-for-woocommerce' ); ?>
							</p>
						</td>
					</tr>
				</table>
			</div>

			<div class="stupg-actions">
				<?php submit_button( null, 'primary', 'submit', false ); ?>
			</div>
		</form>

		<div class="stupg-card">
			<h2><?php echo esc_html__( 'Manual scan', 'steadfast-unclaimed-parcel-guard-for-woocommerce' ); ?></h2>
			<p class="stupg-card-intro"><?php echo esc_html__( 'Reminders normally run once a day via WP-Cron. Run a scan now to check immediately (useful right after setting up the status mapping).', 'steadfast-unclaimed-parcel-guard-for-woocommerce' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="stupg_run_scan">
				<?php wp_nonce_field( 'stupg_run_scan' ); ?>
				<?php submit_button( __( 'Run scan now', 'steadfast-unclaimed-parcel-guard-for-woocommerce' ), 'secondary', 'submit', false ); ?>
			</form>
		</div>

		<p class="description stupg-footer-version">
			<?php
			/* translators: %s: current plugin version. */
			echo esc_html( sprintf( __( 'Steadfast Unclaimed Parcel Guard version %s', 'steadfast-unclaimed-parcel-guard-for-woocommerce' ), STUPG_VERSION ) );
			?>
		</p>
		<?php
	}
}
