<?php

/**
 * Lesson Manager — meta, save, REST endpoints.
 *
 * @package LearnKit\Modules
 */
namespace LearnKit\Modules;

if ( !defined( 'ABSPATH' ) ) {
    exit;
}
class LessonManager {
    const LESSON_TYPES = [
        'video'      => 'Video',
        'text'       => 'Text / Article',
        'audio'      => 'Audio',
        'pdf'        => 'PDF / Document',
        'iframe'     => 'Iframe / Embed',
        'quiz'       => 'Quiz',
        'assignment' => 'Assignment',
    ];

    /** Meta whose registered sanitize_callback is the META_FIELDS sanitizer (applies to every write, REST included). */
    const SANITIZED_META = [
        'type'       => true,
        'video_url'  => true,
        'audio_url'  => true,
        'pdf_url'    => true,
        'iframe_url' => true,
    ];

    const META_FIELDS = [
        'type'           => [
            'sanitize' => 'LearnKit\\Modules\\LessonManager::sanitize_type',
            'default'  => 'text',
        ],
        'duration'       => [
            'sanitize' => 'sanitize_text_field',
            'default'  => '',
        ],
        'video_url'      => [
            'sanitize' => 'LearnKit\\Modules\\MediaEmbed::sanitize_meta',
            'default'  => '',
        ],
        'video_source'   => [
            'sanitize' => 'sanitize_text_field',
            'default'  => 'youtube',
        ],
        'video_poster'   => [
            'sanitize' => 'absint',
            'default'  => 0,
        ],
        'audio_url'      => [
            'sanitize' => 'LearnKit\\Modules\\MediaEmbed::sanitize_meta',
            'default'  => '',
        ],
        'pdf_url'        => [
            'sanitize' => 'LearnKit\\Modules\\MediaEmbed::sanitize_pdf_meta',
            'default'  => '',
        ],
        'iframe_url'     => [
            'sanitize' => 'LearnKit\\Modules\\MediaEmbed::sanitize_meta',
            'default'  => '',
        ],
        'quiz_id'        => [
            'sanitize' => 'absint',
            'default'  => 0,
        ],
        'assignment_id'  => [
            'sanitize' => 'absint',
            'default'  => 0,
        ],
        'course_id'      => [
            'sanitize' => 'absint',
            'default'  => 0,
        ],
        'video_position' => [
            'sanitize' => 'absint',
            'default'  => 0,
        ],
    ];

    /**
     * META_FIELDS plus the premium lesson attachment field.
     */
    public static function meta_fields() : array {
        $fields = self::META_FIELDS;
        return $fields;
    }

    public function register_hooks( $loader ) {
        $loader->add_action( 'rest_api_init', $this, 'register_rest_routes' );
        $loader->add_action( 'init', $this, 'register_meta' );
        $loader->add_action( 'init', $this, 'add_rewrite_rules' );
        $loader->add_filter( 'query_vars', $this, 'add_query_vars' );
        $loader->add_action(
            'template_redirect',
            $this,
            'block_item_listings',
            1
        );
        $loader->add_action( 'template_redirect', $this, 'serve_quiz_or_assignment' );
        $loader->add_filter( 'template_include', $this, 'template_include' );
        $loader->add_filter(
            'rest_prepare_learnkit_lesson',
            $this,
            'protect_rest_lesson',
            10,
            2
        );
        $loader->add_filter(
            'rest_pre_insert_learnkit_lesson',
            $this,
            'validate_rest_media',
            10,
            2
        );
    }

    /**
     * Lessons and quizzes are opened one at a time, through the course player, which checks enrollment, drip and
     * the course password. A listing of them (?post_type=learnkit_lesson, its RSS/Atom feed, a paged listing) would
     * print lesson bodies past those checks, so it is answered with a 404.
     */
    public function block_item_listings() {
        global $wp_query;
        if ( is_admin() || !$wp_query instanceof \WP_Query || $wp_query->is_singular() ) {
            return;
        }
        $types = array_map( 'strval', (array) $wp_query->get( 'post_type' ) );
        if ( !array_intersect( $types, ['learnkit_lesson', 'learnkit_quiz'] ) ) {
            return;
        }
        $wp_query->set_404();
        status_header( 404 );
        nocache_headers();
    }

