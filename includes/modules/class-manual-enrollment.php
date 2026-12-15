<?php

/**
 * Manual Enrollment — admin-side flow for adding/finding a student and
 * enrolling them in a course. Also exposes a reusable international phone
 * field component used by the popup, the registration page, and checkout.
 *
 * AJAX endpoints (all admin-side, nonce + cap-checked):
 *   learnkit_me_search_users    — type-ahead student search
 *   learnkit_me_create_student  — create a new WP user (and notify by email)
 *   learnkit_me_enroll          — enroll an existing user in a course
 *
 * @package LearnKit\Modules
 */
namespace LearnKit\Modules;

if ( !defined( 'ABSPATH' ) ) {
    exit;
}
class ManualEnrollment {
    const NONCE = 'learnkit_me_nonce';

    const EMAIL_EVENT = 'manual_account_created';

    public function register_hooks( $loader ) {
        // Idempotent: drops the two Physical-Institute columns onto the
        // enrollments table for installs that pre-date the schema bump.
        $loader->add_action( 'admin_init', $this, 'ensure_offline_columns' );
        $loader->add_action( 'wp_ajax_learnkit_me_search_users', $this, 'ajax_search_users' );
        $loader->add_action( 'wp_ajax_learnkit_me_create_student', $this, 'ajax_create_student' );
        $loader->add_action( 'wp_ajax_learnkit_me_enroll', $this, 'ajax_enroll' );
        $loader->add_action( 'wp_ajax_learnkit_me_check_unique', $this, 'ajax_check_unique' );
        $loader->add_action( 'wp_ajax_learnkit_me_create_instructor', $this, 'ajax_create_instructor' );
        $loader->add_action( 'wp_ajax_learnkit_instructor_courses', $this, 'ajax_instructor_courses' );
        $loader->add_action( 'wp_ajax_learnkit_me_bulk_enroll', $this, 'ajax_bulk_enroll' );
        // Chunk endpoint — receives a small slice of emails so the client can
        // drive progress UI without risking PHP timeouts on large lists.
        $loader->add_action( 'wp_ajax_learnkit_me_bulk_enroll_chunk', $this, 'ajax_bulk_enroll_chunk' );
        // Inject the new "manual_account_created" event into the email-template editor.
        $loader->add_filter( 'learnkit_notification_events', $this, 'register_email_event' );
    }

    /* ─── Helpers ────────────────────────────────────────────────────────── */
    public function ensure_offline_columns() : void {
    }

    public static function is_active() : bool {
        return class_exists( '\\LearnKit\\Core\\ModuleRegistry' ) && \LearnKit\Core\ModuleRegistry::is_active( 'manual-enrollment' );
    }

    private static function user_can() : bool {
        return current_user_can( 'manage_options' ) || current_user_can( 'learnkit_manage_students' ) || current_user_can( 'learnkit_manage_lms' ) || current_user_can( 'learnkit_enroll_students' );
    }

    /** Administrators, LMS managers and admission managers enroll into any course. */
    private static function is_site_manager() : bool {
        return current_user_can( 'manage_options' ) || current_user_can( 'learnkit_manage_lms' ) || current_user_can( 'learnkit_enroll_students' );
    }

    /** Instructors enroll students only into courses they manage. */
    private static function require_course( $course_id ) : void {
        if ( !self::is_site_manager() && !InstructorManager::can_manage_course( (int) $course_id ) ) {
            wp_send_json_error( [
                'message' => __( 'You can only enroll students into your own courses.', 'learnkit' ),
            ], 403 );
        }
    }

    private function authorize() : void {
        check_ajax_referer( self::NONCE, 'nonce' );
        if ( !self::is_active() ) {
            wp_send_json_error( [
                'message' => __( 'Manual Enrollment is not enabled.', 'learnkit' ),
            ], 400 );
        }
        if ( !self::user_can() ) {
            wp_send_json_error( [
                'message' => __( 'Permission denied.', 'learnkit' ),
            ], 403 );
        }
    }

