<?php

/**
 * Admin Dashboard Page
 *
 * @package LearnKit
 */
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
global $wpdb;
// ── Stats ──────────────────────────────────────────────────────────────────
$stat_courses = (int) wp_count_posts( 'learnkit_course' )->publish;
$stat_lessons = (int) wp_count_posts( 'learnkit_lesson' )->publish;
// Quizzes and assignments live in their own tables (the learnkit_quiz / learnkit_assignment post types hold no data).
[
    $stat_quizzes,
    $stat_assignments,
    $stat_enrolled,
    $stat_students
] = array_map( 'intval', (array) $wpdb->get_row( "SELECT\n\t\t\t( SELECT COUNT(*) FROM {$wpdb->prefix}learnkit_quizzes WHERE status IN ( 'published', 'publish' ) ),\n\t\t\t( SELECT COUNT(*) FROM {$wpdb->prefix}learnkit_assignments WHERE status = 'publish' ),\n\t\t\t( SELECT COUNT(*) FROM {$wpdb->prefix}learnkit_enrollments WHERE status = 'active' ),\n\t\t\t( SELECT COUNT(DISTINCT user_id) FROM {$wpdb->prefix}learnkit_enrollments )", ARRAY_N ) + [
    0,
    0,
    0,
    0
] );
$stat_instructors = count( get_users( [
    'role'   => 'learnkit_instructor',
    'fields' => 'ID',
] ) );
$stat_reviews = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}learnkit_reviews WHERE status = 'approved'" );
// ── Chart data – last 30 days daily enrollments ───────────────────────────
$chart_labels = [];
$chart_enrollments = [];
$chart_earnings = [];
$chart_refunds = [];
for ($i = 29; $i >= 0; $i--) {
    $date = gmdate( 'Y-m-d', strtotime( "-{$i} days" ) );
    $chart_labels[] = gmdate( 'M d', strtotime( "-{$i} days" ) );
    $chart_enrollments[] = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}learnkit_enrollments WHERE DATE(enrolled_at) = %s", $date ) );
    $chart_earnings[] = (float) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(SUM(total),0) FROM {$wpdb->prefix}learnkit_orders WHERE status = 'completed' AND DATE(created_at) = %s", $date ) );
    $chart_refunds[] = (float) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(SUM(total),0) FROM {$wpdb->prefix}learnkit_orders WHERE status = 'refunded' AND DATE(created_at) = %s", $date ) );
}
// ── Popular courses ────────────────────────────────────────────────────────
$popular_courses = $wpdb->get_results( "SELECT e.course_id, p.post_title,\n\t\tCOUNT(e.id) AS total_enrolled,\n\t\tCOALESCE(AVG(r.rating),0) AS avg_rating,\n\t\tCOUNT(r.id) AS review_count\n\tFROM {$wpdb->prefix}learnkit_enrollments e\n\tINNER JOIN {$wpdb->posts} p ON p.ID = e.course_id\n\tLEFT JOIN {$wpdb->prefix}learnkit_reviews r ON r.course_id = e.course_id AND r.status = 'approved'\n\tWHERE p.post_type = 'learnkit_course' AND p.post_status = 'publish'\n\tGROUP BY e.course_id\n\tORDER BY total_enrolled DESC\n\tLIMIT 10" );
// ── Last enrolled ──────────────────────────────────────────────────────────
$last_enrolled = $wpdb->get_results( "SELECT e.*, p.post_title AS course_title, u.display_name AS student_name, u.user_email\n\tFROM {$wpdb->prefix}learnkit_enrollments e\n\tINNER JOIN {$wpdb->posts} p ON p.ID = e.course_id\n\tINNER JOIN {$wpdb->users} u ON u.ID = e.user_id\n\tORDER BY e.enrolled_at DESC\n\tLIMIT 10" );
// ── Recent reviews ─────────────────────────────────────────────────────────
$recent_reviews = $wpdb->get_results( "SELECT r.*, p.post_title AS course_title, u.display_name AS student_name\n\tFROM {$wpdb->prefix}learnkit_reviews r\n\tINNER JOIN {$wpdb->posts} p ON p.ID = r.course_id\n\tINNER JOIN {$wpdb->users} u ON u.ID = r.user_id\n\tORDER BY r.created_at DESC\n\tLIMIT 10" );
// ── New students ───────────────────────────────────────────────────────────
$new_students = get_users( [
    'role'    => 'learnkit_student',
    'number'  => 10,
    'orderby' => 'registered',
    'order'   => 'DESC',
] );
// ── New instructors ────────────────────────────────────────────────────────
$new_instructors = get_users( [
    'role'    => 'learnkit_instructor',
    'number'  => 10,
    'orderby' => 'registered',
    'order'   => 'DESC',
] );
?>