    /**
     * Core REST (wp/v2/learnkit_lesson) shows a lesson's body only to users who
     * may open the lesson (enrolled, free preview, course manager) or edit it;
     * for everyone else content and excerpt are emptied and marked protected,
     * as WordPress does for password-protected posts.
     *
     * @param \WP_REST_Response $response
     * @param \WP_Post          $post
     * @return \WP_REST_Response
     */
    public function protect_rest_lesson( $response, $post ) {
        // Users who may edit the post (core's decision), or who may open the lesson.
        if ( current_user_can( 'edit_post', $post->ID ) || \LearnKit\Core\Access::can_view_lesson( (int) $post->ID ) ) {
            return $response;
        }
        $data = $response->get_data();
        foreach ( ['content', 'excerpt'] as $field ) {
            if ( isset( $data[$field] ) ) {
                $data[$field] = [
                    'rendered'  => '',
                    'protected' => true,
                ];
            }
        }
        if ( isset( $data['meta'] ) ) {
            $data['meta'] = [];
        }
        $response->set_data( $data );
        return $response;
    }

    /**
     * Add rewrite rules for frontend quiz and assignment pages.
     * Format: /quiz/{id}/ and /assignment/{id}/
     */
    public function add_rewrite_rules() {
        // Course-scoped variants — registered first so they match before the
        // legacy rules. Carry course_id so shared quizzes/assignments (the same
        // id appearing in multiple courses' curricula) can resolve to the
        // student's actual course context instead of falling back to whatever
        // single course_id happens to be stored on the item row.
        add_rewrite_rule( '^quiz/([0-9]+)/course/([0-9]+)/?$', 'index.php?learnkit_quiz_id=$matches[1]&learnkit_course_id=$matches[2]', 'top' );
        add_rewrite_rule( '^assignment/([0-9]+)/course/([0-9]+)/?$', 'index.php?learnkit_assignment_id=$matches[1]&learnkit_course_id=$matches[2]', 'top' );
        // Legacy rules — kept so existing bookmarks, email links, etc. keep
        // working. Templates fall back to the item's stored course_id when
        // the query var is absent.
        add_rewrite_rule( '^quiz/([0-9]+)/?$', 'index.php?learnkit_quiz_id=$matches[1]', 'top' );
        add_rewrite_rule( '^assignment/([0-9]+)/?$', 'index.php?learnkit_assignment_id=$matches[1]', 'top' );
    }

    /**
     * Register custom query vars for quiz and assignment frontend pages.
     */
    public function add_query_vars( $vars ) {
        $vars[] = 'learnkit_quiz_id';
        $vars[] = 'learnkit_assignment_id';
        $vars[] = 'learnkit_course_id';
        return $vars;
    }

    /**
     * Serve quiz or assignment template when the matching query var is present.
     */
    public function serve_quiz_or_assignment() {
        $quiz_id = absint( get_query_var( 'learnkit_quiz_id' ) );
        $assignment_id = absint( get_query_var( 'learnkit_assignment_id' ) );
        if ( $quiz_id ) {
            $tpl = LEARNKIT_PLUGIN_DIR . 'public/partials/courses/course-quiz.php';
            if ( file_exists( $tpl ) ) {
                include $tpl;
                exit;
            }
        }
        if ( $assignment_id ) {
            $tpl = LEARNKIT_PLUGIN_DIR . 'public/partials/courses/course-assignment.php';
            if ( file_exists( $tpl ) ) {
                include $tpl;
                exit;
            }
        }
    }

    public function register_meta() {
        foreach ( self::meta_fields() as $key => $config ) {
            register_post_meta( 'learnkit_lesson', '_learnkit_' . $key, [
                'show_in_rest'  => true,
                'single'        => true,
                'type'          => 'string',
                'default'       => (string) $config['default'],
                'auth_callback' => fn() => current_user_can( 'edit_posts' ),
            ] + (( isset( self::SANITIZED_META[$key] ) ? [
                'sanitize_callback' => $config['sanitize'],
            ] : [] )) );
        }
    }

