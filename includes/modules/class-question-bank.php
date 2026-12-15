<?php

/**
 * Question Bank — create and manage reusable questions.
 *
 * Questions live in learnkit_questions; they can belong to a bank,
 * be tagged by topic, and be drawn randomly into quizzes.
 *
 * Supported types:
 *   mcq, multiple_select, true_false, fill_blank, short_answer,
 *   essay, image_choice, ordering, matching, hotspot
 *
 * The `choices` column stores JSON:
 *   - mcq / multiple_select / image_choice:
 *       [{ "text": "...", "image": "url|null", "is_correct": true|false }, ...]
 *   - true_false:
 *       [{ "text": "True", "is_correct": true }, { "text": "False", "is_correct": false }]
 *   - fill_blank / short_answer:
 *       [{ "answer": "expected text" }]  (one per blank)
 *   - ordering:
 *       [{ "text": "...", "correct_position": 0 }, ...]
 *   - matching:
 *       [{ "prompt": "...", "match": "..." }, ...]
 *   - hotspot:
 *       { "image": "url", "regions": [{ "x":0,"y":0,"w":50,"h":50 }] }
 *   - essay: no choices (manual grading)
 *
 * @package LearnKit\Modules
 */
namespace LearnKit\Modules;

if ( !defined( 'ABSPATH' ) ) {
    exit;
}
class QuestionBank {
    const VALID_TYPES = [
        'mcq',
        'multiple_select',
        'true_false',
        'fill_blank',
        'image_choice',
        'hotspot'
    ];

    // -----------------------------------------------------------------------
    // Hook Registration
    // -----------------------------------------------------------------------
    public function register_hooks( \LearnKit\Core\Loader $loader ) {
        $loader->add_action( 'rest_api_init', $this, 'register_rest_routes' );
        // AJAX: CSV import — Import / Export is paid; removed from the free edition.
        if ( function_exists( 'learnkit_fs' ) ) {
        }
    }

    // -----------------------------------------------------------------------
    // Banks CRUD
    // -----------------------------------------------------------------------
    public static function create_bank( $data ) {
        global $wpdb;
        $wpdb->insert( $wpdb->prefix . 'learnkit_question_banks', [
            'name'        => sanitize_text_field( $data['name'] ?? '' ),
            'description' => sanitize_textarea_field( $data['description'] ?? '' ),
            'created_by'  => get_current_user_id(),
            'created_at'  => current_time( 'mysql' ),
        ], [
            '%s',
            '%s',
            '%d',
            '%s'
        ] );
        return (int) $wpdb->insert_id;
    }

    public static function get_bank( $bank_id ) {
        global $wpdb;
        return $wpdb->get_row( $wpdb->prepare( "SELECT b.*, COUNT(q.id) AS question_count\n\t\t\t FROM {$wpdb->prefix}learnkit_question_banks b\n\t\t\t LEFT JOIN {$wpdb->prefix}learnkit_questions q ON q.bank_id = b.id\n\t\t\t WHERE b.id = %d\n\t\t\t GROUP BY b.id", absint( $bank_id ) ) );
    }

    public static function list_banks() {
        global $wpdb;
        return $wpdb->get_results( "SELECT b.*, COUNT(q.id) AS question_count\n\t\t\t FROM {$wpdb->prefix}learnkit_question_banks b\n\t\t\t LEFT JOIN {$wpdb->prefix}learnkit_questions q ON q.bank_id = b.id\n\t\t\t GROUP BY b.id\n\t\t\t ORDER BY b.name ASC" );
    }

    public static function delete_bank( $bank_id ) {
        global $wpdb;
        // Detach questions from bank (don't delete questions)
        $wpdb->update(
            $wpdb->prefix . 'learnkit_questions',
            [
                'bank_id' => 0,
            ],
            [
                'bank_id' => absint( $bank_id ),
            ],
            ['%d'],
            ['%d']
        );
        $wpdb->delete( $wpdb->prefix . 'learnkit_question_banks', [
            'id' => absint( $bank_id ),
        ], ['%d'] );
    }