<div class="learnkit-dashboard">

	<div class="lk-dashboard-body">

		<?php 
// ── Overview ───────────────────────────────────────────────
?>
		<div class="lk-section-header">
			<h2><?php 
esc_html_e( 'Overview', 'learnkit' );
?></h2>
			<select class="lk-period-select" id="lk-period-select">
				<option value="30"><?php 
esc_html_e( 'Last 30 Days', 'learnkit' );
?></option>
				<option value="7"><?php 
esc_html_e( 'Last 7 Days', 'learnkit' );
?></option>
				<option value="90"><?php 
esc_html_e( 'Last 90 Days', 'learnkit' );
?></option>
			</select>
		</div>

		<?php 
// ── Stat cards ──────────────────────────────────────────────
?>
		<div class="lk-stats-grid">

			<div class="lk-stat-card">
				<div class="lk-stat-card__icon lk-color-blue">
					<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 2L2 7l10 5 10-5-10-5zM2 17l10 5 10-5M2 12l10 5 10-5"/></svg>
				</div>
				<div class="lk-stat-card__body">
					<span class="lk-stat-card__number"><?php 
echo esc_html( number_format( $stat_courses ) );
?></span>
					<span class="lk-stat-card__label"><?php 
esc_html_e( 'Total Courses', 'learnkit' );
?></span>
				</div>
				<a href="<?php 
echo esc_url( admin_url( 'admin.php?page=learnkit-courses' ) );
?>" class="lk-stat-card__link"></a>
			</div>

			<div class="lk-stat-card">
				<div class="lk-stat-card__icon lk-color-pink">
					<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
				</div>
				<div class="lk-stat-card__body">
					<span class="lk-stat-card__number"><?php 
echo esc_html( number_format( $stat_enrolled ) );
?></span>
					<span class="lk-stat-card__label"><?php 
esc_html_e( 'Courses Enrolled', 'learnkit' );
?></span>
				</div>
				<a href="<?php 
echo esc_url( admin_url( 'admin.php?page=learnkit-enrollments' ) );
?>" class="lk-stat-card__link"></a>
			</div>

			<div class="lk-stat-card">
				<div class="lk-stat-card__icon lk-color-teal">
					<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/></svg>
				</div>
				<div class="lk-stat-card__body">
					<span class="lk-stat-card__number"><?php 
echo esc_html( number_format( $stat_lessons ) );
?></span>
					<span class="lk-stat-card__label"><?php 
esc_html_e( 'Total Lessons', 'learnkit' );
?></span>
				</div>
				<a href="<?php 
echo esc_url( admin_url( 'admin.php?page=learnkit-courses' ) );
?>" class="lk-stat-card__link"></a>
			</div>

<?php 
?>

			<div class="lk-stat-card">
				<div class="lk-stat-card__icon lk-color-purple">
					<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
				</div>
				<div class="lk-stat-card__body">
					<span class="lk-stat-card__number"><?php 
echo esc_html( number_format( $stat_instructors ) );
?></span>
					<span class="lk-stat-card__label"><?php 
esc_html_e( 'Active Instructors', 'learnkit' );
?></span>
				</div>
				<a href="<?php 
echo esc_url( admin_url( 'admin.php?page=learnkit-instructors' ) );
?>" class="lk-stat-card__link"></a>
			</div>

			<div class="lk-stat-card">
				<div class="lk-stat-card__icon lk-color-rose">
					<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><line x1="19" y1="8" x2="19" y2="14"/><line x1="22" y1="11" x2="16" y2="11"/></svg>
				</div>
				<div class="lk-stat-card__body">
					<span class="lk-stat-card__number"><?php 
echo esc_html( number_format( $stat_students ) );
?></span>
					<span class="lk-stat-card__label"><?php 
esc_html_e( 'Total Students', 'learnkit' );
?></span>
				</div>
				<a href="<?php 
echo esc_url( admin_url( 'admin.php?page=learnkit-students' ) );
?>" class="lk-stat-card__link"></a>
			</div>

			<div class="lk-stat-card">
				<div class="lk-stat-card__icon lk-color-yellow">
					<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg>
				</div>
				<div class="lk-stat-card__body">
					<span class="lk-stat-card__number"><?php 
