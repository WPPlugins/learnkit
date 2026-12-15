<?php

/**
 * Public — Single Course page template.
 *
 * @package LearnKit
 */
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
$course_id = get_the_ID();
$user_id = get_current_user_id();
$can_manage = \LearnKit\Core\Access::can_manage_course( (int) $course_id );
// $is_enrolled is derived below alongside $cta_state so a single state
// machine drives the CTA branch and the lesson-access gating.
// Returning-student offer (loyalty discount on the currently-active batch,
// or the batch URL the user is viewing). Resolved once here so the purchase
// card price block AND the countdown timer bar read the same source of
// truth — they have to stay in lockstep or the UX gets confusing.
//
// Eligibility is decided entirely by the resolver (audience matcher for
// rules-based loyalty, alumni check for the legacy fallback). We do NOT
// pre-gate on `$is_enrolled` here because that helper only returns true
// for status='active' rows — a past student whose enrollment is
// `inactive`/`completed` would be wrongly excluded from a "returning
// student" offer aimed at exactly them. A logged-out visitor naturally
// resolves to null because the resolver bails on user_id = 0.
$lk_enrolled_offer = null;
// Add-ons may suppress the loyalty/batch offer (e.g. WooCommerce mode, where
// pricing is owned by WC and discounts are delivered via WC coupons).
$lk_enrolled_offer = apply_filters( 'learnkit_enrolled_offer', $lk_enrolled_offer, $course_id );
// Meta
$price_type = ( get_post_meta( $course_id, '_learnkit_price_type', true ) ?: 'free' );
$price = (float) get_post_meta( $course_id, '_learnkit_price', true );
$sale_price = (float) get_post_meta( $course_id, '_learnkit_sale_price', true );
$sale_end = (string) get_post_meta( $course_id, '_learnkit_sale_end_date', true );
// WooCommerce engine selected but WC is inactive → paid courses can't be
// purchased. One flag drives BOTH the fail-safe price and CTA so they stay
// consistent. (The WC-active-but-no-product case is handled by Frontend's
// price/CTA filters below.) Shared with the course cards via the helper.
$lk_wc_unavailable = function_exists( 'learnkit_wc_engine_unavailable' ) && learnkit_wc_engine_unavailable();
// Sale window check — same source of truth the checkout charges by
// (OrderManager::get_course_price honours sale_start/sale_end dates).
// A bare `$sale_price > 0` kept showing the sale price after the offer
// expired, even though the countdown timer correctly disappeared.
$sale_active = !empty( \LearnKit\Modules\OrderManager::get_course_price( $course_id )['sale_active'] );
// ── CTA state machine ─────────────────────────────────────────────────────
//
// Drives the Enroll / Start Learning / Suspended / Pending-Payment button
// AND the lesson-access gating used further down (via $is_enrolled). One
// derivation, one read.
//
// State values:
//   'learn'           → user has access (enrollment.status in active, completed)
//   'suspended'       → admin-imposed hold; no clickable button
//   'pending_payment' → no enrollment yet but pending/processing order exists
//   'enroll_now'      → no access, paid course → checkout
//   'enroll_free'     → no access, free course → free-enroll form
//
// Cancelled/expired/terminated rows fall through to enroll_now/enroll_free
// — clicking either runs Enrollment::enroll() which detects the existing
// non-active row and triggers reactivate() (committed in ec5cc2f). Same
// label as a brand-new student per UX decision.
//
// TODO: extract to learnkit_get_course_cta_state( $user_id, $course_id, $price_type )
//       for reuse in archive cards + dashboard widgets.
// TODO (WooCommerce): pending_payment detection only checks wp_learnkit_orders.
//       WC checkouts that haven't completed yet won't surface as "Awaiting
//       Payment Approval" here — out of scope for this fix.
$cta_state = ( 'free' === $price_type ? 'enroll_free' : 'enroll_now' );
if ( $user_id ) {
    $enrollment_row = \LearnKit\Modules\Enrollment::get_enrollment( $user_id, $course_id );
    if ( $enrollment_row ) {
        $st = $enrollment_row->status;
        if ( in_array( $st, ['active', 'completed'], true ) ) {
            $cta_state = 'learn';
        } elseif ( 'suspended' === $st ) {
            $cta_state = 'suspended';
        }
        // else: cancelled / expired / terminated → leave default enroll_now / enroll_free.
    } else {
        // Gated pending-order check — runs only when logged in AND not enrolled,
        // so the extra query doesn't fire for the common active-enrollment path
        // or for logged-out visitors.
        global $wpdb;
        $has_pending_order = (bool) $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM {$wpdb->prefix}learnkit_orders\n\t\t\t WHERE user_id = %d AND course_id = %d\n\t\t\t   AND status IN ('pending','processing')\n\t\t\t LIMIT 1", $user_id, $course_id ) );
        if ( $has_pending_order ) {
            $cta_state = 'pending_payment';
        }
    }
}
// Lesson-access gate used throughout the rest of the template (drip_map, the
// curriculum-list link/badge logic, the enrolled-only summary block at the
// bottom). Both active and completed count as "has access"; suspended /
// pending / cancelled / etc. do not.
$is_enrolled = 'learn' === $cta_state;
// Prerequisites gate (logged-in, not-yet-enrolled users with unmet required
// courses). Empty string when the add-on is off, the user is a guest, already
// enrolled, or all prerequisites are met. Shown in place of the enroll/buy CTA.
$lk_prereq_gate = '';
// Compute the sale-end timestamp (UTC seconds) when a countdown should run.
// Treat the stored date as end-of-day in the site's timezone.
$sale_end_ts = 0;
if ( $sale_active && $sale_end && 'free' !== $price_type ) {
    try {
        $_lk_tz = ( function_exists( 'wp_timezone' ) ? wp_timezone() : new DateTimeZone('UTC') );
        $_lk_dt = DateTime::createFromFormat( 'Y-m-d H:i:s', $sale_end . ' 23:59:59', $_lk_tz );
        if ( $_lk_dt ) {
            $_ts = $_lk_dt->getTimestamp();
            if ( $_ts > time() ) {
                $sale_end_ts = $_ts;
            }
        }
    } catch ( Exception $e ) {
        /* ignore — no timer */
    }
}
// Pre-launch countdown / gating (global setting must be on).
$lk_pl_on = (bool) get_option( 'learnkit_prelaunch_timer', 0 );
$lk_pl_start = ( $lk_pl_on ? trim( (string) get_post_meta( $course_id, '_learnkit_course_start_date', true ) ) : '' );
$lk_pl_ts = 0;
if ( $lk_pl_start ) {
    try {
        $_pltz = ( function_exists( 'wp_timezone' ) ? wp_timezone() : new DateTimeZone('UTC') );
        $_pldt = date_create( $lk_pl_start, $_pltz );
        if ( $_pldt ) {
            $lk_pl_ts = $_pldt->getTimestamp();
        }
    } catch ( Exception $e ) {
        /* no timer */
    }
}
$lk_pl_future = $lk_pl_ts > time();
$lk_pl_early = (int) get_post_meta( $course_id, '_learnkit_enrollment_before_start', true );
$lk_pl_block = $lk_pl_future && !$lk_pl_early;
// Mode 1: hide enroll until start
$lk_pl_label = ( $lk_pl_future ? wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $lk_pl_ts ) : '' );
$duration = get_post_meta( $course_id, '_learnkit_duration', true );
$level = get_post_meta( $course_id, '_learnkit_level', true );
$language = get_post_meta( $course_id, '_learnkit_language', true );
$intro_url = get_post_meta( $course_id, '_learnkit_intro_url', true );
$intro_src = ( get_post_meta( $course_id, '_learnkit_intro_source', true ) ?: 'youtube' );
$outcomes = get_post_meta( $course_id, '_learnkit_outcomes', true );
$requirements = get_post_meta( $course_id, '_learnkit_requirements', true );
$audience = get_post_meta( $course_id, '_learnkit_target_audience', true );
$max_students = (int) get_post_meta( $course_id, '_learnkit_max_students', true );
$avg = (float) get_post_meta( $course_id, '_learnkit_avg_rating', true );
$rev_count = (int) get_post_meta( $course_id, '_learnkit_review_count', true );
$fake_students = (int) get_post_meta( $course_id, '_learnkit_fake_students', true );
$students = ( $fake_students > 0 ? $fake_students : \LearnKit\Modules\CourseManager::get_enrollment_count( $course_id ) );
$curriculum = \LearnKit\Modules\CurriculumBuilder::get_visible_curriculum( $course_id );
// Lesson totals
$lesson_count = 0;
foreach ( $curriculum as $section ) {
    $lesson_count += count( $section['items'] );
}
$author_id = (int) get_post_field( 'post_author', $course_id );
$author = get_userdata( $author_id );
$cats = get_the_terms( $course_id, 'learnkit_course_cat' );
// Drip map (for enrolled users). Without the Content Drip module every lesson is unlocked.
$drip_map = [];
// Smart "Start Learning" / "Continue Learning" lesson selection.
//
// Priority 1: first unlocked-AND-not-yet-completed lesson — picks up where
//             the student left off, server-side, no JS required.
// Priority 2: all unlocked items are completed → last completed lesson
//             (lets the student review). The locked next item's reason
//             stays visible in the curriculum list.
// Priority 3: no progress yet → first lesson in the curriculum.
$first_lesson_id = 0;
$first_lesson_item = null;
// Carries lesson_type so learnkit_item_url() can dispatch.
$_continue_label = '';
// optional: surfaced into the button text
// Completed items as "{kind}:{id}" keys (learnkit_item_key()): lesson post N, quiz N and
// assignment N are different items, so a number alone never says which one is done.
$_completed_set = ( $user_id && class_exists( '\\LearnKit\\Modules\\ProgressTracker' ) ? \LearnKit\Modules\ProgressTracker::get_completed_items( $user_id, $course_id ) : [] );
$_flat = [];
foreach ( $curriculum as $section ) {
    foreach ( $section['items'] as $item ) {
        $_flat[] = $item;
    }
}
if ( $_flat ) {
    // P1 — first unlocked, not yet completed
    foreach ( $_flat as $_item ) {
        $_lid = (int) $_item['lesson_id'];
        $learnkit_key = learnkit_item_key( $_item['lesson_type'], $_lid );
        $_available = true;
        if ( $_available && !isset( $_completed_set[$learnkit_key] ) ) {
            $first_lesson_id = $_lid;
            $first_lesson_item = $_item;
            if ( !empty( $_completed_set ) ) {
                $_continue_label = __( 'Continue Learning', 'learnkit' );
            }
            break;
        }
    }
    // P2 — every unlocked item completed → last completed lesson
    if ( !$first_lesson_id && !empty( $_completed_set ) ) {
        foreach ( array_reverse( $_flat ) as $_item ) {
            $_lid = (int) $_item['lesson_id'];
            if ( isset( $_completed_set[learnkit_item_key( $_item['lesson_type'], $_lid )] ) ) {
                $first_lesson_id = $_lid;
                $first_lesson_item = $_item;
                $_continue_label = __( 'Review Course', 'learnkit' );
                break;
            }
        }
    }
    // P3 — fall back to the very first item
    if ( !$first_lesson_id ) {
        $first_lesson_id = (int) $_flat[0]['lesson_id'];
        $first_lesson_item = $_flat[0];
    }
}
// Use learnkit_item_url() so quiz/assignment curriculum rows route through
// /quiz/{id}/ and /assignment/{id}/ instead of get_permalink( $lesson_id )
// which would resolve a quiz id against wp_posts (different table).
$first_lesson_url = ( $first_lesson_item ? learnkit_item_url( $first_lesson_item, $course_id ) : '#' );
// Review summary
$review_summary = \LearnKit\Modules\CourseReview::get_rating_summary( $course_id );
// public/css/learnkit-single-course.css: already enqueued on course pages; this
// covers template overrides rendered elsewhere. Before the header, so it prints in <head>.
wp_enqueue_style( 'learnkit-single-course' );
// Password-protected course and the viewer is neither enrolled nor a manager and has not entered
// the password: the title and WordPress's password form only — no description, curriculum,
// instructor or enrollment controls.
if ( \LearnKit\Core\Access::course_password_blocks( (int) $course_id ) ) {
    learnkit_get_header();
    echo '<div class="lk-course-password-gate" style="max-width:720px;margin:40px auto;padding:0 16px;">';
    echo '<h1 class="lk-course-title">' . esc_html( get_the_title( $course_id ) ) . '</h1>';
    // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core's password form markup (get_the_password_form escapes its own values).
    echo get_the_password_form( $course_id );
    echo '</div>';
    learnkit_get_footer();
    return;
}
learnkit_get_header();
// ── Batch context & old-batch banner ────────────────────────────────────────
global $wpdb;
$learnkit_current_batch = null;
$lk_latest_batch = null;
?>