    /**
     * Lesson type: one of LESSON_TYPES, else 'text'.
     *
     * @param mixed $value Submitted type.
     */
    public static function sanitize_type( $value ) : string {
        $value = sanitize_key( (string) $value );
        return ( isset( self::LESSON_TYPES[$value] ) || 'embed' === $value ? $value : 'text' );
    }

    /**
     * REST create/update of a lesson (wp/v2): refuse media URLs that MediaEmbed does not accept,
     * with a readable error, before anything is written.
     *
     * @param \stdClass|\WP_Error $prepared Prepared post.
     * @param \WP_REST_Request   $request  Request.
     * @return \stdClass|\WP_Error
     */
    public function validate_rest_media( $prepared, $request ) {
        $meta = $request->get_param( 'meta' );
        if ( is_wp_error( $prepared ) || !is_array( $meta ) ) {
            return $prepared;
        }
        $type = ( isset( $meta['_learnkit_type'] ) ? self::sanitize_type( $meta['_learnkit_type'] ) : (string) get_post_meta( (int) $request->get_param( 'id' ), '_learnkit_type', true ) );
        foreach ( MediaEmbed::LESSON_URL_KEYS as $key ) {
            if ( isset( $meta['_learnkit_' . $key] ) && is_wp_error( MediaEmbed::validate_lesson_url( $meta['_learnkit_' . $key], ( 'video_url' === $key ? $type : '' ) ) ) ) {
                return new \WP_Error('learnkit_media_unsupported', MediaEmbed::error_message(), [
                    'status' => 400,
                    'field'  => '_learnkit_' . $key,
                ]);
            }
        }
        if ( isset( $meta['_learnkit_pdf_url'] ) && '' !== (string) $meta['_learnkit_pdf_url'] && '' === MediaEmbed::local_pdf_url( $meta['_learnkit_pdf_url'] ) ) {
            return new \WP_Error('learnkit_media_unsupported', MediaEmbed::pdf_error_message(), [
                'status' => 400,
                'field'  => '_learnkit_pdf_url',
            ]);
        }
        return $prepared;
    }

