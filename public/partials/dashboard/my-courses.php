<?php

/**
 * Dashboard tab — My Courses.
 *
 * @package LearnKit
 */
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
$user_id = get_current_user_id();
$enrollments = \LearnKit\Modules\Enrollment::get_user_enrollments( $user_id );
?>
<div class="lk-dash-tab" id="lk-tab-my-courses">

	<div class="lk-dash-tab-header">
		<h2><?php 
esc_html_e( 'My Courses', 'learnkit' );
?></h2>
		<span class="lk-dash-count"><?php 
echo count( $enrollments );
?> <?php 
esc_html_e( 'Courses', 'learnkit' );
?></span>
	</div>

	<?php 
if ( empty( $enrollments ) ) {
    ?>
		<div class="lk-dash-empty">
			<span class="dashicons dashicons-welcome-learn-more"></span>
			<p><?php 
    esc_html_e( "You haven't enrolled in any courses yet.", 'learnkit' );
    ?></p>
			<a href="<?php 
    echo esc_url( learnkit_courses_url() );
    ?>" class="lk-btn lk-btn-primary">
				<?php 
    esc_html_e( 'Browse Courses', 'learnkit' );
    ?>
			</a>
		</div>
	<?php 
} else {
    ?>
		<div class="lk-my-courses-grid">
			<?php 
    foreach ( $enrollments as $enrollment ) {
        $course_id = (int) $enrollment->course_id;
        $progress = \LearnKit\Modules\ProgressTracker::get_course_progress( $user_id, $course_id );
        $thumb = get_the_post_thumbnail_url( $course_id, 'medium' );
        $course_url = get_permalink( $course_id );
        $completed = !empty( $enrollment->completed_at );
        ?>
			<div class="lk-my-course-card <?php 
        echo ( $completed ? 'lk-my-course-card--done' : '' );
        ?>">
				<a href="<?php 
        echo esc_url( $course_url );
        ?>" class="lk-my-course-thumb">
					<?php 
        if ( $thumb ) {
            ?>
						<img src="<?php 
            echo esc_url( $thumb );
            ?>" alt="<?php 
            echo esc_attr( $enrollment->course_title );
            ?>">
					<?php 
        } else {
            ?>
						<div class="lk-thumb-placeholder"><span class="dashicons dashicons-welcome-learn-more"></span></div>
					<?php 
        }
        ?>
					<?php 
        if ( $completed ) {
            ?>
						<span class="lk-badge-complete"><?php 
            esc_html_e( 'Completed', 'learnkit' );
            ?></span>
					<?php 
        }
        ?>
				</a>
				<div class="lk-my-course-body">
					<h3 class="lk-my-course-title">
						<a href="<?php 
        echo esc_url( $course_url );
        ?>"><?php 
        echo esc_html( $enrollment->course_title );
        ?></a>
					</h3>
					<div class="lk-progress-bar-wrap">
						<div class="lk-progress-bar" style="width: <?php 
        echo (float) $progress;
        ?>%"></div>
					</div>
					<div class="lk-progress-meta">
						<span><?php 
        echo (float) $progress;
        ?>% <?php 
        esc_html_e( 'complete', 'learnkit' );
        ?></span>
						<?php 
        if ( $enrollment->expires_at ) {
            ?>
							<span class="lk-expiry">
								<?php 
            /* translators: %s: expiry date */
            printf( esc_html__( 'Expires %s', 'learnkit' ), esc_html( date_i18n( get_option( 'date_format' ), strtotime( $enrollment->expires_at ) ) ) );
            ?>
							</span>
						<?php 
        }
        ?>
					</div>
					<div class="lk-my-course-actions">
						<a href="<?php 
        echo esc_url( $course_url );
        ?>" class="lk-btn lk-btn-primary lk-btn-sm">
							<?php 
        echo ( $completed ? esc_html__( 'Review Course', 'learnkit' ) : esc_html__( 'Continue Learning', 'learnkit' ) );
        ?>
						</a>
						<?php 
        ?>
					</div>
				</div>
			</div>
			<?php 
    }
    ?>
		</div>
	<?php 
}
?>

</div>