<div class="lk-single-course">

<?php 
?>

	<?php 
?>

	<!-- ── Hero ───────────────────────────────────────────────────────────── -->
	<div class="lk-course-hero">
		<div class="lk-container">
			<div class="lk-course-hero__inner">

				<div class="lk-course-hero__content">
					<!-- Breadcrumb -->
					<nav class="lk-breadcrumb">
						<a href="<?php 
echo esc_url( learnkit_courses_url() );
?>"><?php 
esc_html_e( 'Courses', 'learnkit' );
?></a>
						<?php 
if ( $cats && !is_wp_error( $cats ) ) {
    ?>
						<span>&rsaquo;</span>
						<a href="<?php 
    echo esc_url( add_query_arg( 'learnkit_cat', $cats[0]->slug, learnkit_courses_url() ) );
    ?>">
							<?php 
    echo esc_html( $cats[0]->name );
    ?>
						</a>
						<?php 
}
?>
						<span>&rsaquo;</span>
						<span>
							<?php 
$lk_crumb_title = get_the_title();
echo esc_html( $lk_crumb_title );
?>
						</span>
					</nav>

					<h1 class="lk-course-hero__title">
						<?php 
$lk_display_title = get_the_title();
echo esc_html( $lk_display_title );
?>
					</h1>
					<p class="lk-course-hero__excerpt"><?php 