    public function register_rest_routes() {
        // GET /learnkit/v1/lessons/{id}
        register_rest_route( \LearnKit\Core\RestAPI::NAMESPACE, '/lessons/(?P<id>[\\d]+)', [
            'methods'             => \WP_REST_Server::READABLE,
            'callback'            => [$this, 'rest_get_lesson'],
            'permission_callback' => [$this, 'can_access_lesson'],
            'args'                => [
                'id' => [
                    'validate_callback' => fn( $v ) => is_numeric( $v ),
                ],
            ],
        ] );
        // POST /learnkit/v1/lessons/{id}/complete
        register_rest_route( \LearnKit\Core\RestAPI::NAMESPACE, '/lessons/(?P<id>[\\d]+)/complete', [
            'methods'             => \WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'rest_mark_complete'],
            'permission_callback' => [$this, 'can_track_lesson'],
        ] );
        // POST /learnkit/v1/lessons/{id}/save-position
        register_rest_route( \LearnKit\Core\RestAPI::NAMESPACE, '/lessons/(?P<id>[\\d]+)/save-position', [
            'methods'             => \WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'rest_save_position'],
            'permission_callback' => [$this, 'can_track_lesson'],
        ] );
    }

    /**
     * Frontend (non-REST) access check — returns bool.
     * Used by \LearnKit\Frontend\Frontend::template_include().
     *
     * @param int $lesson_id
     * @param int $user_id   0 if not logged in.
     * @return bool
     */
    public function can_access_lesson_frontend( $lesson_id, $user_id ) {
        // Course managers (author, co-instructors, LMS managers); enrolled students (drip applies);
        // a published free-preview lesson whose course password is satisfied.
        return \LearnKit\Core\Access::can_view_lesson( (int) $lesson_id, (int) $user_id );
    }

    public function can_access_lesson( $request ) {
        $lesson_id = absint( \LearnKit\Core\Access::url_id( $request, 'id' ) );
        if ( 'learnkit_lesson' !== get_post_type( $lesson_id ) ) {
            return \LearnKit\Core\Access::not_found( __( 'Lesson not found.', 'learnkit' ) );
        }
        if ( \LearnKit\Core\Access::can_view_lesson( $lesson_id ) ) {
            return true;
        }
        // Hide lessons of unpublished courses entirely; otherwise 401 / 403.
        $course_id = \LearnKit\Core\Access::lesson_course( $lesson_id );
        if ( !\LearnKit\Core\Access::can_view_course( $course_id ) || 'publish' !== get_post_status( $lesson_id ) ) {
            return \LearnKit\Core\Access::not_found( __( 'Lesson not found.', 'learnkit' ) );
        }
        return \LearnKit\Core\Access::deny( __( 'You are not enrolled in this course.', 'learnkit' ) );
    }

    /**
     * Permission for recording progress on a lesson: logged in, and the lesson
     * is one the user may open (enrolled, free preview, or course manager).
     *
     * @param \WP_REST_Request $request
     * @return true|\WP_Error
     */
    public function can_track_lesson( $request ) {
        if ( !is_user_logged_in() ) {
            return new \WP_Error('learnkit_rest_unauthorized', __( 'You must be logged in.', 'learnkit' ), [
                'status' => 401,
            ]);
        }
        $lesson_id = absint( \LearnKit\Core\Access::url_id( $request, 'id' ) );
        if ( 'learnkit_lesson' !== get_post_type( $lesson_id ) ) {
            return new \WP_Error('learnkit_rest_not_found', __( 'Lesson not found.', 'learnkit' ), [
                'status' => 404,
            ]);
        }
        $user_id = get_current_user_id();
        // Progress is recorded for enrolled students (and course managers previewing), never for
        // visitors on a free preview.
        $course_id = \LearnKit\Core\Access::lesson_course( $lesson_id );
        $may_track = \LearnKit\Core\Access::can_view_lesson( $lesson_id, $user_id ) && (learnkit_is_enrolled( $user_id, $course_id ) || \LearnKit\Core\Access::can_manage_lesson( $lesson_id, $user_id ));
        return \LearnKit\Core\Access::check( $may_track, __( 'You are not enrolled in this course.', 'learnkit' ) );
    }

    public function rest_get_lesson( $request ) {
        $lesson = get_post( absint( \LearnKit\Core\Access::url_id( $request, 'id' ) ) );
        if ( !$lesson || 'learnkit_lesson' !== $lesson->post_type ) {
            return \LearnKit\Core\RestAPI::error( 'not_found', __( 'Lesson not found.', 'learnkit' ), 404 );
        }
        return \LearnKit\Core\RestAPI::success( $this->format_lesson( $lesson ) );
    }

    public function rest_mark_complete( $request ) {
        global $wpdb;
        $lesson_id = absint( \LearnKit\Core\Access::url_id( $request, 'id' ) );
        $user_id = get_current_user_id();
        $course_id = (int) get_post_meta( $lesson_id, '_learnkit_course_id', true );
        $wpdb->replace( $wpdb->prefix . 'learnkit_progress', [
            'user_id'      => $user_id,
            'course_id'    => $course_id,
            'lesson_id'    => $lesson_id,
            'item_type'    => 'lesson',
            'status'       => 'completed',
            'completed_at' => current_time( 'mysql' ),
        ], [
            '%d',
            '%d',
            '%d',
            '%s',
            '%s',
            '%s'
        ] );
        \LearnKit\Data\Cache::flush_group( \LearnKit\Data\Databases\ProgressDB::CACHE_GROUP );
        // Check if course is now complete
        $course_complete = $this->check_course_completion( $user_id, $course_id );
        // Build the response payload the player JS uses for in-place UI
        // updates (no full-page reload). Includes the next item's status
        // after drip+sequential gates plus the new overall progress %.
        $next_info = self::compute_next_item_info( $user_id, $course_id, $lesson_id );
        $progress_pct = self::compute_course_progress_pct( $user_id, $course_id );
        return \LearnKit\Core\RestAPI::success( array_merge( [
            'completed_lesson_id' => $lesson_id,
            'lesson_id'           => $lesson_id,
            'course_complete'     => $course_complete,
            'progress_percent'    => $progress_pct,
        ], $next_info ) );
    }

    /**
     * Walk the flat curriculum, find the item immediately after the just-
     * completed lesson, and report whether the student can navigate to it.
     *
     * Returns:
     *   next_lesson_id        — int (0 when no further item)
     *   next_lesson_status    — 'unlocked' | 'locked' | 'none'
     *   next_lesson_url       — string when unlocked
     *   unlock_condition_text — string when locked
     */
    public static function compute_next_item_info( int $user_id, int $course_id, int $current_lesson_id ) : array {
        if ( !class_exists( '\\LearnKit\\Modules\\CurriculumBuilder' ) ) {
            return [
                'next_lesson_id'     => 0,
                'next_lesson_status' => 'none',
            ];
        }
        $curriculum = \LearnKit\Modules\CurriculumBuilder::get_curriculum( $course_id );
        $flat = [];
        foreach ( $curriculum as $section ) {
            foreach ( $section['items'] as $item ) {
                $flat[] = $item;
            }
        }
        if ( !$flat ) {
            return [
                'next_lesson_id'     => 0,
                'next_lesson_status' => 'none',
            ];
        }
        // The current item is the lesson post (quiz N / assignment N are other items).
        $idx = -1;
        foreach ( $flat as $i => $item ) {
            if ( (int) $item['lesson_id'] === $current_lesson_id && 'lesson' === learnkit_item_kind( $item['lesson_type'] ) ) {
                $idx = $i;
                break;
            }
        }
        if ( $idx === -1 || $idx + 1 >= count( $flat ) ) {
            return [
                'next_lesson_id'     => 0,
                'next_lesson_status' => 'none',
            ];
        }
        $next = $flat[$idx + 1];
        $next_lid = (int) $next['lesson_id'];
        $next_key = learnkit_item_key( $next['lesson_type'], $next_lid );
        return [
            'next_lesson_id'     => $next_lid,
            'next_item_key'      => $next_key,
            'next_lesson_status' => 'unlocked',
            'next_lesson_url'    => ( function_exists( 'learnkit_item_url' ) ? learnkit_item_url( $next, $course_id ) : get_permalink( $next_lid ) ),
        ];
    }

    /**
     * Overall course progress percentage for the player's progress bar.
     */
    public static function compute_course_progress_pct( int $user_id, int $course_id ) : int {
        global $wpdb;
        $total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}learnkit_curriculum WHERE course_id = %d", $course_id ) );
        if ( !$total ) {
            return 0;
        }
        // Curriculum items with a completed progress row of the same item type.
        $done = \LearnKit\Data\Databases\ProgressDB::instance()->count_completed( $user_id, $course_id );
        return (int) round( $done / $total * 100 );
    }

    public function rest_save_position( $request ) {
        global $wpdb;
        $lesson_id = absint( \LearnKit\Core\Access::url_id( $request, 'id' ) );
        $user_id = get_current_user_id();
        $course_id = (int) get_post_meta( $lesson_id, '_learnkit_course_id', true );
        $position = absint( $request->get_param( 'position' ) );
        $wpdb->query( $wpdb->prepare(
            "INSERT INTO {$wpdb->prefix}learnkit_progress (user_id, course_id, lesson_id, item_type, video_position)\n\t\t\tVALUES (%d, %d, %d, 'lesson', %d)\n\t\t\tON DUPLICATE KEY UPDATE video_position = VALUES(video_position)",
            $user_id,
            $course_id,
            $lesson_id,
            $position
        ) );
        \LearnKit\Data\Cache::flush_group( \LearnKit\Data\Databases\ProgressDB::CACHE_GROUP );
        return \LearnKit\Core\RestAPI::success( [
            'position' => $position,
        ] );
    }

    private function check_course_completion( $user_id, $course_id ) {
        global $wpdb;
        $mode = ( get_post_meta( $course_id, '_learnkit_completion_mode', true ) ?: 'all_lessons' );
        if ( 'all_lessons' === $mode ) {
            $total_lessons = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}learnkit_curriculum WHERE course_id = %d", $course_id ) );
            $completed = \LearnKit\Data\Databases\ProgressDB::instance()->count_completed( (int) $user_id, (int) $course_id );
            if ( $total_lessons > 0 && $completed >= $total_lessons ) {
                $this->trigger_course_completion( $user_id, $course_id );
                return true;
            }
        }
        return false;
    }

    private function trigger_course_completion( $user_id, $course_id ) {
        global $wpdb;
        $wpdb->query( $wpdb->prepare(
            "UPDATE {$wpdb->prefix}learnkit_enrollments SET status = 'completed', completed_at = %s WHERE user_id = %d AND course_id = %d",
            current_time( 'mysql' ),
            $user_id,
            $course_id
        ) );
        do_action( 'learnkit_course_completed', $user_id, $course_id );
    }

    public function template_include( $template ) {
        if ( is_singular( 'learnkit_lesson' ) ) {
            $custom = LEARNKIT_PLUGIN_DIR . 'public/partials/courses/course-player.php';
            if ( file_exists( $custom ) ) {
                return $custom;
            }
        }
        return $template;
    }

    public static function format_lesson( $post ) {
        $id = $post->ID;
        $meta = [];
        foreach ( array_keys( self::meta_fields() ) as $key ) {
            $meta[$key] = get_post_meta( $id, '_learnkit_' . $key, true );
        }
        // Saved video position for current user
        $position = 0;
        if ( is_user_logged_in() ) {
            global $wpdb;
            $position = (int) $wpdb->get_var( $wpdb->prepare( "SELECT video_position FROM {$wpdb->prefix}learnkit_progress WHERE user_id = %d AND lesson_id = %d AND item_type = 'lesson' ORDER BY id ASC LIMIT 1", get_current_user_id(), $id ) );
        }
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core filter.
        $content = apply_filters( 'the_content', $post->post_content );
        $lesson = [
            'id'           => $id,
            'title'        => $post->post_title,
            'content'      => $content,
            'type'         => ( $meta['type'] ?: 'text' ),
            'duration'     => ( $meta['duration'] ?: '' ),
            'video_url'    => ( $meta['video_url'] ?: '' ),
            'video_source' => ( $meta['video_source'] ?: 'youtube' ),
            'audio_url'    => ( $meta['audio_url'] ?: '' ),
            'pdf_url'      => ( $meta['pdf_url'] ?: '' ),
            'iframe_url'   => ( $meta['iframe_url'] ?: '' ),
        ];
        $lesson['position'] = $position;
        $lesson['course_id'] = (int) (( $meta['course_id'] ?: 0 ));
        return $lesson;
    }

    /**
     * Save lesson meta from admin form.
     */
    public static function save_from_request( $lesson_id ) {
        check_admin_referer( 'learnkit_save_lesson_' . $lesson_id, 'learnkit_lesson_nonce' );
        if ( !current_user_can( 'edit_post', $lesson_id ) ) {
            wp_die( esc_html__( 'Permission denied.', 'learnkit' ) );
        }
        foreach ( self::meta_fields() as $key => $config ) {
            $raw_key = 'learnkit_' . $key;
            if ( isset( $_POST[$raw_key] ) ) {
                // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized on the next line by the callback registered for this field.
                $raw_value = wp_unslash( $_POST[$raw_key] );
                $value = call_user_func( $config['sanitize'], $raw_value );
                update_post_meta( $lesson_id, '_learnkit_' . $key, $value );
            }
        }
        wp_update_post( [
            'ID'           => $lesson_id,
            'post_title'   => sanitize_text_field( wp_unslash( $_POST['post_title'] ?? '' ) ),
            'post_content' => wp_kses_post( wp_unslash( $_POST['post_content'] ?? '' ) ),
            'post_status'  => 'publish',
        ] );
    }

}