    /**
     * Country list used by the phone-intl component.
     *
     * @return array<string,array{name:string,dial:string,flag:string}>
     */
    /**
     * Full ISO 3166-1 alpha-2 country list with E.164 dial codes.
     * Flag is derived from the ISO code at runtime (regional indicator pair).
     *
     * @return array<string,array{name:string,dial:string,flag:string}>
     */
    public static function countries() : array {
        $list = [
            'AF' => ['Afghanistan', '+93'],
            'AL' => ['Albania', '+355'],
            'DZ' => ['Algeria', '+213'],
            'AS' => ['American Samoa', '+1684'],
            'AD' => ['Andorra', '+376'],
            'AO' => ['Angola', '+244'],
            'AI' => ['Anguilla', '+1264'],
            'AG' => ['Antigua & Barbuda', '+1268'],
            'AR' => ['Argentina', '+54'],
            'AM' => ['Armenia', '+374'],
            'AW' => ['Aruba', '+297'],
            'AU' => ['Australia', '+61'],
            'AT' => ['Austria', '+43'],
            'AZ' => ['Azerbaijan', '+994'],
            'BS' => ['Bahamas', '+1242'],
            'BH' => ['Bahrain', '+973'],
            'BD' => ['Bangladesh', '+880'],
            'BB' => ['Barbados', '+1246'],
            'BY' => ['Belarus', '+375'],
            'BE' => ['Belgium', '+32'],
            'BZ' => ['Belize', '+501'],
            'BJ' => ['Benin', '+229'],
            'BM' => ['Bermuda', '+1441'],
            'BT' => ['Bhutan', '+975'],
            'BO' => ['Bolivia', '+591'],
            'BA' => ['Bosnia & Herzegovina', '+387'],
            'BW' => ['Botswana', '+267'],
            'BR' => ['Brazil', '+55'],
            'IO' => ['British Indian Ocean Territory', '+246'],
            'VG' => ['British Virgin Islands', '+1284'],
            'BN' => ['Brunei', '+673'],
            'BG' => ['Bulgaria', '+359'],
            'BF' => ['Burkina Faso', '+226'],
            'BI' => ['Burundi', '+257'],
            'KH' => ['Cambodia', '+855'],
            'CM' => ['Cameroon', '+237'],
            'CA' => ['Canada', '+1'],
            'CV' => ['Cape Verde', '+238'],
            'KY' => ['Cayman Islands', '+1345'],
            'CF' => ['Central African Republic', '+236'],
            'TD' => ['Chad', '+235'],
            'CL' => ['Chile', '+56'],
            'CN' => ['China', '+86'],
            'CX' => ['Christmas Island', '+61'],
            'CC' => ['Cocos (Keeling) Islands', '+61'],
            'CO' => ['Colombia', '+57'],
            'KM' => ['Comoros', '+269'],
            'CK' => ['Cook Islands', '+682'],
            'CR' => ['Costa Rica', '+506'],
            'HR' => ['Croatia', '+385'],
            'CU' => ['Cuba', '+53'],
            'CW' => ['Curaçao', '+599'],
            'CY' => ['Cyprus', '+357'],
            'CZ' => ['Czechia', '+420'],
            'CD' => ['DR Congo', '+243'],
            'DK' => ['Denmark', '+45'],
            'DJ' => ['Djibouti', '+253'],
            'DM' => ['Dominica', '+1767'],
            'DO' => ['Dominican Republic', '+1'],
            'EC' => ['Ecuador', '+593'],
            'EG' => ['Egypt', '+20'],
            'SV' => ['El Salvador', '+503'],
            'GQ' => ['Equatorial Guinea', '+240'],
            'ER' => ['Eritrea', '+291'],
            'EE' => ['Estonia', '+372'],
            'SZ' => ['Eswatini', '+268'],
            'ET' => ['Ethiopia', '+251'],
            'FK' => ['Falkland Islands', '+500'],
            'FO' => ['Faroe Islands', '+298'],
            'FJ' => ['Fiji', '+679'],
            'FI' => ['Finland', '+358'],
            'FR' => ['France', '+33'],
            'GF' => ['French Guiana', '+594'],
            'PF' => ['French Polynesia', '+689'],
            'GA' => ['Gabon', '+241'],
            'GM' => ['Gambia', '+220'],
            'GE' => ['Georgia', '+995'],
            'DE' => ['Germany', '+49'],
            'GH' => ['Ghana', '+233'],
            'GI' => ['Gibraltar', '+350'],
            'GR' => ['Greece', '+30'],
            'GL' => ['Greenland', '+299'],
            'GD' => ['Grenada', '+1473'],
            'GP' => ['Guadeloupe', '+590'],
            'GU' => ['Guam', '+1671'],
            'GT' => ['Guatemala', '+502'],
            'GG' => ['Guernsey', '+44'],
            'GN' => ['Guinea', '+224'],
            'GW' => ['Guinea-Bissau', '+245'],
            'GY' => ['Guyana', '+592'],
            'HT' => ['Haiti', '+509'],
            'HN' => ['Honduras', '+504'],
            'HK' => ['Hong Kong', '+852'],
            'HU' => ['Hungary', '+36'],
            'IS' => ['Iceland', '+354'],
            'IN' => ['India', '+91'],
            'ID' => ['Indonesia', '+62'],
            'IR' => ['Iran', '+98'],
            'IQ' => ['Iraq', '+964'],
            'IE' => ['Ireland', '+353'],
            'IM' => ['Isle of Man', '+44'],
            'IL' => ['Israel', '+972'],
            'IT' => ['Italy', '+39'],
            'CI' => ['Ivory Coast', '+225'],
            'JM' => ['Jamaica', '+1876'],
            'JP' => ['Japan', '+81'],
            'JE' => ['Jersey', '+44'],
            'JO' => ['Jordan', '+962'],
            'KZ' => ['Kazakhstan', '+7'],
            'KE' => ['Kenya', '+254'],
            'KI' => ['Kiribati', '+686'],
            'XK' => ['Kosovo', '+383'],
            'KW' => ['Kuwait', '+965'],
            'KG' => ['Kyrgyzstan', '+996'],
            'LA' => ['Laos', '+856'],
            'LV' => ['Latvia', '+371'],
            'LB' => ['Lebanon', '+961'],
            'LS' => ['Lesotho', '+266'],
            'LR' => ['Liberia', '+231'],
            'LY' => ['Libya', '+218'],
            'LI' => ['Liechtenstein', '+423'],
            'LT' => ['Lithuania', '+370'],
            'LU' => ['Luxembourg', '+352'],
            'MO' => ['Macau', '+853'],
            'MG' => ['Madagascar', '+261'],
            'MW' => ['Malawi', '+265'],
            'MY' => ['Malaysia', '+60'],
            'MV' => ['Maldives', '+960'],
            'ML' => ['Mali', '+223'],
            'MT' => ['Malta', '+356'],
            'MH' => ['Marshall Islands', '+692'],
            'MQ' => ['Martinique', '+596'],
            'MR' => ['Mauritania', '+222'],
            'MU' => ['Mauritius', '+230'],
            'YT' => ['Mayotte', '+262'],
            'MX' => ['Mexico', '+52'],
            'FM' => ['Micronesia', '+691'],
            'MD' => ['Moldova', '+373'],
            'MC' => ['Monaco', '+377'],
            'MN' => ['Mongolia', '+976'],
            'ME' => ['Montenegro', '+382'],
            'MS' => ['Montserrat', '+1664'],
            'MA' => ['Morocco', '+212'],
            'MZ' => ['Mozambique', '+258'],
            'MM' => ['Myanmar', '+95'],
            'NA' => ['Namibia', '+264'],
            'NR' => ['Nauru', '+674'],
            'NP' => ['Nepal', '+977'],
            'NL' => ['Netherlands', '+31'],
            'NC' => ['New Caledonia', '+687'],
            'NZ' => ['New Zealand', '+64'],
            'NI' => ['Nicaragua', '+505'],
            'NE' => ['Niger', '+227'],
            'NG' => ['Nigeria', '+234'],
            'NU' => ['Niue', '+683'],
            'KP' => ['North Korea', '+850'],
            'MK' => ['North Macedonia', '+389'],
            'MP' => ['Northern Mariana Islands', '+1670'],
            'NO' => ['Norway', '+47'],
            'OM' => ['Oman', '+968'],
            'PK' => ['Pakistan', '+92'],
            'PW' => ['Palau', '+680'],
            'PS' => ['Palestine', '+970'],
            'PA' => ['Panama', '+507'],
            'PG' => ['Papua New Guinea', '+675'],
            'PY' => ['Paraguay', '+595'],
            'PE' => ['Peru', '+51'],
            'PH' => ['Philippines', '+63'],
            'PL' => ['Poland', '+48'],
            'PT' => ['Portugal', '+351'],
            'PR' => ['Puerto Rico', '+1'],
            'QA' => ['Qatar', '+974'],
            'CG' => ['Republic of the Congo', '+242'],
            'RE' => ['Réunion', '+262'],
            'RO' => ['Romania', '+40'],
            'RU' => ['Russia', '+7'],
            'RW' => ['Rwanda', '+250'],
            'BL' => ['Saint Barthélemy', '+590'],
            'SH' => ['Saint Helena', '+290'],
            'KN' => ['Saint Kitts & Nevis', '+1869'],
            'LC' => ['Saint Lucia', '+1758'],
            'MF' => ['Saint Martin', '+590'],
            'PM' => ['Saint Pierre & Miquelon', '+508'],
            'VC' => ['Saint Vincent & Grenadines', '+1784'],
            'WS' => ['Samoa', '+685'],
            'SM' => ['San Marino', '+378'],
            'ST' => ['São Tomé & Príncipe', '+239'],
            'SA' => ['Saudi Arabia', '+966'],
            'SN' => ['Senegal', '+221'],
            'RS' => ['Serbia', '+381'],
            'SC' => ['Seychelles', '+248'],
            'SL' => ['Sierra Leone', '+232'],
            'SG' => ['Singapore', '+65'],
            'SX' => ['Sint Maarten', '+1721'],
            'SK' => ['Slovakia', '+421'],
            'SI' => ['Slovenia', '+386'],
            'SB' => ['Solomon Islands', '+677'],
            'SO' => ['Somalia', '+252'],
            'ZA' => ['South Africa', '+27'],
            'KR' => ['South Korea', '+82'],
            'SS' => ['South Sudan', '+211'],
            'ES' => ['Spain', '+34'],
            'LK' => ['Sri Lanka', '+94'],
            'SD' => ['Sudan', '+249'],
            'SR' => ['Suriname', '+597'],
            'SE' => ['Sweden', '+46'],
            'CH' => ['Switzerland', '+41'],
            'SY' => ['Syria', '+963'],
            'TW' => ['Taiwan', '+886'],
            'TJ' => ['Tajikistan', '+992'],
            'TZ' => ['Tanzania', '+255'],
            'TH' => ['Thailand', '+66'],
            'TL' => ['Timor-Leste', '+670'],
            'TG' => ['Togo', '+228'],
            'TK' => ['Tokelau', '+690'],
            'TO' => ['Tonga', '+676'],
            'TT' => ['Trinidad & Tobago', '+1868'],
            'TN' => ['Tunisia', '+216'],
            'TR' => ['Turkey', '+90'],
            'TM' => ['Turkmenistan', '+993'],
            'TC' => ['Turks & Caicos', '+1649'],
            'TV' => ['Tuvalu', '+688'],
            'UG' => ['Uganda', '+256'],
            'UA' => ['Ukraine', '+380'],
            'AE' => ['United Arab Emirates', '+971'],
            'GB' => ['United Kingdom', '+44'],
            'US' => ['United States', '+1'],
            'UY' => ['Uruguay', '+598'],
            'UZ' => ['Uzbekistan', '+998'],
            'VU' => ['Vanuatu', '+678'],
            'VA' => ['Vatican City', '+39'],
            'VE' => ['Venezuela', '+58'],
            'VN' => ['Vietnam', '+84'],
            'VI' => ['U.S. Virgin Islands', '+1340'],
            'WF' => ['Wallis & Futuna', '+681'],
            'YE' => ['Yemen', '+967'],
            'ZM' => ['Zambia', '+260'],
            'ZW' => ['Zimbabwe', '+263'],
        ];
        $out = [];
        foreach ( $list as $iso => $row ) {
            $out[$iso] = [
                'name' => $row[0],
                'dial' => $row[1],
                'flag' => self::iso_to_flag( $iso ),
            ];
        }
        return $out;
    }

