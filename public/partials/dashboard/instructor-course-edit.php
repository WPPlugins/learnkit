<?php
/**
 * Dashboard tab — Instructor: Create / Edit Course.
 *
 * @package LearnKit
 */

if ( ! defined( 'ABSPATH' ) ) exit;

$user_id   = get_current_user_id();
$back_url  = \LearnKit\Modules\StudentDashboard::tab_url( 'teaching' );
$learnkit_args = \LearnKit\Core\ViewRequest::args( [ 'id' => 'int' ], 'dashboard-course-edit', 'detail', $back_url );
$course_id = (int) $learnkit_args['id'];

$editing = false;
$title = $excerpt = $content = '';
$price_type = 'free';
$price = 0;
$level = '';
$lang  = '';
$thumb_id = 0;
$status   = 'draft';

if ( $course_id ) {
	$course = get_post( $course_id );
	$can_edit = $course
		&& 'learnkit_course' === $course->post_type
		&& (
			(int) $course->post_author === $user_id
			|| current_user_can( 'edit_post', $course_id )
		);
	if ( ! $can_edit ) {
		echo '<div class="lk-dash-tab"><div class="lk-empty-state" style="padding:32px;text-align:center;border:1px dashed #d1d5db;border-radius:8px;color:#6b7280;"><p>' . esc_html__( 'You do not have permission to edit this course.', 'learnkit' ) . '</p></div></div>';
		return;
	}
	$editing    = true;
	$title      = $course->post_title;
	$excerpt    = $course->post_excerpt;
	$content    = $course->post_content;
	$status     = $course->post_status;
	$price_type = get_post_meta( $course_id, '_learnkit_price_type', true ) ?: 'free';
	$price      = (float) get_post_meta( $course_id, '_learnkit_price', true );
	$level      = (string) get_post_meta( $course_id, '_learnkit_level', true );
	$lang       = (string) get_post_meta( $course_id, '_learnkit_language', true );
	$thumb_id   = (int) get_post_thumbnail_id( $course_id );
}

$categories = get_terms( [ 'taxonomy' => 'learnkit_course_category', 'hide_empty' => false ] );
if ( is_wp_error( $categories ) ) $categories = [];

$selected_cats = $course_id ? wp_get_post_terms( $course_id, 'learnkit_course_category', [ 'fields' => 'ids' ] ) : [];
if ( is_wp_error( $selected_cats ) ) $selected_cats = [];

