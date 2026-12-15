<?php

/**
 * Settings framework — section registry, helper renderers, and AJAX save.
 *
 * Legacy WordPress Settings API tabs (tab-*.php) remain loaded for
 * backward-compatible option registration, but the UI is now handled by
 * the new vertical-sidebar layout in admin/partials/settings/settings.php.
 *
 * @package LearnKit
 */
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
// ── Helper: get option value ──────────────────────────────────────────────────
function learnkit_opt(  string $key, $default = ''  ) {
    return get_option( $key, $default );
}

// ── Helper renderers ─────────────────────────────────────────────────────────
/**
 * Render a toggle row.
 */
function learnkit_toggle_row(
    string $key,
    string $label,
    string $desc = '',
    int $default = 0
) : void {
    $value = (bool) learnkit_opt( $key, $default );
    ?>
	<div class="lk-setting-row">
		<div class="lk-setting-row-label">
			<strong><?php 
    echo esc_html( $label );
    ?></strong>
			<?php 
    if ( $desc ) {
        ?><span><?php 
        echo esc_html( $desc );
        ?></span><?php 
    }
    ?>
		</div>
		<div class="lk-setting-row-control">
			<label class="lk-toggle">
				<?php 
    /* Hidden 0 first — unchecked checkboxes don't submit, so this
    			ensures the field is always present in $_POST. The checkbox's
    			"1" overrides when checked because it appears later. */
    ?>
				<input type="hidden" name="<?php 
    echo esc_attr( $key );
    ?>" value="0">
				<input type="checkbox" name="<?php 
    echo esc_attr( $key );
    ?>" value="1"
				       <?php 
    checked( $value );
    ?>>
				<span class="lk-toggle__slider"></span>
			</label>
		</div>
	</div>
	<?php 
}

/**
 * Render a text / email / password input row.
 */
function learnkit_text_row(
    string $key,
    string $label,
    string $desc = '',
    string $placeholder = '',
    string $type = 'text'
) : void {
    $value = learnkit_opt( $key, '' );
    ?>
	<div class="lk-setting-row">
		<div class="lk-setting-row-label">
			<strong><?php 
    echo esc_html( $label );
    ?></strong>
			<?php 
    if ( $desc ) {
        ?><span><?php 
        echo esc_html( $desc );
        ?></span><?php 
    }
    ?>
		</div>
		<div class="lk-setting-row-control">
			<input type="<?php 
    echo esc_attr( $type );
    ?>"
			       name="<?php 
    echo esc_attr( $key );
    ?>"
			       value="<?php 
    echo esc_attr( $value );
    ?>"
			       placeholder="<?php 
    echo esc_attr( $placeholder );
    ?>"
			       class="lk-input lks-lg">
		</div>
	</div>
	<?php 
}

/**
 * Render a textarea row.
 */
function learnkit_textarea_row(
    string $key,
    string $label,
    string $desc = '',
    int $rows = 3
) : void {
    $value = learnkit_opt( $key, '' );
    ?>
	<div class="lk-setting-row" style="flex-direction:column;align-items:stretch;gap:8px;">
		<div class="lk-setting-row-label">
			<strong><?php 
    echo esc_html( $label );
    ?></strong>
			<?php 
    if ( $desc ) {
        ?><span><?php 
        echo esc_html( $desc );
        ?></span><?php 
    }
    ?>
		</div>
		<textarea name="<?php 
    echo esc_attr( $key );
    ?>"
		          rows="<?php 
    echo (int) $rows;
    ?>"
		          class="lk-input lks-full" style="resize:vertical;"><?php 
    echo esc_textarea( $value );
    ?></textarea>
	</div>
	<?php 
}

/**
 * Render a select row.
 *
 * @param array<string,string> $options  value => label
 */
function learnkit_select_row(
    string $key,
    string $label,
    array $options,
    string $desc = ''
) : void {
    $value = learnkit_opt( $key, '' );
    ?>
	<div class="lk-setting-row">
		<div class="lk-setting-row-label">
			<strong><?php 
    echo esc_html( $label );
    ?></strong>
			<?php 
    if ( $desc ) {
        ?><span><?php 
        echo esc_html( $desc );
        ?></span><?php 
    }
    ?>
		</div>
		<div class="lk-setting-row-control">
			<select name="<?php 
    echo esc_attr( $key );
    ?>" class="lk-input lks-md">
				<?php 
    foreach ( $options as $opt_val => $opt_label ) {
        ?>
				<option value="<?php 
        echo esc_attr( $opt_val );
        ?>" <?php 
        selected( $value, $opt_val );
        ?>>
					<?php 
        echo esc_html( $opt_label );
        ?>
				</option>
				<?php 
    }
    ?>
			</select>
		</div>
	</div>
	<?php 
}