    /**
     * Build a flag emoji from an ISO 3166-1 alpha-2 country code.
     * Each letter becomes its Regional Indicator Symbol; the pair renders as a flag.
     * U+1F1E6..U+1F1FF all encode in UTF-8 as F0 9F 87 A6..BF, so the bytes are
     * built directly with no mbstring dependency.
     */
    private static function iso_to_flag( string $iso ) : string {
        $iso = strtoupper( $iso );
        if ( !preg_match( '/^[A-Za-z]{2}$/', $iso ) ) {
            return '';
        }
        $flag = '';
        foreach ( [$iso[0], $iso[1]] as $letter ) {
            $flag .= "\xf0\x9f\x87" . chr( 0xa6 + ord( $letter ) - ord( 'A' ) );
        }
        return $flag;
    }

    /**
     * Render an international phone field (country dropdown + number input).
     * The submitted value is a single combined string (e.g. "+9233xxxxxxx")
     * stored in the field named $name. A hidden country code is also posted
     * as $name_country.
     *
     * @param string $name     Form field name (also used as a base id).
     * @param string $value    Pre-filled E.164-style value.
     * @param string $country  Pre-selected ISO2 code.
     * @param array  $args     [ 'required' => bool, 'label' => string ]
     */
    public static function render_phone_field(
        string $name,
        string $value = '',
        string $country = '',
        array $args = []
    ) : void {
        $id = 'lk-phone-' . sanitize_html_class( $name );
        $countries = self::countries();
        if ( !$country || !isset( $countries[$country] ) ) {
            $country = self::guess_default_country();
        }
        $dial = $countries[$country]['dial'] ?? '+1';
        // If a combined value is supplied, strip the dial code so the input
        // shows only the local number.
        $local = $value;
        if ( $value && str_starts_with( $value, $dial ) ) {
            $local = ltrim( substr( $value, strlen( $dial ) ) );
        }
        $required = !empty( $args['required'] );
        ?>
		<div class="lk-phone-intl" data-name="<?php 
        echo esc_attr( $name );
        ?>" data-iso="<?php 
        echo esc_attr( $country );
        ?>">
			<button type="button" class="lk-phone-intl__trigger" aria-haspopup="listbox" aria-expanded="false" aria-label="<?php 
        esc_attr_e( 'Select country', 'learnkit' );
        ?>">
				<span class="lk-phone-intl__flag"><?php 
        echo esc_html( $countries[$country]['flag'] );
        ?></span>
				<span class="lk-phone-intl__chev" aria-hidden="true">▾</span>
			</button>
			<span class="lk-phone-intl__dial"><?php 
        echo esc_html( $dial );
        ?></span>
			<input
				type="tel"
				id="<?php 
        echo esc_attr( $id );
        ?>"
				class="lk-phone-intl__local"
				value="<?php 
        echo esc_attr( $local );
        ?>"
				placeholder="<?php 
        esc_attr_e( 'Phone number', 'learnkit' );
        ?>"
				inputmode="numeric"
				autocomplete="tel-national"
				<?php 
        echo ( $required ? 'required' : '' );
        ?>
			>
			<input type="hidden" name="<?php 
        echo esc_attr( $name );
        ?>"         value="<?php 
        echo esc_attr( $value );
        ?>" class="lk-phone-intl__combined">
			<input type="hidden" name="<?php 
        echo esc_attr( $name );
        ?>_country" value="<?php 
        echo esc_attr( $country );
        ?>" class="lk-phone-intl__iso">

			<!-- Popover -->
			<div class="lk-phone-intl__pop" role="dialog" aria-label="<?php 
        esc_attr_e( 'Country list', 'learnkit' );
        ?>" hidden>
				<input type="text" class="lk-phone-intl__search"
				       placeholder="<?php 
        esc_attr_e( 'Search country or code…', 'learnkit' );
        ?>"
				       aria-label="<?php 
        esc_attr_e( 'Search country', 'learnkit' );
        ?>"
				       autocomplete="off">
				<ul class="lk-phone-intl__list" role="listbox">
					<?php 
        foreach ( $countries as $iso => $info ) {
            ?>
					<li role="option"
					    class="lk-phone-intl__item<?php 
            echo ( $iso === $country ? ' is-selected' : '' );
            ?>"
					    data-iso="<?php 
            echo esc_attr( $iso );
            ?>"
					    data-dial="<?php 
            echo esc_attr( $info['dial'] );
            ?>"
					    data-name="<?php 
            echo esc_attr( $info['name'] );
            ?>"
					    data-search="<?php 
            echo esc_attr( strtolower( $info['name'] . ' ' . $info['dial'] . ' ' . $iso ) );
            ?>">
						<span class="lk-phone-intl__item-flag"><?php 
            echo esc_html( $info['flag'] );
            ?></span>
						<span class="lk-phone-intl__item-name"><?php 
            echo esc_html( $info['name'] );
            ?></span>
						<span class="lk-phone-intl__item-dial"><?php 
            echo esc_html( $info['dial'] );
            ?></span>
					</li>
					<?php 
        }
        ?>
				</ul>
				<div class="lk-phone-intl__empty" hidden><?php 
        esc_html_e( 'No matching country.', 'learnkit' );
        ?></div>
			</div>
		</div>
		<?php 
    }

