<?php
/**
 * NotificationDB — SQL executor for the `wp_learnkit_notifications` table.
 *
 * In-app bell notifications. The dominant access pattern is
 * `get_unread_count($user_id)` — fired on every admin pageload to render
 * the bell badge, so cache the count aggressively.
 *
 * Caching contract:
 *   • Every read routes through Cache::remember() under group 'learnkit_notifications'.
 *   • Every write calls Cache::flush_group(...) after success.
 *
 * Singleton lookup: \LearnKit\Data\Databases\NotificationDB::instance()
 *
 * @package LearnKit\Data\Databases
 */

namespace LearnKit\Data\Databases;

use Exception;
use LearnKit\Data\Cache;
use LearnKit\Data\Database;
use LearnKit\Data\Filters\NotificationFilter;
use LearnKit\Data\Models\NotificationModel;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the data layer reads LearnKit's own tables through LearnKit\Data\Cache (Cache::remember) and flushes the cache group after every write.
class NotificationDB extends Database {

	public const CACHE_GROUP = 'learnkit_notifications';

	// instance() inherited from Database — late static binding returns NotificationDB.

	// ─── Convenience selectors (cached reads) ───────────────────────────

	/**
	 * Unread notifications for a user, newest first.
	 *
	 * @return NotificationModel[]
	 */
	public function get_unread( int $user_id ): array {
		if ( $user_id <= 0 ) {
			return [];
		}
		$key = "unread:u{$user_id}";

		return Cache::remember(
			$key,
			function () use ( $user_id ): array {
				global $wpdb;
				$rows = $wpdb->get_results(
					$wpdb->prepare(
						"SELECT * FROM {$wpdb->prefix}learnkit_notifications
						 WHERE user_id = %d AND is_read = 0
						 ORDER BY created_at DESC, id DESC",
						$user_id
					)
				);
				$this->check_execute_has_error();
				return array_map(
					static fn( $row ): NotificationModel => new NotificationModel( $row ),
					(array) $rows
				);
			},
			0,
			self::CACHE_GROUP
		);
	}

	/**
	 * Unread count for the bell badge.
	 *
	 * Hot path — fires on every admin pageload. The cache is critical.
	 * After any write (create, mark read, delete) flush_group() clears
	 * this key along with everything else in the group.
	 */
	public function get_unread_count( int $user_id ): int {
		if ( $user_id <= 0 ) {
			return 0;
		}
		$key = "unread_count:u{$user_id}";

		return (int) Cache::remember(
			$key,
			function () use ( $user_id ): int {
				global $wpdb;
				$count = $wpdb->get_var(
					$wpdb->prepare(
						"SELECT COUNT(*) FROM {$wpdb->prefix}learnkit_notifications
						 WHERE user_id = %d AND is_read = 0",
						$user_id
					)
				);
				$this->check_execute_has_error();
				return (int) $count;
			},
			0,
			self::CACHE_GROUP
		);
	}

