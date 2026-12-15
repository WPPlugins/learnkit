<?php
/**
 * Register custom post types and taxonomies.
 *
 * @package LearnKit\Core
 */

namespace LearnKit\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PostTypes {

	/** Revision of the archive / slug rewrite scheme; a change triggers one flush (see register()). */
	const REWRITE_VERSION = '4';

	/**
	 * Register all CPTs and taxonomies.
	 */
	public function register() {
		$this->register_course();
		$this->register_lesson();
		$this->register_quiz();
		$this->register_assignment();
		$this->register_certificate_template();
		$this->register_bundle();
		$this->register_membership();
		$this->register_taxonomy_category();
		$this->register_taxonomy_tag();
		$this->register_taxonomy_difficulty();

		// Keep the admin-selected courses page aligned with the archive slug.
		$this->maybe_align_courses_page_slug();

		// Heal a previously-saved empty or post-type-named slug option so
		// existing installs that hit the /learnkit_course/ 404 don't have to
		// edit settings manually. (The CPT was already registered above with
		// the corrected runtime slug; this just persists the intent.)
		$saved_course_slug = (string) get_option( 'learnkit_course_slug', '' );
		if ( '' === trim( $saved_course_slug ) || 'learnkit_course' === $saved_course_slug ) {
			update_option( 'learnkit_course_slug', 'course' );
		}
		$saved_lesson_slug = (string) get_option( 'learnkit_lesson_slug', '' );
		if ( '' === trim( $saved_lesson_slug ) || 'learnkit_lesson' === $saved_lesson_slug ) {
			update_option( 'learnkit_lesson_slug', 'lessons' );
		}

		// One-shot rewrite flush when the archive/slug scheme changes. Bumped
		// to '4' to push this fix to existing installs without requiring a
		// manual permalink-settings save.
		$rewrite_version = self::REWRITE_VERSION;
		if ( get_option( 'learnkit_rewrite_version' ) !== $rewrite_version ) {
			flush_rewrite_rules( false );
			update_option( 'learnkit_rewrite_version', $rewrite_version );
		}
	}

	/**
	 * Ensure the admin-chosen "Courses" page lives at /{archive_slug}/.
	 * Runs once per option value — recorded in learnkit_courses_page_slug_synced.
	 */
	private function maybe_align_courses_page_slug() {
		$page_id = (int) learnkit_get_option( 'learnkit_courses_page_id', 0 );
		if ( $page_id <= 0 ) {
			return;
		}
		$desired = sanitize_title( learnkit_get_option( 'learnkit_course_archive_slug', 'courses' ) );
		if ( ! $desired ) {
			return;
		}

		// Guard: only act when the (page_id, desired_slug) pair changes.
		$marker = $page_id . ':' . $desired;
		if ( get_option( 'learnkit_courses_page_slug_synced' ) === $marker ) {
			return;
		}

		$page = get_post( $page_id );
		if ( ! $page || 'page' !== $page->post_type ) {
			return;
		}

		if ( $page->post_name !== $desired ) {
			// wp_unique_post_slug handles collisions with existing posts/pages.
			wp_update_post( [
				'ID'        => $page_id,
				'post_name' => $desired,
			] );
		}

		update_option( 'learnkit_courses_page_slug_synced', $marker );
	}

	// -----------------------------------------------------------------------
	// CUSTOM POST TYPES
	// -----------------------------------------------------------------------

	private function register_course() {
		// If the admin has set a dedicated "Courses" page, disable the CPT
		// archive so that page owns the /courses/ URL without conflict.
		$courses_page_id = (int) learnkit_get_option( 'learnkit_courses_page_id', 0 );
		$archive_slug    = learnkit_get_option( 'learnkit_course_archive_slug', 'courses' );
		$has_archive     = $courses_page_id > 0 ? false : $archive_slug;

		// Resolve archive slug, normalising empty / whitespace / unsafe values
		// back to the default. Without this, an empty `learnkit_course_slug`
		// option causes WordPress to fall back to the post-type name itself
		// (`/learnkit_course/…`), producing 404s — that's the bug we're fixing.
		$course_slug_raw = get_option( 'learnkit_course_slug', 'course' );
		$course_slug     = is_string( $course_slug_raw ) ? sanitize_title( trim( $course_slug_raw ) ) : '';
		if ( '' === $course_slug ) $course_slug = 'course';

		register_post_type( 'learnkit_course', [
			'labels'              => $this->labels( __( 'Course', 'learnkit' ), __( 'Courses', 'learnkit' ) ),
			'public'              => true,
			'publicly_queryable'  => true,
			'show_ui'             => false,
			'show_in_menu'        => false,
			'show_in_rest'        => true,
			'capability_type'     => 'post',
			'has_archive'         => $has_archive,
			'rewrite'             => [ 'slug' => $course_slug, 'with_front' => false ],
			'menu_icon'           => 'dashicons-welcome-learn-more',
			'supports'            => [ 'title', 'editor', 'thumbnail', 'excerpt', 'author', 'custom-fields' ],
			'hierarchical'        => false,
		] );
	}

