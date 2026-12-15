<?php
/**
 * Membership Plan Manager
 *
 * A membership is a WordPress post (CPT: learnkit_membership) that grants
 * access to a set of courses/categories for a recurring period.
 *
 * Membership meta:
 *   _learnkit_membership_price          float
 *   _learnkit_membership_billing_period 'monthly' | 'yearly' | 'weekly' | 'lifetime'
 *   _learnkit_membership_access_type    'all_courses' | 'categories' | 'courses'
 *   _learnkit_membership_category_ids   JSON int[]
 *   _learnkit_membership_course_ids     JSON int[]
 *   _learnkit_pricing_model             'subscription' | 'one_time'
 *
 * Active memberships stored in:
 *   learnkit_membership_subscriptions (see activator)
 *
 * @package LearnKit\Modules
 */

namespace LearnKit\Modules;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Membership {

	// -----------------------------------------------------------------------
	// Hook Registration
	// -----------------------------------------------------------------------

	public function register_hooks( \LearnKit\Core\Loader $loader ) {
		$loader->add_action( 'rest_api_init',               $this, 'register_rest_routes' );
		$loader->add_action( 'learnkit_payment_enrollment_complete', $this, 'on_membership_purchased', 10, 2 );
		$loader->add_filter( 'learnkit_user_can_access_course', $this, 'grant_via_membership', 10, 3 );
	}

	// -----------------------------------------------------------------------
	// Plan Queries (static)
	// -----------------------------------------------------------------------

	/**
	 * Get all published membership plans.
	 *
	 * @return WP_Post[]
	 */
	public static function list_plans() {
		return get_posts( [
			'post_type'      => 'learnkit_membership',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'orderby'        => 'title',
			'order'          => 'ASC',
		] );
	}

	/**
	 * Get price / billing data for a plan.
	 *
	 * @param int $plan_id
	 * @return array
	 */
	public static function get_plan_price( $plan_id ) {
		return [
			'price'          => (float) get_post_meta( $plan_id, '_learnkit_membership_price', true ),
			'billing_period' => get_post_meta( $plan_id, '_learnkit_membership_billing_period', true ) ?: 'monthly',
			'pricing_model'  => get_post_meta( $plan_id, '_learnkit_pricing_model', true ) ?: 'subscription',
			'currency'       => get_option( 'learnkit_currency', 'USD' ),
			'active_price'   => (float) get_post_meta( $plan_id, '_learnkit_membership_price', true ),
		];
	}

	/**
	 * Check if a course is covered by a membership plan.
	 *
	 * @param int $plan_id
	 * @param int $course_id
	 * @return bool
	 */
	public static function plan_covers_course( $plan_id, $course_id ) {
		$access_type = get_post_meta( $plan_id, '_learnkit_membership_access_type', true );

		if ( 'all_courses' === $access_type ) {
			return true;
		}

		if ( 'courses' === $access_type ) {
			$course_ids = learnkit_decode_json_by_schema( get_post_meta( $plan_id, '_learnkit_membership_course_ids', true ) ?: '[]', [ 'type' => 'list', 'max_items' => 5000, 'items' => [ 'type' => 'int', 'min' => 0 ] ] );
			return in_array( (int) $course_id, (array) $course_ids, true );
		}

		if ( 'categories' === $access_type ) {
			$cat_ids     = (array) learnkit_decode_json_by_schema( get_post_meta( $plan_id, '_learnkit_membership_category_ids', true ) ?: '[]', [ 'type' => 'list', 'max_items' => 5000, 'items' => [ 'type' => 'int', 'min' => 0 ] ] );
			$course_cats = wp_get_post_terms( $course_id, 'learnkit_course_cat', [ 'fields' => 'ids' ] );

			if ( is_wp_error( $course_cats ) ) {
				return false;
			}

			return ! empty( array_intersect( array_map( 'absint', $cat_ids ), $course_cats ) );
		}

		return false;
	}

	// -----------------------------------------------------------------------
	// User Subscription Queries (static)
	// -----------------------------------------------------------------------