$auto_publish = (int) get_option( 'learnkit_instructor_course_auto_publish', 0 ) === 1;
?>
<div class="lk-dash-tab" id="lk-tab-course-edit">
	<div class="lk-dash-hero">
		<div>
			<h2><?php echo $editing ? esc_html__( 'Edit Course', 'learnkit' ) : esc_html__( 'Create New Course', 'learnkit' ); ?></h2>
			<p>
				<?php if ( $auto_publish ) : ?>
					<?php esc_html_e( 'Courses you save are published immediately.', 'learnkit' ); ?>
				<?php else : ?>
					<?php esc_html_e( 'New courses are submitted for admin review before publishing.', 'learnkit' ); ?>
				<?php endif; ?>
			</p>
		</div>
		<div style="display:flex;gap:8px;align-items:center;">
			<?php if ( $editing ) : ?>
				<a href="<?php echo esc_url( \LearnKit\Modules\StudentDashboard::tab_url( 'curriculum', [ 'course' => $course_id ] ) ); ?>" class="lk-btn lk-btn-primary lk-btn-sm"><?php esc_html_e( 'Curriculum →', 'learnkit' ); ?></a>
			<?php endif; ?>
			<a href="<?php echo esc_url( $back_url ); ?>" class="lk-btn lk-btn-ghost lk-btn-sm"><?php esc_html_e( '← Back to Courses', 'learnkit' ); ?></a>
		</div>
	</div>

	<?php if ( $editing && 'pending' === $status ) : ?>
	<div style="background:#fef3c7;color:#92400e;border:1px solid #fde68a;padding:10px 14px;border-radius:6px;font-size:13px;margin-bottom:14px;">
		<?php esc_html_e( 'This course is pending admin review.', 'learnkit' ); ?>
	</div>
	<?php endif; ?>

	<form id="lk-course-form" enctype="multipart/form-data" style="background:#fff;border:1px solid #e5e7eb;border-radius:8px;padding:22px;max-width:860px;">
		<?php wp_nonce_field( 'learnkit_save_course', 'lk_course_nonce' ); ?>
		<input type="hidden" name="course_id" value="<?php echo (int) $course_id; ?>">

		<div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;margin-bottom:14px;">
			<div style="grid-column:span 2;">
				<label style="display:block;font-size:12px;font-weight:600;margin-bottom:4px;"><?php esc_html_e( 'Course Title', 'learnkit' ); ?> *</label>
				<input type="text" name="title" required value="<?php echo esc_attr( $title ); ?>" style="width:100%;padding:9px 10px;border:1px solid #d1d5db;border-radius:6px;font-size:13px;">
			</div>

			<div style="grid-column:span 2;">
				<label style="display:block;font-size:12px;font-weight:600;margin-bottom:4px;"><?php esc_html_e( 'Short Description', 'learnkit' ); ?></label>
				<textarea name="excerpt" rows="2" style="width:100%;padding:9px 10px;border:1px solid #d1d5db;border-radius:6px;font-size:13px;resize:vertical;"><?php echo esc_textarea( $excerpt ); ?></textarea>
			</div>

			<div style="grid-column:span 2;">
				<label style="display:block;font-size:12px;font-weight:600;margin-bottom:4px;"><?php esc_html_e( 'Full Description', 'learnkit' ); ?></label>
				<textarea name="content" rows="8" style="width:100%;padding:9px 10px;border:1px solid #d1d5db;border-radius:6px;font-size:13px;resize:vertical;"><?php echo esc_textarea( $content ); ?></textarea>
			</div>

			<?php if ( get_option( 'learnkit_instructor_update_price', 1 ) ) : ?>
			<div>
				<label style="display:block;font-size:12px;font-weight:600;margin-bottom:4px;"><?php esc_html_e( 'Price Type', 'learnkit' ); ?></label>
				<select name="price_type" id="lk-price-type" style="width:100%;padding:9px 10px;border:1px solid #d1d5db;border-radius:6px;font-size:13px;">
					<option value="free" <?php selected( $price_type, 'free' ); ?>><?php esc_html_e( 'Free', 'learnkit' ); ?></option>
					<option value="paid" <?php selected( $price_type, 'paid' ); ?>><?php esc_html_e( 'Paid', 'learnkit' ); ?></option>
				</select>
			</div>

			<div id="lk-price-wrap" style="<?php echo 'paid' === $price_type ? '' : 'display:none;'; ?>">
				<label style="display:block;font-size:12px;font-weight:600;margin-bottom:4px;"><?php esc_html_e( 'Price', 'learnkit' ); ?></label>
				<input type="number" step="0.01" min="0" name="price" value="<?php echo esc_attr( $price ); ?>" style="width:100%;padding:9px 10px;border:1px solid #d1d5db;border-radius:6px;font-size:13px;">
			</div>
			<?php endif; ?>

			<div>
				<label style="display:block;font-size:12px;font-weight:600;margin-bottom:4px;"><?php esc_html_e( 'Level', 'learnkit' ); ?></label>
				<select name="level" style="width:100%;padding:9px 10px;border:1px solid #d1d5db;border-radius:6px;font-size:13px;">
					<option value=""><?php esc_html_e( '— Select —', 'learnkit' ); ?></option>
					<?php foreach ( [ 'beginner', 'intermediate', 'advanced', 'all' ] as $lvl ) : ?>
						<option value="<?php echo esc_attr( $lvl ); ?>" <?php selected( $level, $lvl ); ?>><?php echo esc_html( ucfirst( $lvl ) ); ?></option>
					<?php endforeach; ?>
				</select>
			</div>

			<div>
				<label style="display:block;font-size:12px;font-weight:600;margin-bottom:4px;"><?php esc_html_e( 'Language', 'learnkit' ); ?></label>
				<input type="text" name="language" value="<?php echo esc_attr( $lang ); ?>" placeholder="<?php esc_attr_e( 'e.g. English', 'learnkit' ); ?>" style="width:100%;padding:9px 10px;border:1px solid #d1d5db;border-radius:6px;font-size:13px;">
			</div>

			<?php if ( $categories ) : ?>
			<div style="grid-column:span 2;">
				<label style="display:block;font-size:12px;font-weight:600;margin-bottom:4px;"><?php esc_html_e( 'Categories', 'learnkit' ); ?></label>
				<div style="display:flex;flex-wrap:wrap;gap:8px;">
					<?php foreach ( $categories as $cat ) : ?>
						<label style="font-size:12px;background:#f9fafb;border:1px solid #e5e7eb;padding:4px 10px;border-radius:20px;cursor:pointer;">
							<input type="checkbox" name="categories[]" value="<?php echo (int) $cat->term_id; ?>" <?php checked( in_array( (int) $cat->term_id, (array) $selected_cats, true ) ); ?>>
							<?php echo esc_html( $cat->name ); ?>
						</label>
					<?php endforeach; ?>
				</div>
			</div>
			<?php endif; ?>

			<div style="grid-column:span 2;">
				<label style="display:block;font-size:12px;font-weight:600;margin-bottom:4px;"><?php esc_html_e( 'Thumbnail', 'learnkit' ); ?></label>
				<?php if ( $thumb_id ) : ?>
					<img src="<?php echo esc_url( wp_get_attachment_image_url( $thumb_id, 'medium' ) ); ?>" alt="" style="max-width:200px;display:block;margin-bottom:8px;border-radius:6px;">
					<label style="font-size:12px;"><input type="checkbox" name="remove_thumb" value="1"> <?php esc_html_e( 'Remove current thumbnail', 'learnkit' ); ?></label><br>
				<?php endif; ?>
				<input type="file" name="thumbnail" accept="image/*" style="font-size:13px;margin-top:6px;">
			</div>
		</div>

		<div style="display:flex;justify-content:space-between;align-items:center;gap:10px;border-top:1px solid #f3f4f6;padding-top:14px;">
			<p id="lk-course-msg" style="margin:0;font-size:12px;"></p>
			<div style="display:flex;gap:8px;">
				<button type="submit" name="save_action" value="draft" class="lk-btn lk-btn-ghost"><?php esc_html_e( 'Save Draft', 'learnkit' ); ?></button>
				<button type="submit" name="save_action" value="submit" class="lk-btn lk-btn-primary">
					<?php echo $auto_publish ? esc_html__( 'Publish', 'learnkit' ) : esc_html__( 'Submit for Review', 'learnkit' ); ?>
				</button>
			</div>
		</div>
	</form>
</div>

<?php
wp_enqueue_script( 'learnkit-instructor-course-edit' );
wp_add_inline_script(
	'learnkit-instructor-course-edit',
	'var learnkitInstructorCourseEdit = ' . wp_json_encode(
		[
			'ajaxUrl' => admin_url( 'admin-ajax.php' ),
			'i18n'    => [
				'saving'       => __( 'Saving…', 'learnkit' ),
				'error'        => __( 'Error.', 'learnkit' ),
				'networkError' => __( 'Network error.', 'learnkit' ),
			],
		]
	) . ';',
	'before'
);
?>