    /**
     * Load the shared CSS + initialiser script (handle learnkit-phone-intl,
     * registered by Admin::register_shared_assets()) for any phone-intl widgets
     * on the current page. Safe to call multiple times.
     */
    public static function print_phone_assets() : void {
        wp_enqueue_script( 'learnkit-phone-intl' );
        // Called from templates: once <head> is out, print the stylesheet link here.
        if ( did_action( 'wp_head' ) || did_action( 'admin_head' ) ) {
            wp_print_styles( 'learnkit-phone-intl' );
        } else {
            wp_enqueue_style( 'learnkit-phone-intl' );
        }
    }

    private static function guess_default_country() : string {
        $locale = get_locale();
        $map = [
            'en_US' => 'US',
            'en_GB' => 'GB',
            'en_CA' => 'CA',
            'en_AU' => 'AU',
            'fr_FR' => 'FR',
            'de_DE' => 'DE',
            'es_ES' => 'ES',
            'it_IT' => 'IT',
            'pt_BR' => 'BR',
            'ja_JP' => 'JP',
            'zh_CN' => 'CN',
            'hi_IN' => 'IN',
            'ar_AE' => 'AE',
            'ar_SA' => 'SA',
            'tr_TR' => 'TR',
            'he_IL' => 'IL',
        ];
        return $map[$locale] ?? 'US';
    }

    /**
     * Sanitize a phone string posted from the front-end. We accept anything but
     * normalise to "+digits" only.
     */
    public static function sanitize_phone( $raw ) : string {
        $raw = preg_replace( '/[^\\d+]/', '', (string) $raw );
        if ( !$raw ) {
            return '';
        }
        // Ensure leading +.
        return ( '+' === substr( $raw, 0, 1 ) ? $raw : '+' . ltrim( $raw, '+' ) );
    }

    /* ─── AJAX handlers ──────────────────────────────────────────────────── */
    /** Search WP users by email or display name (limit 8). */
    public function ajax_search_users() : void {
        check_ajax_referer( self::NONCE, 'nonce' );
        $this->authorize();
        $q = sanitize_text_field( wp_unslash( $_POST['q'] ?? '' ) );
        if ( strlen( $q ) < 2 ) {
            wp_send_json_success( [
                'users' => [],
            ] );
        }
        if ( !self::is_site_manager() ) {
            // Instructors cannot browse the user list: an exact email finds that one student
            // (never a staff account), so a known student can be enrolled into the instructor's course.
            $user = ( is_email( $q ) ? get_user_by( 'email', $q ) : false );
            $out = [];
            if ( $user && !user_can( $user, 'manage_options' ) && !user_can( $user, 'learnkit_manage_lms' ) && !user_can( $user, 'learnkit_edit_own_courses' ) ) {
                $out[] = [
                    'id'    => (int) $user->ID,
                    'email' => $q,
                    'name'  => ( $user->display_name ?: $q ),
                ];
            }
            wp_send_json_success( [
                'users' => $out,
            ] );
        }
        $users = get_users( [
            'search'         => '*' . esc_attr( $q ) . '*',
            'search_columns' => ['user_email', 'user_login', 'display_name'],
            'number'         => 8,
            'fields'         => ['ID', 'user_email', 'display_name'],
        ] );
        $out = array_map( function ( $u ) {
            return [
                'id'    => (int) $u->ID,
                'email' => $u->user_email,
                'name'  => ( $u->display_name ?: $u->user_email ),
            ];
        }, $users );
        wp_send_json_success( [
            'users' => $out,
        ] );
    }