	/**
	 * Get active membership subscription for a user.
	 *
	 * @param int $user_id
	 * @return array  Active plan IDs.
	 */
	public static function get_user_active_plans( $user_id ) {
		global $wpdb;

		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT plan_id FROM {$wpdb->prefix}learnkit_membership_subscriptions
			 WHERE user_id = %d AND status = 'active' AND (expires_at IS NULL OR expires_at > NOW())",
			$user_id
		) );

		return array_map( fn( $r ) => (int) $r->plan_id, $rows ?: [] );
	}

	/**
	 * Activate a membership subscription for a user.
	 *
	 * @param int $user_id
	 * @param int $plan_id
	 * @param int $order_id
	 */
	public static function activate( $user_id, $plan_id, $order_id = 0 ) {
		global $wpdb;

		$billing_period = get_post_meta( $plan_id, '_learnkit_membership_billing_period', true );
		$expires_at     = null;

		$period_map = [
			'weekly'   => '+1 week',
			'monthly'  => '+1 month',
			'yearly'   => '+1 year',
			'lifetime' => null,
		];

		if ( isset( $period_map[ $billing_period ] ) && $period_map[ $billing_period ] ) {
			$expires_at = gmdate( 'Y-m-d H:i:s', strtotime( $period_map[ $billing_period ] ) );
		}

		// Check if subscription row already exists
		$existing = $wpdb->get_var( $wpdb->prepare(
			"SELECT id FROM {$wpdb->prefix}learnkit_membership_subscriptions WHERE user_id = %d AND plan_id = %d",
			$user_id, $plan_id
		) );

		if ( $existing ) {
			$wpdb->update(
				$wpdb->prefix . 'learnkit_membership_subscriptions',
				[
					'status'     => 'active',
					'order_id'   => $order_id,
					'expires_at' => $expires_at,
					'updated_at' => current_time( 'mysql' ),
				],
				[ 'id' => $existing ]
			);
		} else {
			$wpdb->insert( $wpdb->prefix . 'learnkit_membership_subscriptions', [
				'user_id'    => $user_id,
				'plan_id'    => $plan_id,
				'order_id'   => $order_id,
				'status'     => 'active',
				'started_at' => current_time( 'mysql' ),
				'expires_at' => $expires_at,
				'updated_at' => current_time( 'mysql' ),
			] );
		}

		do_action( 'learnkit_membership_activated', $user_id, $plan_id, $order_id );
	}

	/**
	 * Cancel a user's subscription to a plan.
	 *
	 * @param int $user_id
	 * @param int $plan_id
	 */
	public static function cancel( $user_id, $plan_id ) {
		global $wpdb;

		$wpdb->update(
			$wpdb->prefix . 'learnkit_membership_subscriptions',
			[ 'status' => 'cancelled', 'updated_at' => current_time( 'mysql' ) ],
			[ 'user_id' => $user_id, 'plan_id' => $plan_id ]
		);

		do_action( 'learnkit_membership_cancelled', $user_id, $plan_id );
	}

	// -----------------------------------------------------------------------
	// Access Control Filter
	// -----------------------------------------------------------------------

	/**
	 * Grant course access if the user has an active membership covering it.
	 *
	 * @param bool $can_access
	 * @param int  $user_id
	 * @param int  $course_id
	 * @return bool
	 */
	public function grant_via_membership( $can_access, $user_id, $course_id ) {
		if ( $can_access ) {
			return true; // already allowed
		}

		$active_plans = self::get_user_active_plans( $user_id );

		foreach ( $active_plans as $plan_id ) {
			if ( self::plan_covers_course( $plan_id, $course_id ) ) {
				return true;
			}
		}

		return false;
	}

	// -----------------------------------------------------------------------
	// Auto-activate on Order Complete
	// -----------------------------------------------------------------------

	public function on_membership_purchased( $order_id, $order ) {
		// Memberships are purchased as a 'course' item with a special product type.
		// Check order meta for plan_id.
		$plan_id = (int) \LearnKit\Modules\OrderManager::get_meta( $order_id, '_membership_plan_id' );

		if ( $plan_id ) {
			self::activate( $order->user_id, $plan_id, $order_id );
		}
	}

	// -----------------------------------------------------------------------
	// REST API
	// -----------------------------------------------------------------------

	public function register_rest_routes() {
		$ns = 'learnkit/v1';

		// Public by design: published membership plans (title, excerpt, price).
		register_rest_route( $ns, '/membership-plans', [
			'methods'             => \WP_REST_Server::READABLE,
			'callback'            => [ $this, 'rest_list_plans' ],
			'permission_callback' => '__return_true',
		] );

		register_rest_route( $ns, '/my-memberships', [
			'methods'             => \WP_REST_Server::READABLE,
			'callback'            => [ $this, 'rest_my_memberships' ],
			'permission_callback' => 'is_user_logged_in',
		] );

		register_rest_route( $ns, '/my-memberships/(?P<plan_id>\d+)/cancel', [
			'methods'             => \WP_REST_Server::EDITABLE,
			'callback'            => [ $this, 'rest_cancel' ],
			'permission_callback' => 'is_user_logged_in',
		] );
	}

	public function rest_list_plans( $req ) {
		$plans = self::list_plans();
		$items = [];

		foreach ( $plans as $plan ) {
			$price = self::get_plan_price( $plan->ID );
			$items[] = [
				'id'             => $plan->ID,
				'title'          => $plan->post_title,
				'description'    => post_password_required( $plan ) ? '' : (string) $plan->post_excerpt,
				'price'          => $price['price'],
				'billing_period' => $price['billing_period'],
				'currency'       => $price['currency'],
			];
		}

		return rest_ensure_response( $items );
	}

	public function rest_my_memberships( $req ) {
		global $wpdb;

		$user_id = get_current_user_id();
		$rows    = $wpdb->get_results( $wpdb->prepare(
			"SELECT * FROM {$wpdb->prefix}learnkit_membership_subscriptions WHERE user_id = %d ORDER BY started_at DESC",
			$user_id
		) );

		return rest_ensure_response( $rows ?: [] );
	}

	public function rest_cancel( $req ) {
		self::cancel( get_current_user_id(), \LearnKit\Core\Access::url_id( $req, 'plan_id' ) );

		return rest_ensure_response( [ 'cancelled' => true ] );
	}
}