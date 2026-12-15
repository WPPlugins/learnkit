<?php

/**
 * Student Dashboard — Batch Announcements tab.
 *
 * Shows announcements for all active batches the student is in.
 *
 * @package LearnKit
 */
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
$user_id = get_current_user_id();
if ( !$user_id ) {
    return;
}
global $wpdb;
$batch_ids = [];
// Find course enrollments too — course-level announcements write to learnkit_announcements
$course_ids = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT course_id FROM {$wpdb->prefix}learnkit_enrollments WHERE user_id = %d", $user_id ) );
if ( empty( $batch_ids ) && empty( $course_ids ) ) {
    ?>
<div class="lk-empty-state" style="padding:48px 24px;text-align:center;">
	<span class="dashicons dashicons-megaphone" style="font-size:40px;width:40px;height:40px;color:var(--lk-primary);margin-bottom:12px;"></span>
	<h3 style="margin:0 0 8px;font-size:16px;"><?php 
    esc_html_e( 'No Announcements', 'learnkit' );
    ?></h3>
	<p style="color:var(--lk-text-muted);margin:0;"><?php 
    esc_html_e( "You're not enrolled in any course yet. Enroll to see announcements here.", 'learnkit' );
    ?></p>
</div>
<?php 
    return;
}
$announcements = [];
// Course-level
$course_rows = [];
foreach ( \LearnKit\Core\Sql::chunks( $course_ids ) as $learnkit_chunk ) {
    $course_rows = array_merge( $course_rows, (array) $wpdb->get_results( $wpdb->prepare( "SELECT a.id, a.title, a.content, a.created_at, p.post_title AS course_title, NULL AS batch_name\n\t\t\t FROM {$wpdb->prefix}learnkit_announcements a\n\t\t\t LEFT JOIN {$wpdb->posts} p ON p.ID = a.course_id\n\t\t\t WHERE a.course_id IN (" . implode( ', ', array_fill( 0, count( $learnkit_chunk ), '%d' ) ) . ') AND a.batch_id = 0
			 ORDER BY a.created_at DESC
			 LIMIT 50', $learnkit_chunk ) ) );
}
usort( $course_rows, static fn( $a, $b ) => strcmp( (string) $b->created_at, (string) $a->created_at ) );
foreach ( array_slice( $course_rows, 0, 50 ) as $r ) {
    $announcements[] = $r;
}
usort( $announcements, function ( $a, $b ) {
    return strcmp( (string) $b->created_at, (string) $a->created_at );
} );
if ( empty( $announcements ) ) {
    ?>
<div class="lk-empty-state" style="padding:48px 24px;text-align:center;">
	<span class="dashicons dashicons-megaphone" style="font-size:40px;width:40px;height:40px;color:var(--lk-primary);margin-bottom:12px;"></span>
	<h3 style="margin:0 0 8px;font-size:16px;"><?php 
    esc_html_e( 'No Announcements Yet', 'learnkit' );
    ?></h3>
	<p style="color:var(--lk-text-muted);margin:0;"><?php 
    esc_html_e( 'Your instructor has not posted any announcements yet.', 'learnkit' );
    ?></p>
</div>
<?php 
    return;
}
?>

<div class="lk-announcements-list" style="display:flex;flex-direction:column;gap:16px;">
	<?php 
foreach ( $announcements as $ann ) {
    $date = ( $ann->created_at ? date_i18n( get_option( 'date_format' ), strtotime( $ann->created_at ) ) : '' );
    $is_new = $ann->created_at && strtotime( $ann->created_at ) >= time() - 3 * DAY_IN_SECONDS;
    ?>
	<div class="lk-announcement-card" style="background:#fff;border:1px solid var(--lk-border);border-radius:10px;overflow:hidden;">
		<!-- Card Header -->
		<div style="padding:14px 18px;border-bottom:1px solid var(--lk-border);display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;background:var(--lk-bg);">
			<div style="display:flex;align-items:center;gap:8px;">
				<span class="dashicons dashicons-megaphone" style="color:var(--lk-primary);font-size:16px;width:16px;height:16px;"></span>
				<span style="font-size:12px;font-weight:600;color:var(--lk-text-muted);text-transform:uppercase;letter-spacing:.04em;">
<?php 
    $lk_ann_label_done = false;
    if ( !$lk_ann_label_done ) {
        echo esc_html( ( $ann->course_title ?: __( 'Course', 'learnkit' ) ) );
    }
    ?>
				</span>
				<?php 
    if ( $is_new ) {
        ?>
				<span style="background:var(--lk-primary);color:#fff;font-size:10px;font-weight:700;padding:2px 7px;border-radius:20px;letter-spacing:.04em;"><?php 
        esc_html_e( 'NEW', 'learnkit' );
        ?></span>
				<?php 
    }
    ?>
			</div>
			<span style="font-size:12px;color:var(--lk-text-muted);"><?php 
    echo esc_html( $date );
    ?></span>
		</div>
		<!-- Card Body -->
		<div style="padding:16px 18px;">
			<h4 style="margin:0 0 8px;font-size:15px;font-weight:600;color:var(--lk-text);">
				<?php 
    echo esc_html( $ann->title );
    ?>
			</h4>
			<?php 
    if ( $ann->content ) {
        ?>
			<div style="font-size:14px;color:var(--lk-text-muted);line-height:1.65;">
				<?php 
        echo wp_kses_post( nl2br( $ann->content ) );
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
