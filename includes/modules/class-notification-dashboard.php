<?php
/**
 * Dashboard Notification Channel
 *
 * Responsibilities:
 *  - Store notifications in learnkit_notifications table
 *  - Display notification bell in WP admin bar (frontend + backend)
 *  - Mark single / all as read
 *  - Unread count badge
 *  - Notification dropdown via AJAX
 *
 * @package LearnKit\Modules
 */

namespace LearnKit\Modules;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class NotificationDashboard {

	// -----------------------------------------------------------------------
	// Hook Registration
	// -----------------------------------------------------------------------

	public function register_hooks( \LearnKit\Core\Loader $loader ) {
		// Admin bar bell (both frontend and backend when logged in)
		$loader->add_action( 'admin_bar_menu', $this, 'add_admin_bar_bell', 999 );

		// Enqueue styles/scripts for bell
		$loader->add_action( 'wp_enqueue_scripts',    $this, 'enqueue_assets' );
		$loader->add_action( 'admin_enqueue_scripts', $this, 'enqueue_assets' );

		// AJAX
		$loader->add_action( 'wp_ajax_learnkit_get_notifications',  $this, 'ajax_get_notifications' );
		$loader->add_action( 'wp_ajax_learnkit_mark_notification',  $this, 'ajax_mark_read' );
		$loader->add_action( 'wp_ajax_learnkit_mark_all_notifs',    $this, 'ajax_mark_all_read' );
	}

	// -----------------------------------------------------------------------
	// Store
	// -----------------------------------------------------------------------

	/**
	 * Save a notification to the DB.
	 *
	 * @param int    $user_id
	 * @param string $event      Event slug.
	 * @param string $title
	 * @param string $message
	 * @param string $action_url Optional CTA link.
	 * @return int  Notification ID.
	 */
	public static function store( $user_id, $event, $title, $message, $action_url = '' ) {
		global $wpdb;

		$wpdb->insert(
			$wpdb->prefix . 'learnkit_notifications',
			[
				'user_id'    => $user_id,
				'type'       => sanitize_key( $event ),
				'title'      => sanitize_text_field( $title ),
				'message'    => sanitize_textarea_field( $message ),
				'action_url' => esc_url_raw( $action_url ),
				'is_read'    => 0,
				'created_at' => current_time( 'mysql' ),
			],
			[ '%d', '%s', '%s', '%s', '%s', '%d', '%s' ]
		);

		return (int) $wpdb->insert_id;
	}

	// -----------------------------------------------------------------------
	// Read / Queries
	// -----------------------------------------------------------------------

