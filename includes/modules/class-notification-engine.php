<?php

/**
 * Notification Engine
 *
 * Central dispatcher for all LearnKit notifications.
 *
 * Usage (anywhere in plugin):
 *   learnkit_notify( $user_id, 'enrollment_confirmed', [
 *     'course_id' => 42,
 *     'course_title' => 'My Course',
 *   ] );
 *
 * Events: see get_events() (the premium edition adds the events of paid modules).
 *
 * Channels: dashboard | email (the premium edition adds more)
 *
 * @package LearnKit
 */
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
/**
 * Global helper — fire a notification.
 *
 * @param int    $user_id
 * @param string $event
 * @param array  $data    Context data passed to each channel.
 */
function learnkit_notify(  $user_id, $event, $data = []  ) {
    \LearnKit_Notification_Engine::dispatch( $user_id, $event, $data );
}

class LearnKit_Notification_Engine {
    // -----------------------------------------------------------------------
    // All known events and their default titles / messages
    // -----------------------------------------------------------------------
    public static function get_events() {
        $events = null;
        if ( null === $events ) {
            $events = [
                'enrollment_confirmed'   => [
                    'label'   => __( 'Enrollment Confirmed', 'learnkit' ),
                    'title'   => __( 'You are enrolled in {course_title}', 'learnkit' ),
                    'message' => __( 'Welcome! Your enrollment in {course_title} has been confirmed. Start learning now.', 'learnkit' ),
                ],
                'lesson_completed'       => [
                    'label'   => __( 'Lesson Completed', 'learnkit' ),
                    'title'   => __( 'Lesson completed: {lesson_title}', 'learnkit' ),
                    'message' => __( 'Great work! You completed "{lesson_title}" in {course_title}.', 'learnkit' ),
                ],
                'assignment_submitted'   => [
                    'label'   => __( 'Assignment Submitted', 'learnkit' ),
                    'title'   => __( 'Assignment received: {assignment_title}', 'learnkit' ),
                    'message' => __( 'Your submission for "{assignment_title}" has been received and is pending review.', 'learnkit' ),
                ],
                'assignment_graded'      => [
                    'label'   => __( 'Assignment Graded', 'learnkit' ),
                    'title'   => __( 'Your assignment has been graded', 'learnkit' ),
                    'message' => __( 'Your submission for "{assignment_title}" has been graded. Score: {score}/{max_score}.', 'learnkit' ),
                ],
                'quiz_completed'         => [
                    'label'   => __( 'Quiz Completed', 'learnkit' ),
                    'title'   => __( 'Quiz result: {quiz_title}', 'learnkit' ),
                    'message' => __( 'You scored {score}% on "{quiz_title}". {pass_fail_message}', 'learnkit' ),
                ],
                'payment_received'       => [
                    'label'   => __( 'Payment Received', 'learnkit' ),
                    'title'   => __( 'Payment confirmed for {course_title}', 'learnkit' ),
                    'message' => __( 'We received your payment of {amount} for {course_title}. Order #{order_id}.', 'learnkit' ),
                ],
                'announcement_published' => [
                    'label'   => __( 'New Announcement', 'learnkit' ),
                    'title'   => __( 'New announcement: {announcement_title}', 'learnkit' ),
                    'message' => __( '{announcement_title} — {announcement_excerpt}', 'learnkit' ),
                ],
            ];
        }
        /**
         * Allow modules (e.g. Manual Enrollment) to register additional
         * notification events so admins can edit their email templates.
         */
        return apply_filters( 'learnkit_notification_events', $events );
    }

