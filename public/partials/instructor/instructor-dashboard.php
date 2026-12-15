<?php

/**
 * Instructor Dashboard
 *
 * Accessible to logged-in instructors only.
 * Shows earnings summary, recent students, and quick links.
 *
 * @package LearnKit
 */
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
learnkit_get_header();
if ( !is_user_logged_in() ) {
    wp_safe_redirect( wp_login_url( get_permalink() ) );
    exit;
}
$user_id = get_current_user_id();
$status = get_user_meta( $user_id, '_learnkit_instructor_status', true );
if ( 'approved' !== $status ) {
    get_template_part( 'header' );
    echo '<div style="max-width:600px;margin:60px auto;padding:0 16px;text-align:center;">';
    echo '<p>' . esc_html__( 'You do not have an approved instructor account.', 'learnkit' ) . '</p>';
    if ( get_option( 'learnkit_enable_become_instructor', 1 ) ) {
        echo '<a href="' . esc_url( home_url( '/become-instructor/' ) ) . '" class="button button-primary">' . esc_html__( 'Apply to become an instructor', 'learnkit' ) . '</a>';
    }
    echo '</div>';
    learnkit_get_footer();
    return;
}
$currency = get_option( 'learnkit_currency_symbol', '$' );
$stats = \LearnKit\Modules\InstructorManager::get_dashboard_stats( $user_id );
$summary = null;
$courses = \LearnKit\Modules\InstructorManager::get_instructor_courses( $user_id );
?>

<div class="lk-instructor-dashboard" style="max-width:960px;margin:40px auto;padding:0 16px;">

	<h1 style="margin-bottom:24px;"><?php 
esc_html_e( 'Instructor Dashboard', 'learnkit' );
?></h1>

	<!-- Earnings summary cards -->
	<div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(180px,1fr));gap:16px;margin-bottom:28px;">
		<?php 
$learnkit_earning_cards = [];
$cards = array_merge( $learnkit_earning_cards, [[
    'label' => __( 'Total Students', 'learnkit' ),
    'value' => number_format( $stats['student_count'] ),
    'color' => '#6d28d9',
    'bg'    => '#f5f3ff',
], [
    'label' => __( 'Avg. Rating', 'learnkit' ),
    'value' => number_format( (float) ($stats['avg_rating'] ?? 0), 1 ) . ' ★',
    'color' => '#b45309',
    'bg'    => '#fffbeb',
]] );
foreach ( $cards as $card ) {
    ?>
		<div style="background:<?php 
    echo esc_attr( $card['bg'] );
    ?>;border-radius:8px;padding:16px 18px;">
			<p style="margin:0 0 4px;font-size:12px;color:#666;text-transform:uppercase;letter-spacing:.04em;">
				<?php 
    echo esc_html( $card['label'] );
    ?>
			</p>
			<p style="margin:0;font-size:22px;font-weight:700;color:<?php 
    echo esc_attr( $card['color'] );
    ?>;">
				<?php 
    echo esc_html( $card['value'] );
    ?>
			</p>
		</div>
		<?php 
}
?>
	</div>

	<!-- Quick actions -->
	<div style="display:flex;gap:12px;flex-wrap:wrap;margin-bottom:28px;">
		<a href="<?php 
echo esc_url( admin_url( 'post-new.php?post_type=learnkit_course' ) );
?>"
			class="button button-primary button-large">
			<?php 
esc_html_e( '+ Create New Course', 'learnkit' );
?>
		</a>
		<a href="<?php 
echo esc_url( get_permalink( get_option( 'learnkit_dashboard_page_id' ) ) );
?>"
			class="button button-large">
			<?php 
esc_html_e( 'My Student Dashboard', 'learnkit' );
?>
		</a>
		<a href="<?php 
echo esc_url( add_query_arg( 'lk_tab', 'earnings', get_permalink() ) );
?>"
			class="button button-large">
			<?php 
esc_html_e( 'View Earnings', 'learnkit' );
?>
		</a>
		<a href="<?php 
echo esc_url( add_query_arg( 'lk_tab', 'payout', get_permalink() ) );
?>"
			class="button button-large">
			<?php 
esc_html_e( 'Request Payout', 'learnkit' );
?>
		</a>
	</div>

	<!-- My Courses -->
	<?php 
if ( !empty( $courses ) ) {
    ?>
	<h2 style="font-size:18px;margin-bottom:14px;"><?php 
    esc_html_e( 'My Courses', 'learnkit' );
    ?></h2>
	<div style="background:#fff;border:1px solid #e0e0e0;border-radius:8px;overflow:hidden;margin-bottom:28px;">
		<table class="wp-list-table widefat fixed" style="margin:0;border:none;">
			<thead>
				<tr>
					<th><?php 
    esc_html_e( 'Course', 'learnkit' );
    ?></th>
					<th style="width:90px;text-align:center;"><?php 
    esc_html_e( 'Students', 'learnkit' );
    ?></th>
					<th style="width:90px;text-align:center;"><?php 
    esc_html_e( 'Status', 'learnkit' );
    ?></th>
					<th style="width:120px;"><?php 
    esc_html_e( 'Actions', 'learnkit' );
    ?></th>
				</tr>
			</thead>
			<tbody>
			<?php 
    foreach ( $courses as $cid ) {
        $course = get_post( $cid );
        if ( !$course ) {
            continue;
        }
        global $wpdb;
        $enrolled = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}learnkit_enrollments WHERE course_id = %d AND status = 'active'", $cid ) );
        $status_label = ( 'publish' === $course->post_status ? __( 'Published', 'learnkit' ) : ucfirst( $course->post_status ) );
        $status_color = ( 'publish' === $course->post_status ? '#15803d' : '#b45309' );
        ?>
			<tr>
				<td><a href="<?php 
        echo esc_url( get_permalink( $cid ) );
        ?>"><?php 
        echo esc_html( $course->post_title );
        ?></a></td>
				<td style="text-align:center;"><?php 
        echo esc_html( $enrolled );
        ?></td>
				<td style="text-align:center;">
					<span style="color:<?php 
        echo esc_attr( $status_color );
        ?>;font-size:12px;font-weight:600;">
						<?php 
        echo esc_html( $status_label );
        ?>
					</span>
				</td>
				<td>
					<a href="<?php 
        echo esc_url( get_edit_post_link( $cid ) );
        ?>" class="button" style="font-size:12px;">
						<?php 
        esc_html_e( 'Edit', 'learnkit' );
        ?>
					</a>
				</td>
			</tr>
			<?php 
    }
    ?>
			</tbody>
		</table>
	</div>
	<?php 
}
?>

</div>

<?php 
learnkit_get_footer();