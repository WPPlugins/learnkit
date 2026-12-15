<?php

/**
 * Course Manager — meta registration, saving, REST endpoints, admin columns.
 *
 * @package LearnKit\Modules
 */
namespace LearnKit\Modules;

if ( !defined( 'ABSPATH' ) ) {
    exit;
}
class CourseManager {
    /**
     * All course meta fields with their sanitizer and default.
     */
    const META_FIELDS = [
        'price'                   => [
            'sanitize' => 'floatval',
            'default'  => 0,
        ],
        'sale_price'              => [
            'sanitize' => 'floatval',
            'default'  => '',
        ],
        'sale_start_date'         => [
            'sanitize' => 'sanitize_text_field',
            'default'  => '',
        ],
        'sale_end_date'           => [
            'sanitize' => 'sanitize_text_field',
            'default'  => '',
        ],
        'course_start_date'       => [
            'sanitize' => 'sanitize_text_field',
            'default'  => '',
        ],
        'enrollment_before_start' => [
            'sanitize' => 'absint',
            'default'  => 0,
        ],
        'pricing_type'            => [
            'sanitize' => 'sanitize_text_field',
            'default'  => 'free',
        ],
        'level'                   => [
            'sanitize' => 'sanitize_text_field',
            'default'  => 'all',
        ],
        'language'                => [
            'sanitize' => 'sanitize_text_field',
            'default'  => 'en',
        ],
        'duration'                => [
            'sanitize' => 'sanitize_text_field',
            'default'  => '',
        ],
        'max_students'            => [
            'sanitize' => 'absint',
            'default'  => 0,
        ],
        'requirements'            => [
            'sanitize' => 'sanitize_textarea_field',
            'default'  => '',
        ],
        'outcomes'                => [
            'sanitize' => 'sanitize_textarea_field',
            'default'  => '',
        ],
        'thumbnail_id'            => [
            'sanitize' => 'absint',
            'default'  => 0,
        ],
        'trailer_url'             => [
            'sanitize' => 'LearnKit\\Modules\\MediaEmbed::sanitize_meta',
            'default'  => '',
        ],
        'trailer_type'            => [
            'sanitize' => 'sanitize_text_field',
            'default'  => 'youtube',
        ],
        'access_mode'             => [
            'sanitize' => 'sanitize_text_field',
            'default'  => 'open',
        ],
        'access_expiry_days'      => [
            'sanitize' => 'absint',
            'default'  => 0,
        ],
        'sequential'              => [
            'sanitize' => 'absint',
            'default'  => 0,
        ],
        'completion_mode'         => [
            'sanitize' => 'sanitize_text_field',
            'default'  => 'all_lessons',
        ],
        'passing_grade'           => [
            'sanitize' => 'absint',
            'default'  => 80,
        ],
        'enable_qa'               => [
            'sanitize' => 'absint',
            'default'  => 1,
        ],
        'enable_reviews'          => [
            'sanitize' => 'absint',
            'default'  => 1,
        ],
        'enable_announcements'    => [
            'sanitize' => 'absint',
            'default'  => 1,
        ],
        'disable_review'          => [
            'sanitize' => 'absint',
            'default'  => 0,
        ],
        'is_featured'             => [
            'sanitize' => 'absint',
            'default'  => 0,
        ],
        'target_audience'         => [
            'sanitize' => 'sanitize_textarea_field',
            'default'  => '',
        ],
        'materials'               => [
            'sanitize' => 'sanitize_textarea_field',
            'default'  => '',
        ],
        'price_type'              => [
            'sanitize' => 'sanitize_text_field',
            'default'  => 'free',
        ],
        'intro_source'            => [
            'sanitize' => 'sanitize_text_field',
            'default'  => '',
        ],
        'intro_url'               => [
            'sanitize' => 'LearnKit\\Modules\\MediaEmbed::sanitize_meta',
            'default'  => '',
        ],
        'duration_hrs'            => [
            'sanitize' => 'absint',
            'default'  => 0,
        ],
        'duration_mins'           => [
            'sanitize' => 'absint',
            'default'  => 0,
        ],
        'duration_secs'           => [
            'sanitize' => 'absint',
            'default'  => 0,
        ],
        'intro_text'              => [
            'sanitize' => 'wp_kses_post',
            'default'  => '',
        ],
        'fake_students'           => [
            'sanitize' => 'absint',
            'default'  => 0,
        ],
    ];

    /**
     * META_FIELDS plus the course meta of paid features (Content Drip, Certificates,
     * Refund Manager, Physical Institute delivery mode).
     */
    public static function meta_fields() : array {
        $fields = self::META_FIELDS;
        return $fields;
    }