    // -----------------------------------------------------------------------
    // Hook Registration
    // -----------------------------------------------------------------------
    public function register_hooks( \LearnKit\Core\Loader $loader ) {
        // Listen to plugin events and fire notifications
        $loader->add_action(
            'learnkit_student_enrolled',
            $this,
            'on_enrollment_confirmed',
            10,
            4
        );
        $loader->add_action(
            'learnkit_lesson_completed',
            $this,
            'on_lesson_completed',
            10,
            4
        );
        $loader->add_action(
            'learnkit_assignment_submitted',
            $this,
            'on_assignment_submitted',
            10,
            3
        );
        $loader->add_action(
            'learnkit_assignment_graded',
            $this,
            'on_assignment_graded',
            10,
            5
        );
        $loader->add_action(
            'learnkit_quiz_submitted',
            $this,
            'on_quiz_completed',
            10,
            5
        );
        $loader->add_action(
            'learnkit_quiz_manually_graded',
            $this,
            'on_quiz_completed',
            10,
            5
        );
        $loader->add_action(
            'learnkit_order_completed',
            $this,
            'on_payment_received',
            10,
            1
        );
        // REST
        $loader->add_action( 'rest_api_init', $this, 'register_rest_routes' );
        // Admin AJAX: save preferences globally
        $loader->add_action( 'wp_ajax_learnkit_save_notification_preferences', $this, 'ajax_save_preferences' );
    }

    // -----------------------------------------------------------------------
    // Event Handlers
    // -----------------------------------------------------------------------
    public function on_enrollment_confirmed(
        $user_id,
        $course_id,
        $enrollment_id = 0,
        $source = ''
    ) {
        $dashboard_page_id = (int) get_option( 'learnkit_page_dashboard', 0 );
        $dashboard_url = ( $dashboard_page_id ? (string) get_permalink( $dashboard_page_id ) : '' );
        learnkit_notify( $user_id, 'enrollment_confirmed', [
            'student_id'    => $user_id,
            'course_id'     => $course_id,
            'course_title'  => get_the_title( $course_id ),
            'action_url'    => get_permalink( $course_id ),
            'dashboard_url' => ( $dashboard_url ?: home_url( '/' ) ),
            'source'        => $source,
        ] );
    }

    public function on_lesson_completed(
        $user_id,
        $lesson_id,
        $course_id = 0,
        $type = ''
    ) {
        // The completed item may be a lesson post or a quiz / assignment row (ProgressTracker::mark_complete()).
        $item = self::curriculum_item( (int) $lesson_id, (int) $course_id, (string) $type );
        learnkit_notify( $user_id, 'lesson_completed', [
            'lesson_id'    => $lesson_id,
            'lesson_title' => $item['title'],
            'course_id'    => $item['course_id'],
            'course_title' => ( $item['course_id'] ? get_the_title( $item['course_id'] ) : '' ),
            'action_url'   => $item['url'],
        ] );
    }

    /**
     * Title, course and front-end link of a curriculum item. Lessons are posts; quizzes and
     * assignments are rows of their own tables, so post functions must never be given their IDs.
     *
     * @param int    $item_id   Lesson post ID, quiz ID or assignment ID.
     * @param int    $course_id Course context (0 = unknown).
     * @param string $kind      'lesson', 'quiz' or 'assignment' when known ('' = look it up; the same
     *                          number can be a lesson, a quiz and an assignment of one course).
     * @return array{type:string,title:string,course_id:int,url:string}
     */
    private static function curriculum_item( int $item_id, int $course_id = 0, string $kind = '' ) : array {
        global $wpdb;
        $type = ( in_array( $kind, ['quiz', 'assignment'], true ) ? $kind : '' );
        if ( 'lesson' === $kind && 'learnkit_lesson' === get_post_type( $item_id ) ) {
            $type = 'text';
        }
        if ( '' === $type && '' === $kind && $course_id && $item_id ) {
            $type = (string) $wpdb->get_var( $wpdb->prepare( "SELECT lesson_type FROM {$wpdb->prefix}learnkit_curriculum WHERE course_id = %d AND lesson_id = %d ORDER BY id ASC LIMIT 1", $course_id, $item_id ) );
        }
        if ( '' === $type && 'learnkit_lesson' === get_post_type( $item_id ) ) {
            $type = 'text';
        }
        $title = '';
        if ( 'quiz' === $type ) {
            $row = \LearnKit\Modules\QuizManager::get( $item_id );
            $title = ( $row ? (string) $row->title : '' );
            $course_id = ( $course_id ?: (( $row ? (int) $row->course_id : 0 )) );
        } elseif ( 'assignment' === $type ) {
            $row = \LearnKit\Modules\AssignmentManager::get( $item_id );
            $title = ( $row ? (string) $row->title : '' );
            $course_id = ( $course_id ?: (( $row ? (int) $row->course_id : 0 )) );
        } elseif ( '' !== $type ) {
            $title = get_the_title( $item_id );
            $course_id = ( $course_id ?: (int) get_post_meta( $item_id, '_learnkit_course_id', true ) );
        }
        return [
            'type'      => $type,
            'title'     => $title,
            'course_id' => (int) $course_id,
            'url'       => ( '' !== $type ? learnkit_item_url( [
                'lesson_type' => $type,
                'lesson_id'   => $item_id,
            ], (int) $course_id ) : '' ),
        ];
    }

