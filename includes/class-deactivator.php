<?php
/**
 * Fired during plugin deactivation.
 *
 * @package LearnKit\Core
 */

namespace LearnKit\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles all logic run during plugin deactivation.
 */
class Deactivator {

	/**
	 * Cron hooks LearnKit schedules (wp_schedule_event() / wp_schedule_single_event()).
	 */
	const CRON_HOOKS = [
		'learnkit_expire_cron',           // Enrollment: daily access-expiry check.
		'learnkit_release_held_earnings', // InstructorCommission: daily release of held earnings.
		'learnkit_send_class_reminders',  // LiveClassManager: hourly class reminders.
		'learnkit_check_streaks',         // StreakTracker: daily streak check.
		'learnkit_wa_retry',              // WhatsApp add-on: send retry queue (every 5 minutes).
		'learnkit_ai_index_lesson',       // AI chatbot: one-off lesson indexing (with the lesson ID).
		'learnkit_plagiarism_check',      // AI plagiarism detector: one-off check (with the submission).
		'learnkit_fetch_zoom_recording',  // Zoom: one-off recording fetch (with the class ID).
	];

	/**
	 * Run on plugin deactivation.
	 *
	 * Clears scheduled cron events and flushes rewrite rules.
	 * Does NOT delete data — that belongs to the uninstall cleanup (learnkit_uninstall_cleanup()).
	 */
	public static function deactivate() {
		self::clear_cron();
		flush_rewrite_rules();
	}

	/**
	 * Unschedule every LearnKit cron event: the hooks in CRON_HOOKS and any other
	 * learnkit_* hook in the cron array, single events with arguments included.
	 * Also called by the uninstall cleanup, for events an older version left behind.
	 */
	public static function clear_cron() {
		$hooks = self::CRON_HOOKS;
		foreach ( (array) _get_cron_array() as $events ) {
			foreach ( array_keys( (array) $events ) as $hook ) {
				if ( 0 === strpos( (string) $hook, 'learnkit_' ) ) {
					$hooks[] = (string) $hook;
				}
			}
		}
		foreach ( array_unique( $hooks ) as $hook ) {
			wp_unschedule_hook( $hook );
		}
	}
}