echo esc_html( get_the_excerpt() );
?></p>

					<?php 
if ( $sale_end_ts && !$is_enrolled ) {
    ?>
					<div class="lk-sale-countdown" id="lk-sale-countdown" data-end="<?php 
    echo esc_attr( $sale_end_ts );
    ?>" aria-live="polite">
						<span class="lk-sale-countdown__label"><?php 
    esc_html_e( 'Sale ends in', 'learnkit' );
    ?></span>
						<div class="lk-sale-countdown__group">
							<div class="lk-sale-countdown__unit">
								<span class="lk-sale-countdown__value" data-unit="days">00</span>
								<span class="lk-sale-countdown__name"><?php 
    esc_html_e( 'Days', 'learnkit' );
    ?></span>
							</div>
							<div class="lk-sale-countdown__unit">
								<span class="lk-sale-countdown__value" data-unit="hours">00</span>
								<span class="lk-sale-countdown__name"><?php 
    esc_html_e( 'Hours', 'learnkit' );
    ?></span>
							</div>
							<div class="lk-sale-countdown__unit">
								<span class="lk-sale-countdown__value" data-unit="minutes">00</span>
								<span class="lk-sale-countdown__name"><?php 
    esc_html_e( 'Minutes', 'learnkit' );
    ?></span>
							</div>
							<div class="lk-sale-countdown__unit">
								<span class="lk-sale-countdown__value" data-unit="seconds">00</span>
								<span class="lk-sale-countdown__name"><?php 
    esc_html_e( 'Seconds', 'learnkit' );
    ?></span>
							</div>
						</div>
					</div>
					<?php 
}
?>

					<!-- Stats row -->
					<div class="lk-course-hero__stats">
						<?php 
if ( $avg > 0 ) {
    ?>
						<span class="lk-course-hero-stat">
							<span class="lk-stars" style="--rating:<?php 
    echo esc_attr( round( $avg * 2 ) / 2 );
    ?>"></span>
							<strong><?php 
    echo esc_html( number_format( $avg, 1 ) );
    ?></strong>
							<span>(<?php 
    /* translators: %d: count */
    echo esc_html( sprintf( __( '%d ratings', 'learnkit' ), $rev_count ) );
    ?>)</span>
						</span>
						<?php 
}
?>
						<span class="lk-course-hero-stat">
							<span class="dashicons dashicons-groups"></span>
							<?php 
/* translators: %d: number of students */
echo esc_html( sprintf( __( '%d students', 'learnkit' ), $students ) );
?>
						</span>
						<?php 
if ( $duration ) {
    ?>
						<span class="lk-course-hero-stat">
							<span class="dashicons dashicons-clock"></span>
							<?php 
    echo esc_html( $duration );
    ?>
						</span>
						<?php 
}
?>
						<?php 
if ( $level ) {
    ?>
						<span class="lk-course-hero-stat">
							<span class="dashicons dashicons-chart-bar"></span>
							<?php 
    echo esc_html( ucfirst( str_replace( '_', ' ', $level ) ) );
    ?>
						</span>
						<?php 
}
?>
						<?php 
if ( $language ) {
    ?>
						<span class="lk-course-hero-stat">
							<span class="dashicons dashicons-translation"></span>
							<?php 
    echo esc_html( $language );
    ?>
						</span>
						<?php 
}
?>
					</div>

					<!-- Instructor -->
					<?php 
if ( $author ) {
    ?>
					<div class="lk-course-hero__instructor">
						<?php 
    echo get_avatar( $author_id, 32 );
    ?>
						<span><?php 
    /* translators: %s: value */
    echo wp_kses( sprintf( esc_html__( 'Created by %s', 'learnkit' ), '<strong>' . esc_html( $author->display_name ) . '</strong>' ), [
        'strong' => [],
    ] );
    ?></span>
					</div>
					<?php 
}
?>

					<?php 
