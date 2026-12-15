<?php

/**
 * Course Card — LearnKit Course 1 variant (modern card layout).
 * Expects: current post to be a learnkit_course in The Loop.
 *
 * @package LearnKit
 */
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
$course_id = get_the_ID();
$thumb = get_the_post_thumbnail_url( $course_id, 'large' );
$cats = get_the_terms( $course_id, 'learnkit_course_cat' );
$primary_cat = ( $cats && !is_wp_error( $cats ) ? $cats[0] : null );
$author_id = (int) get_post_field( 'post_author', $course_id );
$author = get_userdata( $author_id );
// No rating (stars and count, both shown only when $avg > 0) for a password-protected course the viewer has not
// unlocked, as on the course page.
$avg = ( \LearnKit\Core\Access::course_password_blocks( (int) $course_id ) ? 0.0 : (float) get_post_meta( $course_id, '_learnkit_avg_rating', true ) );
$rev_count = (int) get_post_meta( $course_id, '_learnkit_review_count', true );
$fake_students = (int) get_post_meta( $course_id, '_learnkit_fake_students', true );
$students = ( $fake_students > 0 ? $fake_students : (int) get_post_meta( $course_id, '_learnkit_enrollment_count', true ) );
$price_type = ( get_post_meta( $course_id, '_learnkit_price_type', true ) ?: 'free' );
$price = (float) get_post_meta( $course_id, '_learnkit_price', true );
$sale_price = (float) get_post_meta( $course_id, '_learnkit_sale_price', true );
// Sale only displays inside its start/end window — same check checkout uses.
$sale_active = !empty( \LearnKit\Modules\OrderManager::get_course_price( $course_id )['sale_active'] );
$lesson_count = 0;
if ( class_exists( '\\LearnKit\\Modules\\CurriculumBuilder' ) ) {
    $curriculum = \LearnKit\Modules\CurriculumBuilder::get_visible_curriculum( $course_id );
    foreach ( (array) $curriculum as $section ) {
        $lesson_count += ( isset( $section['items'] ) ? count( $section['items'] ) : 0 );
    }
}
// Deterministic gradient per course so each card looks distinct.
$gradients = [
    'linear-gradient(135deg,#fbbf24 0%,#f59e0b 100%)',
    'linear-gradient(135deg,#60a5fa 0%,#3b82f6 100%)',
    'linear-gradient(135deg,#f472b6 0%,#ec4899 100%)',
    'linear-gradient(135deg,#a78bfa 0%,#8b5cf6 100%)',
    'linear-gradient(135deg,#34d399 0%,#10b981 100%)',
    'linear-gradient(135deg,#fb7185 0%,#e11d48 100%)',
    'linear-gradient(135deg,#22d3ee 0%,#0891b2 100%)',
    'linear-gradient(135deg,#fb923c 0%,#ea580c 100%)'
];
$gradient = $gradients[$course_id % count( $gradients )];
?>
<article class="lkc1-card">

	<a class="lkc1-card__thumb" href="<?php 
the_permalink();
?>"
	   style="<?php 
echo ( $thumb ? '' : 'background:' . esc_attr( $gradient ) . ';' );
?>">
		<?php 
if ( $thumb ) {
    ?>
			<img src="<?php 
    echo esc_url( $thumb );
    ?>" alt="<?php 
    the_title_attribute();
    ?>" loading="lazy">
		<?php 
} else {
    ?>
			<span class="lkc1-card__thumb-placeholder">
				<span class="dashicons dashicons-welcome-learn-more"></span>
			</span>
		<?php 
}
?>
	</a>

	<?php 
?>

	<div class="lkc1-card__body">

		<div class="lkc1-card__top">
			<?php 