/**
 * Render a scrollable checkbox-list row (multi-value). Stores an array of IDs
 * under $key. A hidden companion (same key, scalar empty, rendered first)
 * ensures the key is always submitted, so unchecking everything persists as an
 * empty array instead of leaving the old selection in place.
 */
function learnkit_checklist_row(
    string $key,
    string $label,
    array $options,
    string $desc = ''
) : void {
    $selected = array_map( 'absint', (array) learnkit_opt( $key, [] ) );
    ?>
	<div class="lk-setting-row">
		<div class="lk-setting-row-label">
			<strong><?php 
    echo esc_html( $label );
    ?></strong>
			<?php 
    if ( $desc ) {
        ?><span><?php 
        echo esc_html( $desc );
        ?></span><?php 
    }
    ?>
		</div>
		<div class="lk-setting-row-control">
			<input type="hidden" name="<?php 
    echo esc_attr( $key );
    ?>" value="">
			<?php 
    if ( empty( $options ) ) {
        ?>
				<em class="lk-muted"><?php 
        esc_html_e( 'No published courses yet.', 'learnkit' );
        ?></em>
			<?php 
    } else {
        ?>
			<div class="lk-checklist">
				<?php 
        foreach ( $options as $val => $opt_label ) {
            ?>
				<label class="lk-checklist__item">
					<input type="checkbox" name="<?php 
            echo esc_attr( $key );
            ?>[]" value="<?php 
            echo esc_attr( $val );
            ?>" <?php 
            checked( in_array( (int) $val, $selected, true ) );
            ?>>
					<span><?php 
            echo esc_html( $opt_label );
            ?></span>
				</label>
				<?php 
        }
        ?>
			</div>
			<?php 
    }
    ?>
		</div>
	</div>
	<?php 
}

/**
 * Render a number input row.
 */
function learnkit_number_row(
    string $key,
    string $label,
    string $desc = '',
    int $min = 0,
    int $max = 100,
    int $step = 1,
    ?int $default = null
) : void {
    $value = learnkit_opt( $key, $default ?? $min );
    ?>
	<div class="lk-setting-row">
		<div class="lk-setting-row-label">
			<strong><?php 
    echo esc_html( $label );
    ?></strong>
			<?php 
    if ( $desc ) {
        ?><span><?php 
        echo esc_html( $desc );
        ?></span><?php 
    }
    ?>
		</div>
		<div class="lk-setting-row-control">
			<input type="number"
			       name="<?php 
    echo esc_attr( $key );
    ?>"
			       value="<?php 
    echo (int) $value;
    ?>"
			       min="<?php 
    echo (int) $min;
    ?>"
			       max="<?php 
    echo (int) $max;
    ?>"
			       step="<?php 
    echo (int) $step;
    ?>"
			       class="lk-input lks-sm">
		</div>
	</div>
	<?php 
}

/**
 * Render a page dropdown row.
 */
function learnkit_page_row(  string $key, string $label, string $desc = ''  ) : void {
    $saved_id = (int) learnkit_opt( $key, 0 );
    ?>
	<div class="lk-setting-row">
		<div class="lk-setting-row-label">
			<strong><?php 
    echo esc_html( $label );
    ?></strong>
			<?php 
    if ( $desc ) {
        ?><span><?php 
        echo esc_html( $desc );
        ?></span><?php 
    }
    ?>
		</div>
		<div class="lk-setting-row-control lk-page-select-row">
			<?php 
    wp_dropdown_pages( [
        'name'              => esc_attr( $key ),
        'selected'          => absint( $saved_id ),
        'show_option_none'  => esc_html__( '— Select —', 'learnkit' ),
        'option_none_value' => 0,
        'class'             => 'lk-input lks-md',
    ] );
    ?>
			<?php 
    if ( $saved_id && get_post( $saved_id ) ) {
        ?>
			<a href="<?php 
        echo esc_url( get_permalink( $saved_id ) );
        ?>" target="_blank" class="lk-page-action-btn">
				<?php 
        esc_html_e( 'View', 'learnkit' );
        ?>
			</a>
			<a href="<?php 
        echo esc_url( (string) get_edit_post_link( $saved_id ) );
        ?>" target="_blank" class="lk-page-action-btn">
				<?php 
        esc_html_e( 'Edit', 'learnkit' );
        ?>
			</a>
			<?php 
    }
    ?>
		</div>
	</div>
	<?php 
}