if ( $lk_pl_future ) {
    ?>
					<div class="lk-sale-countdown lk-prelaunch-countdown" id="lk-prelaunch-countdown" data-end="<?php 
    echo (int) $lk_pl_ts;
    ?>" aria-live="polite">
						<span class="lk-sale-countdown__label"><?php 
    esc_html_e( 'Course starts in', 'learnkit' );
    ?></span>
						<div class="lk-sale-countdown__group">
							<div class="lk-sale-countdown__unit"><span class="lk-sale-countdown__value" data-unit="days">00</span><span class="lk-sale-countdown__name"><?php 
    esc_html_e( 'Days', 'learnkit' );
    ?></span></div>
							<div class="lk-sale-countdown__unit"><span class="lk-sale-countdown__value" data-unit="hours">00</span><span class="lk-sale-countdown__name"><?php 
    esc_html_e( 'Hours', 'learnkit' );
    ?></span></div>
							<div class="lk-sale-countdown__unit"><span class="lk-sale-countdown__value" data-unit="minutes">00</span><span class="lk-sale-countdown__name"><?php 
    esc_html_e( 'Minutes', 'learnkit' );
    ?></span></div>
							<div class="lk-sale-countdown__unit"><span class="lk-sale-countdown__value" data-unit="seconds">00</span><span class="lk-sale-countdown__name"><?php 
    esc_html_e( 'Seconds', 'learnkit' );
    ?></span></div>
						</div>
					</div>
					<?php 
}
?>

					<?php 
if ( get_option( 'learnkit_course_share', 0 ) ) {
    $lk_purl = get_permalink( $course_id );
    $lk_u = rawurlencode( $lk_purl );
    $lk_t = rawurlencode( get_the_title( $course_id ) );
    ?>
					<div class="lk-course-share">
						<span class="lk-course-share__label"><?php 
    esc_html_e( 'Share:', 'learnkit' );
    ?></span>
						<a class="lk-course-share__btn" target="_blank" rel="noopener noreferrer" aria-label="X (Twitter)"
						   href="<?php 
    echo esc_url( 'https://twitter.com/intent/tweet?url=' . $lk_u . '&text=' . $lk_t );
    ?>"><span class="dashicons dashicons-twitter"></span></a>
						<a class="lk-course-share__btn" target="_blank" rel="noopener noreferrer" aria-label="Facebook"
						   href="<?php 
    echo esc_url( 'https://www.facebook.com/sharer/sharer.php?u=' . $lk_u );
    ?>"><span class="dashicons dashicons-facebook-alt"></span></a>
						<a class="lk-course-share__btn" target="_blank" rel="noopener noreferrer" aria-label="LinkedIn"
						   href="<?php 
    echo esc_url( 'https://www.linkedin.com/sharing/share-offsite/?url=' . $lk_u );
    ?>"><span class="dashicons dashicons-linkedin"></span></a>
						<button type="button" class="lk-course-share__btn lk-course-share__copy" data-url="<?php 
    echo esc_attr( esc_url( $lk_purl ) );
    ?>" aria-label="<?php 
    esc_attr_e( 'Copy link', 'learnkit' );
    ?>"><span class="dashicons dashicons-admin-links"></span></button>
					</div>
					<?php 
}
?>
				</div>

				<?php 