echo esc_html( number_format( $stat_reviews ) );
?></span>
					<span class="lk-stat-card__label"><?php 
esc_html_e( 'Course Reviews', 'learnkit' );
?></span>
				</div>
				<a href="<?php 
echo esc_url( admin_url( 'admin.php?page=learnkit-courses' ) );
?>" class="lk-stat-card__link"></a>
			</div>

			<div class="lk-stat-card">
				<div class="lk-stat-card__icon lk-color-green">
					<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 11l3 3L22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/></svg>
				</div>
				<div class="lk-stat-card__body">
					<span class="lk-stat-card__number"><?php 
echo esc_html( number_format( $stat_quizzes ) );
?></span>
					<span class="lk-stat-card__label"><?php 
esc_html_e( 'Total Quizzes', 'learnkit' );
?></span>
				</div>
				<a href="<?php 
echo esc_url( admin_url( 'admin.php?page=learnkit-quizzes' ) );
?>" class="lk-stat-card__link"></a>
			</div>

			<div class="lk-stat-card">
				<div class="lk-stat-card__icon lk-color-slate">
					<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/><polyline points="10 9 9 9 8 9"/></svg>
				</div>
				<div class="lk-stat-card__body">
					<span class="lk-stat-card__number"><?php 
echo esc_html( number_format( $stat_assignments ) );
?></span>
					<span class="lk-stat-card__label"><?php 
esc_html_e( 'Total Assignments', 'learnkit' );
?></span>
				</div>
				<a href="<?php 
echo esc_url( admin_url( 'admin.php?page=learnkit-assignments' ) );
?>" class="lk-stat-card__link"></a>
			</div>

		</div><!-- .lk-stats-grid -->

		<?php 
// ── Chart Section ───────────────────────────────────────────
?>
		<div class="lk-card lk-chart-card">
			<div class="lk-card__header">
				<div class="lk-tabs" id="lk-chart-tabs">
					<button class="lk-tab lk-tab--active" data-chart="enrollments"><?php 
esc_html_e( 'Course Enrolled', 'learnkit' );
?></button>
					<button class="lk-tab" data-chart="earnings"><?php 
esc_html_e( 'Total Earnings', 'learnkit' );
?></button>
					<button class="lk-tab" data-chart="refunds"><?php 
esc_html_e( 'Total Refunds', 'learnkit' );
?></button>
				</div>
			</div>
			<div class="lk-card__body">
				<p class="lk-chart-subtitle"><?php 
esc_html_e( 'Student enrolment graph for last 30 days', 'learnkit' );
?></p>
				<div class="lk-chart-wrapper">
					<canvas id="lk-main-chart" height="280"></canvas>
				</div>
			</div>
		</div>

		<?php 
// ── Data Tables Section ─────────────────────────────────────
?>
		<div class="lk-card lk-table-card">
			<div class="lk-card__header">
				<div class="lk-tabs" id="lk-table-tabs">
					<button class="lk-tab lk-tab--active" data-table="popular-courses"><?php 
esc_html_e( 'Popular Courses', 'learnkit' );
?></button>
					<button class="lk-tab" data-table="last-enrolled"><?php 
esc_html_e( 'Last Enrolled Course', 'learnkit' );
?></button>
					<button class="lk-tab" data-table="recent-reviews"><?php 
esc_html_e( 'Recent Reviews', 'learnkit' );
?></button>
					<button class="lk-tab" data-table="new-students"><?php 
esc_html_e( 'New Reg. Students', 'learnkit' );
?></button>
					<button class="lk-tab" data-table="new-instructors"><?php 
esc_html_e( 'New Reg. Instructors', 'learnkit' );
?></button>
				</div>
			</div>

			<div class="lk-card__body">

				<?php 
// Popular Courses
?>
				<div class="lk-table-panel lk-table-panel--active" id="lk-panel-popular-courses">
					<table class="lk-table">
						<thead>
							<tr>
								<th><?php 
esc_html_e( 'Course Name', 'learnkit' );
?></th>
								<th><?php 
esc_html_e( 'Total Enrolled', 'learnkit' );
?></th>
								<th><?php 
esc_html_e( 'Average Reviews', 'learnkit' );
?></th>
								<th><?php 
esc_html_e( 'Go Link', 'learnkit' );
?></th>
							</tr>
						</thead>
						<tbody>
							<?php 