	private function register_lesson() {
		$lesson_slug_raw = get_option( 'learnkit_lesson_slug', 'lessons' );
		$lesson_slug     = is_string( $lesson_slug_raw ) ? sanitize_title( trim( $lesson_slug_raw ) ) : '';
		if ( '' === $lesson_slug ) $lesson_slug = 'lessons';

		register_post_type( 'learnkit_lesson', [
			'labels'             => $this->labels( __( 'Lesson', 'learnkit' ), __( 'Lessons', 'learnkit' ) ),
			'public'             => false,
			'publicly_queryable' => true,
			'show_ui'            => false,
			'show_in_menu'       => false,
			'show_in_rest'       => true,
			'capability_type'    => 'post',
			'has_archive'        => false,
			'rewrite'            => [ 'slug' => $lesson_slug ],
			'supports'           => [ 'title', 'editor', 'thumbnail', 'author', 'custom-fields' ],
			'hierarchical'       => false,
		] );
	}

	private function register_quiz() {
		register_post_type( 'learnkit_quiz', [
			'labels'             => $this->labels( __( 'Quiz', 'learnkit' ), __( 'Quizzes', 'learnkit' ) ),
			'public'             => false,
			'publicly_queryable' => true,
			'show_ui'            => false,
			'show_in_menu'       => false,
			'show_in_rest'       => false, // Private: not exposed through wp/v2.
			'capability_type'    => 'post',
			'has_archive'        => false,
			'rewrite'            => false,
			'supports'           => [ 'title', 'author', 'custom-fields' ],
			'hierarchical'       => false,
		] );
	}

	private function register_assignment() {
		register_post_type( 'learnkit_assignment', [
			'labels'             => $this->labels( __( 'Assignment', 'learnkit' ), __( 'Assignments', 'learnkit' ) ),
			'public'             => false,
			'publicly_queryable' => false,
			'show_ui'            => false,
			'show_in_menu'       => false,
			'show_in_rest'       => false, // Private: not exposed through wp/v2.
			'capability_type'    => 'post',
			'has_archive'        => false,
			'rewrite'            => false,
			'supports'           => [ 'title', 'editor', 'author', 'custom-fields' ],
			'hierarchical'       => false,
		] );
	}

	private function register_certificate_template() {
		register_post_type( 'learnkit_cert_tpl', [
			'labels'             => $this->labels( __( 'Certificate Template', 'learnkit' ), __( 'Certificate Templates', 'learnkit' ) ),
			'public'             => false,
			'publicly_queryable' => false,
			'show_ui'            => false,
			'show_in_menu'       => false,
			'show_in_rest'       => false, // Private: not exposed through wp/v2.
			'capability_type'    => 'post',
			'has_archive'        => false,
			'rewrite'            => false,
			'supports'           => [ 'title', 'author', 'custom-fields' ],
			'hierarchical'       => false,
		] );
	}

	private function register_bundle() {
		register_post_type( 'learnkit_bundle', [
			'labels'             => $this->labels( __( 'Course Bundle', 'learnkit' ), __( 'Course Bundles', 'learnkit' ) ),
			'public'             => true,
			'publicly_queryable' => true,
			'show_ui'            => false,
			'show_in_menu'       => false,
			'show_in_rest'       => true,
			'capability_type'    => 'post',
			'has_archive'        => false,
			'rewrite'            => [ 'slug' => 'course-bundle' ],
			'supports'           => [ 'title', 'excerpt', 'thumbnail', 'custom-fields' ],
			'hierarchical'       => false,
		] );
	}

	private function register_membership() {
		register_post_type( 'learnkit_membership', [
			'labels'             => $this->labels( __( 'Membership Plan', 'learnkit' ), __( 'Membership Plans', 'learnkit' ) ),
			'public'             => true,
			'publicly_queryable' => true,
			'show_ui'            => false,
			'show_in_menu'       => false,
			'show_in_rest'       => true,
			'capability_type'    => 'post',
			'has_archive'        => false,
			'rewrite'            => [ 'slug' => 'membership' ],
			'supports'           => [ 'title', 'excerpt', 'thumbnail', 'custom-fields' ],
			'hierarchical'       => false,
		] );
	}