if ( $is_enrolled ) {
    ?>
				<!-- Minimal enrolled-student card — feature image + single CTA + slim
				     feature list. Replaces the full purchase card (price, video, sale
				     countdown, loyalty offer, refund badge) when the student already
				     has access. Spec: no price / no sale timer / no marketing — feature
				     image keeps the visual anchor, button drives the action, includes
				     list reminds what they get. -->
				<aside class="lk-course-enrolled-card" id="lk-enrolled-card">
					<?php 
    if ( has_post_thumbnail( $course_id ) ) {
        ?>
					<div class="lk-course-enrolled-card__thumb">
						<?php 
        echo get_the_post_thumbnail( $course_id, 'large' );
        ?>
					</div>
					<?php 
    }
    ?>

					<div class="lk-course-enrolled-card__body">
						<a href="<?php 
    echo esc_url( $first_lesson_url );
    ?>"
						   class="lk-btn lk-btn--primary lk-btn--block lk-btn--lg">
							<?php 
    if ( $_continue_label ) {
        echo esc_html( $_continue_label );
    } elseif ( empty( $_completed_set ) ) {
        esc_html_e( 'Start Learning', 'learnkit' );
    } else {
        esc_html_e( 'Continue Learning', 'learnkit' );
    }
    ?>
						</a>

						<?php 
    // Per spec: lessons / certificate (if enabled) / access on all
    // devices. Same certificate-availability logic
    // Certificate::on_course_completed actually uses — course meta
    // first, default template fallback.
    $lk_enrolled_has_cert = (int) get_post_meta( $course_id, '_learnkit_certificate_id', true );
    ?>
						<ul class="lk-course-includes">
							<?php 
    if ( $lesson_count ) {
        ?>
							<li><span class="dashicons dashicons-video-alt3"></span>
							    <?php 
        /* translators: %d: number of lessons */
        echo esc_html( sprintf( __( '%d lessons', 'learnkit' ), $lesson_count ) );
        ?></li>
							<?php 
    }
    ?>
							<?php 
    if ( $lk_enrolled_has_cert ) {
        ?>
							<li><span class="dashicons dashicons-image-filter"></span>
							    <?php 
        esc_html_e( 'Certificate of completion', 'learnkit' );
        ?></li>
							<?php 
    }
    ?>
							<li><span class="dashicons dashicons-smartphone"></span>
							    <?php 
    esc_html_e( 'Access on all devices', 'learnkit' );
    ?></li>
						</ul>
					</div>
				</aside>
				<?php 
} else {
    ?>
				<!-- Sticky purchase card (desktop) — full marketing surface for
				     non-enrolled / suspended / pending-payment states. -->
				<aside class="lk-course-purchase-card" id="lk-purchase-card">
					<?php 
    $lk_intro_media = ( $intro_url && 'none' !== $intro_src ? \LearnKit\Modules\MediaEmbed::parse( $intro_url ) : null );
    if ( $lk_intro_media && !is_wp_error( $lk_intro_media ) ) {
        ?>
					<div class="lk-course-purchase-card__media">
						<?php 
        \LearnKit\Modules\MediaEmbed::output( $lk_intro_media, [
            'class' => ( 'iframe' === $lk_intro_media['kind'] ? '' : 'lk-course-intro-video' ),
            'title' => get_the_title( $course_id ),
        ] );
        ?>
					</div>
					<?php 
    } else {
        ?>
					<div class="lk-course-purchase-card__thumb">
						<?php 
        echo get_the_post_thumbnail( $course_id, 'large' );
        ?>
					</div>
					<?php 
    }
    ?>

					<div class="lk-course-purchase-card__body">
						<!-- Price -->
						<?php 
    $lk_regular_price_html = '<span class="lk-price lk-price--large">' . esc_html( learnkit_format_price( $price ) ) . '</span>';
    ob_start();
    ?>
						<div class="lk-purchase-price" id="lk-purchase-price" data-regular-html="<?php 
    echo esc_attr( $lk_regular_price_html );
    ?>">
							<?php 
    $lk_offer_price_done = false;
    ?>
							<?php 
    if ( $lk_offer_price_done ) {
        ?>
							<?php 
    } elseif ( 'free' === $price_type ) {
        ?>
								<span class="lk-price lk-price--free lk-price--large"><?php 
        esc_html_e( 'Free', 'learnkit' );
        ?></span>
							<?php 
    } elseif ( $sale_active ) {
        ?>
								<span class="lk-price lk-price--sale lk-price--large"><?php 
        echo esc_html( learnkit_format_price( $sale_price ) );
        ?></span>
								<span class="lk-price lk-price--original"><?php 
        echo esc_html( learnkit_format_price( $price ) );
        ?></span>
							<?php 
    } else {
        ?>
								<span class="lk-price lk-price--large"><?php 
        echo esc_html( learnkit_format_price( $price ) );
        ?></span>
							<?php 
    }
    ?>
						</div>

						<?php 
    $lk_price_block = ob_get_clean();
    // Fail-safe: WC engine but WC inactive + paid course → the native
    // block shows a misleading $0/Free. Replace with a neutral state so
    // the price stays consistent with the disabled CTA below.
    if ( $lk_wc_unavailable && 'paid' === $price_type ) {
        $lk_price_block = '<div class="lk-purchase-price" id="lk-purchase-price"><span class="lk-price lk-price--large lk-price--unavailable">' . esc_html__( 'Price unavailable', 'learnkit' ) . '</span></div>';
    }
    // WooCommerce mode replaces the block with the product's price HTML;
    // native mode passes it through.
    echo wp_kses( apply_filters(
        'learnkit_course_price_html',
        $lk_price_block,
        $course_id,
        'single'
    ), learnkit_allowed_inline_html() );
    ?>

<?php 
    ?>

						<!-- Enroll / Continue / Preview / Suspended / Pending-Payment -->
						<?php 
    if ( $is_enrolled ) {
        ?>
						<a href="<?php 
        echo esc_url( $first_lesson_url );
        ?>"
						   class="lk-btn lk-btn--primary lk-btn--block lk-btn--lg">
							<?php 
        // Label reflects the auto-resolved target: no progress
        // → "Start Learning", mid-course → "Continue Learning",
        // fully complete → "Review Course".
        if ( $_continue_label ) {
            echo esc_html( $_continue_label );
        } elseif ( empty( $_completed_set ) ) {
            esc_html_e( 'Start Learning', 'learnkit' );
        } else {
            esc_html_e( 'Continue Learning', 'learnkit' );
        }
        ?>
						</a>
						<?php 
    } elseif ( 'suspended' === $cta_state ) {
        ?>
						<div class="lk-btn lk-btn--block lk-btn--lg lk-btn--disabled" role="alert" aria-disabled="true">
							<?php 
        esc_html_e( 'Enrollment Suspended — Contact Admin', 'learnkit' );
        ?>
						</div>
						<?php 
    } elseif ( 'pending_payment' === $cta_state ) {
        ?>
						<div class="lk-btn lk-btn--block lk-btn--lg lk-btn--disabled" role="status" aria-disabled="true">
							<?php 
        esc_html_e( 'Enrollment Pending — Awaiting Payment Approval', 'learnkit' );
        ?>
						</div>
						<?php 
    } elseif ( $can_manage ) {
        ?>
						<a href="<?php 
        echo esc_url( $first_lesson_url );
        ?>"
						   class="lk-btn lk-btn--secondary lk-btn--block lk-btn--lg">
							<?php 
        esc_html_e( 'Preview as Instructor', 'learnkit' );
        ?>
						</a>
						<?php 
    } elseif ( '' !== $lk_prereq_gate ) {
        ?>
						<?php 
        echo wp_kses_post( $lk_prereq_gate );
        ?>
						<?php 
    } elseif ( $lk_pl_block ) {
        ?>
						<div class="lk-btn lk-btn--block lk-btn--lg lk-btn--disabled" role="status" aria-disabled="true">
							<?php 
        /* translators: %s: value */
        echo esc_html( sprintf( __( 'Enrolling opens %s', 'learnkit' ), esc_html( $lk_pl_label ) ) );
        ?>
						</div>
						<?php 
    } elseif ( 'free' === $price_type ) {
        ?>
						<form method="post" action="<?php 
        echo esc_url( admin_url( 'admin-post.php' ) );
        ?>">
							<?php 
        wp_nonce_field( 'learnkit_enroll_' . $course_id, 'lk_enroll_nonce' );
        ?>
							<input type="hidden" name="action"    value="learnkit_enroll">
							<input type="hidden" name="course_id" value="<?php 
        echo (int) $course_id;
        ?>">
							<button type="submit" class="lk-btn lk-btn--primary lk-btn--block lk-btn--lg">
								<?php 
        esc_html_e( 'Enroll for Free', 'learnkit' );
        ?>
							</button>
						</form>
						<?php 
    } else {
        // Propagate the batch context into checkout so the cart
        // can apply the loyalty/batch discount and the resulting
        // order total + confirmation email read the
        // discounted amount the student saw on this page.
        // Priority: explicit batch URL (`$learnkit_current_batch`)
        // → the active batch driving `$lk_enrolled_offer`.
        $lk_checkout_args = [
            'lk_action' => 'checkout',
            'course_id' => $course_id,
        ];
        // Fail-safe: WooCommerce is the selected engine but WC is
        // inactive — don't route students into the native $0
        // checkout; show a disabled CTA instead.
        if ( $lk_wc_unavailable ) {
            ?>
						<div class="lk-btn lk-btn--block lk-btn--lg lk-btn--disabled" role="status" aria-disabled="true">
							<?php 
            esc_html_e( 'Enrollment temporarily unavailable', 'learnkit' );
            ?>
						</div>
						<?php 
        } else {
            ob_start();
            ?>
						<a href="<?php 
            echo esc_url( \LearnKit\Modules\Checkout::action_url( 'checkout', (int) $course_id, array_diff_key( $lk_checkout_args, [
                'lk_action' => 1,
                'course_id' => 1,
            ] ) ) );
            ?>"
						   class="lk-btn lk-btn--primary lk-btn--block lk-btn--lg">
							<?php 
            esc_html_e( 'Enroll Now', 'learnkit' );
            ?>
						</a>
						<?php 
            // WooCommerce mode swaps this for a WC add-to-cart button.
            echo wp_kses( apply_filters( 'learnkit_course_paid_cta_html', ob_get_clean(), $course_id ), learnkit_allowed_inline_html() );
        }
        ?>
						<?php 
    }
    ?>

						<?php 
    if ( $lk_pl_future && $lk_pl_early ) {
        ?>
						<p class="lk-prelaunch-note" style="margin-top:10px;font-size:13px;color:var(--lk-gray-600,#64748b);"><?php 
        /* translators: %s: course title */
        echo esc_html( sprintf( __( 'Course starts %s', 'learnkit' ), esc_html( $lk_pl_label ) ) );
        ?></p>
						<?php 
    }
    ?>

						<!-- Includes -->
						<ul class="lk-course-includes">
							<?php 
    if ( $lesson_count ) {
        ?>
							<li><span class="dashicons dashicons-video-alt3"></span>
							    <?php 
        /* translators: %d: number of lessons */
        echo esc_html( sprintf( __( '%d lessons', 'learnkit' ), $lesson_count ) );
        ?></li>
							<?php 
    }
    ?>
							<?php 
    if ( $duration ) {
        ?>
							<li><span class="dashicons dashicons-clock"></span>
							    <?php 
        echo esc_html( $duration );
        ?></li>
							<?php 
    }
    ?>
							<li><span class="dashicons dashicons-smartphone"></span>
							    <?php 
    esc_html_e( 'Access on all devices', 'learnkit' );
    ?></li>
<?php 
    ?>
						</ul>

						<?php 
    ?>
					</div>
				</aside>
				<?php 
}
?>

			</div>
		</div>
	</div><!-- .lk-course-hero -->

	<!-- ── Body ──────────────────────────────────────────────────────────── -->
	<div class="lk-container lk-course-body">
		<div class="lk-course-body__main">