	public static function get_unread_count( $user_id ) {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM {$wpdb->prefix}learnkit_notifications WHERE user_id = %d AND is_read = 0",
			$user_id
		) );
	}

	/**
	 * List notifications for a user.
	 *
	 * @param int   $user_id
	 * @param array $args  { per_page, page, unread }
	 * @return array  { rows, total, unread_count }
	 */
	public static function list_notifications( $user_id, $args = [] ) {
		global $wpdb;

		$args = wp_parse_args( $args, [
			'per_page' => 15,
			'page'     => 1,
			'unread'   => false,
		] );

		$user_id  = (int) $user_id;
		$per_page = (int) $args['per_page'];
		$offset   = ( max( 1, (int) $args['page'] ) - 1 ) * $per_page;
		if ( $args['unread'] ) {
			$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}learnkit_notifications WHERE user_id = %d AND is_read = 0", $user_id ) );
			$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}learnkit_notifications WHERE user_id = %d AND is_read = 0 ORDER BY created_at DESC LIMIT %d OFFSET %d", $user_id, $per_page, $offset ) );
		} else {
			$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}learnkit_notifications WHERE user_id = %d", $user_id ) );
			$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}learnkit_notifications WHERE user_id = %d ORDER BY created_at DESC LIMIT %d OFFSET %d", $user_id, $per_page, $offset ) );
		}

		return [
			'rows'         => $rows,
			'total'        => $total,
			'unread_count' => self::get_unread_count( $user_id ),
		];
	}

	public static function mark_read( $user_id, $notification_id ) {
		global $wpdb;
		$wpdb->update(
			$wpdb->prefix . 'learnkit_notifications',
			[ 'is_read' => 1, 'read_at' => current_time( 'mysql' ) ],
			[ 'id' => $notification_id, 'user_id' => $user_id ],
			[ '%d', '%s' ],
			[ '%d', '%d' ]
		);
	}

	public static function mark_all_read( $user_id ) {
		global $wpdb;
		$wpdb->update(
			$wpdb->prefix . 'learnkit_notifications',
			[ 'is_read' => 1, 'read_at' => current_time( 'mysql' ) ],
			[ 'user_id' => $user_id, 'is_read' => 0 ],
			[ '%d', '%s' ],
			[ '%d', '%d' ]
		);
	}

	// -----------------------------------------------------------------------
	// Admin Bar Bell
	// -----------------------------------------------------------------------

	public function add_admin_bar_bell( $wp_admin_bar ) {
		if ( ! self::bell_shown() ) {
			return;
		}

		$user_id = get_current_user_id();
		$count   = self::get_unread_count( $user_id );

		$badge = $count > 0
			? '<span class="lk-notif-count" style="background:#ef4444;color:#fff;border-radius:10px;padding:0 5px;font-size:10px;font-weight:700;margin-left:4px;">' . ( $count > 99 ? '99+' : $count ) . '</span>'
			: '';

		$wp_admin_bar->add_node( [
			'id'    => 'lk-notifications',
			'title' => '<span class="dashicons dashicons-bell lk-notif-bell-icon" aria-hidden="true"></span><span class="screen-reader-text">' . esc_html__( 'Notifications', 'learnkit' ) . '</span>' . $badge,
			'href'  => '#',
			'meta'  => [ 'class' => 'lk-notif-bell' ],
		] );

		$wp_admin_bar->add_node( [
			'parent' => 'lk-notifications',
			'id'     => 'lk-notif-panel',
			'title'  => '<div class="lk-notif-panel" id="lk-notif-panel-content"><div class="lk-notif-loading">' . esc_html__( 'Loading…', 'learnkit' ) . '</div></div>',
			'meta'   => [ 'html' => true ],
		] );
	}

	// -----------------------------------------------------------------------
	// Assets
	// -----------------------------------------------------------------------

	public function enqueue_assets() {
		if ( ! self::bell_shown() ) {
			return;
		}
		wp_enqueue_style( 'learnkit-notification-bell', LEARNKIT_PLUGIN_URL . 'public/css/learnkit-notification-bell.css', [ 'admin-bar' ], LEARNKIT_VERSION );
		wp_enqueue_script( 'learnkit-notification-bell', LEARNKIT_PLUGIN_URL . 'public/js/learnkit-notification-bell.js', [ 'jquery' ], LEARNKIT_VERSION, true );
		$data = [
			'ajaxUrl' => admin_url( 'admin-ajax.php' ),
			'nonce'   => wp_create_nonce( 'learnkit_notif' ),
			'i18n'    => [
				'empty'   => __( 'No notifications', 'learnkit' ),
				'markAll' => __( 'Mark all as read', 'learnkit' ),
			],
		];
		wp_add_inline_script( 'learnkit-notification-bell', 'var learnkitNotificationBell = ' . wp_json_encode( $data ) . ';', 'before' );
	}

	/**
	 * The bell is in the toolbar of logged-in users on the front end and on LearnKit's own
	 * admin screens; the rest of the dashboard gets neither the bell nor its assets.
	 */
	private static function bell_shown(): bool {
		if ( ! is_user_logged_in() || ! is_admin_bar_showing() ) {
			return false;
		}
		if ( ! is_admin() ) {
			return true;
		}
		$page = \LearnKit\Admin\Screens::current();
		return 'learnkit' === $page || 0 === strpos( $page, 'learnkit-' );
	}

	// -----------------------------------------------------------------------
	// AJAX
	// -----------------------------------------------------------------------

	public function ajax_get_notifications() {
		check_ajax_referer( 'learnkit_notif', 'nonce' );
		if ( ! is_user_logged_in() ) {
			wp_send_json_error();
		}
		$data = self::list_notifications( get_current_user_id(), [ 'per_page' => 10, 'page' => 1 ] );
		wp_send_json_success( $data );
	}

	public function ajax_mark_read() {
		check_ajax_referer( 'learnkit_notif', 'nonce' );
		if ( ! is_user_logged_in() ) {
			wp_send_json_error();
		}
		$id = absint( $_POST['id'] ?? 0 );
		if ( $id ) {
			self::mark_read( get_current_user_id(), $id );
		}
		wp_send_json_success();
	}

	public function ajax_mark_all_read() {
		check_ajax_referer( 'learnkit_notif', 'nonce' );
		if ( ! is_user_logged_in() ) {
			wp_send_json_error();
		}
		self::mark_all_read( get_current_user_id() );
		wp_send_json_success();
	}
}