	/**
	 * Full notification feed for a user (read + unread), newest first.
	 * Limited to $limit rows for pagination — pass -1 for unlimited.
	 *
	 * @return NotificationModel[]
	 */
	public function get_user_notifications( int $user_id, int $limit = 20 ): array {
		if ( $user_id <= 0 ) {
			return [];
		}
		$key = "user:{$user_id}:limit:{$limit}";

		return Cache::remember(
			$key,
			function () use ( $user_id, $limit ): array {
				$wpdb = $this->wpdb;
				if ( $limit > 0 ) {
					$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}learnkit_notifications WHERE user_id = %d ORDER BY created_at DESC, id DESC LIMIT %d", $user_id, $limit ) );
				} else {
					$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}learnkit_notifications WHERE user_id = %d ORDER BY created_at DESC, id DESC", $user_id ) );
				}
				$this->check_execute_has_error();
				return array_map(
					static fn( $row ): NotificationModel => new NotificationModel( $row ),
					(array) $rows
				);
			},
			0,
			self::CACHE_GROUP
		);
	}

	// ─── Mutations (flush cache group after success) ────────────────────

	/**
	 * Mark every unread notification for a user as read.
	 *
	 * Atomic — both is_read and read_at are updated in one statement so
	 * the (is_read=1, read_at=NULL) corrupt state cannot appear mid-flight.
	 *
	 * @return bool true if any rows were updated, false if all already read
	 *              (or user has no notifications). Returns false rather than
	 *              throwing on a no-op so callers can do "did anything change?"
	 *              without try/catch.
	 *
	 * @throws Exception on $wpdb->last_error
	 */
	public function mark_all_read( int $user_id ): bool {
		global $wpdb;
		if ( $user_id <= 0 ) {
			return false;
		}
		$now = current_time( 'mysql', true );

		$rows = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$wpdb->prefix}learnkit_notifications
				 SET is_read = 1, read_at = %s
				 WHERE user_id = %d AND is_read = 0",
				$now,
				$user_id
			)
		);
		$this->check_execute_has_error();

		if ( false === $rows || 0 === $rows ) {
			return false;
		}
		Cache::flush_group( self::CACHE_GROUP );
		return true;
	}

	/**
	 * Mark a single notification as read by id.
	 * No-op (returns false) if the row is already read or does not exist.
	 *
	 * @throws Exception
	 */
	public function mark_read( int $notification_id ): bool {
		global $wpdb;
		if ( $notification_id <= 0 ) {
			return false;
		}
		$now = current_time( 'mysql', true );

		$rows = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$wpdb->prefix}learnkit_notifications
				 SET is_read = 1, read_at = %s
				 WHERE id = %d AND is_read = 0",
				$now,
				$notification_id
			)
		);
		$this->check_execute_has_error();

		if ( false === $rows || 0 === $rows ) {
			return false;
		}
		Cache::flush_group( self::CACHE_GROUP );
		return true;
	}

	/**
	 * Create a new notification row.
	 *
	 * Required:
	 *   $user_id        — recipient (must be > 0)
	 *   $type           — event slug (non-empty after sanitize_key)
	 *   $data['title']  — bell-display headline (non-empty)
	 *
	 * Optional (in $data):
	 *   message      — body text (default null)
	 *   action_url   — click destination (default null)
	 *   is_read      — initial state (default 0; pass 1 to silently file)
	 *   read_at      — explicit read timestamp (default null)
	 *   created_at   — explicit timestamp (default current_time UTC)
	 *
	 * Force-overridden (cannot be set via $data): id, user_id, type.
	 *
	 * @return int Inserted row id.
	 * @throws Exception on missing required fields or DB error.
	 */
	public function create_notification( int $user_id, string $type, array $data ): int {
		global $wpdb;
		if ( $user_id <= 0 ) {
			throw new Exception( 'create_notification(): user_id must be positive.' );
		}
		$type = sanitize_key( $type );
		if ( '' === $type ) {
			throw new Exception( 'create_notification(): type is required (non-empty after sanitize_key).' );
		}

		// Whitelist + drop force-overridden keys.
		$data = array_intersect_key(
			$data,
			array_flip( ( new NotificationFilter() )->all_fields )
		);
		unset( $data['id'], $data['user_id'], $data['type'] );

		// title is NOT NULL with no default — must be supplied.
		if ( empty( $data['title'] ) ) {
			throw new Exception( 'create_notification(): $data[\'title\'] is required (non-empty string).' );
		}

		// Apply defaults for fields the caller omitted.
		$row = array_merge(
			[
				'message'    => null,
				'action_url' => null,
				'is_read'    => 0,
				'read_at'    => null,
				'created_at' => current_time( 'mysql', true ),
			],
			$data,
			[
				'user_id' => $user_id,
				'type'    => $type,
			]
		);

		$ok = $wpdb->insert( $this->tb_notifications, $row );
		$this->check_execute_has_error();
		if ( false === $ok ) {
			throw new Exception( 'create_notification(): INSERT returned false.' );
		}

		Cache::flush_group( self::CACHE_GROUP );
		return (int) $wpdb->insert_id;
	}

	/**
	 * Hard-delete a single notification by id.
	 * No-op (returns false) if not found.
	 *
	 * @throws Exception
	 */
	public function delete_notification( int $notification_id ): bool {
		global $wpdb;
		if ( $notification_id <= 0 ) {
			return false;
		}
		$rows = $wpdb->delete(
			$this->tb_notifications,
			[ 'id' => $notification_id ],
			[ '%d' ]
		);
		$this->check_execute_has_error();
		if ( false === $rows || 0 === $rows ) {
			return false;
		}
		Cache::flush_group( self::CACHE_GROUP );
		return true;
	}
}
// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