if ( $primary_cat ) {
    ?>
				<a class="lkc1-pill" href="<?php 
    echo esc_url( add_query_arg( 'learnkit_cat', $primary_cat->slug, learnkit_courses_url() ) );
    ?>">
					<?php 
    echo esc_html( $primary_cat->name );
    ?>
				</a>
			<?php 
} else {
    ?>
				<span class="lkc1-pill lkc1-pill--muted"><?php 
    esc_html_e( 'Course', 'learnkit' );
    ?></span>
			<?php 
}
?>

			<div class="lkc1-card__price">
				<?php 
ob_start();
?>
				<?php 
if ( 'free' === $price_type ) {
    ?>
					<span class="lkc1-price lkc1-price--free"><?php 
    esc_html_e( 'Free', 'learnkit' );
    ?></span>
				<?php 
} elseif ( $sale_active ) {
    ?>
					<span class="lkc1-price"><?php 
    echo esc_html( learnkit_format_price( $sale_price ) );
    ?></span>
					<span class="lkc1-price lkc1-price--old"><?php 
    echo esc_html( learnkit_format_price( $price ) );
    ?></span>
				<?php 
} else {
    ?>
					<span class="lkc1-price"><?php 
    echo esc_html( learnkit_format_price( $price ) );
    ?></span>
				<?php 
}
?>
				<?php 
$lk_card_price = ob_get_clean();
// Fail-safe: WC engine but WC inactive + paid course → don't show the
// misleading native $0 on the card. (Frontend handles WC-active no-product.)
if ( function_exists( 'learnkit_wc_engine_unavailable' ) && learnkit_wc_engine_unavailable() && 'paid' === $price_type ) {
    $lk_card_price = '<span class="lk-price lk-price--unavailable">' . esc_html__( 'Price unavailable', 'learnkit' ) . '</span>';
}
echo wp_kses( apply_filters(
    'learnkit_course_price_html',
    $lk_card_price,
    $course_id,
    'card'
), learnkit_allowed_inline_html() );
?>
			</div>
		</div>

		<h3 class="lkc1-card__title">
			<a href="<?php 
the_permalink();
?>"><?php 
the_title();
?></a>
		</h3>

		<?php 
if ( get_option( 'learnkit_course_excerpt', 0 ) ) {
    ?>
		<p class="lkc1-card__excerpt"><?php 
    echo esc_html( wp_trim_words( get_the_excerpt(), 20 ) );
    ?></p>
		<?php 
}
?>

		<div class="lkc1-card__meta">
			<?php 
if ( get_option( 'learnkit_show_enrolled_count', 1 ) ) {
    ?>
			<span>
				<span class="dashicons dashicons-groups"></span>
				<?php 
    printf( 
        /* translators: %d: number of students */
        esc_html( _n(
            '%d Student',
            '%d Students',
            (int) $students,
            'learnkit'
        ) ),
        (int) $students
     );
    ?>
			</span>
			<?php 
}
?>
			<span>
				<span class="dashicons dashicons-media-document"></span>
				<?php 
printf( 
    /* translators: %d: number of lessons */
    esc_html( _n(
        '%d Lesson',
        '%d Lessons',
        (int) $lesson_count,
        'learnkit'
    ) ),
    (int) $lesson_count
 );
?>
			</span>
		</div>

		<div class="lkc1-card__foot">
			<?php 
if ( $author ) {
    ?>
				<div class="lkc1-card__author">
					<?php 
    echo get_avatar( $author_id, 28 );
    ?>
					<span><?php 
    echo esc_html( $author->display_name );
    ?></span>
				</div>
			<?php 
}
?>

			<?php 
if ( $avg > 0 ) {
    ?>
				<div class="lkc1-card__rating" aria-label="<?php 
    echo esc_attr( sprintf( 
        /* translators: %s: value */
        __( 'Rated %s out of 5', 'learnkit' ),
        number_format( $avg, 1 )
     ) );
    ?>">
					<span class="dashicons dashicons-star-filled"></span>
					<?php 
    echo esc_html( number_format( $avg, 1 ) );
    ?>
				</div>
			<?php 
}
?>
		</div>

		<?php 
?>

	</div>
</article>