    public function ajax_check_unique() : void {
        check_ajax_referer( self::NONCE, 'nonce' );
        $this->authorize();
        $email = sanitize_email( wp_unslash( $_POST['email'] ?? '' ) );
        $phone = self::sanitize_phone( sanitize_text_field( wp_unslash( $_POST['phone'] ?? '' ) ) );
        $out = [
            'email_taken' => false,
            'phone_taken' => false,
        ];
        if ( $email && is_email( $email ) ) {
            $out['email_taken'] = (bool) email_exists( $email );
        }
        if ( $phone ) {
            $out['phone_taken'] = self::phone_owner( $phone ) > 0;
        }
        wp_send_json_success( $out );
    }

    /**
     * User who already has this contact number (0 = none). Compared on the
     * digits only, so numbers stored with spaces, dashes, brackets, dots or
     * without the leading "+" (profile edits, imports) still match.
     *
     * @param string $phone Number as entered.
     * @return int
     */
    public static function phone_owner( $phone ) : int {
        $digits = preg_replace( '/\\D/', '', (string) $phone );
        if ( '' === $digits ) {
            return 0;
        }
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- live uniqueness check before creating a user; must not be served from a cache.
        return (int) $wpdb->get_var( $wpdb->prepare( "SELECT user_id FROM {$wpdb->usermeta} WHERE meta_key = %s AND REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(meta_value, ' ', ''), '-', ''), '(', ''), ')', ''), '.', ''), '+', '') = %s LIMIT 1", 'learnkit_phone', $digits ) );
    }

