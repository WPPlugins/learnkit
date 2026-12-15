<?php

/**
 * Dashboard tab — Overview (role-aware landing).
 *
 * @package LearnKit
 */
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
$user = wp_get_current_user();
$user_id = $user->ID;
$base = get_permalink();
if ( class_exists( '\\LearnKit\\Modules\\StudentDashboard' ) ) {
    $_lk_dash_roles = ( new \LearnKit\Modules\StudentDashboard() )->get_user_dashboard_roles();
    $is_instructor = $_lk_dash_roles['is_instructor'];
    $is_student = $_lk_dash_roles['is_student'];
} else {
    $is_instructor = 'approved' === get_user_meta( $user_id, '_learnkit_instructor_status', true );
    $is_student = true;
}
$enrollments = ( class_exists( '\\LearnKit\\Modules\\Enrollment' ) ? \LearnKit\Modules\Enrollment::get_user_enrollments( $user_id ) : [] );
$currency = get_option( 'learnkit_currency_symbol', '$' );
// ---- Student stats ---------------------------------------------------------
$total_courses = count( $enrollments );
$completed_count = 0;
$in_progress = 0;
if ( $enrollments ) {
    foreach ( $enrollments as $e ) {
        if ( !empty( $e->completed_at ) ) {
            $completed_count++;
        } else {
            $in_progress++;
        }
    }
}
// Certificates earned.
global $wpdb;
?>
<div class="lk-dash-tab lk-dash-overview" id="lk-tab-overview">

	<div class="lk-dash-hero">
		<div>
			<h2><?php 
/* translators: %s: display name */
printf( esc_html__( 'Welcome back, %s 👋', 'learnkit' ), esc_html( $user->display_name ) );
?></h2>
			<p><?php 
esc_html_e( 'Continue learning new things every day.', 'learnkit' );
?></p>
		</div>
		<a href="<?php 
echo esc_url( learnkit_courses_url() );
?>" class="lk-btn lk-btn-primary">
			<?php 
esc_html_e( 'Browse Courses', 'learnkit' );
?>
		</a>
	</div>

	<?php 
if ( $is_student ) {
    ?>
	<section class="lk-dash-section">
		<h3 class="lk-dash-section-title"><?php 
    esc_html_e( 'Your Learning', 'learnkit' );
    ?></h3>
		<div class="lk-stat-grid">
			<div class="lk-stat-card lk-stat--primary">
				<span class="lk-stat-label"><?php 
    esc_html_e( 'Total Courses', 'learnkit' );
    ?></span>
				<span class="lk-stat-value"><?php 
    echo esc_html( $total_courses );
    ?></span>
				<a class="lk-stat-link" href="<?php 
    echo esc_url( \LearnKit\Modules\StudentDashboard::tab_url( 'my-courses' ) );
    ?>"><?php 
    esc_html_e( 'View all', 'learnkit' );
    ?> →</a>
			</div>
			<div class="lk-stat-card">
				<span class="lk-stat-label"><?php 
    esc_html_e( 'In Progress', 'learnkit' );
    ?></span>
				<span class="lk-stat-value"><?php 
    echo esc_html( $in_progress );
    ?></span>
			</div>
			<div class="lk-stat-card">
				<span class="lk-stat-label"><?php 
    esc_html_e( 'Completed', 'learnkit' );
    ?></span>
				<span class="lk-stat-value"><?php 
    echo esc_html( $completed_count );
    ?></span>
			</div>
<?php 
    ?>
		</div>

		<?php 
    if ( $enrollments ) {
        $recent = array_slice( $enrollments, 0, 3 );
        ?>
		<h4 class="lk-dash-subtitle"><?php 
        esc_html_e( 'Continue Learning', 'learnkit' );
        ?></h4>
		<div class="lk-dash-continue">
			<?php 
        foreach ( $recent as $enr ) {
            $cid = (int) $enr->course_id;
            $progress = ( class_exists( '\\LearnKit\\Modules\\ProgressTracker' ) ? \LearnKit\Modules\ProgressTracker::get_course_progress( $user_id, $cid ) : 0 );
            $thumb = get_the_post_thumbnail_url( $cid, 'medium' );
            $permalink = get_permalink( $cid );
            ?>
				<a href="<?php 
            echo esc_url( $permalink );
            ?>" class="lk-continue-card">
					<?php 
            if ( $thumb ) {
                ?>
						<img src="<?php 
                echo esc_url( $thumb );
                ?>" alt="">
					<?php 
            } else {
                ?>
						<div class="lk-continue-thumb-placeholder"><span class="dashicons dashicons-welcome-learn-more"></span></div>
					<?php 
            }
            ?>
					<div class="lk-continue-body">
						<strong><?php 
            echo esc_html( $enr->course_title );
            ?></strong>
						<div class="lk-progress-bar-wrap">
							<div class="lk-progress-bar" style="width: <?php 
            echo (float) $progress;
            ?>%"></div>
						</div>
						<span class="lk-continue-meta"><?php 
            echo (float) $progress;
            ?>% <?php 
            esc_html_e( 'complete', 'learnkit' );
            ?></span>
					</div>
				</a>
			<?php 
        }
        ?>
		</div>
		<?php 
    }
    ?>
	</section>
	<?php 
}
?>

	<?php 