/**
 * Render a color input row with swatch and reset button.
 */
function learnkit_color_row(
    string $key,
    string $label,
    string $default_color,
    string $desc = ''
) : void {
    $value = ( sanitize_hex_color( (string) learnkit_opt( $key, $default_color ) ) ?: $default_color );
    ?>
	<div class="lk-setting-row">
		<div class="lk-setting-row-label">
			<strong><?php 
    echo esc_html( $label );
    ?></strong>
			<?php 
    if ( $desc ) {
        ?><span><?php 
        echo esc_html( $desc );
        ?></span><?php 
    }
    ?>
		</div>
		<div class="lk-setting-row-control">
			<div class="lk-color-row">
				<div class="lk-color-swatch" data-target="<?php 
    echo esc_attr( $key );
    ?>"
				     style="background:<?php 
    echo esc_attr( $value );
    ?>;"></div>
				<input type="text" id="<?php 
    echo esc_attr( $key );
    ?>"
				       name="<?php 
    echo esc_attr( $key );
    ?>"
				       value="<?php 
    echo esc_attr( $value );
    ?>"
				       class="lk-input lk-color-input lks-sm">
				<button type="button" class="lk-color-reset"
				        data-target="<?php 
    echo esc_attr( $key );
    ?>"
				        data-default="<?php 
    echo esc_attr( $default_color );
    ?>"
				        title="<?php 
    esc_attr_e( 'Reset to default', 'learnkit' );
    ?>">↺</button>
			</div>
		</div>
	</div>
	<?php 
}

/**
 * Render a section sub-heading.
 */
function learnkit_heading(  string $text  ) : void {
    echo '<h3 class="lk-section-heading">' . esc_html( $text ) . '</h3>';
}