    public function on_assignment_submitted( $submission_id, $assignment_id, $user_id ) {
        // Assignments are rows of learnkit_assignments (not posts): title, course and link come from the row.
        $assignment = \LearnKit\Modules\AssignmentManager::get( (int) $assignment_id );
        $course_id = ( $assignment ? (int) $assignment->course_id : 0 );
        learnkit_notify( $user_id, 'assignment_submitted', [
            'student_id'       => $user_id,
            'submission_id'    => $submission_id,
            'assignment_id'    => $assignment_id,
            'assignment_title' => ( $assignment ? (string) $assignment->title : '' ),
            'course_id'        => $course_id,
            'action_url'       => learnkit_item_url( [
                'lesson_type' => 'assignment',
                'lesson_id'   => (int) $assignment_id,
            ], $course_id ),
        ] );
    }

    /**
     * Fired as learnkit_assignment_graded( $submission_id, $assignment_id, $user_id, $grade, $feedback ).
     */
    public function on_assignment_graded(
        $submission_id,
        $assignment_id = 0,
        $user_id = 0,
        $grade = 0,
        $feedback = ''
    ) {
        $assignment = \LearnKit\Modules\AssignmentManager::get( (int) $assignment_id );
        if ( !$user_id || !$assignment ) {
            return;
        }
        $course_id = (int) $assignment->course_id;
        learnkit_notify( (int) $user_id, 'assignment_graded', [
            'submission_id'    => $submission_id,
            'assignment_id'    => (int) $assignment_id,
            'assignment_title' => (string) $assignment->title,
            'course_id'        => $course_id,
            'score'            => (float) $grade,
            'max_score'        => (float) $assignment->total_points,
            'action_url'       => learnkit_item_url( [
                'lesson_type' => 'assignment',
                'lesson_id'   => (int) $assignment_id,
            ], $course_id ),
        ] );
    }

    /**
     * Wired to both `learnkit_quiz_submitted` (auto-graded) and
     * `learnkit_quiz_manually_graded` (instructor grading completes).
     * Both fire as ($attempt_id, $user_id, $quiz_id, $status, $score_pct).
     */
    public function on_quiz_completed(
        $attempt_id,
        $user_id,
        $quiz_id,
        $status = '',
        $score_pct = 0
    ) {
        // Skip in-progress / partial-submission events.
        if ( !in_array( $status, ['passed', 'failed', 'completed'], true ) ) {
            return;
        }
        $passed = 'passed' === $status;
        // Quizzes are rows of learnkit_quizzes, not posts: get_the_title( $quiz_id ) would name an unrelated post.
        $quiz = \LearnKit\Modules\QuizManager::get( (int) $quiz_id );
        $quiz_title = ( $quiz && '' !== (string) $quiz->title ? (string) $quiz->title : __( 'Quiz', 'learnkit' ) );
        $course_id = ( $quiz ? (int) $quiz->course_id : 0 );
        learnkit_notify( $user_id, 'quiz_completed', [
            'student_id'        => $user_id,
            'attempt_id'        => $attempt_id,
            'quiz_id'           => $quiz_id,
            'quiz_title'        => $quiz_title,
            'course_id'         => $course_id,
            'course_title'      => ( $course_id ? get_the_title( $course_id ) : '' ),
            'action_url'        => learnkit_item_url( [
                'lesson_type' => 'quiz',
                'lesson_id'   => (int) $quiz_id,
            ], $course_id ),
            'score'             => round( (float) $score_pct, 1 ),
            'status'            => $status,
            'pass_fail_message' => ( $passed ? __( 'Congratulations, you passed!', 'learnkit' ) : __( 'Keep practicing — you can retake this quiz.', 'learnkit' ) ),
        ] );
    }

