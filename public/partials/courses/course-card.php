<?php

/**
 * Public — Course Card partial.
 * Expects: current post to be a learnkit_course in The Loop.
 *
 * @package LearnKit
 */
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
$course_id = get_the_ID();
$thumb = get_the_post_thumbnail_url( $course_id, 'medium' );
$cats = get_the_terms( $course_id, 'learnkit_course_cat' );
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
$duration = get_post_meta( $course_id, '_learnkit_duration', true );
$level = get_post_meta( $course_id, '_learnkit_level', true );
$is_featured = (bool) get_post_meta( $course_id, '_learnkit_is_featured', true );
// Enrolled check
$is_enrolled = ( is_user_logged_in() ? learnkit_is_enrolled( get_current_user_id(), $course_id ) : false );
?>
<article class="lk-course-card<?php 
echo ( $is_featured ? ' lk-course-card--featured' : '' );
?>">

	<!-- Thumbnail -->
	<a href="<?php 
the_permalink();
?>" class="lk-course-card__thumb-link">
		<?php 
if ( $thumb ) {
    ?>
		<img src="<?php 
    echo esc_url( $thumb );
    ?>" alt="<?php 
    the_title_attribute();
    ?>"
		     class="lk-course-card__thumb" loading="lazy">
		<?php 
} else {
    ?>
		<div class="lk-course-card__thumb lk-course-card__thumb--placeholder">
			<span class="dashicons dashicons-welcome-learn-more"></span>
		</div>
		<?php 
}
?>

		<?php 
if ( $is_featured ) {
    ?>
		<span class="lk-badge lk-badge--featured"><?php 
    esc_html_e( 'Featured', 'learnkit' );
    ?></span>
		<?php 
}
?>

		<?php 
if ( 'free' === $price_type ) {
    ?>
		<span class="lk-badge lk-badge--free"><?php 
    esc_html_e( 'Free', 'learnkit' );
    ?></span>
		<?php 
}
?>
	</a>

	<?php 
?>

	<!-- Body -->
	<div class="lk-course-card__body">

		<!-- Category -->
		<?php 
if ( $cats && !is_wp_error( $cats ) ) {
    ?>
		<div class="lk-course-card__cats">
			<?php 
    foreach ( $cats as $cat ) {
        ?>
			<a href="<?php 
        echo esc_url( add_query_arg( 'learnkit_cat', $cat->slug, learnkit_courses_url() ) );
        ?>"
			   class="lk-course-cat-link">
				<?php 
        echo esc_html( $cat->name );
        ?>
			</a>
			<?php 
    }
    ?>
		</div>
		<?php 
}
?>

		<!-- Title -->
		<h3 class="lk-course-card__title">
			<a href="<?php 
the_permalink();
?>"><?php 
the_title();
?></a>
		</h3>

		<?php 
if ( get_option( 'learnkit_course_excerpt', 0 ) ) {
    ?>
		<p class="lk-course-card__excerpt"><?php 
    echo esc_html( wp_trim_words( get_the_excerpt(), 20 ) );
    ?></p>
		<?php 
}
?>

		<!-- Instructor -->
		<?php 
if ( $author ) {
    ?>
		<div class="lk-course-card__instructor">
			<?php 
    echo get_avatar( $author_id, 20 );
    ?>
			<span><?php 
    echo esc_html( $author->display_name );
    ?></span>
		</div>
		<?php 
}
?>

		<!-- Rating -->
		<?php 
if ( $avg > 0 ) {
    ?>
		<div class="lk-course-card__rating">
			<span class="lk-stars" style="--rating:<?php 
    echo esc_attr( round( $avg * 2 ) / 2 );
    ?>"></span>
			<span class="lk-rating-num"><?php 
    echo esc_html( number_format( $avg, 1 ) );
    ?></span>
			<span class="lk-rating-count">(<?php 
    echo (int) $rev_count;
    ?>)</span>
		</div>
		<?php 
}
?>

		<!-- Meta strip -->
		<div class="lk-course-card__meta">
			<?php 
if ( $duration ) {
    ?>
			<span class="lk-course-meta-item">
				<span class="dashicons dashicons-clock"></span>
				<?php 
    echo esc_html( $duration );
    ?>
			</span>
			<?php 
}
?>
			<?php 
if ( $students && get_option( 'learnkit_show_enrolled_count', 1 ) ) {
    ?>
			<span class="lk-course-meta-item">
				<span class="dashicons dashicons-groups"></span>
				<?php 
    /* translators: %d: number of students */
    echo esc_html( sprintf( __( '%d students', 'learnkit' ), $students ) );
    ?>
			</span>
			<?php 
}
?>
			<?php 
if ( $level ) {
    ?>
			<span class="lk-course-meta-item">
				<span class="dashicons dashicons-chart-bar"></span>
				<?php 
    echo esc_html( ucfirst( str_replace( '_', ' ', $level ) ) );
    ?>
			</span>
			<?php 
}
?>
		</div>

		<?php 
?>

	</div><!-- .lk-course-card__body -->

	<!-- Footer: price + CTA -->
	<div class="lk-course-card__footer">
		<div class="lk-course-card__price">
			<?php 
ob_start();
?>
			<?php 
if ( 'free' === $price_type ) {
    ?>
			<span class="lk-price lk-price--free"><?php 
    esc_html_e( 'Free', 'learnkit' );
    ?></span>
			<?php 
} elseif ( $sale_active ) {
    ?>
			<span class="lk-price lk-price--sale"><?php 
    echo esc_html( learnkit_format_price( $sale_price ) );
    ?></span>
			<span class="lk-price lk-price--original"><?php 
    echo esc_html( learnkit_format_price( $price ) );
    ?></span>
			<?php 
} else {
    ?>
			<span class="lk-price"><?php 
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
		<?php 
if ( $is_enrolled ) {
    ?>
		<a href="<?php 
    the_permalink();
    ?>" class="lk-btn lk-btn--secondary lk-btn--sm">
			<?php 
    esc_html_e( 'Continue', 'learnkit' );
    ?>
		</a>
		<?php 
} else {
    ?>
		<a href="<?php 
    the_permalink();
    ?>" class="lk-btn lk-btn--primary lk-btn--sm">
			<?php 
    esc_html_e( 'Enroll Now', 'learnkit' );
    ?>
		</a>
		<?php 
}
?>
	</div>

</article>