// ── LearnKit_Settings class ───────────────────────────────────────────────────
class LearnKit_Settings {
    // ── AJAX Save ─────────────────────────────────────────────────────────
    /**
     * Map of option key → sanitizer for the new settings sections.
     * All keys accepted by the AJAX save handler must be listed here, or be
     * added by an add-on through the `learnkit_settings_sanitizers` filter
     * (applied at the end of this method).
     */
    private static function get_sanitizers() : array {
        $sanitizers = [
            'learnkit_load_font'                      => 'absint',
            'learnkit_custom_login'                   => 'absint',
            'learnkit_auto_enroll'                    => 'absint',
            'learnkit_auto_enroll_courses'            => function ( $v ) {
                return array_values( array_unique( array_filter( array_map( 'absint', (array) $v ) ) ) );
            },
            'learnkit_menu_login_icon'                => 'absint',
            'learnkit_menu_login_circle_border'       => 'sanitize_hex_color',
            'learnkit_menu_login_circle_bg'           => 'sanitize_hex_color',
            'learnkit_menu_login_icon_color'          => 'sanitize_hex_color',
            'learnkit_menu_login_icon_size'           => 'absint',
            'learnkit_lesson_notes_enabled'           => 'absint',
            'learnkit_lesson_qa_enabled'              => 'absint',
            'learnkit_allow_instructor_registration'  => 'absint',
            'learnkit_instructor_course_auto_publish' => 'absint',
            'learnkit_currency'                       => 'sanitize_text_field',
            'learnkit_currency_position'              => 'learnkit_currency_position_value',
            'learnkit_enrollment_mode'                => 'sanitize_key',
            'learnkit_course_slug'                    => 'sanitize_title',
            'learnkit_lesson_slug'                    => 'sanitize_title',
            'learnkit_color_primary'                  => 'sanitize_hex_color',
            'learnkit_color_secondary'                => 'sanitize_hex_color',
            'learnkit_color_text'                     => 'sanitize_hex_color',
            'learnkit_color_gray'                     => 'sanitize_hex_color',
            'learnkit_color_border'                   => 'sanitize_hex_color',
            'learnkit_courses_page_id'                => 'absint',
            'learnkit_course_expire_enrollment'       => 'absint',
            'learnkit_review_moderation'              => 'absint',
            'learnkit_course_minimum_completion'      => 'absint',
            'learnkit_course_share'                   => 'absint',
            'learnkit_reset_progress_on_reenroll'     => 'absint',
            'learnkit_prelaunch_timer'                => 'absint',
            'learnkit_course_excerpt'                 => 'absint',
            'learnkit_courses_per_page'               => 'absint',
            'learnkit_courses_per_row_desktop'        => 'absint',
            'learnkit_courses_per_row_tablet'         => 'absint',
            'learnkit_courses_per_row_mobile'         => 'absint',
            'learnkit_course_archive_sidebar'         => 'sanitize_key',
            'learnkit_course_archive_order'           => 'sanitize_key',
            'learnkit_show_enrolled_count'            => 'absint',
            'learnkit_topics_first_open'              => 'absint',
            'learnkit_learn_page_header_footer'       => 'absint',
            'learnkit_autoplay_html5'                 => 'absint',
            'learnkit_enable_lesson_title'            => 'absint',
            'learnkit_curriculum_title_length'        => 'absint',
            'learnkit_content_width'                  => 'absint',
            'learnkit_content_width_unit'             => 'sanitize_key',
            'learnkit_disable_right_click'            => 'absint',
            'learnkit_auto_load_next_lesson'          => 'absint',
            'learnkit_auto_complete_topic'            => 'absint',
            'learnkit_instructor_public_profile'      => 'absint',
            'learnkit_instructor_update_price'        => 'absint',
            'learnkit_instructor_reviewed'            => 'absint',
            'learnkit_register_page_id'               => 'absint',
            'learnkit_page_dashboard'                 => 'absint',
            'learnkit_enable_become_instructor'       => 'absint',
            'learnkit_lostpassword_page_id'           => 'absint',
            'learnkit_email_from_name'                => 'sanitize_text_field',
            'learnkit_email_from_address'             => function ( $v ) {
                // Empty: WordPress's default From address is used. Invalid: rejected, previous value kept.
                $v = trim( (string) $v );
                if ( '' === $v ) {
                    return '';
                }
                $clean = sanitize_email( $v );
                if ( is_email( $clean ) ) {
                    return $clean;
                }
                return new \WP_Error('learnkit_invalid_from_address', __( 'The From email address is not a valid email address. It was not saved.', 'learnkit' ));
            },
            'learnkit_show_powered_by'                => 'absint',
            'learnkit_email_notifications_enabled'    => 'absint',
            'learnkit_ecommerce_engine'               => 'sanitize_key',
            'learnkit_ga4_measurement_id'             => function ( $v ) {
                $v = strtoupper( trim( sanitize_text_field( (string) $v ) ) );
                if ( '' === $v || preg_match( '/^G-[A-Z0-9]{4,15}$/', $v ) ) {
                    return $v;
                }
                return new \WP_Error('learnkit_invalid_ga4_id', __( 'The GA4 Measurement ID must look like G-XXXXXXXXXX. It was not saved.', 'learnkit' ));
            },
            'learnkit_meta_pixel_id'                  => function ( $v ) {
                $v = trim( sanitize_text_field( (string) $v ) );
                if ( '' === $v || preg_match( '/^[0-9]{8,20}$/', $v ) ) {
                    return $v;
                }
                return new \WP_Error('learnkit_invalid_pixel_id', __( 'The Meta Pixel ID must be 8 to 20 digits. It was not saved.', 'learnkit' ));
            },
            'learnkit_analytics_exclude_admins'       => 'absint',
            'learnkit_analytics_course_view'          => 'absint',
            'learnkit_gateway_offline_enabled'        => 'absint',
            'learnkit_offline_payment_instructions'   => 'wp_kses_post',
            'learnkit_student_form_enabled'           => 'absint',
            'learnkit_student_approval'               => 'sanitize_key',
            'learnkit_student_form_success_msg'       => 'wp_kses_post',
            'learnkit_student_form_redirect'          => 'absint',
            'learnkit_student_form_redirect_page'     => 'absint',
            'learnkit_instructor_form_enabled'        => 'absint',
            'learnkit_instructor_form_success_msg'    => 'wp_kses_post',
            'learnkit_instructor_form_redirect'       => 'absint',
            'learnkit_instructor_form_redirect_page'  => 'absint',
        ];
        /**
         * Let self-contained add-ons register their own option keys with the
         * AJAX save handler instead of editing this core map.
         *
         * @param array<string,callable|string> $sanitizers option key → sanitizer
         */
        return (array) apply_filters( 'learnkit_settings_sanitizers', $sanitizers );
    }

