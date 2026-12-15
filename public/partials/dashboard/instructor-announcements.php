<?php
/**
 * Dashboard tab — Instructor: Announcements composer.
 *
 * @package LearnKit
 */
if ( ! defined( 'ABSPATH' ) ) exit;

$user_id    = get_current_user_id();
$course_ids = class_exists( '\LearnKit\Modules\InstructorManager' )
	? \LearnKit\Modules\InstructorManager::get_instructor_courses( $user_id )
	: [];
?>
<div class="lk-dash-tab" id="lk-tab-instructor-announcements">
	<div class="lk-dash-hero">
		<div>
			<h2><?php esc_html_e( 'Announcements', 'learnkit' ); ?></h2>
			<p><?php esc_html_e( 'Broadcast updates to everyone enrolled in your courses or specific batches.', 'learnkit' ); ?></p>
		</div>
	</div>

	<?php if ( empty( $course_ids ) ) : ?>
		<div class="lk-empty-state" style="padding:32px;text-align:center;border:1px dashed #d1d5db;border-radius:8px;color:#6b7280;">
			<p><?php esc_html_e( 'You are not assigned to any course yet.', 'learnkit' ); ?></p>
		</div>
	<?php else : ?>
		<form id="lk-announcement-form" style="background:#fff;border:1px solid #e5e7eb;border-radius:8px;padding:20px;max-width:720px;">
			<?php wp_nonce_field( 'learnkit_instructor_announcement', 'lk_ann_nonce' ); ?>

			<div style="margin-bottom:14px;">
				<label style="display:block;font-size:12px;font-weight:600;margin-bottom:4px;"><?php esc_html_e( 'Course', 'learnkit' ); ?></label>
				<select name="course_id" required style="width:100%;padding:9px 10px;border:1px solid #d1d5db;border-radius:6px;font-size:13px;">
					<option value=""><?php esc_html_e( 'Select a course…', 'learnkit' ); ?></option>
					<?php foreach ( $course_ids as $cid ) : ?>
					<option value="<?php echo (int) $cid; ?>"><?php echo esc_html( get_the_title( $cid ) ); ?></option>
					<?php endforeach; ?>
				</select>
			</div>

			<div style="margin-bottom:14px;">
				<label style="display:block;font-size:12px;font-weight:600;margin-bottom:4px;"><?php esc_html_e( 'Title', 'learnkit' ); ?></label>
				<input type="text" name="title" required style="width:100%;padding:9px 10px;border:1px solid #d1d5db;border-radius:6px;font-size:13px;">
			</div>

			<div style="margin-bottom:14px;">
				<label style="display:block;font-size:12px;font-weight:600;margin-bottom:4px;"><?php esc_html_e( 'Message', 'learnkit' ); ?></label>
				<textarea name="message" required rows="6" style="width:100%;padding:9px 10px;border:1px solid #d1d5db;border-radius:6px;font-size:13px;resize:vertical;"></textarea>
			</div>

			<div style="margin-bottom:14px;">
				<label style="font-size:12px;font-weight:600;">
					<input type="checkbox" name="email_notify" value="1" checked> <?php esc_html_e( 'Also send by email', 'learnkit' ); ?>
				</label>
			</div>

			<button type="submit" class="lk-btn lk-btn-primary">
				<?php esc_html_e( 'Publish Announcement', 'learnkit' ); ?>
			</button>
			<p id="lk-ann-msg" style="margin:10px 0 0;font-size:12px;"></p>
		</form>

		<?php
		wp_enqueue_script( 'learnkit-instructor-announcements' );
		wp_add_inline_script(
			'learnkit-instructor-announcements',
			'var learnkitInstructorAnnouncements = ' . wp_json_encode(
				[
					'ajaxUrl' => admin_url( 'admin-ajax.php' ),
					'i18n'    => [
						'publishing'   => __( 'Publishing…', 'learnkit' ),
						'error'        => __( 'Error.', 'learnkit' ),
						'networkError' => __( 'Network error.', 'learnkit' ),
					],
				]
			) . ';',
			'before'
		);
		?>
	<?php endif; ?>
</div>