    public function register_hooks( $loader ) {
        // Meta boxes
        $loader->add_action( 'add_meta_boxes', $this, 'add_meta_boxes' );
        $loader->add_action(
            'save_post_learnkit_course',
            $this,
            'save_meta',
            10,
            2
        );
        // REST
        $loader->add_action( 'rest_api_init', $this, 'register_rest_routes' );
        // Admin columns
        $loader->add_filter( 'manage_learnkit_course_posts_columns', $this, 'admin_columns' );
        $loader->add_action(
            'manage_learnkit_course_posts_custom_column',
            $this,
            'admin_column_content',
            10,
            2
        );
        // Register meta for REST
        $loader->add_action( 'init', $this, 'register_meta' );
        $loader->add_filter(
            'rest_pre_insert_learnkit_course',
            $this,
            'validate_rest_media',
            10,
            2
        );
        $loader->add_filter(
            'rest_prepare_learnkit_course',
            $this,
            'protect_rest_course',
            10,
            2
        );
        // Frontend template redirect
        $loader->add_filter( 'template_include', $this, 'template_include' );
        // Course archive / single query
        $loader->add_action( 'pre_get_posts', $this, 'pre_get_posts' );
        // Shortcodes
        $loader->add_action( 'init', $this, 'register_shortcodes' );
        // Course listing filters: public query vars (legacy names mapped on the listing pages).
        // Late, so legacy names another plugin registers are seen as theirs and never unset.
        $loader->add_filter(
            'query_vars',
            $this,
            'register_listing_query_vars',
            99
        );
        $loader->add_filter( 'request', $this, 'map_legacy_listing_vars' );
    }

    /** Old listing parameter => public query var that replaced it. */
    const LISTING_LEGACY_VARS = [
        'cat'   => 'learnkit_cat',
        'level' => 'learnkit_level',
        'price' => 'learnkit_price',
        'pmax'  => 'learnkit_pmax',
        'sort'  => 'learnkit_sort',
        'view'  => 'learnkit_view',
        'pg'    => 'learnkit_page',
    ];

    /** @var string[] Legacy names this class added to the public query vars (not registered by core or another plugin). */
    private static $own_legacy_vars = [];

    /**
     * Public query vars of the course listing (archive and [learnkit_courses]):
     * learnkit_cat, learnkit_level (both may be arrays), learnkit_price, learnkit_pmax,
     * learnkit_sort, learnkit_view, learnkit_page, plus the legacy names they replace.
     *
     * @param string[] $vars Public query vars.
     * @return string[]
     */
    public function register_listing_query_vars( $vars ) {
        $vars = (array) $vars;
        foreach ( self::LISTING_LEGACY_VARS as $old => $new ) {
            if ( !in_array( $old, $vars, true ) ) {
                $vars[] = $old;
                self::$own_legacy_vars[] = $old;
            }
            $vars[] = $new;
        }
        return $vars;
    }

    /**
     * Listing links made before the rename (?cat=…&level=…&sort=…&pg=…) keep working on the course
     * archive and the configured courses page: the old names are moved to the new ones. On every
     * other request the old names are left as they would be without this class.
     *
     * @param array $query_vars Parsed query vars.
     * @return array
     */
    public function map_legacy_listing_vars( $query_vars ) {
        $query_vars = (array) $query_vars;
        if ( !array_intersect_key( $query_vars, self::LISTING_LEGACY_VARS ) ) {
            return $query_vars;
        }
        $is_archive = isset( $query_vars['post_type'] ) && 'learnkit_course' === $query_vars['post_type'] && empty( $query_vars['name'] ) && empty( $query_vars['learnkit_course'] ) && empty( $query_vars['p'] );
        $own = array_merge( array_keys( self::LISTING_LEGACY_VARS ), array_values( self::LISTING_LEGACY_VARS ) );
        if ( !$is_archive && !self::request_is_page( $query_vars, (int) learnkit_get_option( 'learnkit_courses_page_id' ), $own ) ) {
            foreach ( self::$own_legacy_vars as $old ) {
                unset($query_vars[$old]);
            }
            return $query_vars;
        }
        foreach ( self::LISTING_LEGACY_VARS as $old => $new ) {
            if ( isset( $query_vars[$old] ) ) {
                if ( !isset( $query_vars[$new] ) ) {
                    $query_vars[$new] = $query_vars[$old];
                }
                unset($query_vars[$old]);
            }
        }
        return $query_vars;
    }