    // -----------------------------------------------------------------------
    // Questions CRUD
    // -----------------------------------------------------------------------
    /**
     * Create a question.
     *
     * @param array $data {
     *   bank_id, quiz_id, type, question_text, choices (array|null),
     *   explanation, topic_tag, difficulty (easy|medium|hard), points
     * }
     * @return int|WP_Error
     */
    public static function create( $data ) {
        global $wpdb;
        $type = sanitize_key( $data['type'] ?? 'mcq' );
        if ( !in_array( $type, self::VALID_TYPES, true ) ) {
            return new \WP_Error('invalid_type', __( 'Invalid question type.', 'learnkit' ));
        }
        $choices = null;
        if ( isset( $data['choices'] ) && is_array( $data['choices'] ) ) {
            $choices = wp_json_encode( $data['choices'] );
        } elseif ( isset( $data['choices'] ) && is_string( $data['choices'] ) ) {
            $choices = $data['choices'];
            // Already JSON
        }
        $wpdb->insert( $wpdb->prefix . 'learnkit_questions', [
            'bank_id'           => absint( $data['bank_id'] ?? 0 ),
            'quiz_id'           => absint( $data['quiz_id'] ?? 0 ),
            'type'              => $type,
            'question_text'     => wp_kses_post( $data['question_text'] ?? '' ),
            'choices'           => $choices,
            'explanation'       => sanitize_textarea_field( $data['explanation'] ?? '' ),
            'topic_tag'         => sanitize_text_field( $data['topic_tag'] ?? '' ),
            'difficulty'        => sanitize_key( $data['difficulty'] ?? 'medium' ),
            'points'            => max( 0, (float) ($data['points'] ?? 1) ),
            'is_required'       => ( isset( $data['is_required'] ) ? (int) $data['is_required'] : 0 ),
            'randomize_choices' => ( isset( $data['randomize_choices'] ) ? (int) $data['randomize_choices'] : 0 ),
            'display_points'    => ( isset( $data['display_points'] ) ? (int) $data['display_points'] : 1 ),
            'created_at'        => current_time( 'mysql' ),
        ], [
            '%d',
            '%d',
            '%s',
            '%s',
            '%s',
            '%s',
            '%s',
            '%s',
            '%f',
            '%d',
            '%d',
            '%d',
            '%s'
        ] );
        return (int) $wpdb->insert_id;
    }

    /**
     * Update a question.
     */
    public static function update( $question_id, $data ) {
        global $wpdb;
        $fields = [];
        $formats = [];
        if ( array_key_exists( 'type', $data ) ) {
            $type = sanitize_key( $data['type'] );
            if ( in_array( $type, self::VALID_TYPES, true ) ) {
                $fields['type'] = $type;
                $formats[] = '%s';
            }
        }
        if ( array_key_exists( 'question_text', $data ) ) {
            $fields['question_text'] = wp_kses_post( $data['question_text'] );
            $formats[] = '%s';
        }
        if ( array_key_exists( 'choices', $data ) ) {
            $fields['choices'] = ( is_array( $data['choices'] ) ? wp_json_encode( $data['choices'] ) : $data['choices'] );
            $formats[] = '%s';
        }
        if ( array_key_exists( 'explanation', $data ) ) {
            $fields['explanation'] = sanitize_textarea_field( $data['explanation'] );
            $formats[] = '%s';
        }
        if ( array_key_exists( 'topic_tag', $data ) ) {
            $fields['topic_tag'] = sanitize_text_field( $data['topic_tag'] );
            $formats[] = '%s';
        }
        if ( array_key_exists( 'difficulty', $data ) ) {
            $fields['difficulty'] = sanitize_key( $data['difficulty'] );
            $formats[] = '%s';
        }
        if ( array_key_exists( 'points', $data ) ) {
            $fields['points'] = max( 0, (float) $data['points'] );
            $formats[] = '%f';
        }
        if ( array_key_exists( 'bank_id', $data ) ) {
            $fields['bank_id'] = absint( $data['bank_id'] );
            $formats[] = '%d';
        }
        if ( array_key_exists( 'is_required', $data ) ) {
            $fields['is_required'] = (int) $data['is_required'];
            $formats[] = '%d';
        }
        if ( array_key_exists( 'randomize_choices', $data ) ) {
            $fields['randomize_choices'] = (int) $data['randomize_choices'];
            $formats[] = '%d';
        }
        if ( array_key_exists( 'display_points', $data ) ) {
            $fields['display_points'] = (int) $data['display_points'];
            $formats[] = '%d';
        }
        if ( empty( $fields ) ) {
            return;
        }
        $wpdb->update(
            $wpdb->prefix . 'learnkit_questions',
            $fields,
            [
                'id' => absint( $question_id ),
            ],
            $formats,
            ['%d']
        );
    }