    public function on_payment_received( $order_id ) {
        global $wpdb;
        $order = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}learnkit_orders WHERE id = %d", $order_id ) );
        if ( !$order ) {
            return;
        }
        $title = get_the_title( $order->course_id );
        learnkit_notify( (int) $order->user_id, 'payment_received', [
            'student_id'   => (int) $order->user_id,
            'course_id'    => (int) $order->course_id,
            'order_id'     => $order_id,
            'order_uid'    => $order->order_uid,
            'course_title' => $title,
            'amount'       => learnkit_format_price( $order->total ),
        ] );
    }

    // -----------------------------------------------------------------------
    // Central Dispatch
    // -----------------------------------------------------------------------
    /**
     * Route a notification to all enabled channels.
     *
     * @param int    $user_id
     * @param string $event
     * @param array  $data
     */
    public static function dispatch( $user_id, $event, $data = [] ) {
        $events = self::get_events();
        if ( !array_key_exists( $event, $events ) ) {
            return;
        }
        // Resolve recipients per the event matrix.
        $recipients = self::resolve_recipients( $event, (int) $user_id, $data );
        // De-dupe (e.g. instructor enrolled in their own course).
        $seen = [];
        foreach ( $recipients as $r ) {
            $rid = (int) $r['user_id'];
            if ( !$rid || isset( $seen[$rid] ) ) {
                continue;
            }
            $seen[$rid] = true;
            self::send_to_recipient(
                $rid,
                $r['role'],
                $event,
                $data,
                $events[$event]
            );
        }
        // Fire action for custom extensions
        do_action(
            'learnkit_notification_dispatched',
            $user_id,
            $event,
            $data
        );
    }

    /**
     * Recipient matrix per event. Each recipient is `[ user_id, role ]` so
     * channel handlers can vary copy/title by role later if desired.
     *
     * @return array<int,array{user_id:int,role:string}>
     */
    private static function resolve_recipients( string $event, int $primary_user_id, array $data ) : array {
        // Map: event => list of roles to notify ('student', 'instructor', 'admin').
        $matrix = null;
        if ( null === $matrix ) {
            $matrix = [
                'enrollment_confirmed'   => ['student', 'instructor'],
                'lesson_completed'       => [],
                'assignment_submitted'   => ['student', 'instructor'],
                'assignment_graded'      => ['student'],
                'quiz_completed'         => ['student', 'instructor'],
                'payment_received'       => ['student', 'instructor', 'admin'],
                'announcement_published' => ['student'],
            ];
        }
        $roles = apply_filters(
            'learnkit_notification_recipients_for_event',
            $matrix[$event] ?? ['student'],
            $event,
            $data
        );
        $out = [];
        foreach ( $roles as $role ) {
            switch ( $role ) {
                case 'student':
                    $out[] = [
                        'user_id' => $primary_user_id,
                        'role'    => 'student',
                    ];
                    break;
                case 'instructor':
                    foreach ( self::find_instructor_ids( $event, $data ) as $iid ) {
                        $out[] = [
                            'user_id' => $iid,
                            'role'    => 'instructor',
                        ];
                    }
                    break;
                case 'admin':
                    foreach ( self::find_admin_ids() as $aid ) {
                        $out[] = [
                            'user_id' => $aid,
                            'role'    => 'admin',
                        ];
                    }
                    break;
            }
        }
        return apply_filters(
            'learnkit_notification_recipients',
            $out,
            $event,
            $primary_user_id,
            $data
        );
    }

    /** Course author(s) for any event whose data carries a course_id. */
    private static function find_instructor_ids( string $event, array $data ) : array {
        $course_id = (int) ($data['course_id'] ?? 0);
        // Only a lesson post carries _learnkit_course_id; assignment and quiz IDs are table rows.
        if ( !$course_id && !empty( $data['lesson_id'] ) && 'learnkit_lesson' === get_post_type( (int) $data['lesson_id'] ) ) {
            $course_id = (int) get_post_meta( $data['lesson_id'], '_learnkit_course_id', true );
        }
        if ( !$course_id && !empty( $data['assignment_id'] ) ) {
            $row = \LearnKit\Modules\AssignmentManager::get( (int) $data['assignment_id'] );
            $course_id = ( $row ? (int) $row->course_id : 0 );
        }
        if ( !$course_id && !empty( $data['quiz_id'] ) ) {
            $row = \LearnKit\Modules\QuizManager::get( (int) $data['quiz_id'] );
            $course_id = ( $row ? (int) $row->course_id : 0 );
        }
        if ( !$course_id ) {
            return [];
        }
        $author = (int) get_post_field( 'post_author', $course_id );
        return ( $author ? [$author] : [] );
    }

    /** All site administrators (manage_options). Cached per request. */
    private static function find_admin_ids() : array {
        static $cache = null;
        if ( null !== $cache ) {
            return $cache;
        }
        $users = get_users( [
            'role__in' => ['administrator'],
            'fields'   => 'ID',
        ] );
        $cache = array_map( 'intval', $users );
        return $cache;
    }

    /** Fan a single recipient out across enabled channels. */
    private static function send_to_recipient(
        int $user_id,
        string $role,
        string $event,
        array $data,
        array $event_def
    ) : void {
        // Allow per-role copy via filter; default to the event copy.
        $title_tpl = apply_filters(
            'learnkit_notification_title_for_role',
            $event_def['title'],
            $event,
            $role,
            $data
        );
        $message_tpl = apply_filters(
            'learnkit_notification_message_for_role',
            $event_def['message'],
            $event,
            $role,
            $data
        );
        // Inject role-aware variables so admins/instructors get a useful subject.
        $student = get_userdata( (int) ($data['student_id'] ?? $data['user_id'] ?? 0) );
        $role_data = array_merge( $data, [
            'recipient_role' => $role,
            'student_name'   => ( $student ? $student->display_name : $data['student_name'] ?? '' ),
            'student_email'  => ( $student ? $student->user_email : $data['student_email'] ?? '' ),
        ] );
        $title = self::resolve_template( $title_tpl, $role_data );
        $message = self::resolve_template( $message_tpl, $role_data );
        $channels = ['dashboard', 'email'];
        foreach ( $channels as $channel ) {
            if ( !self::is_channel_enabled( $user_id, $event, $channel ) ) {
                continue;
            }
            // Wrap each channel individually so one failure (e.g. a dashboard DB
            // error or a WhatsApp API timeout) never silently drops all remaining
            // channels for this recipient — most critically email during bulk issues.
            try {
                switch ( $channel ) {
                    case 'dashboard':
                        if ( class_exists( '\\LearnKit\\Modules\\NotificationDashboard' ) ) {
                            \LearnKit\Modules\NotificationDashboard::store(
                                $user_id,
                                $event,
                                $title,
                                $message,
                                $role_data['action_url'] ?? ''
                            );
                        }
                        break;
                    case 'email':
                        if ( class_exists( '\\LearnKit\\Modules\\NotificationEmail' ) ) {
                            \LearnKit\Modules\NotificationEmail::send(
                                $user_id,
                                $event,
                                $role_data,
                                $title,
                                $message
                            );
                        }
                        break;
                }
            } catch ( Throwable $e ) {
                if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
                    learnkit_debug_log( sprintf(
                        '[LearnKit] notification channel "%s" threw for event "%s" user #%d: %s in %s:%d',
                        $channel,
                        $event,
                        $user_id,
                        $e->getMessage(),
                        $e->getFile(),
                        $e->getLine()
                    ) );
                }
            }
        }
    }

    /**
     * Replace {variable} placeholders in a template string.
     *
     * @param string $template
     * @param array  $data
     * @return string
     */
    public static function resolve_template( $template, $data ) {
        foreach ( $data as $key => $value ) {
            if ( is_scalar( $value ) ) {
                $template = str_replace( '{' . $key . '}', $value, $template );
            }
        }
        return $template;
    }

    // -----------------------------------------------------------------------
    // User Preferences
    // -----------------------------------------------------------------------
    /**
     * Get all notification preferences for a user.
     *
     * @param int $user_id
     * @return array  [ 'event|channel' => enabled ]
     */
    public static function get_user_preferences( $user_id ) {
        global $wpdb;
        $rows = $wpdb->get_results( $wpdb->prepare( "SELECT event, channel, enabled FROM {$wpdb->prefix}learnkit_notification_preferences WHERE user_id = %d", $user_id ) );
        $prefs = [];
        foreach ( $rows as $row ) {
            $prefs[$row->event . '|' . $row->channel] = (bool) $row->enabled;
        }
        return $prefs;
    }

    /**
     * Check if a specific channel is enabled for a user + event.
     * Defaults to enabled if no preference set.
     *
     * Whether email is enabled for an event at the ADMIN level: the global
     * master switch AND the per-event email toggle (Settings → Email). Both
     * default ON (absent option = enabled) so upgrades don't go silent. This
     * is the admin gate only — per-user opt-outs are layered on top by the
     * callers (is_channel_enabled / NotificationEmail::send).
     *
     * @param string $event Engine event slug.
     * @return bool
     */
    public static function email_event_enabled( $event ) {
        if ( !get_option( 'learnkit_email_notifications_enabled', 1 ) ) {
            return false;
        }
        return (bool) get_option( 'learnkit_notify_' . $event . '_email', 1 );
    }

    /**
     * @param int    $user_id
     * @param string $event
     * @param string $channel
     * @return bool
     */
    public static function is_channel_enabled( $user_id, $event, $channel ) {
        // Email channel: master switch + per-event admin toggle (Settings → Email).
        // Both default ON so existing installs keep sending until explicitly turned off.
        if ( 'email' === $channel && !self::email_event_enabled( $event ) ) {
            return false;
        }
        // Check global user opt-out
        if ( learnkit_get_meta_with_legacy(
            'user',
            $user_id,
            '_learnkit_notification_optout_all',
            '_lk_notification_optout_all'
        ) ) {
            return false;
        }
        // Check per-channel global opt-out
        if ( learnkit_get_meta_with_legacy(
            'user',
            $user_id,
            '_learnkit_notification_optout_' . $channel,
            '_lk_notification_optout_' . $channel
        ) ) {
            return false;
        }
        global $wpdb;
        $row = $wpdb->get_row( $wpdb->prepare(
            "SELECT enabled FROM {$wpdb->prefix}learnkit_notification_preferences\n\t\t\tWHERE user_id = %d AND event = %s AND channel = %s",
            $user_id,
            $event,
            $channel
        ) );
        // Default: enabled if no explicit preference stored
        return ( $row ? (bool) $row->enabled : true );
    }

    /**
     * Save notification preferences for a user.
     *
     * @param int   $user_id
     * @param array $prefs  [ 'event|channel' => 1|0 ]
     */
    public static function save_user_preferences( $user_id, $prefs ) {
        global $wpdb;
        foreach ( $prefs as $key => $enabled ) {
            [$event, $channel] = explode( '|', $key );
            $event = sanitize_key( $event );
            $channel = sanitize_key( $channel );
            $wpdb->replace( $wpdb->prefix . 'learnkit_notification_preferences', [
                'user_id' => $user_id,
                'event'   => $event,
                'channel' => $channel,
                'enabled' => (int) $enabled,
            ], [
                '%d',
                '%s',
                '%s',
                '%d'
            ] );
        }
    }

    // -----------------------------------------------------------------------
    // REST API
    // -----------------------------------------------------------------------
    public function register_rest_routes() {
        register_rest_route( 'learnkit/v1', '/notifications', [
            'methods'             => 'GET',
            'callback'            => [$this, 'rest_list'],
            'permission_callback' => 'is_user_logged_in',
            'args'                => [
                'page'     => [
                    'type'    => 'integer',
                    'default' => 1,
                ],
                'per_page' => [
                    'type'    => 'integer',
                    'default' => 15,
                ],
                'unread'   => [
                    'type'    => 'boolean',
                    'default' => false,
                ],
            ],
        ] );
        register_rest_route( 'learnkit/v1', '/notifications/unread-count', [
            'methods'             => 'GET',
            'callback'            => [$this, 'rest_unread_count'],
            'permission_callback' => 'is_user_logged_in',
        ] );
        register_rest_route( 'learnkit/v1', '/notifications/mark-read', [
            'methods'             => 'POST',
            'callback'            => [$this, 'rest_mark_read'],
            'permission_callback' => 'is_user_logged_in',
        ] );
        register_rest_route( 'learnkit/v1', '/notification-preferences', [
            'methods'             => 'GET',
            'callback'            => [$this, 'rest_get_prefs'],
            'permission_callback' => 'is_user_logged_in',
        ] );
        register_rest_route( 'learnkit/v1', '/notification-preferences', [
            'methods'             => 'POST',
            'callback'            => [$this, 'rest_save_prefs'],
            'permission_callback' => 'is_user_logged_in',
        ] );
    }

    public function rest_list( $request ) {
        return rest_ensure_response( \LearnKit\Modules\NotificationDashboard::list_notifications( get_current_user_id(), [
            'per_page' => $request->get_param( 'per_page' ),
            'page'     => $request->get_param( 'page' ),
            'unread'   => $request->get_param( 'unread' ),
        ] ) );
    }

    public function rest_unread_count( $request ) {
        return rest_ensure_response( [
            'count' => \LearnKit\Modules\NotificationDashboard::get_unread_count( get_current_user_id() ),
        ] );
    }

    public function rest_mark_read( $request ) {
        $id = absint( $request->get_param( 'id' ) );
        if ( $id ) {
            \LearnKit\Modules\NotificationDashboard::mark_read( get_current_user_id(), $id );
        } else {
            \LearnKit\Modules\NotificationDashboard::mark_all_read( get_current_user_id() );
        }
        return rest_ensure_response( [
            'success' => true,
        ] );
    }

    public function rest_get_prefs( $request ) {
        return rest_ensure_response( [
            'events' => self::get_events(),
            'prefs'  => self::get_user_preferences( get_current_user_id() ),
        ] );
    }

    public function rest_save_prefs( $request ) {
        $prefs = (array) $request->get_param( 'prefs' );
        self::save_user_preferences( get_current_user_id(), $prefs );
        return rest_ensure_response( [
            'success' => true,
        ] );
    }

    // -----------------------------------------------------------------------
    // Admin AJAX
    // -----------------------------------------------------------------------
    public function ajax_save_preferences() {
        check_ajax_referer( 'learnkit_notification_prefs', 'nonce' );
        if ( !is_user_logged_in() ) {
            wp_send_json_error( [
                'message' => __( 'Not logged in.', 'learnkit' ),
            ] );
        }
        $prefs = ( isset( $_POST['prefs'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['prefs'] ) ) : [] );
        self::save_user_preferences( get_current_user_id(), $prefs );
        wp_send_json_success( [
            'message' => __( 'Preferences saved.', 'learnkit' ),
        ] );
    }

}
