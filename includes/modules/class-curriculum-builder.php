<?php

/**
 * Curriculum Builder — sections & lessons CRUD + reorder REST API.
 *
 * @package LearnKit\Modules
 */
namespace LearnKit\Modules;

if ( !defined( 'ABSPATH' ) ) {
    exit;
}
class CurriculumBuilder {
    public function register_hooks( $loader ) {
        $loader->add_action( 'rest_api_init', $this, 'register_rest_routes' );
    }

    public function register_rest_routes() {
        $ns = \LearnKit\Core\RestAPI::NAMESPACE;
        // ── Sections ──────────────────────────────────────────────────────────
        // GET  /curriculum/{course_id}
        register_rest_route( $ns, '/curriculum/(?P<course_id>[\\d]+)', [
            'methods'             => \WP_REST_Server::READABLE,
            'callback'            => [$this, 'rest_get_curriculum'],
            'permission_callback' => [$this, 'can_edit_course'],
            'args'                => [
                'course_id' => [
                    'validate_callback' => fn( $v ) => is_numeric( $v ),
                ],
            ],
        ] );
        // POST /curriculum/{course_id}/sections
        register_rest_route( $ns, '/curriculum/(?P<course_id>[\\d]+)/sections', [
            'methods'             => \WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'rest_create_section'],
            'permission_callback' => [$this, 'can_edit_course'],
        ] );
        // PUT /curriculum/sections/{section_id}
        register_rest_route( $ns, '/curriculum/sections/(?P<section_id>[\\d]+)', [
            'methods'             => \WP_REST_Server::EDITABLE,
            'callback'            => [$this, 'rest_update_section'],
            'permission_callback' => [$this, 'can_edit_section'],
        ] );
        // DELETE /curriculum/sections/{section_id}
        register_rest_route( $ns, '/curriculum/sections/(?P<section_id>[\\d]+)', [
            'methods'             => \WP_REST_Server::DELETABLE,
            'callback'            => [$this, 'rest_delete_section'],
            'permission_callback' => [$this, 'can_edit_section'],
        ] );
        // POST /curriculum/sections/reorder
        register_rest_route( $ns, '/curriculum/sections/reorder', [
            'methods'             => \WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'rest_reorder_sections'],
            'permission_callback' => [\LearnKit\Core\RestAPI::class, 'require_login'],
        ] );
        // ── Curriculum items ──────────────────────────────────────────────────
        // POST /curriculum/sections/{section_id}/items
        register_rest_route( $ns, '/curriculum/sections/(?P<section_id>[\\d]+)/items', [
            'methods'             => \WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'rest_add_item'],
            'permission_callback' => [$this, 'can_edit_section'],
        ] );
        // PUT /curriculum/items/{item_id}
        register_rest_route( $ns, '/curriculum/items/(?P<item_id>[\\d]+)', [
            'methods'             => \WP_REST_Server::EDITABLE,
            'callback'            => [$this, 'rest_update_item'],
            'permission_callback' => [$this, 'can_edit_item'],
        ] );
        // DELETE /curriculum/items/{item_id}
        register_rest_route( $ns, '/curriculum/items/(?P<item_id>[\\d]+)', [
            'methods'             => \WP_REST_Server::DELETABLE,
            'callback'            => [$this, 'rest_delete_item'],
            'permission_callback' => [$this, 'can_edit_item'],
        ] );
        // POST /curriculum/items/reorder
        register_rest_route( $ns, '/curriculum/items/reorder', [
            'methods'             => \WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'rest_reorder_items'],
            'permission_callback' => [\LearnKit\Core\RestAPI::class, 'require_login'],
        ] );
        // POST /curriculum/sections/{section_id}/lessons — create new lesson and add to section
        register_rest_route( $ns, '/curriculum/sections/(?P<section_id>[\\d]+)/lessons', [
            'methods'             => \WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'rest_create_lesson_in_section'],
            'permission_callback' => [$this, 'can_edit_section'],
        ] );
        // GET|PUT /curriculum/lessons/{lesson_id} — read/write lesson body + meta
        register_rest_route( $ns, '/curriculum/lessons/(?P<lesson_id>[\\d]+)', [[
            'methods'             => \WP_REST_Server::READABLE,
            'callback'            => [$this, 'rest_get_lesson_meta'],
            'permission_callback' => [$this, 'can_edit_lesson'],
        ], [
            'methods'             => \WP_REST_Server::EDITABLE,
            'callback'            => [$this, 'rest_update_lesson_meta'],
            'permission_callback' => [$this, 'can_edit_lesson'],
        ]] );
    }

    public function can_edit_lesson( $request ) {
        if ( !is_user_logged_in() ) {
            return new \WP_Error('learnkit_rest_unauthorized', __( 'You must be logged in.', 'learnkit' ), [
                'status' => 401,
            ]);
        }
        $lesson_id = absint( \LearnKit\Core\Access::url_id( $request, 'lesson_id' ) );
        $lesson = get_post( $lesson_id );
        if ( !$lesson || 'learnkit_lesson' !== $lesson->post_type ) {
            return new \WP_Error('learnkit_rest_not_found', __( 'Lesson not found.', 'learnkit' ), [
                'status' => 404,
            ]);
        }
        // The lesson's course decides; a lesson not yet in a course: its author or an LMS manager.
        if ( !\LearnKit\Core\Access::can_manage_lesson( $lesson_id ) ) {
            return \LearnKit\Core\Access::deny( __( 'You cannot edit this lesson.', 'learnkit' ) );
        }
        return true;
    }

    public function rest_get_lesson_meta( $request ) {
        $lesson_id = absint( \LearnKit\Core\Access::url_id( $request, 'lesson_id' ) );
        $lesson = get_post( $lesson_id );
        return \LearnKit\Core\RestAPI::success( [
            'lesson_id' => $lesson_id,
            'title'     => $lesson->post_title,
            'content'   => $lesson->post_content,
            'type'      => ( get_post_meta( $lesson_id, '_learnkit_type', true ) ?: 'text' ),
            'video_url' => get_post_meta( $lesson_id, '_learnkit_video_url', true ),
            'duration'  => get_post_meta( $lesson_id, '_learnkit_duration', true ),
        ] );
    }

    public function rest_update_lesson_meta( $request ) {
        $lesson_id = absint( \LearnKit\Core\Access::url_id( $request, 'lesson_id' ) );
        $title = $request->get_param( 'title' );
        $content = $request->get_param( 'content' );
        $type = $request->get_param( 'type' );
        $video_url = $request->get_param( 'video_url' );
        $duration = $request->get_param( 'duration' );
        // Media URL: validated for the (new or stored) lesson type before anything is written.
        if ( null !== $type ) {
            $type = LessonManager::sanitize_type( $type );
        }
        if ( null !== $video_url ) {
            $lk_type = $type ?? (( get_post_meta( $lesson_id, '_learnkit_type', true ) ?: 'text' ));
            $video_url = MediaEmbed::validate_lesson_url( $video_url, (string) $lk_type );
            if ( is_wp_error( $video_url ) ) {
                return new \WP_Error('learnkit_media_unsupported', $video_url->get_error_message(), [
                    'status' => 400,
                    'field'  => 'video_url',
                ]);
            }
        }
        $post_data = [
            'ID' => $lesson_id,
        ];
        if ( null !== $title ) {
            $post_data['post_title'] = sanitize_text_field( $title );
        }
        if ( null !== $content ) {
            $post_data['post_content'] = wp_kses_post( $content );
        }
        if ( count( $post_data ) > 1 ) {
            wp_update_post( $post_data );
        }
        if ( null !== $type ) {
            $allowed = [
                'text',
                'video',
                'audio',
                'pdf',
                'iframe',
                'embed'
            ];
            $type = ( in_array( $type, $allowed, true ) ? $type : 'text' );
            update_post_meta( $lesson_id, '_learnkit_type', $type );
        }
        if ( null !== $video_url ) {
            update_post_meta( $lesson_id, '_learnkit_video_url', $video_url );
        }
        if ( null !== $duration ) {
            update_post_meta( $lesson_id, '_learnkit_duration', sanitize_text_field( $duration ) );
        }
        return \LearnKit\Core\RestAPI::success( [
            'lesson_id' => $lesson_id,
            'saved'     => true,
        ] );
    }

    // ── Permission callbacks ─────────────────────────────────────────────────
    public function can_edit_course( $request ) {
        if ( !is_user_logged_in() ) {
            return new \WP_Error('learnkit_rest_unauthorized', __( 'You must be logged in.', 'learnkit' ), [
                'status' => 401,
            ]);
        }
        $course_id = absint( \LearnKit\Core\Access::url_id( $request, 'course_id' ) );
        // Bust object cache — the course may have been auto-saved in a previous AJAX request.
        clean_post_cache( $course_id );
        if ( !\LearnKit\Core\Access::can_manage_course( (int) $course_id ) ) {
            return new \WP_Error('learnkit_rest_forbidden', __( 'You cannot edit this course.', 'learnkit' ), [
                'status' => 403,
            ]);
        }
        return true;
    }

    public function can_edit_section( $request ) {
        if ( !is_user_logged_in() ) {
            return new \WP_Error('learnkit_rest_unauthorized', __( 'You must be logged in.', 'learnkit' ), [
                'status' => 401,
            ]);
        }
        $section_id = absint( \LearnKit\Core\Access::url_id( $request, 'section_id' ) );
        $course_id = $this->get_course_id_by_section( $section_id );
        if ( !$course_id ) {
            return new \WP_Error('learnkit_rest_not_found', __( 'Section not found.', 'learnkit' ), [
                'status' => 404,
            ]);
        }
        if ( !\LearnKit\Core\Access::can_manage_course( (int) $course_id ) ) {
            return new \WP_Error('learnkit_rest_forbidden', __( 'You cannot edit this course.', 'learnkit' ), [
                'status' => 403,
            ]);
        }
        return true;
    }

    public function can_edit_item( $request ) {
        if ( !is_user_logged_in() ) {
            return new \WP_Error('learnkit_rest_unauthorized', __( 'You must be logged in.', 'learnkit' ), [
                'status' => 401,
            ]);
        }
        $item_id = absint( \LearnKit\Core\Access::url_id( $request, 'item_id' ) );
        $course_id = $this->get_course_id_by_item( $item_id );
        if ( !$course_id ) {
            return new \WP_Error('learnkit_rest_not_found', __( 'Item not found.', 'learnkit' ), [
                'status' => 404,
            ]);
        }
        if ( !\LearnKit\Core\Access::can_manage_course( (int) $course_id ) ) {
            return new \WP_Error('learnkit_rest_forbidden', __( 'You cannot edit this course.', 'learnkit' ), [
                'status' => 403,
            ]);
        }
        return true;
    }

    // ── GET curriculum ───────────────────────────────────────────────────────
    public function rest_get_curriculum( $request ) {
        $course_id = absint( \LearnKit\Core\Access::url_id( $request, 'course_id' ) );
        return \LearnKit\Core\RestAPI::success( $this->get_curriculum( $course_id ) );
    }

    // ── Section CRUD ─────────────────────────────────────────────────────────
    public function rest_create_section( $request ) {
        global $wpdb;
        $course_id = absint( \LearnKit\Core\Access::url_id( $request, 'course_id' ) );
        // Clean the object cache so a freshly auto-saved draft is found immediately.
        clean_post_cache( $course_id );
        if ( !$course_id || !get_post( $course_id ) ) {
            return \LearnKit\Core\RestAPI::error( 'invalid_course', __( 'Invalid course ID.', 'learnkit' ), 400 );
        }
        $title = sanitize_text_field( ( $request->get_param( 'title' ) ?: __( 'New Section', 'learnkit' ) ) );
        $sort_order = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(MAX(sort_order), 0) + 1 FROM {$wpdb->prefix}learnkit_sections WHERE course_id = %d", $course_id ) );
        $inserted = $wpdb->insert( $wpdb->prefix . 'learnkit_sections', [
            'course_id'  => $course_id,
            'title'      => $title,
            'sort_order' => $sort_order,
        ], ['%d', '%s', '%d'] );
        if ( !$inserted ) {
            return \LearnKit\Core\RestAPI::error( 'db_error', __( 'Could not create section. Database error: ', 'learnkit' ) . $wpdb->last_error, 500 );
        }
        $section_id = $wpdb->insert_id;
        return \LearnKit\Core\RestAPI::success( [
            'section_id' => $section_id,
            'course_id'  => $course_id,
            'title'      => $title,
            'sort_order' => $sort_order,
            'items'      => [],
        ] );
    }

    public function rest_update_section( $request ) {
        global $wpdb;
        $section_id = absint( \LearnKit\Core\Access::url_id( $request, 'section_id' ) );
        $title = sanitize_text_field( $request->get_param( 'title' ) );
        if ( '' === $title ) {
            return \LearnKit\Core\RestAPI::error( 'invalid_param', __( 'Title is required.', 'learnkit' ), 400 );
        }
        $wpdb->update(
            $wpdb->prefix . 'learnkit_sections',
            [
                'title' => $title,
            ],
            [
                'id' => $section_id,
            ],
            ['%s'],
            ['%d']
        );
        return \LearnKit\Core\RestAPI::success( [
            'section_id' => $section_id,
            'title'      => $title,
        ] );
    }

    public function rest_delete_section( $request ) {
        global $wpdb;
        $section_id = absint( \LearnKit\Core\Access::url_id( $request, 'section_id' ) );
        // Delete all curriculum items in this section
        $wpdb->delete( $wpdb->prefix . 'learnkit_curriculum', [
            'section_id' => $section_id,
        ], ['%d'] );
        // Delete the section
        $wpdb->delete( $wpdb->prefix . 'learnkit_sections', [
            'id' => $section_id,
        ], ['%d'] );
        return \LearnKit\Core\RestAPI::success( [
            'deleted' => $section_id,
        ] );
    }

    public function rest_reorder_sections( $request ) {
        global $wpdb;
        $order = $request->get_param( 'order' );
        // array of section IDs in new order
        if ( !is_array( $order ) ) {
            return \LearnKit\Core\RestAPI::error( 'invalid_param', __( 'order must be an array.', 'learnkit' ), 400 );
        }
        // Every section must exist and belong to a course the user can edit.
        foreach ( $order as $section_id ) {
            if ( !$this->user_can_edit_course_id( $this->get_course_id_by_section( absint( $section_id ) ) ) ) {
                return \LearnKit\Core\RestAPI::error( 'learnkit_rest_forbidden', __( 'You cannot edit this course.', 'learnkit' ), 403 );
            }
        }
        foreach ( $order as $position => $section_id ) {
            $wpdb->update(
                $wpdb->prefix . 'learnkit_sections',
                [
                    'sort_order' => (int) $position,
                ],
                [
                    'id' => absint( $section_id ),
                ],
                ['%d'],
                ['%d']
            );
        }
        return \LearnKit\Core\RestAPI::success( [
            'reordered' => true,
        ] );
    }

    // ── Curriculum item CRUD ─────────────────────────────────────────────────
    public function rest_add_item( $request ) {
        global $wpdb;
        $section_id = absint( \LearnKit\Core\Access::url_id( $request, 'section_id' ) );
        $lesson_id = absint( $request->get_param( 'lesson_id' ) );
        $is_free = (int) (bool) $request->get_param( 'is_free_preview' );
        // Validate lesson exists and the user may edit it.
        $lesson = get_post( $lesson_id );
        if ( !$lesson || 'learnkit_lesson' !== $lesson->post_type ) {
            return \LearnKit\Core\RestAPI::error( 'not_found', __( 'Lesson not found.', 'learnkit' ), 404 );
        }
        if ( !\LearnKit\Core\Access::can_manage_lesson( (int) $lesson_id ) ) {
            return \LearnKit\Core\RestAPI::error( 'learnkit_rest_forbidden', __( 'You cannot use this lesson.', 'learnkit' ), 403 );
        }
        // Get course_id from section
        $course_id = $this->get_course_id_by_section( $section_id );
        // Check if already in curriculum (as a lesson: quiz N and assignment N are other items).
        $existing = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}learnkit_curriculum WHERE lesson_id = %d AND course_id = %d AND lesson_type NOT IN ( 'quiz', 'assignment' ) LIMIT 1", $lesson_id, $course_id ) );
        if ( $existing ) {
            return \LearnKit\Core\RestAPI::error( 'duplicate', __( 'Lesson is already in the curriculum.', 'learnkit' ), 409 );
        }
        $sort_order = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(MAX(sort_order), 0) + 1 FROM {$wpdb->prefix}learnkit_curriculum WHERE section_id = %d", $section_id ) );
        // Carry lesson type so single-course render and progress logic key off
        // the correct content type. Falls back to the post meta written by the
        // lesson editor; defaults to 'text' if not set (matches
        // rest_create_lesson_in_section's default).
        $lesson_type = ( get_post_meta( $lesson_id, '_learnkit_type', true ) ?: 'text' );
        $wpdb->insert( $wpdb->prefix . 'learnkit_curriculum', [
            'course_id'       => $course_id,
            'section_id'      => $section_id,
            'lesson_id'       => $lesson_id,
            'lesson_type'     => $lesson_type,
            'sort_order'      => $sort_order,
            'is_free_preview' => $is_free,
        ], [
            '%d',
            '%d',
            '%d',
            '%s',
            '%d',
            '%d'
        ] );
        $item_id = $wpdb->insert_id;
        // Update lesson's course_id meta
        update_post_meta( $lesson_id, '_learnkit_course_id', $course_id );
        return \LearnKit\Core\RestAPI::success( [
            'item_id'         => $item_id,
            'section_id'      => $section_id,
            'lesson_id'       => $lesson_id,
            'lesson_title'    => $lesson->post_title,
            'sort_order'      => $sort_order,
            'is_free_preview' => (bool) $is_free,
        ] );
    }

    public function rest_update_item( $request ) {
        global $wpdb;
        $item_id = absint( \LearnKit\Core\Access::url_id( $request, 'item_id' ) );
        $is_free = $request->get_param( 'is_free_preview' );
        $data = [];
        $format = [];
        if ( null !== $is_free ) {
            $data['is_free_preview'] = (int) (bool) $is_free;
            $format[] = '%d';
        }
        if ( $data ) {
            $wpdb->update(
                $wpdb->prefix . 'learnkit_curriculum',
                $data,
                [
                    'id' => $item_id,
                ],
                $format,
                ['%d']
            );
        }
        return \LearnKit\Core\RestAPI::success( array_merge( [
            'item_id' => $item_id,
        ], $data ) );
    }

    public function rest_delete_item( $request ) {
        global $wpdb;
        $item_id = absint( \LearnKit\Core\Access::url_id( $request, 'item_id' ) );
        $wpdb->delete( $wpdb->prefix . 'learnkit_curriculum', [
            'id' => $item_id,
        ], ['%d'] );
        return \LearnKit\Core\RestAPI::success( [
            'deleted' => $item_id,
        ] );
    }

    public function rest_reorder_items( $request ) {
        global $wpdb;
        $order = $request->get_param( 'order' );
        // array of { item_id, section_id } in new order
        if ( !is_array( $order ) ) {
            return \LearnKit\Core\RestAPI::error( 'invalid_param', __( 'order must be an array.', 'learnkit' ), 400 );
        }
        // Every item must belong to a course the user can edit, and may only move
        // to a section of that same course.
        foreach ( $order as $item ) {
            $item_id = absint( ( is_array( $item ) ? $item['item_id'] ?? 0 : 0 ) );
            $section_id = absint( ( is_array( $item ) ? $item['section_id'] ?? 0 : 0 ) );
            if ( !$item_id ) {
                continue;
            }
            $course_id = $this->get_course_id_by_item( $item_id );
            if ( !$this->user_can_edit_course_id( $course_id ) || $section_id && $this->get_course_id_by_section( $section_id ) !== $course_id ) {
                return \LearnKit\Core\RestAPI::error( 'learnkit_rest_forbidden', __( 'You cannot edit this course.', 'learnkit' ), 403 );
            }
        }
        foreach ( $order as $position => $item ) {
            $item_id = absint( $item['item_id'] ?? 0 );
            $section_id = absint( $item['section_id'] ?? 0 );
            if ( !$item_id ) {
                continue;
            }
            $update = [
                'sort_order' => (int) $position,
            ];
            $format = ['%d'];
            if ( $section_id ) {
                $update['section_id'] = $section_id;
                $format[] = '%d';
            }
            $wpdb->update(
                $wpdb->prefix . 'learnkit_curriculum',
                $update,
                [
                    'id' => $item_id,
                ],
                $format,
                ['%d']
            );
        }
        return \LearnKit\Core\RestAPI::success( [
            'reordered' => true,
        ] );
    }

    /**
     * Create a new lesson (or attach an existing one) and add it to the section.
     * If 'lesson_id' param is provided and > 0, the existing lesson is used instead of creating a new one.
     */
    public function rest_create_lesson_in_section( $request ) {
        global $wpdb;
        $section_id = absint( \LearnKit\Core\Access::url_id( $request, 'section_id' ) );
        $existing_lesson_id = absint( $request->get_param( 'lesson_id' ) );
        $title = sanitize_text_field( ( $request->get_param( 'title' ) ?: __( 'New Lesson', 'learnkit' ) ) );
        $type = sanitize_text_field( ( $request->get_param( 'type' ) ?: 'text' ) );
        $course_id = $this->get_course_id_by_section( $section_id );
        if ( $existing_lesson_id > 0 ) {
            // Attach an already-created lesson/quiz/assignment (from the Add Content popup flow).
            // Quizzes and assignments live in custom DB tables, not wp_posts — validate accordingly.
            $lesson_id = $existing_lesson_id;
            // Only content the user may edit can be attached: a quiz or assignment
            // that is shared (no course) or belongs to a course they can edit, or
            // a lesson post they can edit.
            if ( 'quiz' === $type ) {
                $quiz = $wpdb->get_row( $wpdb->prepare( "SELECT id, title, course_id FROM {$wpdb->prefix}learnkit_quizzes WHERE id = %d", $lesson_id ) );
                if ( !$quiz ) {
                    return \LearnKit\Core\RestAPI::error( 'not_found', __( 'Quiz not found.', 'learnkit' ), 404 );
                }
                if ( !\LearnKit\Core\Access::can_manage_quiz( (int) $quiz->id ) ) {
                    return \LearnKit\Core\RestAPI::error( 'learnkit_rest_forbidden', __( 'You cannot use this quiz.', 'learnkit' ), 403 );
                }
                $title = $quiz->title;
            } elseif ( 'assignment' === $type ) {
                $asgn = $wpdb->get_row( $wpdb->prepare( "SELECT id, title, course_id FROM {$wpdb->prefix}learnkit_assignments WHERE id = %d", $lesson_id ) );
                if ( !$asgn ) {
                    return \LearnKit\Core\RestAPI::error( 'not_found', __( 'Assignment not found.', 'learnkit' ), 404 );
                }
                if ( !\LearnKit\Core\Access::can_manage_assignment( (int) $asgn->id ) ) {
                    return \LearnKit\Core\RestAPI::error( 'learnkit_rest_forbidden', __( 'You cannot use this assignment.', 'learnkit' ), 403 );
                }
                $title = $asgn->title;
            } else {
                // Regular lesson — stored as a WP post.
                $lesson = get_post( $lesson_id );
                if ( !$lesson || 'learnkit_lesson' !== $lesson->post_type ) {
                    return \LearnKit\Core\RestAPI::error( 'not_found', __( 'Content not found.', 'learnkit' ), 404 );
                }
                if ( !\LearnKit\Core\Access::can_manage_lesson( (int) $lesson_id ) ) {
                    return \LearnKit\Core\RestAPI::error( 'learnkit_rest_forbidden', __( 'You cannot use this lesson.', 'learnkit' ), 403 );
                }
                $title = $lesson->post_title;
                $type = ( get_post_meta( $lesson_id, '_learnkit_type', true ) ?: 'text' );
            }
        } else {
            // A new lesson post: a lesson type only (quizzes and assignments are attached by ID above).
            $type = LessonManager::sanitize_type( $type );
            if ( in_array( $type, ['quiz', 'assignment'], true ) ) {
                return \LearnKit\Core\RestAPI::error( 'invalid_param', __( 'Choose an existing quiz or assignment to add it.', 'learnkit' ), 400 );
            }
            $lesson_id = wp_insert_post( [
                'post_type'   => 'learnkit_lesson',
                'post_title'  => $title,
                'post_status' => 'publish',
                'post_author' => get_current_user_id(),
            ] );
            if ( is_wp_error( $lesson_id ) ) {
                return \LearnKit\Core\RestAPI::error( 'create_failed', $lesson_id->get_error_message(), 500 );
            }
        }
        // Only store meta for WP-post-based lessons; quizzes/assignments use their own tables.
        if ( !in_array( $type, ['quiz', 'assignment'], true ) ) {
            update_post_meta( $lesson_id, '_learnkit_type', $type );
            update_post_meta( $lesson_id, '_learnkit_course_id', $course_id );
        }
        // Duplicate guard: prevent the same lesson/quiz/assignment from being
        // added to the same course twice via this handler. Matches the check
        // in rest_add_item() — without it, rapid double-clicks or retries
        // produce duplicate curriculum rows that break Start-Learning
        // navigation. On the wp_insert_post() branch above, this lookup
        // always misses (fresh id) — the guard only catches the
        // existing_lesson_id path, which is the only path that can dupe.
        // Same number AND same kind: lesson post N, quiz N and assignment N are
        // different items (posts vs rows of their own tables).
        $item_kind = learnkit_item_kind( $type );
        $existing_item = $wpdb->get_var( $wpdb->prepare(
            "SELECT id FROM {$wpdb->prefix}learnkit_curriculum\n\t\t\t WHERE lesson_id = %d AND course_id = %d\n\t\t\t   AND ( CASE WHEN lesson_type IN ('quiz','assignment') THEN lesson_type ELSE 'lesson' END ) = %s\n\t\t\t LIMIT 1",
            $lesson_id,
            $course_id,
            $item_kind
        ) );
        if ( $existing_item ) {
            return \LearnKit\Core\RestAPI::error( 'duplicate', __( 'Lesson is already in the curriculum.', 'learnkit' ), 409 );
        }
        $sort_order = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(MAX(sort_order), 0) + 1 FROM {$wpdb->prefix}learnkit_curriculum WHERE section_id = %d", $section_id ) );
        $wpdb->insert( $wpdb->prefix . 'learnkit_curriculum', [
            'course_id'   => $course_id,
            'section_id'  => $section_id,
            'lesson_id'   => $lesson_id,
            'lesson_type' => $type,
            'sort_order'  => $sort_order,
        ], [
            '%d',
            '%d',
            '%d',
            '%s',
            '%d'
        ] );
        $item_id = $wpdb->insert_id;
        return \LearnKit\Core\RestAPI::success( [
            'item_id'      => $item_id,
            'lesson_id'    => $lesson_id,
            'section_id'   => $section_id,
            'lesson_title' => $title,
            'type'         => $type,
            'sort_order'   => $sort_order,
            'edit_url'     => admin_url( 'admin.php?page=learnkit-courses&action=edit-lesson&lesson_id=' . $lesson_id ),
        ] );
    }

    // ── Helpers ──────────────────────────────────────────────────────────────
    /** Whether the current user can edit this (existing) course. */
    private function user_can_edit_course_id( $course_id ) {
        return \LearnKit\Core\Access::can_manage_course( (int) $course_id );
    }

    private function get_course_id_by_section( $section_id ) {
        global $wpdb;
        return (int) $wpdb->get_var( $wpdb->prepare( "SELECT course_id FROM {$wpdb->prefix}learnkit_sections WHERE id = %d LIMIT 1", $section_id ) );
    }

    private function get_course_id_by_item( $item_id ) {
        global $wpdb;
        return (int) $wpdb->get_var( $wpdb->prepare( "SELECT course_id FROM {$wpdb->prefix}learnkit_curriculum WHERE id = %d LIMIT 1", $item_id ) );
    }

    /**
     * Return full curriculum tree for a course.
     *
     * @param  int   $course_id
     * @return array
     */
    /**
     * The curriculum as the website shows it to this visitor: items that are not published (draft, pending, private
     * or trashed lessons; draft quizzes and assignments) are left out, titles included, unless the visitor may manage
     * the course. get_curriculum() keeps every item for the builder.
     *
     * @param int $course_id Course ID.
     * @return array
     */
    public static function get_visible_curriculum( $course_id ) {
        $curriculum = self::get_curriculum( $course_id );
        if ( \LearnKit\Core\Access::can_manage_course( (int) $course_id ) ) {
            return $curriculum;
        }
        foreach ( $curriculum as $i => $section ) {
            $curriculum[$i]['items'] = array_values( array_filter( (array) $section['items'], static function ( $item ) {
                $type = (string) ($item['lesson_type'] ?? 'text');
                return \LearnKit\Modules\CourseManager::is_published_item( [
                    'id'   => (int) ($item['lesson_id'] ?? 0),
                    'type' => ( in_array( $type, ['quiz', 'assignment'], true ) ? $type : 'lesson' ),
                ] );
            } ) );
        }
        return $curriculum;
    }

    public static function get_curriculum( $course_id ) {
        global $wpdb;
        $sections = $wpdb->get_results( $wpdb->prepare( "SELECT id, title, sort_order FROM {$wpdb->prefix}learnkit_sections WHERE course_id = %d ORDER BY sort_order ASC", $course_id ), ARRAY_A );
        if ( !$sections ) {
            return [];
        }
        $section_ids = array_column( $sections, 'id' );
        // LEFT JOINs so quiz/assignment rows (stored in custom tables, not wp_posts) are never excluded.
        // c.lesson_type drives which table provides the title.
        // NOTE: No post_status filter on wp_posts — curriculum items should show regardless of draft/publish state.
        // One %d placeholder per section ID; every section's items come from a single chunk.
        $items = null;
        if ( null === $items ) {
            $items = [];
            foreach ( \LearnKit\Core\Sql::chunks( $section_ids ) as $chunk ) {
                $items = array_merge( $items, (array) $wpdb->get_results( $wpdb->prepare( "SELECT c.id AS item_id, c.section_id, c.lesson_id, c.sort_order, c.is_free_preview,\n\t\t\t\t\t\t\t        c.lesson_type,\n\t\t\t\t\t\t\t        COALESCE(p.post_title, q.title, a.title, '') AS lesson_title,\n\t\t\t\t\t\t\t        pm2.meta_value AS lesson_duration\n\t\t\t\t\t\t\t FROM {$wpdb->prefix}learnkit_curriculum c\n\t\t\t\t\t\t\t LEFT JOIN {$wpdb->posts} p    ON p.ID  = c.lesson_id AND c.lesson_type NOT IN ('quiz','assignment')\n\t\t\t\t\t\t\t LEFT JOIN {$wpdb->prefix}learnkit_quizzes q       ON q.id = c.lesson_id AND c.lesson_type = 'quiz'\n\t\t\t\t\t\t\t LEFT JOIN {$wpdb->prefix}learnkit_assignments a    ON a.id = c.lesson_id AND c.lesson_type = 'assignment'\n\t\t\t\t\t\t\t LEFT JOIN {$wpdb->postmeta} pm2 ON pm2.post_id = c.lesson_id AND pm2.meta_key = '_learnkit_duration' AND c.lesson_type NOT IN ('quiz','assignment')\n\t\t\t\t\t\t\t WHERE c.section_id IN (" . implode( ', ', array_fill( 0, count( $chunk ), '%d' ) ) . ')
							 ORDER BY c.section_id, c.sort_order ASC', $chunk ), ARRAY_A ) );
            }
        }
        // Index items by section_id
        $by_section = [];
        foreach ( $items as $item ) {
            $row = [
                'item_id'         => (int) $item['item_id'],
                'lesson_id'       => (int) $item['lesson_id'],
                'lesson_title'    => $item['lesson_title'],
                'lesson_type'     => ( $item['lesson_type'] ?: 'text' ),
                'item_key'        => learnkit_item_key( ( $item['lesson_type'] ?: 'text' ), (int) $item['lesson_id'] ),
                'duration'        => ( $item['lesson_duration'] ?: '' ),
                'sort_order'      => (int) $item['sort_order'],
                'is_free_preview' => (bool) $item['is_free_preview'],
            ];
            $row['edit_url'] = ( 'quiz' === $item['lesson_type'] ? \LearnKit\Admin\Screens::url( 'learnkit-quizzes', [
                'action'  => 'edit',
                'quiz_id' => $item['lesson_id'],
            ] ) : (( 'assignment' === $item['lesson_type'] ? admin_url( 'admin.php?page=learnkit-assignments&action=edit&assignment_id=' . $item['lesson_id'] ) : '' )) );
            $by_section[$item['section_id']][] = $row;
        }
        $tree = [];
        foreach ( $sections as $section ) {
            $tree[] = [
                'section_id' => (int) $section['id'],
                'title'      => $section['title'],
                'sort_order' => (int) $section['sort_order'],
                'items'      => $by_section[$section['id']] ?? [],
            ];
        }
        return $tree;
    }

}