    /**
     * Whether parsed query vars (in a `request` filter) address a given page: by page_id,
     * by pagename, or as the static front page (no routing var besides $extra).
     *
     * @param array    $query_vars Parsed query vars.
     * @param int      $page_id    Page ID.
     * @param string[] $extra      Non-routing vars the caller adds (ignored for the front-page test).
     * @return bool
     */
    public static function request_is_page( array $query_vars, int $page_id, array $extra = [] ) : bool {
        if ( $page_id <= 0 ) {
            return false;
        }
        if ( !empty( $query_vars['page_id'] ) ) {
            return (int) $query_vars['page_id'] === $page_id;
        }
        if ( !empty( $query_vars['pagename'] ) && is_string( $query_vars['pagename'] ) ) {
            $uri = (string) get_page_uri( $page_id );
            $name = trim( $query_vars['pagename'], '/' );
            return '' !== $uri && ($name === $uri || $name === urldecode( $uri ));
        }
        if ( 'page' !== get_option( 'show_on_front' ) || (int) get_option( 'page_on_front' ) !== $page_id ) {
            return false;
        }
        $routing = array_diff( array_keys( $query_vars ), array_merge( $extra, [
            'paged',
            'page',
            'cpage',
            'preview',
            'pagename'
        ] ) );
        return !$routing;
    }