    /**
     * AJAX handler: save settings for the current section.
     * Called from \LearnKit\Admin\Admin via wp_ajax_learnkit_save_settings.
     */
    public static function ajax_save() : void {
        check_ajax_referer( 'learnkit_save_settings', '_lk_settings_nonce' );
        if ( !current_user_can( 'manage_options' ) ) {
            wp_send_json_error( __( 'Permission denied.', 'learnkit' ), 403 );
        }
        $sanitizers = self::get_sanitizers();
        $saved = 0;
        $errors = [];
        // Messages from sanitizers that rejected a value (WP_Error); that key is not stored.
        // Per-event email toggles: one learnkit_notify_{event}_email key per notification engine event.
        $events = ( class_exists( 'LearnKit_Notification_Engine' ) ? \LearnKit_Notification_Engine::get_events() : [] );
        foreach ( array_keys( $events ) as $event ) {
            $sanitizers['learnkit_notify_' . sanitize_key( $event ) . '_email'] = 'absint';
        }
        // Only known option keys are read from the request; anything else in $_POST is ignored.
        foreach ( $sanitizers as $key => $sanitizer ) {
            if ( !isset( $_POST[$key] ) ) {
                continue;
            }
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized on the next line by the sanitizer registered for this key.
            $value = wp_unslash( $_POST[$key] );
            $clean = ( is_callable( $sanitizer ) ? call_user_func( $sanitizer, $value ) : sanitize_text_field( (string) $value ) );
            if ( is_wp_error( $clean ) ) {
                $errors[] = $clean->get_error_message();
                continue;
            }
            update_option( $key, $clean );
            $saved++;
        }
        // Offline bank accounts: a JSON list of bank rows (see payments-offline.php).
        if ( isset( $_POST['learnkit_offline_banks'] ) && is_string( $_POST['learnkit_offline_banks'] ) ) {
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON string, validated and sanitized field by field against the schema on the next line.
            $banks_json = wp_unslash( $_POST['learnkit_offline_banks'] );
            $banks = learnkit_decode_json_by_schema( $banks_json, learnkit_offline_banks_schema() );
            update_option( 'learnkit_offline_banks', wp_json_encode( ( is_array( $banks ) ? $banks : [] ) ) );
            $saved++;
        }
        // NOTE: a previous version of this method walked every `absint` key
        // in the registry and zeroed any not in $_POST — but that turned the
        // global sanitizer list into a destructive cross-section wipe. e.g.
        // saving the General tab silently disabled toggles from the Currency
        // tab, because Currency-tab keys weren't part of the General form.
        // Toggles now emit a hidden 0 (see learnkit_toggle_row), so unchecked
        // checkboxes are always present in $_POST and the main loop above
        // handles them. No cross-section iteration needed.
        // ── Form-builder: collate per-field toggles into JSON option ─────
        // Only run when the corresponding section was submitted (detect by the
        // section's 'enabled' toggle OR any matching field key being present).
        foreach ( ['student', 'instructor'] as $_role ) {
            $prefix = 'learnkit_' . $_role . '_form_field_';
            // Optional fields of this form (core fields are always on and never posted).
            $all = ( 'student' === $_role ? [
                'phone',
                'date_of_birth',
                'gender',
                'address',
                'city',
                'country',
                'profile_photo',
                'bio',
                'agreement',
                'newsletter'
            ] : [
                'phone',
                'bio',
                'expertise',
                'facebook',
                'twitter',
                'linkedin',
                'website',
                'profile_photo',
                'resume',
                'agreement'
            ] );
            $checked = [];
            foreach ( $all as $fk ) {
                if ( isset( $_POST[$prefix . $fk] ) ) {
                    $checked[] = $fk;
                }
            }
            if ( !$checked && !isset( $_POST['learnkit_' . $_role . '_form_enabled'] ) ) {
                continue;
            }
            // Checked fields as 1, then unchecked fields as an explicit 0.
            $fields = array_merge( array_fill_keys( $checked, 1 ), array_fill_keys( array_diff( $all, $checked ), 0 ) );
            update_option( 'learnkit_' . $_role . '_form_fields', wp_json_encode( $fields ) );
            $saved++;
        }
        if ( $errors ) {
            wp_send_json_error( implode( ' ', $errors ) );
        }
        wp_send_json_success( [
            'saved' => $saved,
        ] );
    }

}