if ( $popular_courses ) {
    foreach ( $popular_courses as $row ) {
        ?>
							<tr>
								<td><?php 
        echo esc_html( $row->post_title );
        ?></td>
								<td><?php 
        echo esc_html( number_format( $row->total_enrolled ) );
        ?></td>
								<td>
									<span class="lk-rating">
										<?php 
        echo esc_html( number_format( $row->avg_rating, 1 ) );
        ?>
										<span class="lk-star">&#9733;</span>
										(<?php 
        echo esc_html( $row->review_count );
        ?>)
									</span>
								</td>
								<td>
									<a href="<?php 
        echo esc_url( get_permalink( $row->course_id ) );
        ?>" target="_blank" class="lk-icon-link" title="<?php 
        esc_attr_e( 'View Course', 'learnkit' );
        ?>">
										<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="16"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>
									</a>
								</td>
							</tr>
							<?php 
    }
} else {
    ?>
							<tr><td colspan="4" class="lk-empty"><?php 
    esc_html_e( 'No courses found.', 'learnkit' );
    ?></td></tr>
							<?php 
}
?>
						</tbody>
					</table>
				</div>

				<?php 
// Last Enrolled
?>
				<div class="lk-table-panel" id="lk-panel-last-enrolled">
					<table class="lk-table">
						<thead>
							<tr>
								<th><?php 
esc_html_e( 'Student', 'learnkit' );
?></th>
								<th><?php 
esc_html_e( 'Course', 'learnkit' );
?></th>
								<th><?php 
esc_html_e( 'Enrolled At', 'learnkit' );
?></th>
								<th><?php 
esc_html_e( 'Status', 'learnkit' );
?></th>
							</tr>
						</thead>
						<tbody>
							<?php 
if ( $last_enrolled ) {
    foreach ( $last_enrolled as $row ) {
        ?>
							<tr>
								<td>
									<div class="lk-user-cell">
										<?php 
        echo get_avatar(
            $row->user_id,
            28,
            '',
            '',
            [
                'class' => 'lk-avatar',
            ]
        );
        ?>
										<div>
											<span class="lk-user-name"><?php 
        echo esc_html( $row->student_name );
        ?></span>
											<span class="lk-user-email"><?php 
        echo esc_html( $row->user_email );
        ?></span>
										</div>
									</div>
								</td>
								<td><?php 
        echo esc_html( $row->course_title );
        ?></td>
								<td><?php 
        echo esc_html( date_i18n( get_option( 'date_format' ), strtotime( $row->enrolled_at ) ) );
        ?></td>
								<td><span class="lk-badge lk-badge--<?php 
        echo esc_attr( $row->status );
        ?>"><?php 
        echo esc_html( ucfirst( $row->status ) );
        ?></span></td>
							</tr>
							<?php 
    }
} else {
    ?>
							<tr><td colspan="4" class="lk-empty"><?php 
    esc_html_e( 'No enrollments yet.', 'learnkit' );
    ?></td></tr>
							<?php 
}
?>
						</tbody>
					</table>
				</div>

				<?php 
// Recent Reviews
?>
				<div class="lk-table-panel" id="lk-panel-recent-reviews">
					<table class="lk-table">
						<thead>
							<tr>
								<th><?php 
esc_html_e( 'Student', 'learnkit' );
?></th>
								<th><?php 
esc_html_e( 'Course', 'learnkit' );
?></th>
								<th><?php 
esc_html_e( 'Rating', 'learnkit' );
?></th>
								<th><?php 
esc_html_e( 'Review', 'learnkit' );
?></th>
								<th><?php 
esc_html_e( 'Date', 'learnkit' );
?></th>
							</tr>
						</thead>
						<tbody>
							<?php 
if ( $recent_reviews ) {
    foreach ( $recent_reviews as $row ) {
        ?>
							<tr>
								<td><?php 
        echo esc_html( $row->student_name );
        ?></td>
								<td><?php 
        echo esc_html( $row->course_title );
        ?></td>
								<td>
									<span class="lk-stars">
										<?php 
        for ($s = 1; $s <= 5; $s++) {
            ?>
											<span class="<?php 
            echo ( $s <= $row->rating ? 'lk-star--filled' : 'lk-star--empty' );
            ?>">&#9733;</span>
										<?php 
        }
        ?>
									</span>
								</td>
								<td class="lk-review-text"><?php 
        echo esc_html( wp_trim_words( $row->review, 12 ) );
        ?></td>
								<td><?php 
        echo esc_html( date_i18n( get_option( 'date_format' ), strtotime( $row->created_at ) ) );
        ?></td>
							</tr>
							<?php 
    }
} else {
    ?>
							<tr><td colspan="5" class="lk-empty"><?php 
    esc_html_e( 'No reviews yet.', 'learnkit' );
    ?></td></tr>
							<?php 
}
?>
						</tbody>
					</table>
				</div>

				<?php 