    public static function delete( $question_id ) {
        global $wpdb;
        // Remove from any quiz associations too
        $wpdb->delete( $wpdb->prefix . 'learnkit_quiz_questions', [
            'question_id' => absint( $question_id ),
        ], ['%d'] );
        $wpdb->delete( $wpdb->prefix . 'learnkit_questions', [
            'id' => absint( $question_id ),
        ], ['%d'] );
    }

    public static function get( $question_id ) {
        global $wpdb;
        return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}learnkit_questions WHERE id = %d", absint( $question_id ) ) );
    }

    /**
     * List questions with optional filters.
     *
     * @param array $args { bank_id, quiz_id, type, topic_tag, difficulty, search, per_page, page }
     * @return array { questions: object[], total: int }
     */
    public static function list( $args = [] ) {
        global $wpdb;
        $bank_id = absint( $args['bank_id'] ?? 0 );
        $quiz_id = absint( $args['quiz_id'] ?? 0 );
        $type = sanitize_key( $args['type'] ?? '' );
        $topic_tag = sanitize_text_field( $args['topic_tag'] ?? '' );
        $difficulty = sanitize_key( $args['difficulty'] ?? '' );
        $search = sanitize_text_field( $args['search'] ?? '' );
        // Optional filters: 0 or '' switches a filter off ('0' counts as no value, as before).
        $type = ( $type ?: '' );
        $topic_tag = ( $topic_tag ?: '' );
        $difficulty = ( $difficulty ?: '' );
        $like = ( $search ? '%' . $wpdb->esc_like( $search ) . '%' : '' );
        $values = [
            $bank_id,
            $bank_id,
            $quiz_id,
            $quiz_id,
            $type,
            $type,
            $topic_tag,
            $topic_tag,
            $difficulty,
            $difficulty,
            $like,
            $like
        ];
        $per_page = ( isset( $args['per_page'] ) ? (int) $args['per_page'] : 20 );
        $page = ( isset( $args['page'] ) ? max( 1, (int) $args['page'] ) : 1 );
        $offset = ($page - 1) * $per_page;
        $total = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}learnkit_questions WHERE ( %d = 0 OR bank_id = %d ) AND ( %d = 0 OR quiz_id = %d ) AND ( %s = '' OR type = %s ) AND ( %s = '' OR topic_tag = %s ) AND ( %s = '' OR difficulty = %s ) AND ( %s = '' OR question_text LIKE %s )",
            $values[0],
            $values[1],
            $values[2],
            $values[3],
            $values[4],
            $values[5],
            $values[6],
            $values[7],
            $values[8],
            $values[9],
            $values[10],
            $values[11]
        ) );
        $questions = $wpdb->get_results( $wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}learnkit_questions WHERE ( %d = 0 OR bank_id = %d ) AND ( %d = 0 OR quiz_id = %d ) AND ( %s = '' OR type = %s ) AND ( %s = '' OR topic_tag = %s ) AND ( %s = '' OR difficulty = %s ) AND ( %s = '' OR question_text LIKE %s ) ORDER BY created_at DESC LIMIT %d OFFSET %d",
            $values[0],
            $values[1],
            $values[2],
            $values[3],
            $values[4],
            $values[5],
            $values[6],
            $values[7],
            $values[8],
            $values[9],
            $values[10],
            $values[11],
            $per_page,
            $offset
        ) );
        return [
            'questions' => $questions,
            'total'     => $total,
        ];
    }

    /**
     * Draw N random questions from a bank (used for randomized quizzes).
     *
     * @param int $bank_id
     * @param int $count
     * @param string $difficulty  Optional filter.
     * @param string $topic_tag   Optional filter.
     * @return object[]
     */
    public static function draw_random(
        $bank_id,
        $count,
        $difficulty = '',
        $topic_tag = ''
    ) {
        global $wpdb;
        $difficulty = sanitize_key( $difficulty );
        $topic_tag = sanitize_text_field( $topic_tag );
        // Optional filters: '' switches a filter off ('0' counts as no value, as before).
        $difficulty = ( $difficulty ?: '' );
        $topic_tag = ( $topic_tag ?: '' );
        return $wpdb->get_results( $wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}learnkit_questions WHERE bank_id = %d AND ( %s = '' OR difficulty = %s ) AND ( %s = '' OR topic_tag = %s ) ORDER BY RAND() LIMIT %d",
            absint( $bank_id ),
            $difficulty,
            $difficulty,
            $topic_tag,
            $topic_tag,
            absint( $count )
        ) );
    }

    // -----------------------------------------------------------------------
    // REST Routes
    // -----------------------------------------------------------------------
    public function register_rest_routes() {
        // Banks
        register_rest_route( 'learnkit/v1', '/question-banks', [[
            'methods'             => \WP_REST_Server::READABLE,
            'callback'            => [$this, 'rest_list_banks'],
            'permission_callback' => [$this, 'permission_banks'],
        ], [
            'methods'             => \WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'rest_create_bank'],
            'permission_callback' => [$this, 'permission_banks'],
        ]] );
        register_rest_route( 'learnkit/v1', '/question-banks/(?P<bank_id>\\d+)', [[
            'methods'             => \WP_REST_Server::DELETABLE,
            'callback'            => [$this, 'rest_delete_bank'],
            'permission_callback' => [$this, 'permission_bank'],
        ]] );
        // Questions
        register_rest_route( 'learnkit/v1', '/questions', [[
            'methods'             => \WP_REST_Server::READABLE,
            'callback'            => [$this, 'rest_list_questions'],
            'permission_callback' => [$this, 'permission_list_questions'],
        ], [
            'methods'             => \WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'rest_create_question'],
            'permission_callback' => [$this, 'permission_create_question'],
        ]] );
        register_rest_route( 'learnkit/v1', '/questions/(?P<question_id>\\d+)', [[
            'methods'             => \WP_REST_Server::READABLE,
            'callback'            => [$this, 'rest_get_question'],
            'permission_callback' => [$this, 'permission_question'],
        ], [
            'methods'             => \WP_REST_Server::EDITABLE,
            'callback'            => [$this, 'rest_update_question'],
            'permission_callback' => [$this, 'permission_question'],
        ], [
            'methods'             => \WP_REST_Server::DELETABLE,
            'callback'            => [$this, 'rest_delete_question'],
            'permission_callback' => [$this, 'permission_question'],
        ]] );
    }

    /**
     * Common gate: logged in, and an LMS manager (true) or an instructor who may build quizzes (null:
     * the object checks follow). Ownership always comes from the stored question or bank named by the
     * URL; IDs in the body are destinations. Handlers read every ID through the same Access methods.
     *
     * @return true|null|\WP_Error
     */
    private function permission_base() {
        if ( !is_user_logged_in() ) {
            return new \WP_Error('learnkit_rest_unauthorized', __( 'You must be logged in.', 'learnkit' ), [
                'status' => 401,
            ]);
        }
        if ( \LearnKit\Core\Access::is_lms_manager() ) {
            return true;
        }
        if ( !current_user_can( 'learnkit_manage_own_quizzes' ) && !current_user_can( 'learnkit_edit_own_courses' ) ) {
            return \LearnKit\Core\Access::deny( __( 'Insufficient permissions.', 'learnkit' ) );
        }
        return null;
    }

    /**
     * A quiz_id / bank_id the body sets (new question, or a move) must be one the user manages.
     *
     * @param \WP_REST_Request $request Request.
     * @return true|\WP_Error
     */
    private function check_destinations( \WP_REST_Request $request ) {
        $dest_quiz = \LearnKit\Core\Access::body_id( $request, 'quiz_id' );
        $dest_bank = \LearnKit\Core\Access::body_id( $request, 'bank_id' );
        if ( $dest_quiz < 0 ) {
            return \LearnKit\Core\Access::invalid_id( 'quiz_id' );
        }
        if ( $dest_bank < 0 ) {
            return \LearnKit\Core\Access::invalid_id( 'bank_id' );
        }
        $deny = __( 'Insufficient permissions.', 'learnkit' );
        if ( $dest_quiz && !\LearnKit\Core\Access::can_manage_quiz( $dest_quiz ) ) {
            return \LearnKit\Core\Access::deny( $deny );
        }
        if ( $dest_bank && !\LearnKit\Core\Access::can_manage_bank( $dest_bank ) ) {
            return \LearnKit\Core\Access::deny( $deny );
        }
        return true;
    }

    /**
     * GET / POST /question-banks: rest_list_banks() lists the user's own banks; a new bank is the user's own.
     *
     * @param \WP_REST_Request $request Request.
     * @return true|\WP_Error
     */
    public function permission_banks( \WP_REST_Request $request ) {
        $base = $this->permission_base();
        return ( null === $base ? true : $base );
    }

    /**
     * DELETE /question-banks/{bank_id}: the bank named by the URL must be the user's own.
     *
     * @param \WP_REST_Request $request Request.
     * @return true|\WP_Error
     */
    public function permission_bank( \WP_REST_Request $request ) {
        $bank_id = \LearnKit\Core\Access::url_id( $request, 'bank_id' );
        if ( !$bank_id ) {
            return \LearnKit\Core\Access::not_found();
        }
        $base = $this->permission_base();
        if ( null !== $base ) {
            return $base;
        }
        return \LearnKit\Core\Access::check( \LearnKit\Core\Access::can_manage_bank( $bank_id ), __( 'Insufficient permissions.', 'learnkit' ) );
    }

    /**
     * GET /questions?bank_id=: only within a bank the user owns (the handler filters by the same bank_id).
     *
     * @param \WP_REST_Request $request Request.
     * @return true|\WP_Error
     */
    public function permission_list_questions( \WP_REST_Request $request ) {
        $base = $this->permission_base();
        if ( null !== $base ) {
            return $base;
        }
        $bank_id = \LearnKit\Core\Access::req_id( $request, 'bank_id' );
        if ( $bank_id < 0 ) {
            return \LearnKit\Core\Access::invalid_id( 'bank_id' );
        }
        return \LearnKit\Core\Access::check( $bank_id > 0 && \LearnKit\Core\Access::can_manage_bank( $bank_id ), __( 'Insufficient permissions.', 'learnkit' ) );
    }

    /**
     * POST /questions: the new question goes into a quiz or bank (from the body) the user owns.
     *
     * @param \WP_REST_Request $request Request.
     * @return true|\WP_Error
     */
    public function permission_create_question( \WP_REST_Request $request ) {
        $base = $this->permission_base();
        if ( null !== $base ) {
            return $base;
        }
        if ( !\LearnKit\Core\Access::body_id( $request, 'quiz_id' ) && !\LearnKit\Core\Access::body_id( $request, 'bank_id' ) ) {
            return \LearnKit\Core\Access::deny( __( 'Insufficient permissions.', 'learnkit' ) );
        }
        return $this->check_destinations( $request );
    }

    /**
     * GET / PUT / PATCH / DELETE /questions/{question_id}: the question named by the URL must be one the
     * user manages; a quiz_id / bank_id the body sets must be one too.
     *
     * @param \WP_REST_Request $request Request.
     * @return true|\WP_Error
     */
    public function permission_question( \WP_REST_Request $request ) {
        $question_id = \LearnKit\Core\Access::url_id( $request, 'question_id' );
        if ( !$question_id ) {
            return \LearnKit\Core\Access::not_found( __( 'Question not found.', 'learnkit' ) );
        }
        $base = $this->permission_base();
        if ( null !== $base ) {
            return $base;
        }
        if ( !self::get( $question_id ) ) {
            return \LearnKit\Core\Access::not_found( __( 'Question not found.', 'learnkit' ) );
        }
        if ( !\LearnKit\Core\Access::can_manage_question( $question_id ) ) {
            return \LearnKit\Core\Access::deny( __( 'Insufficient permissions.', 'learnkit' ) );
        }
        return ( 'GET' === $request->get_method() ? true : $this->check_destinations( $request ) );
    }

    public function rest_list_banks( \WP_REST_Request $request ) {
        $banks = self::list_banks();
        if ( !\LearnKit\Core\Access::is_lms_manager() && is_array( $banks ) ) {
            $me = get_current_user_id();
            $banks = array_values( array_filter( $banks, static fn( $b ) => (int) (( is_object( $b ) ? $b->created_by : $b['created_by'] ?? 0 )) === $me ) );
        }
        return rest_ensure_response( $banks );
    }

    public function rest_create_bank( \WP_REST_Request $request ) {
        return rest_ensure_response( [
            'id' => self::create_bank( \LearnKit\Core\Access::body( $request ) ),
        ] );
    }

    public function rest_delete_bank( \WP_REST_Request $request ) {
        self::delete_bank( \LearnKit\Core\Access::url_id( $request, 'bank_id' ) );
        return rest_ensure_response( [
            'deleted' => true,
        ] );
    }

    public function rest_list_questions( \WP_REST_Request $request ) {
        return rest_ensure_response( self::list( [
            'bank_id'    => max( 0, \LearnKit\Core\Access::req_id( $request, 'bank_id' ) ),
            'type'       => $request->get_param( 'type' ),
            'topic_tag'  => $request->get_param( 'topic_tag' ),
            'difficulty' => $request->get_param( 'difficulty' ),
            'search'     => $request->get_param( 'search' ),
            'per_page'   => (int) (( $request->get_param( 'per_page' ) ?: 20 )),
            'page'       => (int) (( $request->get_param( 'page' ) ?: 1 )),
        ] ) );
    }

    public function rest_create_question( \WP_REST_Request $request ) {
        $result = self::create( \LearnKit\Core\Access::body( $request ) );
        if ( is_wp_error( $result ) ) {
            return $result;
        }
        return rest_ensure_response( self::get( $result ) );
    }

    public function rest_get_question( \WP_REST_Request $request ) {
        $q = self::get( \LearnKit\Core\Access::url_id( $request, 'question_id' ) );
        return ( $q ? rest_ensure_response( $q ) : new \WP_Error('not_found', __( 'Question not found.', 'learnkit' ), [
            'status' => 404,
        ]) );
    }

    public function rest_update_question( \WP_REST_Request $request ) {
        $id = \LearnKit\Core\Access::url_id( $request, 'question_id' );
        self::update( $id, \LearnKit\Core\Access::body( $request ) );
        return rest_ensure_response( self::get( $id ) );
    }

    public function rest_delete_question( \WP_REST_Request $request ) {
        self::delete( \LearnKit\Core\Access::url_id( $request, 'question_id' ) );
        return rest_ensure_response( [
            'deleted' => true,
        ] );
    }

}