	// -----------------------------------------------------------------------
	// TAXONOMIES
	// -----------------------------------------------------------------------

	private function register_taxonomy_category() {
		register_taxonomy( 'learnkit_course_cat', [ 'learnkit_course' ], [
			'labels'            => [
				'name'              => __( 'Course Categories', 'learnkit' ),
				'singular_name'     => __( 'Course Category', 'learnkit' ),
				'search_items'      => __( 'Search Categories', 'learnkit' ),
				'all_items'         => __( 'All Categories', 'learnkit' ),
				'parent_item'       => __( 'Parent Category', 'learnkit' ),
				'parent_item_colon' => __( 'Parent Category:', 'learnkit' ),
				'edit_item'         => __( 'Edit Category', 'learnkit' ),
				'update_item'       => __( 'Update Category', 'learnkit' ),
				'add_new_item'      => __( 'Add New Category', 'learnkit' ),
				'new_item_name'     => __( 'New Category Name', 'learnkit' ),
				'menu_name'         => __( 'Categories', 'learnkit' ),
			],
			'hierarchical'      => true,
			'public'            => true,
			'show_ui'           => false,
			'show_in_rest'      => true,
			'show_admin_column' => true,
			'rewrite'           => [ 'slug' => 'course-category' ],
		] );
	}

	private function register_taxonomy_tag() {
		register_taxonomy( 'learnkit_course_tag', [ 'learnkit_course' ], [
			'labels'        => [
				'name'          => __( 'Course Tags', 'learnkit' ),
				'singular_name' => __( 'Course Tag', 'learnkit' ),
				'search_items'  => __( 'Search Tags', 'learnkit' ),
				'all_items'     => __( 'All Tags', 'learnkit' ),
				'edit_item'     => __( 'Edit Tag', 'learnkit' ),
				'update_item'   => __( 'Update Tag', 'learnkit' ),
				'add_new_item'  => __( 'Add New Tag', 'learnkit' ),
				'new_item_name' => __( 'New Tag Name', 'learnkit' ),
				'menu_name'     => __( 'Tags', 'learnkit' ),
			],
			'hierarchical'  => false,
			'public'        => true,
			'show_ui'       => false,
			'show_in_rest'  => true,
			'rewrite'       => [ 'slug' => 'course-tag' ],
		] );
	}

	private function register_taxonomy_difficulty() {
		register_taxonomy( 'learnkit_difficulty', [ 'learnkit_course' ], [
			'labels'       => [
				'name'          => __( 'Difficulty Levels', 'learnkit' ),
				'singular_name' => __( 'Difficulty Level', 'learnkit' ),
				'menu_name'     => __( 'Difficulty', 'learnkit' ),
			],
			'hierarchical' => false,
			'public'       => true,
			'show_ui'      => false,
			'show_in_rest' => true,
			'rewrite'      => [ 'slug' => 'difficulty' ],
		] );
	}

	// -----------------------------------------------------------------------
	// HELPER
	// -----------------------------------------------------------------------

	/**
	 * Generate a labels array for a CPT.
	 *
	 * @param string $singular Translated singular name.
	 * @param string $plural   Translated plural name.
	 * @return array
	 */
	private function labels( $singular, $plural ) {
		$plural_lc = function_exists( 'mb_strtolower' ) ? mb_strtolower( $plural ) : strtolower( $plural );
		return [
			'name'               => $plural,
			'singular_name'      => $singular,
			'add_new'            => __( 'Add New', 'learnkit' ),
			'add_new_item'       => sprintf( /* translators: %s: value */ __( 'Add New %s', 'learnkit' ), $singular ),
			'edit_item'          => sprintf( __( 'Edit %s', 'learnkit' ), $singular ),
			'new_item'           => sprintf( /* translators: %s: value */ __( 'New %s', 'learnkit' ), $singular ),
			'view_item'          => sprintf( __( 'View %s', 'learnkit' ), $singular ),
			'search_items'       => sprintf( /* translators: %s: value */ __( 'Search %s', 'learnkit' ), $plural ),
			'not_found'          => sprintf( __( 'No %s found', 'learnkit' ), $plural_lc ),
			'not_found_in_trash' => sprintf( /* translators: %s: value */ __( 'No %s found in Trash', 'learnkit' ), $plural_lc ),
			'menu_name'          => $plural,
		];
	}
}