// New Students
?>
				<div class="lk-table-panel" id="lk-panel-new-students">
					<table class="lk-table">
						<thead>
							<tr>
								<th><?php 
esc_html_e( 'Student', 'learnkit' );
?></th>
								<th><?php 
esc_html_e( 'Email', 'learnkit' );
?></th>
								<th><?php 
esc_html_e( 'Registered', 'learnkit' );
?></th>
								<th><?php 
esc_html_e( 'Action', 'learnkit' );
?></th>
							</tr>
						</thead>
						<tbody>
							<?php 
if ( $new_students ) {
    foreach ( $new_students as $user ) {
        ?>
							<tr>
								<td>
									<div class="lk-user-cell">
										<?php 
        echo get_avatar(
            $user->ID,
            28,
            '',
            '',
            [
                'class' => 'lk-avatar',
            ]
        );
        ?>
										<span><?php 
        echo esc_html( $user->display_name );
        ?></span>
									</div>
								</td>
								<td><?php 
        echo esc_html( $user->user_email );
        ?></td>
								<td><?php 
        echo esc_html( date_i18n( get_option( 'date_format' ), strtotime( $user->user_registered ) ) );
        ?></td>
								<td>
									<a href="<?php 
        echo esc_url( get_edit_user_link( $user->ID ) );
        ?>" class="lk-action-link"><?php 
        esc_html_e( 'View', 'learnkit' );
        ?></a>
								</td>
							</tr>
							<?php 
    }
} else {
    ?>
							<tr><td colspan="4" class="lk-empty"><?php 
    esc_html_e( 'No students registered yet.', 'learnkit' );
    ?></td></tr>
							<?php 
}
?>
						</tbody>
					</table>
				</div>

				<?php 
// New Instructors
?>
				<div class="lk-table-panel" id="lk-panel-new-instructors">
					<table class="lk-table">
						<thead>
							<tr>
								<th><?php 
esc_html_e( 'Instructor', 'learnkit' );
?></th>
								<th><?php 
esc_html_e( 'Email', 'learnkit' );
?></th>
								<th><?php 
esc_html_e( 'Registered', 'learnkit' );
?></th>
								<th><?php 
esc_html_e( 'Action', 'learnkit' );
?></th>
							</tr>
						</thead>
						<tbody>
							<?php 
if ( $new_instructors ) {
    foreach ( $new_instructors as $user ) {
        ?>
							<tr>
								<td>
									<div class="lk-user-cell">
										<?php 
        echo get_avatar(
            $user->ID,
            28,
            '',
            '',
            [
                'class' => 'lk-avatar',
            ]
        );
        ?>
										<span><?php 
        echo esc_html( $user->display_name );
        ?></span>
									</div>
								</td>
								<td><?php 
        echo esc_html( $user->user_email );
        ?></td>
								<td><?php 
        echo esc_html( date_i18n( get_option( 'date_format' ), strtotime( $user->user_registered ) ) );
        ?></td>
								<td>
									<a href="<?php 
        echo esc_url( get_edit_user_link( $user->ID ) );
        ?>" class="lk-action-link"><?php 
        esc_html_e( 'View', 'learnkit' );
        ?></a>
								</td>
							</tr>
							<?php 
    }
} else {
    ?>
							<tr><td colspan="4" class="lk-empty"><?php 
    esc_html_e( 'No instructors registered yet.', 'learnkit' );
    ?></td></tr>
							<?php 
}
?>
						</tbody>
					</table>
				</div>

			</div><!-- .lk-card__body -->
		</div><!-- .lk-table-card -->

	</div><!-- .lk-dashboard-body -->
</div><!-- .learnkit-dashboard -->

<?php 
// Pass PHP data to JS
wp_localize_script( 'learnkit-admin', 'learnkitDashboard', [
    'labels'      => $chart_labels,
    'enrollments' => $chart_enrollments,
    'earnings'    => $chart_earnings,
    'refunds'     => $chart_refunds,
    'currency'    => learnkit_get_currency_symbol(),
] );