    public function ajax_create_student() : void {
        check_ajax_referer( self::NONCE, 'nonce' );
        $this->authorize();
        $email = sanitize_email( wp_unslash( $_POST['email'] ?? '' ) );
        $name = sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) );
        $phone = self::sanitize_phone( sanitize_text_field( wp_unslash( $_POST['phone'] ?? '' ) ) );
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- password is used exactly as typed, as WordPress core does; sanitizing or unslashing would change it.
        $pwd = (string) ($_POST['password'] ?? '');
        $auto = !empty( $_POST['auto_password'] );
        if ( !is_email( $email ) ) {
            wp_send_json_error( [
                'message' => __( 'Please enter a valid email.', 'learnkit' ),
            ] );
        }
        if ( !$name ) {
            wp_send_json_error( [
                'message' => __( 'Name is required.', 'learnkit' ),
            ] );
        }
        if ( !$phone ) {
            wp_send_json_error( [
                'message' => __( 'Contact number is required.', 'learnkit' ),
            ] );
        }
        if ( email_exists( $email ) ) {
            wp_send_json_error( [
                'message' => __( 'A user with this email already exists.', 'learnkit' ),
            ] );
        }
        if ( $phone && self::phone_owner( $phone ) ) {
            wp_send_json_error( [
                'message' => __( 'This contact number is already registered to another user.', 'learnkit' ),
            ] );
        }
        if ( $auto || '' === $pwd ) {
            $pwd = wp_generate_password( 12, true, false );
        } elseif ( strlen( $pwd ) < 6 ) {
            wp_send_json_error( [
                'message' => __( 'Password must be at least 6 characters.', 'learnkit' ),
            ] );
        }
        $role = ( get_role( 'learnkit_student' ) ? 'learnkit_student' : 'subscriber' );
        $username = sanitize_user( current( explode( '@', $email ) ), true );
        if ( username_exists( $username ) ) {
            $username .= wp_rand( 100, 9999 );
        }
        $user_id = wp_create_user( $username, $pwd, $email );
        if ( is_wp_error( $user_id ) ) {
            wp_send_json_error( [
                'message' => $user_id->get_error_message(),
            ] );
        }
        $parts = preg_split( '/\\s+/', $name, 2 );
        wp_update_user( [
            'ID'           => $user_id,
            'first_name'   => $parts[0] ?? '',
            'last_name'    => $parts[1] ?? '',
            'display_name' => $name,
            'role'         => $role,
        ] );
        if ( $phone ) {
            update_user_meta( $user_id, 'learnkit_phone', $phone );
        }
        // Stable marker so the student listing can always find manually-created
        // users, regardless of which role the install actually has.
        update_user_meta( $user_id, '_learnkit_is_student', 1 );
        // Send credentials email — uses the customizable template if available.
        $mail_sent = self::send_credentials_email(
            (int) $user_id,
            $email,
            $name,
            $pwd
        );
        if ( !$mail_sent && defined( 'WP_DEBUG' ) && WP_DEBUG ) {
            learnkit_debug_log( sprintf( '[LearnKit] Manual-enrollment email NOT sent (user_id=%d). Check SMTP plugin logs.', $user_id ) );
        }
        wp_send_json_success( [
            'user'      => [
                'id'    => (int) $user_id,
                'email' => $email,
                'name'  => $name,
            ],
            'mail_sent' => (bool) $mail_sent,
        ] );
    }

    /** Create a new user with instructor role. */
    public function ajax_create_instructor() : void {
        check_ajax_referer( self::NONCE, 'nonce' );
        $this->authorize();
        // Creating an instructor account grants a privileged role: administrators and LMS managers only.
        if ( !current_user_can( 'manage_options' ) && !current_user_can( 'learnkit_manage_lms' ) ) {
            wp_send_json_error( [
                'message' => __( 'Permission denied.', 'learnkit' ),
            ], 403 );
        }
        $email = sanitize_email( wp_unslash( $_POST['email'] ?? '' ) );
        $name = sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) );
        $phone = self::sanitize_phone( sanitize_text_field( wp_unslash( $_POST['phone'] ?? '' ) ) );
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- password is used exactly as typed, as WordPress core does; sanitizing or unslashing would change it.
        $pwd = (string) ($_POST['password'] ?? '');
        $auto = !empty( $_POST['auto_password'] );
        if ( !is_email( $email ) ) {
            wp_send_json_error( [
                'message' => __( 'Please enter a valid email.', 'learnkit' ),
            ] );
        }
        if ( !$name ) {
            wp_send_json_error( [
                'message' => __( 'Name is required.', 'learnkit' ),
            ] );
        }
        if ( !$phone ) {
            wp_send_json_error( [
                'message' => __( 'Contact number is required.', 'learnkit' ),
            ] );
        }
        if ( email_exists( $email ) ) {
            wp_send_json_error( [
                'message' => __( 'A user with this email already exists.', 'learnkit' ),
            ] );
        }
        if ( self::phone_owner( $phone ) ) {
            wp_send_json_error( [
                'message' => __( 'This contact number is already registered to another user.', 'learnkit' ),
            ] );
        }
        if ( $auto || '' === $pwd ) {
            $pwd = wp_generate_password( 12, true, false );
        } elseif ( strlen( $pwd ) < 6 ) {
            wp_send_json_error( [
                'message' => __( 'Password must be at least 6 characters.', 'learnkit' ),
            ] );
        }
        $role = ( get_role( 'learnkit_instructor' ) ? 'learnkit_instructor' : 'editor' );
        $username = sanitize_user( current( explode( '@', $email ) ), true );
        if ( username_exists( $username ) ) {
            $username .= wp_rand( 100, 9999 );
        }
        $user_id = wp_create_user( $username, $pwd, $email );
        if ( is_wp_error( $user_id ) ) {
            wp_send_json_error( [
                'message' => $user_id->get_error_message(),
            ] );
        }
        $parts = preg_split( '/\\s+/', $name, 2 );
        wp_update_user( [
            'ID'           => $user_id,
            'first_name'   => $parts[0] ?? '',
            'last_name'    => $parts[1] ?? '',
            'display_name' => $name,
            'role'         => $role,
        ] );
        update_user_meta( $user_id, 'learnkit_phone', $phone );
        // Approve the instructor immediately when admin-created.
        update_user_meta( $user_id, '_learnkit_instructor_status', 'approved' );
        update_user_meta( $user_id, '_learnkit_instructor_applied_at', current_time( 'mysql' ) );
        update_user_meta( $user_id, '_learnkit_instructor_approved_at', current_time( 'mysql' ) );
        // Optional profile fields — limited to 20 chars on the UI but
        // re-validated server-side.
        $cap = function ( $val, $max = 20 ) {
            $val = (string) $val;
            return mb_substr( $val, 0, $max );
        };
        $gender = sanitize_key( $_POST['gender'] ?? '' );
        if ( in_array( $gender, ['male', 'female', 'other'], true ) ) {
            update_user_meta( $user_id, 'learnkit_gender', $gender );
        }
        $dob = sanitize_text_field( wp_unslash( $_POST['date_of_birth'] ?? '' ) );
        if ( $dob && preg_match( '/^\\d{4}-\\d{2}-\\d{2}$/', $dob ) ) {
            update_user_meta( $user_id, 'learnkit_date_of_birth', $dob );
        }
        foreach ( [
            'qualification',
            'country',
            'city',
            'expertise'
        ] as $k ) {
            if ( isset( $_POST[$k] ) ) {
                $v = sanitize_text_field( wp_unslash( $_POST[$k] ) );
                if ( '' !== $v ) {
                    update_user_meta( $user_id, 'learnkit_' . (( 'expertise' === $k ? 'instructor_expertise' : $k )), $cap( $v ) );
                }
            }
        }
        // Email credentials — reuses the same template / SMTP path as students.
        $mail_sent = self::send_credentials_email(
            (int) $user_id,
            $email,
            $name,
            $pwd
        );
        wp_send_json_success( [
            'user'      => [
                'id'    => (int) $user_id,
                'email' => $email,
                'name'  => $name,
            ],
            'mail_sent' => (bool) $mail_sent,
        ] );
    }

    /**
     * Return the instructor's courses, grouped by status, for the courses-count
     * popup on the Instructor list.
     */
    public function ajax_instructor_courses() : void {
        check_ajax_referer( self::NONCE, 'nonce' );
        $this->authorize();
        if ( !self::is_site_manager() ) {
            wp_send_json_error( [
                'message' => __( 'Permission denied.', 'learnkit' ),
            ], 403 );
        }
        $user_id = absint( $_POST['user_id'] ?? 0 );
        if ( !$user_id || !get_userdata( $user_id ) ) {
            wp_send_json_error( [
                'message' => __( 'Invalid user.', 'learnkit' ),
            ] );
        }
        $ids = ( class_exists( '\\LearnKit\\Modules\\InstructorManager' ) ? \LearnKit\Modules\InstructorManager::get_instructor_courses( $user_id ) : [] );
        $by_status = [];
        $total = 0;
        foreach ( (array) $ids as $cid ) {
            $post = get_post( (int) $cid );
            if ( !$post || 'learnkit_course' !== $post->post_type ) {
                continue;
            }
            $total++;
            $status = $post->post_status;
            $by_status[$status] = $by_status[$status] ?? [];
            $by_status[$status][] = [
                'id'     => (int) $post->ID,
                'title'  => ( get_the_title( $post ) ?: '#' . $post->ID ),
                'status' => $status,
                'edit'   => (string) get_edit_post_link( $post->ID, 'raw' ),
                'view'   => (string) get_permalink( $post->ID ),
                'date'   => mysql2date( get_option( 'date_format' ), $post->post_date ),
            ];
        }
        wp_send_json_success( [
            'total'           => $total,
            'by_status'       => $by_status,
            'student_id'      => $user_id,
            'instructor_name' => get_userdata( $user_id )->display_name ?? '',
        ] );
    }

    /**
     * Bulk-enroll a list of pre-existing students into a single course.
     * Body: emails (newline-separated), course_id.
     * Returns counts + the list of unregistered/already-enrolled emails for inline display.
     */
    public function ajax_bulk_enroll() : void {
        check_ajax_referer( self::NONCE, 'nonce' );
        $this->authorize();
        $course_id = absint( $_POST['course_id'] ?? 0 );
        $raw = sanitize_textarea_field( wp_unslash( $_POST['emails'] ?? '' ) );
        if ( !$course_id || get_post_type( $course_id ) !== 'learnkit_course' ) {
            wp_send_json_error( [
                'message' => __( 'Please select a valid course.', 'learnkit' ),
            ] );
        }
        self::require_course( $course_id );
        // Split, trim, dedupe, and keep only well-formed email strings.
        $lines = preg_split( '/[\\r\\n,;]+/', $raw );
        $emails = [];
        foreach ( (array) $lines as $line ) {
            $e = sanitize_email( trim( (string) $line ) );
            if ( $e && is_email( $e ) ) {
                $emails[strtolower( $e )] = $e;
            }
        }
        $emails = array_slice(
            $emails,
            0,
            1000,
            true
        );
        // Hard cap per request.
        if ( empty( $emails ) ) {
            wp_send_json_error( [
                'message' => __( 'Add at least one valid email.', 'learnkit' ),
            ] );
        }
        // Physical Institute add-on — same mode + branch apply to the batch.
        $bulk_mode = 'online';
        $bulk_branch_id = 0;
        global $wpdb;
        $enrolled = 0;
        $skipped_known = [];
        // already enrolled
        $not_registered = [];
        // email → no WP user
        $invalid_typed = [];
        // raw lines we couldn't parse
        // Re-walk the raw input so we can also report lines that didn't pass `is_email` once.
        foreach ( (array) $lines as $line ) {
            $line = trim( (string) $line );
            if ( '' === $line ) {
                continue;
            }
            $clean = sanitize_email( $line );
            if ( !$clean || !is_email( $clean ) ) {
                $invalid_typed[] = $line;
            }
        }
        foreach ( $emails as $email ) {
            $user = get_user_by( 'email', $email );
            if ( !$user ) {
                $not_registered[] = $email;
                continue;
            }
            $existing = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}learnkit_enrollments WHERE user_id = %d AND course_id = %d", $user->ID, $course_id ) );
            if ( $existing ) {
                $skipped_known[] = $email;
                continue;
            }
            $ok = $wpdb->insert( $wpdb->prefix . 'learnkit_enrollments', [
                'user_id'       => $user->ID,
                'course_id'     => $course_id,
                'status'        => 'active',
                'delivery_mode' => $bulk_mode ?? 'online',
                'branch_id'     => $bulk_branch_id ?? 0,
                'enrolled_at'   => current_time( 'mysql' ),
            ], [
                '%d',
                '%d',
                '%s',
                '%s',
                '%d',
                '%s'
            ] );
            if ( false !== $ok ) {
                $enrolled++;
                do_action(
                    'learnkit_student_enrolled',
                    (int) $user->ID,
                    $course_id,
                    'manual_bulk'
                );
            }
        }
        wp_send_json_success( [
            'enrolled'        => $enrolled,
            'already'         => $skipped_known,
            'not_registered'  => $not_registered,
            'invalid'         => $invalid_typed,
            'total_processed' => count( $emails ) + count( $invalid_typed ),
        ] );
    }

    /**
     * Process a chunk of bulk-enrollment emails.
     *
     * Receives a JSON-array of pre-deduplicated emails (the client already
     * normalised, de-duped, and validated locally). Caps the slice server-side
     * at MAX_CHUNK so a malicious payload can't bypass the chunking and stall
     * the request. Returns per-email outcome rows so the caller can render
     * granular progress + skipped-row details.
     *
     * Reuses the same insert path as `ajax_bulk_enroll()` so audit hooks
     * (`learnkit_student_enrolled` with the `manual_bulk` source) continue
     * to fire identically.
     */
    public function ajax_bulk_enroll_chunk() : void {
        check_ajax_referer( self::NONCE, 'nonce' );
        $this->authorize();
        $course_id = absint( $_POST['course_id'] ?? 0 );
        if ( !$course_id || get_post_type( $course_id ) !== 'learnkit_course' ) {
            wp_send_json_error( [
                'message' => __( 'Please select a valid course.', 'learnkit' ),
            ], 400 );
        }
        self::require_course( $course_id );
        // Hard cap — chunking is a client convention; the server enforces it
        // so one well-formed request can't accidentally re-introduce the long
        // blocking behaviour we're moving away from.
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- list or JSON string; learnkit_email_lines() sanitizes, de-duplicates and caps it on the next line.
        $emails_input = ( isset( $_POST['emails'] ) ? wp_unslash( $_POST['emails'] ) : [] );
        $raw_emails = learnkit_email_lines( $emails_input, 25 );
        // Physical Institute add-on — same submitted mode + branch apply to
        // every email in the chunk (the bulk panel posts a single pair).
        $bulk_mode = 'online';
        $bulk_branch_id = 0;
        global $wpdb;
        $results = [];
        // [ [ email, status, reason? ], ... ]
        foreach ( $raw_emails as $line ) {
            $email = sanitize_email( $line );
            if ( !$email || !is_email( $email ) ) {
                $results[] = [
                    'email'  => $line,
                    'status' => 'invalid',
                ];
                continue;
            }
            $user = get_user_by( 'email', $email );
            if ( !$user ) {
                $results[] = [
                    'email'  => $email,
                    'status' => 'not_registered',
                ];
                continue;
            }
            $existing = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}learnkit_enrollments WHERE user_id = %d AND course_id = %d", $user->ID, $course_id ) );
            if ( $existing ) {
                $results[] = [
                    'email'  => $email,
                    'status' => 'already',
                ];
                continue;
            }
            $ok = $wpdb->insert( $wpdb->prefix . 'learnkit_enrollments', [
                'user_id'       => $user->ID,
                'course_id'     => $course_id,
                'status'        => 'active',
                'delivery_mode' => $bulk_mode,
                'branch_id'     => $bulk_branch_id,
                'enrolled_at'   => current_time( 'mysql' ),
            ], [
                '%d',
                '%d',
                '%s',
                '%s',
                '%d',
                '%s'
            ] );
            if ( false !== $ok ) {
                $results[] = [
                    'email'  => $email,
                    'status' => 'enrolled',
                ];
                do_action(
                    'learnkit_student_enrolled',
                    (int) $user->ID,
                    $course_id,
                    'manual_bulk'
                );
            } else {
                $results[] = [
                    'email'  => $email,
                    'status' => 'failed',
                ];
            }
        }
        wp_send_json_success( [
            'results' => $results,
        ] );
    }

    public function ajax_enroll() : void {
        check_ajax_referer( self::NONCE, 'nonce' );
        $this->authorize();
        $user_id = absint( $_POST['user_id'] ?? 0 );
        $course_id = absint( $_POST['course_id'] ?? 0 );
        if ( !$user_id || !$course_id ) {
            wp_send_json_error( [
                'message' => __( 'Please choose a student and course.', 'learnkit' ),
            ] );
        }
        if ( get_post_type( $course_id ) !== 'learnkit_course' ) {
            wp_send_json_error( [
                'message' => __( 'Invalid course.', 'learnkit' ),
            ] );
        }
        self::require_course( $course_id );
        global $wpdb;
        $existing = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}learnkit_enrollments WHERE user_id = %d AND course_id = %d", $user_id, $course_id ) );
        if ( $existing ) {
            wp_send_json_error( [
                'message' => __( 'Student is already enrolled in this course.', 'learnkit' ),
            ] );
        }
        // Physical Institute add-on: resolve delivery mode + branch.
        $mode = 'online';
        $branch_id = 0;
        $ok = $wpdb->insert( $wpdb->prefix . 'learnkit_enrollments', [
            'user_id'       => $user_id,
            'course_id'     => $course_id,
            'status'        => 'active',
            'delivery_mode' => $mode,
            'branch_id'     => $branch_id,
            'enrolled_at'   => current_time( 'mysql' ),
        ], [
            '%d',
            '%d',
            '%s',
            '%s',
            '%d',
            '%s'
        ] );
        if ( false === $ok ) {
            wp_send_json_error( [
                'message' => __( 'Could not save the enrollment.', 'learnkit' ),
            ] );
        }
        do_action(
            'learnkit_student_enrolled',
            $user_id,
            $course_id,
            'manual'
        );
        wp_send_json_success( [
            'message' => __( 'Student enrolled successfully.', 'learnkit' ),
        ] );
    }

    /* ─── Email template integration ─────────────────────────────────────── */
    public function register_email_event( $events ) {
        if ( !is_array( $events ) ) {
            $events = [];
        }
        $events[self::EMAIL_EVENT] = [
            'label'   => __( 'Manual Enrollment — Account Created', 'learnkit' ),
            'title'   => __( 'Welcome to {site_name} — your login details', 'learnkit' ),
            'message' => '<p>' . esc_html__( 'Hi {first_name},', 'learnkit' ) . '</p>' . '<p>' . esc_html__( 'An account has been created for you on {site_name}. You can sign in with the credentials below.', 'learnkit' ) . '</p>' . '<table role="presentation" style="width:100%;background:#f8fafc;border:1px solid #e5e7eb;border-radius:8px;padding:14px 16px;margin:14px 0;font-size:13.5px;color:#0f172a;"><tr><td><strong>' . esc_html__( 'Login email:', 'learnkit' ) . '</strong> {email}<br><strong>' . esc_html__( 'Password:', 'learnkit' ) . '</strong> <code style="font-family:monospace;background:#fff;padding:2px 6px;border-radius:4px;border:1px solid #e2e8f0;">{password}</code></td></tr></table>' . '<p style="text-align:center;margin:18px 0;"><a href="{dashboard_url}" class="btn" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Login to Dashboard', 'learnkit' ) . '</a></p>' . '<p style="font-size:12.5px;color:#64748b;">' . esc_html__( 'For your security, please change your password from your profile after signing in.', 'learnkit' ) . '</p>',
        ];
        return $events;
    }

    public static function send_credentials_email(
        int $user_id,
        string $email,
        string $name,
        string $password
    ) : bool {
        $first = ( strtok( $name, ' ' ) ?: $name );
        // Build the data payload the template + branded HTML wrapper will use.
        $dashboard_url = ( function_exists( 'learnkit_dashboard_url' ) ? learnkit_dashboard_url() : wp_login_url() );
        $data = [
            'first_name'    => $first,
            'name'          => $name,
            'email'         => $email,
            'password'      => $password,
            'login_url'     => wp_login_url(),
            'dashboard_url' => $dashboard_url,
            'action_url'    => $dashboard_url,
        ];
        // Route through the standard email channel so we get:
        //  - branded HTML layout (header bar, footer, button styling)
        //  - admin-editable template (Notifications → Email Templates)
        //  - SMTP plugin compatibility via wp_mail()
        if ( class_exists( '\\LearnKit\\Modules\\NotificationEmail' ) && method_exists( '\\LearnKit\\Modules\\NotificationEmail', 'send' ) ) {
            $events = \LearnKit_Notification_Engine::get_events();
            $evt = $events[self::EMAIL_EVENT] ?? [];
            $title = \LearnKit_Notification_Engine::resolve_template( $evt['title'] ?? '', $data );
            $message = \LearnKit_Notification_Engine::resolve_template( $evt['message'] ?? '', $data );
            return \LearnKit\Modules\NotificationEmail::send(
                $user_id,
                self::EMAIL_EVENT,
                $data,
                $title,
                $message
            );
        }
        // Fallback if the notification module is unavailable.
        $subject = strtr( __( 'Welcome to {site_name} — your login details', 'learnkit' ), [
            '{site_name}' => get_bloginfo( 'name' ),
        ] );
        $body = strtr( __( "Hi {first_name},\n\nAn account has been created for you on {site_name}.\n\nLogin email: {email}\nPassword: {password}\n\nLogin: {dashboard_url}\n\nPlease change your password after signing in.", 'learnkit' ), [
            '{first_name}'    => $first,
            '{site_name}'     => get_bloginfo( 'name' ),
            '{email}'         => $email,
            '{password}'      => $password,
            '{dashboard_url}' => $dashboard_url,
        ] );
        return learnkit_send_email( $email, $subject, $body );
    }

}