    /**
     * Core REST (wp/v2/learnkit_course): a course whose content the viewer may not see (course password
     * not satisfied and not enrolled / not a manager) is returned with content, excerpt and meta emptied
     * and marked protected — the same public summary the LearnKit course route gives.
     *
     * @param \WP_REST_Response $response Response.
     * @param \WP_Post          $post     Course.
     * @return \WP_REST_Response
     */
    public function protect_rest_course( $response, $post ) {
        if ( current_user_can( 'edit_post', $post->ID ) || \LearnKit\Core\Access::can_view_course_content( (int) $post->ID ) ) {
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

    /** Set when a course save refused a media URL (the admin redirect then shows the error). */
    private static $media_rejected = false;

    /**
     * Whether the last course save in this request refused a media URL.
     */
    public static function media_rejected() : bool {
        return self::$media_rejected;
    }

    /**
     * REST create/update of a course (wp/v2): refuse unsupported intro/trailer media URLs before anything is written.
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
        foreach ( MediaEmbed::COURSE_URL_KEYS as $key ) {
            if ( isset( $meta['_learnkit_' . $key] ) && is_wp_error( MediaEmbed::validate_input( $meta['_learnkit_' . $key] ) ) ) {
                return new \WP_Error('learnkit_media_unsupported', MediaEmbed::error_message(), [
                    'status' => 400,
                    'field'  => '_learnkit_' . $key,
                ]);
            }
        }
        return $prepared;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // META REGISTRATION
    // ─────────────────────────────────────────────────────────────────────────
    public function register_meta() {
        foreach ( self::meta_fields() as $key => $config ) {
            register_post_meta( 'learnkit_course', '_learnkit_' . $key, [
                'show_in_rest'  => true,
                'single'        => true,
                'type'          => 'string',
                'default'       => (string) $config['default'],
                'auth_callback' => function () {
                    return current_user_can( 'edit_posts' );
                },
            ] + (( in_array( $key, MediaEmbed::COURSE_URL_KEYS, true ) ? [
                'sanitize_callback' => $config['sanitize'],
            ] : [] )) );
        }
        // Prerequisites is an array
        register_post_meta( 'learnkit_course', '_learnkit_prerequisites', [
            'show_in_rest' => [
                'schema' => [
                    'type'  => 'array',
                    'items' => [
                        'type' => 'integer',
                    ],
                ],
            ],
            'single'       => true,
            'type'         => 'array',
            'default'      => [],
        ] );
    }

    // ─────────────────────────────────────────────────────────────────────────
    // META BOXES
    // ─────────────────────────────────────────────────────────────────────────
    public function add_meta_boxes() {
        // We use a custom admin page instead of native WP post editor,
        // so no meta boxes needed here — saved via admin page form action.
    }

    // ─────────────────────────────────────────────────────────────────────────
    // SAVE META (from custom course edit page form)
    // ─────────────────────────────────────────────────────────────────────────
    public function save_meta( $post_id, $post ) {
        if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
            return;
        }
        if ( !\LearnKit\Core\Access::can_manage_course( (int) $post_id ) ) {
            return;
        }
        // The fields come only from the LearnKit course form: verify its nonce
        // (a new course's form is signed for course 0).
        if ( !isset( $_POST['learnkit_course_nonce'] ) ) {
            return;
        }
        if ( !wp_verify_nonce( sanitize_key( wp_unslash( $_POST['learnkit_course_nonce'] ) ), 'learnkit_save_course_' . $post_id ) && !wp_verify_nonce( sanitize_key( wp_unslash( $_POST['learnkit_course_nonce'] ) ), 'learnkit_save_course_0' ) ) {
            return;
        }
        // Enforce sale price < regular price BEFORE saving meta.
        if ( isset( $_POST['learnkit_sale_price'], $_POST['learnkit_price'] ) ) {
            $_reg = (float) $_POST['learnkit_price'];
            $_sale = (float) $_POST['learnkit_sale_price'];
            if ( $_sale > 0 && $_reg > 0 && $_sale >= $_reg ) {
                $_POST['learnkit_sale_price'] = '';
                $_POST['learnkit_sale_start_date'] = '';
                $_POST['learnkit_sale_end_date'] = '';
            }
        }
        foreach ( self::meta_fields() as $key => $config ) {
            $raw_key = 'learnkit_' . $key;
            if ( !isset( $_POST[$raw_key] ) ) {
                continue;
            }
            if ( in_array( $key, MediaEmbed::COURSE_URL_KEYS, true ) ) {
                // A refused media URL keeps the stored value; the other fields still save and the form shows the error.
                // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- validated by MediaEmbed::validate_input().
                $value = MediaEmbed::validate_input( wp_unslash( $_POST[$raw_key] ) );
                if ( is_wp_error( $value ) ) {
                    self::$media_rejected = true;
                    continue;
                }
                update_post_meta( $post_id, '_learnkit_' . $key, $value );
                continue;
            }
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized on the next line by the callback registered for this field.
            $raw_value = wp_unslash( $_POST[$raw_key] );
            $value = call_user_func( $config['sanitize'], $raw_value );
            update_post_meta( $post_id, '_learnkit_' . $key, $value );
        }
        // Prerequisites (array of IDs)
        $prereqs = [];
        if ( isset( $_POST['learnkit_prerequisites'] ) && is_array( $_POST['learnkit_prerequisites'] ) ) {
            $prereqs = array_map( 'absint', $_POST['learnkit_prerequisites'] );
            $prereqs = array_filter( $prereqs );
        }
        update_post_meta( $post_id, '_learnkit_prerequisites', $prereqs );
    }

    /**
     * Save course from our custom admin form (AJAX or page submit).
     * Called from the course edit admin page.
     */
    public static function save_from_request( $post_id ) {
        check_admin_referer( 'learnkit_save_course_' . $post_id, 'learnkit_course_nonce' );
        if ( !current_user_can( 'learnkit_edit_own_courses' ) || !\LearnKit\Core\Access::can_manage_course( (int) $post_id ) ) {
            wp_die( esc_html__( 'Permission denied.', 'learnkit' ) );
        }
        // Update post title / content
        $post_data = [
            'ID'           => $post_id,
            'post_title'   => sanitize_text_field( wp_unslash( $_POST['post_title'] ?? '' ) ),
            'post_content' => wp_kses_post( wp_unslash( $_POST['post_content'] ?? '' ) ),
            'post_excerpt' => sanitize_textarea_field( wp_unslash( $_POST['post_excerpt'] ?? '' ) ),
            'post_status'  => sanitize_key( $_POST['post_status'] ?? 'draft' ),
        ];
        // Remove filters that might interfere
        remove_action( 'save_post_learnkit_course', [new self(), 'save_meta'], 10 );
        wp_update_post( $post_data );
        // Save all meta
        foreach ( self::meta_fields() as $key => $config ) {
            $raw_key = 'learnkit_' . $key;
            if ( isset( $_POST[$raw_key] ) ) {
                // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized on the next line by the callback registered for this field.
                $raw_value = wp_unslash( $_POST[$raw_key] );
                $value = call_user_func( $config['sanitize'], $raw_value );
                update_post_meta( $post_id, '_learnkit_' . $key, $value );
            }
        }
        // Taxonomies
        if ( isset( $_POST['learnkit_course_cat'] ) ) {
            wp_set_post_terms( $post_id, array_map( 'absint', (array) $_POST['learnkit_course_cat'] ), 'learnkit_course_cat' );
        }
        if ( isset( $_POST['learnkit_course_tag'] ) ) {
            wp_set_post_terms( $post_id, array_map( 'trim', explode( ',', sanitize_text_field( wp_unslash( $_POST['learnkit_course_tag'] ) ) ) ), 'learnkit_course_tag' );
        }
        if ( isset( $_POST['learnkit_difficulty'] ) ) {
            wp_set_post_terms( $post_id, [sanitize_text_field( wp_unslash( $_POST['learnkit_difficulty'] ) )], 'learnkit_difficulty' );
        }
        // Prerequisites
        $prereqs = [];
        if ( isset( $_POST['learnkit_prerequisites'] ) && is_array( $_POST['learnkit_prerequisites'] ) ) {
            $prereqs = array_filter( array_map( 'absint', $_POST['learnkit_prerequisites'] ) );
        }
        update_post_meta( $post_id, '_learnkit_prerequisites', array_values( $prereqs ) );
        /**
         * Fires after a course is saved from the custom edit form (nonce +
         * caps already verified above). Add-ons persist their own course meta
         * here — e.g. the WooCommerce product link.
         */
        do_action( 'learnkit_course_saved', $post_id );
    }

    /**
     * Create a new course and return its ID.
     */
    public static function create_course() {
        check_admin_referer( 'learnkit_create_course', 'learnkit_course_nonce' );
        if ( !current_user_can( 'learnkit_create_courses' ) ) {
            wp_die( esc_html__( 'Permission denied.', 'learnkit' ) );
        }
        $post_id = wp_insert_post( [
            'post_type'   => 'learnkit_course',
            'post_title'  => sanitize_text_field( wp_unslash( $_POST['post_title'] ?? __( 'New Course', 'learnkit' ) ) ),
            'post_status' => sanitize_key( $_POST['post_status'] ?? 'publish' ),
            'post_author' => get_current_user_id(),
        ] );
        return ( is_wp_error( $post_id ) ? false : $post_id );
    }

    // ─────────────────────────────────────────────────────────────────────────
    // REST API
    // ─────────────────────────────────────────────────────────────────────────
    public function register_rest_routes() {
        // Public by design: the course catalogue (published courses only, public fields).
        register_rest_route( \LearnKit\Core\RestAPI::NAMESPACE, '/courses', [[
            'methods'             => \WP_REST_Server::READABLE,
            'callback'            => [$this, 'rest_get_courses'],
            'permission_callback' => '__return_true',
            'args'                => [
                'page'     => [
                    'default'           => 1,
                    'sanitize_callback' => 'absint',
                ],
                'per_page' => [
                    'default'           => 12,
                    'sanitize_callback' => 'absint',
                ],
                'category' => [
                    'default'           => '',
                    'sanitize_callback' => 'sanitize_text_field',
                ],
                'search'   => [
                    'default'           => '',
                    'sanitize_callback' => 'sanitize_text_field',
                ],
                'level'    => [
                    'default'           => '',
                    'sanitize_callback' => 'sanitize_text_field',
                ],
                'orderby'  => [
                    'default'           => 'date',
                    'sanitize_callback' => 'sanitize_text_field',
                ],
            ],
        ]] );
        // Public by design: a published course's public summary for everyone. The full course
        // (description, curriculum, instructor) only when Access::can_view_course_content() allows
        // it (course password satisfied, enrolled, or a course manager); drafts and private courses
        // are 404 except for their managers.
        register_rest_route( \LearnKit\Core\RestAPI::NAMESPACE, '/courses/(?P<id>[\\d]+)', [[
            'methods'             => \WP_REST_Server::READABLE,
            'callback'            => [$this, 'rest_get_course'],
            'permission_callback' => '__return_true',
            'args'                => [
                'id' => [
                    'validate_callback' => fn( $v ) => is_numeric( $v ),
                ],
            ],
        ]] );
    }

    public function rest_get_courses( $request ) {
        $args = [
            'post_type'      => 'learnkit_course',
            'post_status'    => 'publish',
            'posts_per_page' => min( $request['per_page'], 48 ),
            'paged'          => $request['page'],
            's'              => $request['search'],
        ];
        if ( $request['category'] ) {
            $args['tax_query'] = [[
                'taxonomy' => 'learnkit_course_cat',
                'field'    => 'slug',
                'terms'    => $request['category'],
            ]];
        }
        $allowed_orderby = ['date', 'title', 'menu_order'];
        $args['orderby'] = ( in_array( $request['orderby'], $allowed_orderby, true ) ? $request['orderby'] : 'date' );
        $args['order'] = ( 'date' === $args['orderby'] ? 'DESC' : 'ASC' );
        $query = new \WP_Query($args);
        $courses = [];
        foreach ( $query->posts as $post ) {
            $courses[] = $this->format_course( $post );
        }
        return \LearnKit\Core\RestAPI::success( [
            'courses'     => $courses,
            'total'       => $query->found_posts,
            'total_pages' => $query->max_num_pages,
        ] );
    }

    public function rest_get_course( $request ) {
        $post = get_post( \LearnKit\Core\Access::url_id( $request, 'id' ) );
        if ( !$post || 'learnkit_course' !== $post->post_type ) {
            return \LearnKit\Core\RestAPI::error( 'not_found', __( 'Course not found.', 'learnkit' ), 404 );
        }
        if ( !\LearnKit\Core\Access::can_view_course( $post->ID ) ) {
            return \LearnKit\Core\RestAPI::error( 'not_found', __( 'Course not found.', 'learnkit' ), 404 );
        }
        if ( !\LearnKit\Core\Access::can_view_course_content( $post->ID ) ) {
            // Password-protected and the viewer has no access: the public summary only.
            $summary = $this->format_course( $post );
            return \LearnKit\Core\RestAPI::success( [
                'id'                => $summary['id'],
                'title'             => $summary['title'],
                'url'               => $summary['url'],
                'excerpt'           => $summary['excerpt'],
                'thumbnail'         => $summary['thumbnail'],
                'price'             => $summary['price'],
                'sale_price'        => $summary['sale_price'],
                'rating'            => $summary['rating'],
                'password_required' => true,
            ] );
        }
        $data = $this->format_course( $post, true );
        if ( !\LearnKit\Core\Access::can_manage_course( $post->ID ) ) {
            // Visitors see published lessons only.
            foreach ( $data['curriculum'] as $i => $section ) {
                $data['curriculum'][$i]['lessons'] = array_values( array_filter( $section['lessons'], [self::class, 'is_published_item'] ) );
            }
        }
        return \LearnKit\Core\RestAPI::success( $data );
    }

    private function format_course( $post, $full = false ) {
        $id = $post->ID;
        $meta = [];
        foreach ( array_keys( self::meta_fields() ) as $key ) {
            $meta[$key] = get_post_meta( $id, '_learnkit_' . $key, true );
        }
        $data = [
            'id'           => $id,
            'title'        => $post->post_title,
            'excerpt'      => get_the_excerpt( $post ),
            'slug'         => $post->post_name,
            'url'          => get_permalink( $id ),
            'thumbnail'    => get_the_post_thumbnail_url( $id, 'medium_large' ),
            'price'        => (float) ($meta['price'] ?? 0),
            'sale_price'   => ( $meta['sale_price'] !== '' ? (float) $meta['sale_price'] : null ),
            'pricing_type' => $meta['pricing_type'] ?? 'free',
            'level'        => $meta['level'] ?? 'all',
            'language'     => $meta['language'] ?? '',
            'duration'     => $meta['duration'] ?? '',
            'rating'       => ( \LearnKit\Core\Access::course_password_blocks( (int) $id ) ? null : self::get_rating( $id ) ),
            'enrolled'     => ( (int) get_post_meta( $id, '_learnkit_fake_students', true ) ?: self::get_enrollment_count( $id ) ),
            'categories'   => wp_get_post_terms( $id, 'learnkit_course_cat', [
                'fields' => 'names',
            ] ),
        ];
        if ( $full ) {
            global $wpdb;
            $data['content'] = $post->post_content;
            $data['outcomes'] = $meta['outcomes'] ?? '';
            $data['requirements'] = $meta['requirements'] ?? '';
            $data['sequential'] = (bool) ($meta['sequential'] ?? 0);
            $data['curriculum'] = self::get_curriculum( $id );
            $data['instructor'] = self::get_instructor_data( $post->post_author );
        }
        return $data;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // STATIC HELPERS
    // ─────────────────────────────────────────────────────────────────────────
    public static function get_rating( $course_id ) {
        global $wpdb;
        $row = $wpdb->get_row( $wpdb->prepare( "SELECT AVG(rating) AS avg, COUNT(*) AS total FROM {$wpdb->prefix}learnkit_reviews WHERE course_id = %d AND status = 'approved'", $course_id ) );
        return [
            'average' => round( (float) $row->avg, 1 ),
            'count'   => (int) $row->total,
        ];
    }

    /**
     * Whether a curriculum item of get_curriculum() is published: quizzes ('published') and assignments
     * ('publish') by their own table's status, lessons by their post status.
     *
     * @param array $item Item with id and (optional) type.
     */
    public static function is_published_item( $item ) : bool {
        $id = (int) ($item['id'] ?? 0);
        $type = (string) ($item['type'] ?? '');
        if ( 'quiz' === $type ) {
            $row = \LearnKit\Modules\QuizManager::get( $id );
            return $row && in_array( $row->status, ['published', 'publish'], true );
        }
        if ( 'assignment' === $type ) {
            $row = \LearnKit\Modules\AssignmentManager::get( $id );
            return $row && 'publish' === $row->status;
        }
        return 'publish' === get_post_status( $id );
    }

    public static function get_enrollment_count( $course_id ) {
        global $wpdb;
        return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}learnkit_enrollments WHERE course_id = %d AND status = 'active'", $course_id ) );
    }

    public static function get_curriculum( $course_id ) {
        global $wpdb;
        $sections = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}learnkit_sections WHERE course_id = %d ORDER BY sort_order ASC", $course_id ) );
        $curriculum = [];
        foreach ( $sections as $section ) {
            // Lessons are posts; quizzes and assignments are rows of their own tables (never joined to wp_posts).
            $lessons = $wpdb->get_results( $wpdb->prepare( "SELECT c.*, COALESCE( p.post_title, q.title, a.title ) AS post_title,\n\t\t\t\t\tpm.meta_value AS post_lesson_type,\n\t\t\t\t\tpm2.meta_value AS duration\n\t\t\t\tFROM {$wpdb->prefix}learnkit_curriculum c\n\t\t\t\tLEFT JOIN {$wpdb->posts} p ON p.ID = c.lesson_id AND c.lesson_type NOT IN ( 'quiz', 'assignment' )\n\t\t\t\tLEFT JOIN {$wpdb->prefix}learnkit_quizzes q ON q.id = c.lesson_id AND c.lesson_type = 'quiz'\n\t\t\t\tLEFT JOIN {$wpdb->prefix}learnkit_assignments a ON a.id = c.lesson_id AND c.lesson_type = 'assignment'\n\t\t\t\tLEFT JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = '_learnkit_type'\n\t\t\t\tLEFT JOIN {$wpdb->postmeta} pm2 ON pm2.post_id = p.ID AND pm2.meta_key = '_learnkit_duration'\n\t\t\t\tWHERE c.course_id = %d AND c.section_id = %d AND ( p.ID IS NOT NULL OR q.id IS NOT NULL OR a.id IS NOT NULL )\n\t\t\t\tORDER BY c.sort_order ASC", $course_id, $section->id ) );
            $items = [];
            foreach ( $lessons as $l ) {
                $item = [
                    'id'         => (int) $l->lesson_id,
                    'title'      => $l->post_title,
                    'type'       => ( in_array( $l->lesson_type, ['quiz', 'assignment'], true ) ? $l->lesson_type : (( $l->post_lesson_type ?: 'text' )) ),
                    'duration'   => ( $l->duration ?: '' ),
                    'is_free'    => (bool) $l->is_free_preview,
                    'sort_order' => (int) $l->sort_order,
                ];
                $items[] = $item;
            }
            $curriculum[] = [
                'id'      => (int) $section->id,
                'title'   => $section->title,
                'lessons' => $items,
            ];
        }
        // Lessons without a section
        $loose = $wpdb->get_results( $wpdb->prepare( "SELECT c.*, COALESCE( p.post_title, q.title, a.title ) AS post_title FROM {$wpdb->prefix}learnkit_curriculum c\n\t\t\tLEFT JOIN {$wpdb->posts} p ON p.ID = c.lesson_id AND c.lesson_type NOT IN ( 'quiz', 'assignment' )\n\t\t\tLEFT JOIN {$wpdb->prefix}learnkit_quizzes q ON q.id = c.lesson_id AND c.lesson_type = 'quiz'\n\t\t\tLEFT JOIN {$wpdb->prefix}learnkit_assignments a ON a.id = c.lesson_id AND c.lesson_type = 'assignment'\n\t\t\tWHERE c.course_id = %d AND c.section_id = 0 AND ( p.ID IS NOT NULL OR q.id IS NOT NULL OR a.id IS NOT NULL )\n\t\t\tORDER BY c.sort_order ASC", $course_id ) );
        if ( $loose ) {
            array_unshift( $curriculum, [
                'id'      => 0,
                'title'   => __( 'Introduction', 'learnkit' ),
                'lessons' => array_map( fn( $l ) => [
                    'id'    => (int) $l->lesson_id,
                    'title' => $l->post_title,
                    'type'  => ( in_array( $l->lesson_type, ['quiz', 'assignment'], true ) ? $l->lesson_type : 'text' ),
                ], $loose ),
            ] );
        }
        return $curriculum;
    }

    /**
     * Whether a course is open to the public: an existing, published LearnKit
     * course without a password.
     *
     * @param int $course_id
     * @return bool
     */
    public static function is_public_course( $course_id ) {
        $post = get_post( (int) $course_id );
        return $post && 'learnkit_course' === $post->post_type && 'publish' === $post->post_status && '' === $post->post_password;
    }

    /**
     * Whether a course is free, by the same rule the course page uses to show
     * the free-enrollment button.
     *
     * @param int $course_id
     * @return bool
     */
    public static function is_free_course( $course_id ) {
        return 'free' === (( get_post_meta( (int) $course_id, '_learnkit_price_type', true ) ?: 'free' ));
    }

    public static function get_instructor_data( $user_id ) {
        $user = get_userdata( $user_id );
        if ( !$user ) {
            return null;
        }
        return [
            'id'     => $user_id,
            'name'   => $user->display_name,
            'avatar' => get_avatar_url( $user_id, [
                'size' => 80,
            ] ),
            'bio'    => get_user_meta( $user_id, 'description', true ),
        ];
    }

    // ─────────────────────────────────────────────────────────────────────────
    // ADMIN COLUMNS
    // ─────────────────────────────────────────────────────────────────────────
    public function admin_columns( $columns ) {
        return [
            'cb'       => $columns['cb'],
            'title'    => __( 'Course', 'learnkit' ),
            'price'    => __( 'Price', 'learnkit' ),
            'enrolled' => __( 'Enrolled', 'learnkit' ),
            'rating'   => __( 'Rating', 'learnkit' ),
            'status'   => __( 'Status', 'learnkit' ),
            'date'     => __( 'Date', 'learnkit' ),
        ];
    }

    public function admin_column_content( $column, $post_id ) {
        switch ( $column ) {
            case 'price':
                $type = get_post_meta( $post_id, '_learnkit_pricing_type', true );
                if ( 'free' === $type || !$type ) {
                    echo '<span class="lk-badge lk-badge--active">' . esc_html__( 'Free', 'learnkit' ) . '</span>';
                } else {
                    echo esc_html( learnkit_format_price( (float) get_post_meta( $post_id, '_learnkit_price', true ) ) );
                }
                break;
            case 'enrolled':
                echo esc_html( number_format( self::get_enrollment_count( $post_id ) ) );
                break;
            case 'rating':
                $r = self::get_rating( $post_id );
                echo esc_html( $r['average'] . ' (' . $r['count'] . ')' );
                break;
            case 'status':
                $status = get_post_status( $post_id );
                $label = ucfirst( $status );
                $cls = ( 'publish' === $status ? 'active' : 'pending' );
                echo '<span class="lk-badge lk-badge--' . esc_attr( $cls ) . '">' . esc_html( $label ) . '</span>';
                break;
        }
    }

    // ─────────────────────────────────────────────────────────────────────────
    // FRONTEND TEMPLATES
    // ─────────────────────────────────────────────────────────────────────────
    public function template_include( $template ) {
        if ( is_singular( 'learnkit_course' ) ) {
            $custom = LEARNKIT_PLUGIN_DIR . 'public/partials/courses/single-course.php';
            if ( file_exists( $custom ) ) {
                return $custom;
            }
        }
        if ( is_post_type_archive( 'learnkit_course' ) ) {
            // Route through archive-course.php → template resolver (learnkit-course-1 / default / …)
            $archive = LEARNKIT_PLUGIN_DIR . 'public/partials/courses/archive-course.php';
            if ( file_exists( $archive ) ) {
                return $archive;
            }
        }
        return $template;
    }

    public function pre_get_posts( $query ) {
        if ( !$query->is_main_query() || is_admin() ) {
            return;
        }
        if ( is_post_type_archive( 'learnkit_course' ) ) {
            $query->set( 'posts_per_page', learnkit_get_option( 'learnkit_courses_per_page', 12 ) );
        }
    }

    // ─────────────────────────────────────────────────────────────────────────
    // SHORTCODES
    // ─────────────────────────────────────────────────────────────────────────
    public function register_shortcodes() {
        add_shortcode( 'learnkit_courses', [$this, 'shortcode_courses'] );
    }

    public function shortcode_courses( $atts ) {
        $atts = shortcode_atts( [
            'per_page' => 12,
            'category' => '',
            'level'    => '',
            'columns'  => 3,
            'template' => '',
        ], $atts, 'learnkit_courses' );
        // Ensure frontend CSS loads on shortcode-hosted pages.
        if ( wp_style_is( 'learnkit', 'registered' ) ) {
            wp_enqueue_style( 'learnkit' );
        }
        $lk_args = [
            'posts_per_page' => (int) $atts['per_page'],
        ];
        $tax_query = [];
        if ( !empty( $atts['category'] ) ) {
            $tax_query[] = [
                'taxonomy' => 'learnkit_course_cat',
                'field'    => 'slug',
                'terms'    => sanitize_title( $atts['category'] ),
            ];
        }
        if ( !empty( $atts['level'] ) ) {
            $tax_query[] = [
                'taxonomy' => 'learnkit_difficulty',
                'field'    => 'slug',
                'terms'    => sanitize_title( $atts['level'] ),
            ];
        }
        if ( $tax_query ) {
            $lk_args['tax_query'] = $tax_query;
        }
        $template_slug = learnkit_resolve_course_template( sanitize_key( $atts['template'] ) );
        $templates = learnkit_course_templates();
        $listing_file = learnkit_locate_course_partial( $templates[$template_slug]['listing'] );
        if ( !$listing_file ) {
            $listing_file = learnkit_locate_course_partial( 'course-listing.php' );
        }
        ob_start();
        echo '<div class="lk-arch--' . esc_attr( $template_slug ) . '">';
        if ( $listing_file ) {
            include $listing_file;
        }
        echo '</div>';
        return ob_get_clean();
    }

}