<?php 
?>

			<!-- What you'll learn -->
			<?php 
if ( $outcomes ) {
    $outcome_lines = array_filter( array_map( 'trim', explode( "\n", $outcomes ) ) );
    ?>
			<div class="lk-course-section lk-card">
				<h2><?php 
    esc_html_e( 'What You Will Learn', 'learnkit' );
    ?></h2>
				<ul class="lk-outcomes-grid">
					<?php 
    foreach ( $outcome_lines as $line ) {
        ?>
					<li><span class="dashicons dashicons-yes-alt"></span><?php 
        echo esc_html( $line );
        ?></li>
					<?php 
    }
    ?>
				</ul>
			</div>
			<?php 
}
?>

			<!-- Description (rendered above Curriculum so the page reads
			     "what is this course" → "what will I learn" → "how is
			     it structured", matching the intended UX hierarchy). -->
			<div class="lk-course-section lk-card">
				<h2><?php 
esc_html_e( 'Course Description', 'learnkit' );
?></h2>
				<div class="lk-course-description">
					<?php 
the_content();
?>
				</div>
			</div>

			<!-- Curriculum -->
			<?php 
if ( $curriculum ) {
    ?>
			<div class="lk-course-section lk-card" id="lk-curriculum">
				<div class="lk-card-header">
					<h2><?php 
    esc_html_e( 'Curriculum', 'learnkit' );
    ?></h2>
					<span class="lk-curriculum-meta">
						<?php 
    /* translators: 1: number of sections, 2: number of lessons */
    echo esc_html( sprintf( __( '%1$d sections &bull; %2$d lessons', 'learnkit' ), count( $curriculum ), $lesson_count ) );
    ?>
					</span>
				</div>
				<div class="lk-curriculum-accordion">
					<?php 
    $lk_first_open = (bool) get_option( 'learnkit_topics_first_open', 1 );
    foreach ( $curriculum as $idx => $section ) {
        ?>
					<div class="lk-ca-section" data-section="<?php 
        echo (int) $section['section_id'];
        ?>">
						<button type="button" class="lk-ca-section-header" aria-expanded="<?php 
        echo ( 0 === $idx && $lk_first_open ? 'true' : 'false' );
        ?>">
							<span class="lk-ca-section-title"><?php 
        echo esc_html( $section['title'] );
        ?></span>
							<span class="lk-ca-section-count">
								<?php 
        /* translators: %d: number of lessons */
        echo esc_html( sprintf( __( '%d lessons', 'learnkit' ), count( $section['items'] ) ) );
        ?>
							</span>
							<span class="lk-ca-chevron dashicons dashicons-arrow-down-alt2"></span>
						</button>
						<div class="lk-ca-section-body" <?php 
        echo ( 0 !== $idx || !$lk_first_open ? 'hidden' : '' );
        ?>>
							<?php 
        foreach ( $section['items'] as $item ) {
            $lid = $item['lesson_id'];
            $learnkit_ikey = learnkit_item_key( $item['lesson_type'], $lid );
            $available = true;
            $unlock = null;
            // Tick state — driven by ProgressTracker rows captured at the
            // top of the file. For quiz/assignment curriculum rows, lesson_id
            // is the quiz/assignment id (NOT a wp_post ID); the key carries the
            // kind, so quiz N never ticks lesson post N or assignment N.
            $is_completed = isset( $_completed_set[$learnkit_ikey] );
            // learnkit_item_url() dispatches on $item['lesson_type'] so
            // quiz/assignment rows route through their own rewrite rules
            // instead of get_permalink( lesson_id ) resolving against wp_posts.
            $lesson_url = ( ($is_enrolled || $item['is_free_preview']) && $available ? learnkit_item_url( $item, $course_id ) : '' );
            $type_icons = [
                'video'      => 'dashicons-video-alt3',
                'text'       => 'dashicons-text-page',
                'audio'      => 'dashicons-format-audio',
                'pdf'        => 'dashicons-media-document',
                'iframe'     => 'dashicons-embed-generic',
                'quiz'       => 'dashicons-feedback',
                'assignment' => 'dashicons-portfolio',
            ];
            $icon = $type_icons[$item['lesson_type']] ?? 'dashicons-text-page';
            $item_classes = 'lk-ca-item';
            if ( !$available ) {
                $item_classes .= ' lk-ca-item--locked';
            }
            if ( $is_completed ) {
                $item_classes .= ' lk-ca-item--completed';
            }
            ?>
							<div class="<?php 
            echo esc_attr( $item_classes );
            ?>">
								<span class="lk-ca-item__icon dashicons <?php 
            echo esc_attr( $icon );
            ?>"></span>
								<span class="lk-ca-item__title">
									<?php 
            if ( $lesson_url ) {
                ?>
									<a href="<?php 
                echo esc_url( $lesson_url );
                ?>"><?php 
                echo esc_html( $item['lesson_title'] );
                ?></a>
									<?php 
            } else {
                ?>
									<?php 
                echo esc_html( $item['lesson_title'] );
                ?>
									<?php 
            }
            ?>
								</span>
								<?php 
            if ( $item['is_free_preview'] && !$is_enrolled ) {
                ?>
								<span class="lk-badge lk-badge--green lk-ca-free"><?php 
                esc_html_e( 'Preview', 'learnkit' );
                ?></span>
								<?php 
            }
            ?>
								<?php 
            if ( $is_completed ) {
                ?>
								<span class="lk-ca-item__check dashicons dashicons-yes-alt"
								      title="<?php 
                esc_attr_e( 'Completed', 'learnkit' );
                ?>"
								      aria-label="<?php 
                esc_attr_e( 'Completed', 'learnkit' );
                ?>"></span>
								<?php 
            } elseif ( !$available && $unlock ) {
                ?>
								<span class="lk-ca-unlock" title="<?php 
                /* translators: %s: value */
                echo esc_attr( sprintf( __( 'Unlocks %s', 'learnkit' ), $unlock ) );
                ?>">
									<span class="dashicons dashicons-lock"></span>
								</span>
								<?php 
            } elseif ( !$is_enrolled && !$item['is_free_preview'] ) {
                ?>
								<span class="dashicons dashicons-lock lk-ca-lock"></span>
								<?php 
            }
            ?>
								<?php 
            if ( $item['duration'] ) {
                ?>
								<span class="lk-ca-duration"><?php 
                echo esc_html( $item['duration'] );
                ?></span>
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
    ?>
				</div>
			</div>
			<?php 
}
?>

			<!-- Requirements -->
			<?php 
if ( $requirements ) {
    $req_lines = array_filter( array_map( 'trim', explode( "\n", $requirements ) ) );
    ?>
			<div class="lk-course-section lk-card">
				<h2><?php 
    esc_html_e( 'Requirements', 'learnkit' );
    ?></h2>
				<ul class="lk-requirements-list">
					<?php 
    foreach ( $req_lines as $req ) {
        ?>
					<li><?php 
        echo esc_html( $req );
        ?></li>
					<?php 
    }
    ?>
				</ul>
			</div>
			<?php 
}
?>

			<!-- Target audience -->
			<?php 
if ( $audience ) {
    $aud_lines = array_filter( array_map( 'trim', explode( "\n", $audience ) ) );
    ?>
			<div class="lk-course-section lk-card">
				<h2><?php 
    esc_html_e( 'Who This Course Is For', 'learnkit' );
    ?></h2>
				<ul class="lk-audience-list">
					<?php 
    foreach ( $aud_lines as $a ) {
        ?>
					<li><?php 
        echo esc_html( $a );
        ?></li>
					<?php 
    }
    ?>
				</ul>
			</div>
			<?php 
}
?>

			<!-- Instructor bio -->
			<?php 
if ( $author ) {
    ?>
			<div class="lk-course-section lk-card lk-instructor-card">
				<h2><?php 
    esc_html_e( 'Your Instructor', 'learnkit' );
    ?></h2>
				<div class="lk-instructor-profile">
					<?php 
    echo get_avatar(
        $author_id,
        80,
        '',
        '',
        [
            'class' => 'lk-instructor-avatar',
        ]
    );
    ?>
					<div>
						<h3 class="lk-instructor-name"><?php 
    echo esc_html( $author->display_name );
    ?>
							<?php 
    if ( get_option( 'learnkit_instructor_reviewed', 0 ) ) {
        ?>
							<span class="lk-verified-instructor" style="display:inline-flex;align-items:center;gap:4px;margin-left:8px;padding:2px 10px;border-radius:999px;background:#dcfce7;color:#166534;font-size:12px;font-weight:600;vertical-align:middle;"><span class="dashicons dashicons-yes-alt" style="font-size:14px;width:14px;height:14px;"></span><?php 
        esc_html_e( 'Verified Instructor', 'learnkit' );
        ?></span>
							<?php 
    }
    ?>
						</h3>
						<?php 
    $bio = get_user_meta( $author_id, 'description', true );
    ?>
						<?php 
    if ( $bio ) {
        ?>
						<p class="lk-instructor-bio"><?php 
        echo esc_html( $bio );
        ?></p>
						<?php 
    }
    ?>
					</div>
				</div>
			</div>
			<?php 
}
?>

			<!-- Reviews -->
			<div class="lk-course-section lk-card" id="lk-reviews">
				<div class="lk-card-header">
					<h2><?php 
esc_html_e( 'Student Reviews', 'learnkit' );
?></h2>
				</div>

				<?php 
if ( $review_summary['total'] > 0 ) {
    ?>
				<!-- Rating summary -->
				<div class="lk-rating-summary">
					<div class="lk-rating-summary__score">
						<span class="lk-rating-big"><?php 
    echo esc_html( number_format( $review_summary['average'], 1 ) );
    ?></span>
						<span class="lk-stars" style="--rating:<?php 
    echo esc_attr( round( $review_summary['average'] * 2 ) / 2 );
    ?>"></span>
						<span class="lk-rating-total"><?php 
    /* translators: %d: count */
    echo esc_html( sprintf( __( '%d ratings', 'learnkit' ), $review_summary['total'] ) );
    ?></span>
					</div>
					<div class="lk-rating-bars">
						<?php 
    for ($s = 5; $s >= 1; $s--) {
        $cnt = $review_summary['breakdown'][$s] ?? 0;
        $pct = ( $review_summary['total'] ? round( $cnt / $review_summary['total'] * 100 ) : 0 );
        ?>
						<div class="lk-rating-bar-row">
							<span class="lk-rating-bar-stars"><?php 
        echo (int) $s;
        ?> ★</span>
							<div class="lk-rating-bar"><div class="lk-rating-bar__fill" style="width:<?php 
        echo (int) $pct;
        ?>%"></div></div>
							<span class="lk-rating-bar-pct"><?php 
        echo (int) $pct;
        ?>%</span>
						</div>
						<?php 
    }
    ?>
					</div>
				</div>
				<?php 
}
?>

				<!-- Review list - loaded via REST in JS -->
				<div id="lk-review-list" data-course-id="<?php 
echo (int) $course_id;
?>">
					<div class="lk-reviews-loading"><span class="spinner is-active"></span></div>
				</div>

				<!-- Submit review -->
				<?php 
$learnkit_done = 0;
foreach ( $_flat as $_item ) {
    if ( isset( $_completed_set[learnkit_item_key( $_item['lesson_type'], (int) $_item['lesson_id'] )] ) ) {
        $learnkit_done++;
    }
}
$lk_prog = ( $_flat ? (int) round( $learnkit_done / count( $_flat ) * 100 ) : 0 );
$lk_min = (int) get_option( 'learnkit_course_minimum_completion', 0 );
if ( $is_enrolled && is_user_logged_in() && $lk_prog >= $lk_min ) {
    ?>
				<div class="lk-review-form-wrap">
					<h4><?php 
    esc_html_e( 'Leave a Review', 'learnkit' );
    ?></h4>
					<form id="lk-review-form" data-course-id="<?php 
    echo (int) $course_id;
    ?>">
						<div class="lk-star-picker" id="lk-star-picker">
							<?php 
    for ($s = 1; $s <= 5; $s++) {
        ?>
							<span class="lk-star-btn" data-value="<?php 
        echo (int) $s;
        ?>">★</span>
							<?php 
    }
    ?>
						</div>
						<input type="hidden" id="lk-review-rating" value="0">
						<input type="text" id="lk-review-title" placeholder="<?php 
    esc_attr_e( 'Review title (optional)', 'learnkit' );
    ?>" class="lk-input lk-w-full">
						<textarea id="lk-review-body" rows="4" placeholder="<?php 
    esc_attr_e( 'Share your experience…', 'learnkit' );
    ?>" class="lk-input lk-w-full"></textarea>
						<button type="submit" class="lk-btn lk-btn--primary" id="lk-review-submit">
							<?php 
    esc_html_e( 'Submit Review', 'learnkit' );
    ?>
						</button>
					</form>
				</div>
				<?php 
} elseif ( $is_enrolled && is_user_logged_in() && $lk_min > 0 ) {
    ?>
				<p class="lk-review-locked-note"><?php 
    /* translators: %d: percentage */
    echo esc_html( sprintf( __( 'Complete at least %d%% of this course to leave a review.', 'learnkit' ), $lk_min ) );
    ?></p>
				<?php 
}
?>
			</div>

		</div><!-- .lk-course-body__main -->
	</div><!-- .lk-course-body -->

</div><!-- .lk-single-course -->

<?php 
wp_enqueue_script( 'learnkit-single-course' );
wp_add_inline_script( 'learnkit-single-course', 'var learnkitSingleCourse = ' . wp_json_encode( [
    'restUrl'   => esc_url( rest_url( 'learnkit/v1/courses/' ) ),
    'restNonce' => wp_create_nonce( 'wp_rest' ),
    'i18n'      => [
        'linkCopied'           => __( 'Link copied', 'learnkit' ),
        'noReviewsYet'         => __( 'No reviews yet.', 'learnkit' ),
        'couldNotLoadReviews'  => __( 'Could not load reviews.', 'learnkit' ),
        'pleaseSelectAStar'    => __( 'Please select a star rating.', 'learnkit' ),
        'couldNotSubmitReview' => __( 'Could not submit review.', 'learnkit' ),
    ],
] ) . ';', 'before' );
?>

<?php 
learnkit_get_footer();