if ( $is_instructor && class_exists( '\\LearnKit\\Modules\\InstructorManager' ) ) {
    $i_stats = \LearnKit\Modules\InstructorManager::get_dashboard_stats( $user_id );
    $i_courses = \LearnKit\Modules\InstructorManager::get_instructor_courses( $user_id );
    // Additional instructor stats — submissions awaiting review + open lesson Q&A.
    $i_pending_assignments = 0;
    $i_open_questions = 0;
    $qa_enabled = (bool) get_option( 'learnkit_lesson_qa_enabled' );
    if ( !empty( $i_courses ) ) {
        // One %d placeholder per course; the counts are summed across chunks.
        $sub_table = $wpdb->prefix . 'learnkit_assignment_submissions';
        if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $sub_table ) ) ) === $sub_table ) {
            // Submissions carry no course_id; the course comes from the assignment (same count as the Review tab).
            foreach ( \LearnKit\Core\Sql::chunks( $i_courses ) as $learnkit_chunk ) {
                $i_pending_assignments += (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}learnkit_assignment_submissions s\n\t\t\t\t\t\t JOIN {$wpdb->prefix}learnkit_assignments a ON a.id = s.assignment_id\n\t\t\t\t\t\t WHERE a.course_id IN (" . implode( ', ', array_fill( 0, count( $learnkit_chunk ), '%d' ) ) . ") AND s.status = 'pending'", $learnkit_chunk ) );
            }
        }
        if ( $qa_enabled ) {
            $qa_table = $wpdb->prefix . 'learnkit_lesson_questions';
            if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $qa_table ) ) ) === $qa_table ) {
                foreach ( \LearnKit\Core\Sql::chunks( $i_courses ) as $learnkit_chunk ) {
                    $i_open_questions += (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}learnkit_lesson_questions WHERE course_id IN (" . implode( ', ', array_fill( 0, count( $learnkit_chunk ), '%d' ) ) . ") AND parent_id = 0 AND status = 'open'", $learnkit_chunk ) );
                }
            }
        }
    }
    ?>
	<section class="lk-dash-section">
		<h3 class="lk-dash-section-title"><?php 
    esc_html_e( 'Your Teaching', 'learnkit' );
    ?></h3>
		<div class="lk-stat-grid">
			<div class="lk-stat-card lk-stat--primary">
				<span class="lk-stat-label"><?php 
    esc_html_e( 'Total Courses', 'learnkit' );
    ?></span>
				<span class="lk-stat-value"><?php 
    echo esc_html( (int) $i_stats['course_count'] );
    ?></span>
				<a class="lk-stat-link" href="<?php 
    echo esc_url( \LearnKit\Modules\StudentDashboard::tab_url( 'teaching' ) );
    ?>"><?php 
    esc_html_e( 'Manage', 'learnkit' );
    ?> →</a>
			</div>
			<div class="lk-stat-card">
				<span class="lk-stat-label"><?php 
    esc_html_e( 'Total Students', 'learnkit' );
    ?></span>
				<span class="lk-stat-value"><?php 
    echo esc_html( (int) $i_stats['student_count'] );
    ?></span>
				<a class="lk-stat-link" href="<?php 
    echo esc_url( \LearnKit\Modules\StudentDashboard::tab_url( 'students' ) );
    ?>"><?php 
    esc_html_e( 'View', 'learnkit' );
    ?> →</a>
			</div>
			<div class="lk-stat-card">
				<span class="lk-stat-label"><?php 
    esc_html_e( 'Submitted Assignments', 'learnkit' );
    ?></span>
				<span class="lk-stat-value"><?php 
    echo esc_html( (int) $i_pending_assignments );
    ?></span>
				<a class="lk-stat-link" href="<?php 
    echo esc_url( \LearnKit\Modules\StudentDashboard::tab_url( 'instructor-assignments' ) );
    ?>"><?php 
    esc_html_e( 'Review', 'learnkit' );
    ?> →</a>
			</div>
			<?php 
    if ( $qa_enabled ) {
        ?>
			<div class="lk-stat-card">
				<span class="lk-stat-label"><?php 
        esc_html_e( 'Student Questions', 'learnkit' );
        ?></span>
				<span class="lk-stat-value"><?php 
        echo esc_html( (int) $i_open_questions );
        ?></span>
				<a class="lk-stat-link" href="<?php 
        echo esc_url( \LearnKit\Modules\StudentDashboard::tab_url( 'qa' ) );
        ?>"><?php 
        esc_html_e( 'Answer', 'learnkit' );
        ?> →</a>
			</div>
			<?php 
    }
    ?>
			<div class="lk-stat-card">
				<span class="lk-stat-label"><?php 
    esc_html_e( 'Total Earned', 'learnkit' );
    ?></span>
				<span class="lk-stat-value"><?php 
    echo esc_html( $currency . number_format( (float) $i_stats['total_earnings'], 2 ) );
    ?></span>
				<a class="lk-stat-link" href="<?php 
    echo esc_url( \LearnKit\Modules\StudentDashboard::tab_url( 'earnings' ) );
    ?>"><?php 
    esc_html_e( 'Details', 'learnkit' );
    ?> →</a>
			</div>
			<div class="lk-stat-card">
				<span class="lk-stat-label"><?php 
    esc_html_e( 'Pending Earnings', 'learnkit' );
    ?></span>
				<span class="lk-stat-value"><?php 
    echo esc_html( $currency . number_format( (float) $i_stats['pending_earnings'], 2 ) );
    ?></span>
			</div>
			<div class="lk-stat-card">
				<span class="lk-stat-label"><?php 
    esc_html_e( 'Avg. Rating', 'learnkit' );
    ?></span>
				<span class="lk-stat-value"><?php 
    echo esc_html( number_format( (float) $i_stats['avg_rating'], 1 ) );
    ?> ★</span>
			</div>
		</div>

		<div class="lk-dash-actions">
			<a class="lk-btn lk-btn-primary" href="<?php 
    echo esc_url( admin_url( 'post-new.php?post_type=learnkit_course' ) );
    ?>">
				<?php 
    esc_html_e( '+ Create New Course', 'learnkit' );
    ?>
			</a>
<?php 
    ?>
		</div>
	</section>
	<?php 
}
?>

</div>
