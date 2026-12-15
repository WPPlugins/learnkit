<?php

/**
 * Admin — Add / Edit Course page (Academy LMS Pro style).
 *
 * @package LearnKit
 */
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
global $wpdb;
// Edit screen: page learnkit-courses (action=edit&course_id); new course: page learnkit-course-new.
$learnkit_screen = ( 'learnkit-courses' === \LearnKit\Admin\Screens::current() ? 'learnkit-courses' : 'learnkit-course-new' );
$learnkit_args = \LearnKit\Admin\Screens::args( $learnkit_screen );
$course_id = ( 'learnkit-courses' === $learnkit_screen ? (int) $learnkit_args['course_id'] : 0 );
$is_new = 0 === $course_id;
$course = ( $course_id ? get_post( $course_id ) : null );
// ── Guard ─────────────────────────────────────────────────────────────────
if ( !$is_new && (!$course || 'learnkit_course' !== $course->post_type) ) {
    echo '<div class="wrap"><p>' . esc_html__( 'Course not found.', 'learnkit' ) . '</p></div>';
    return;
}
if ( !$is_new && !\LearnKit\Core\Access::can_manage_course( $course_id ) ) {
    wp_die( esc_html__( 'Permission denied.', 'learnkit' ) );
}
// ── Meta values ───────────────────────────────────────────────────────────
$meta = [];
if ( $course_id ) {
    foreach ( array_keys( \LearnKit\Modules\CourseManager::meta_fields() ) as $key ) {
        $meta[$key] = get_post_meta( $course_id, '_learnkit_' . $key, true );
    }
}
$meta['price_type'] = ( $meta['price_type'] ?? '' ?: 'free' );
$meta['level'] = ( $meta['level'] ?? '' ?: 'beginner' );
$meta['language'] = ( $meta['language'] ?? '' ?: '' );
$selected_cats = ( $course_id ? wp_get_post_terms( $course_id, 'learnkit_course_cat', [
    'fields' => 'ids',
] ) : [] );
$all_cats = get_terms( [
    'taxonomy'   => 'learnkit_course_cat',
    'hide_empty' => false,
] );
$all_tags = get_terms( [
    'taxonomy'   => 'learnkit_course_tag',
    'hide_empty' => false,
] );
$selected_tags = ( $course_id ? implode( ', ', wp_get_post_terms( $course_id, 'learnkit_course_tag', [
    'fields' => 'names',
] ) ) : '' );
$post_status = ( $course ? $course->post_status : 'publish' );
$page_title = ( $is_new ? __( 'Add New Course', 'learnkit' ) : __( 'Edit Course', 'learnkit' ) );
$lk_notice = $learnkit_args['lk_notice'];
// Localize curriculum data
$curriculum = ( $course_id ? \LearnKit\Modules\CurriculumBuilder::get_curriculum( $course_id ) : [] );
// Diagnostic: detect missing / empty curriculum tables so we can show a helpful
// admin notice instead of just leaving the builder blank.
$_lk_sections_table_exists = $wpdb->get_var( "SHOW TABLES LIKE '{$wpdb->prefix}learnkit_sections'" ) !== null;
$_lk_sections_count = ( $_lk_sections_table_exists ? (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}learnkit_sections WHERE course_id = %d", $course_id ) ) : 0 );
// Flat item list for prerequisites dropdown in drip panel
$flat_items = [];
$lk_editor_cfg = [
    'courseId'      => $course_id,
    'courseStatus'  => ( $course ? $course->post_status : 'new' ),
    'courseTitle'   => ( $course ? $course->post_title : '' ),
    'nonce'         => wp_create_nonce( 'wp_rest' ),
    'ajaxUrl'       => admin_url( 'admin-ajax.php' ),
    'autosaveNonce' => wp_create_nonce( 'learnkit_autosave_course' ),
    'apiBase'       => esc_url_raw( rest_url( 'learnkit/v1' ) ),
    'curriculum'    => $curriculum,
    'i18n'          => [
        'section_default' => __( 'New Section', 'learnkit' ),
        'lesson_default'  => __( 'New Lesson', 'learnkit' ),
        'confirm_delete'  => __( 'Are you sure?', 'learnkit' ),
        'saving'          => __( 'Saving…', 'learnkit' ),
        'saved'           => __( 'Saved!', 'learnkit' ),
        'error'           => __( 'Error. Please try again.', 'learnkit' ),
        'title_first'     => __( 'Enter a course title first. The course is then saved as a draft so you can add its curriculum.', 'learnkit' ),
        'draft_saved'     => __( 'Course saved as a draft.', 'learnkit' ),
        'save_first'      => __( 'Please save the course first before adding curriculum sections.', 'learnkit' ),
    ],
];
wp_localize_script( 'learnkit-curriculum', 'learnkitCourseEditor', $lk_editor_cfg );
$thumb_id = (int) get_post_meta( $course_id, '_thumbnail_id', true );
$thumb_url = ( $thumb_id ? wp_get_attachment_image_url( $thumb_id, 'medium' ) : '' );
// ── Modal data ────────────────────────────────────────────────────────────────
$q_types = [
    'mcq'             => __( 'Multiple Choice', 'learnkit' ),
    'multiple_select' => __( 'Multiple Select', 'learnkit' ),
    'true_false'      => __( 'True / False', 'learnkit' ),
    'fill_blank'      => __( 'Fill in the Blank', 'learnkit' ),
    'image_choice'    => __( 'Image Choice', 'learnkit' ),
];
$_modal_courses = get_posts( [
    'post_type'      => 'learnkit_course',
    'posts_per_page' => -1,
    'post_status'    => 'publish',
    'orderby'        => 'title',
    'order'          => 'ASC',
] );
$_modal_file_type_groups = [
    __( 'Documents', 'learnkit' ) => [
        'pdf',
        'doc',
        'docx',
        'xls',
        'xlsx',
        'ppt',
        'pptx',
        'txt',
        'csv',
        'odt',
        'rtf'
    ],
    __( 'Archives', 'learnkit' )  => [
        'zip',
        'rar',
        '7z',
        'tar'
    ],
    __( 'Images', 'learnkit' )    => [
        'jpg',
        'jpeg',
        'png',
        'gif',
        'webp'
    ],
    __( 'Media', 'learnkit' )     => [
        'mp4',
        'mp3',
        'wav',
        'mov',
        'avi',
        'mkv'
    ],
];
?>
<div class="wrap learnkit-page">

	<?php 
if ( in_array( $lk_notice, ['saved', 'saved_media_invalid'], true ) ) {
    ?>
	<div class="lk-flash-notice lk-flash-notice--success" role="alert">
		<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>
		<span><?php 
    esc_html_e( 'Course saved successfully.', 'learnkit' );
    ?></span>
		<?php 
    if ( $course_id && $course ) {
        ?>
		<a href="<?php 
        echo esc_url( get_permalink( $course_id ) );
        ?>" target="_blank" rel="noopener" class="lk-flash-notice__view-link">
			<?php 
        esc_html_e( 'View Course', 'learnkit' );
        ?>
			<svg xmlns="http://www.w3.org/2000/svg" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>
		</a>
		<?php 
    }
    ?>
		<button type="button" class="lk-flash-notice__close" aria-label="<?php 
    esc_attr_e( 'Dismiss', 'learnkit' );
    ?>">
			<svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
		</button>
	</div>
	<?php 
}
?>
	<?php 
if ( 'saved_media_invalid' === $lk_notice ) {
    ?>
	<div class="lk-flash-notice lk-flash-notice--error" role="alert" id="lk-intro-media-error" style="background:#fee2e2;border-left:3px solid #dc2626;color:#991b1b;display:flex;align-items:center;gap:10px;padding:14px 18px;border-radius:6px;margin-bottom:16px;font-size:13px;">
		<span><?php 
    echo esc_html( \LearnKit\Modules\MediaEmbed::error_message() );
    ?> <?php 
    esc_html_e( 'The course intro video was not changed; everything else was saved.', 'learnkit' );
    ?></span>
	</div>
	<?php 
}
?>
	<?php 
if ( 'mode_required' === $lk_notice ) {
    ?>
	<div class="lk-flash-notice lk-flash-notice--error" role="alert" style="background:#fee2e2;border-left:3px solid #dc2626;color:#991b1b;display:flex;align-items:center;gap:10px;padding:14px 18px;border-radius:6px;margin-bottom:16px;font-size:13px;">
		<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
		<span><?php 
    esc_html_e( 'Please choose a Course Mode before saving the course.', 'learnkit' );
    ?></span>
	</div>
	<?php 
}
?>
	<?php 
if ( 'batch_created' === $lk_notice ) {
    ?>
	<div class="lk-flash-notice lk-flash-notice--success" role="alert">
		<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>
		<span><?php 
    esc_html_e( 'Batch created successfully.', 'learnkit' );
    ?></span>
		<button type="button" class="lk-flash-notice__close" aria-label="<?php 
    esc_attr_e( 'Dismiss', 'learnkit' );
    ?>">
			<svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
		</button>
	</div>
	<?php 
}
?>


	<form method="post" id="lk-course-form" enctype="multipart/form-data">
		<?php 
wp_nonce_field( 'learnkit_save_course_' . $course_id, 'learnkit_course_nonce' );
?>
		<input type="hidden" name="course_id" value="<?php 
echo (int) $course_id;
?>">

		<!-- ── Sticky top bar ────────────────────────────────────────────── -->
		<div class="lk-editor-topbar">
			<div class="lk-editor-topbar-left">
				<a href="<?php 
echo esc_url( admin_url( 'admin.php?page=learnkit' ) );
?>">LearnKit</a>
				<span>&rsaquo;</span>
				<a href="<?php 
echo esc_url( admin_url( 'admin.php?page=learnkit-courses' ) );
?>"><?php 
esc_html_e( 'Courses', 'learnkit' );
?></a>
				<span>&rsaquo;</span>
				<span><?php 
echo esc_html( $page_title );
?></span>
			</div>
			<div class="lk-editor-topbar-right">
				<?php 
$_status_options = [
    'publish' => __( 'Published', 'learnkit' ),
    'draft'   => __( 'Draft', 'learnkit' ),
    'pending' => __( 'Pending', 'learnkit' ),
    'private' => __( 'Private', 'learnkit' ),
];
?>
				<div class="lk-custom-select" id="lk-post-status-select" data-value="<?php 
echo esc_attr( $post_status );
?>">
					<input type="hidden" name="post_status" value="<?php 
echo esc_attr( $post_status );
?>">
					<button type="button" class="lk-custom-select__trigger" aria-haspopup="listbox" aria-expanded="false">
						<span class="lk-custom-select__label"><?php 
echo esc_html( $_status_options[$post_status] ?? $post_status );
?></span>
						<svg class="lk-custom-select__caret" xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="6 9 12 15 18 9"/></svg>
					</button>
					<ul class="lk-custom-select__menu" role="listbox">
						<?php 
foreach ( $_status_options as $_val => $_label ) {
    ?>
						<li class="lk-custom-select__option<?php 
    echo ( $_val === $post_status ? ' is-selected' : '' );
    ?>" role="option" data-value="<?php 
    echo esc_attr( $_val );
    ?>" aria-selected="<?php 
    echo ( $_val === $post_status ? 'true' : 'false' );
    ?>">
							<svg class="lk-custom-select__check" xmlns="http://www.w3.org/2000/svg" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>
							<?php 
    echo esc_html( $_label );
    ?>
						</li>
						<?php 
}
?>
					</ul>
				</div>
				<button type="submit" class="lk-btn lk-btn-primary" id="lk-course-save-btn">
					<?php 
esc_html_e( 'Save', 'learnkit' );
?>
				</button>
			</div>
		</div>

		<!-- ── Two-column layout ─────────────────────────────────────────── -->
		<div class="lk-editor-body">

			<!-- ── MAIN COLUMN ─────────────────────────────────────────────── -->
			<div class="lk-editor-main">

				<!-- General -->
				<div class="lk-card">
					<div class="lk-card-head"><h3><?php 
esc_html_e( 'General', 'learnkit' );
?></h3></div>
					<div class="lk-card-body">
						<div class="lk-field">
							<label for="lk-course-title"><?php 
esc_html_e( 'Course Title', 'learnkit' );
?></label>
							<input type="text" id="lk-course-title" name="post_title"
							       value="<?php 
echo esc_attr( ( $course ? $course->post_title : '' ) );
?>"
							       class="lk-input" placeholder="<?php 
esc_attr_e( 'Add course title here', 'learnkit' );
?>" required>
						</div>
						<div class="lk-field">
							<label><?php 
esc_html_e( 'Course Description', 'learnkit' );
?></label>
							<?php 
wp_editor( ( $course ? $course->post_content : '' ), 'post_content', [
    'textarea_name' => 'post_content',
    'media_buttons' => true,
    'teeny'         => false,
    'editor_height' => 260,
] );
?>
						</div>
					</div>
				</div>

				<!-- Course Image / Intro -->
				<div class="lk-card">
					<div class="lk-card-head"><h3><?php 
esc_html_e( 'Course Image / Intro', 'learnkit' );
?></h3></div>
					<div class="lk-card-body">
						<div style="display:grid;grid-template-columns:1fr 1fr;gap:20px;align-items:start;">

							<!-- Feature image -->
							<div>
								<label class="lk-label" style="display:block;margin-bottom:8px;font-size:12px;font-weight:600;color:var(--lk-text);"><?php 
esc_html_e( 'Feature Image', 'learnkit' );
?></label>
								<div style="border:1px solid var(--lk-border);border-radius:8px;overflow:hidden;">
									<!-- Preview zone — fixed height, image fills it -->
									<div id="lk-thumb-icon" style="height:160px;background:#f8f9fa;display:flex;align-items:center;justify-content:center;border-bottom:1px solid var(--lk-border);overflow:hidden;">
										<?php 
if ( $thumb_url ) {
    ?>
										<img src="<?php 
    echo esc_url( $thumb_url );
    ?>" id="lk-thumb-preview" style="width:100%;height:100%;object-fit:cover;">
										<?php 
} else {
    ?>
										<span class="dashicons dashicons-format-image" style="font-size:40px;width:40px;height:40px;color:#c5c9d6;"></span>
										<?php 
}
?>
									</div>
									<!-- Controls below preview -->
									<div style="padding:12px 14px;">
										<p style="margin:0 0 10px;font-size:11px;color:var(--lk-text-muted);line-height:1.5;"><?php 
esc_html_e( 'File Support: .jpg, .jpeg, .gif, or .png', 'learnkit' );
?><br><?php 
esc_html_e( 'Recommended size: 700×430 pixels', 'learnkit' );
?></p>
										<input type="hidden" name="learnkit_thumbnail_id" id="lk-thumb-id" value="<?php 
echo (int) $thumb_id;
?>">
										<div style="display:flex;gap:8px;">
											<button type="button" id="lk-thumb-select" class="lk-btn lk-btn-primary lk-btn-sm">
												&#8679; <?php 
esc_html_e( 'Upload', 'learnkit' );
?>
											</button>
											<button type="button" id="lk-thumb-remove" class="lk-btn lk-btn-outline lk-btn-sm" style="<?php 
echo ( $thumb_id ? '' : 'display:none;' );
?>"><?php 
esc_html_e( 'Remove', 'learnkit' );
?></button>
										</div>
									</div>
								</div>
							</div>

							<!-- Intro video -->
							<div>
								<label class="lk-label" style="display:block;margin-bottom:8px;font-size:12px;font-weight:600;color:var(--lk-text);"><?php 
esc_html_e( 'Course Intro Video', 'learnkit' );
?></label>
								<div style="border:1px solid var(--lk-border);border-radius:8px;overflow:hidden;">
									<!-- Placeholder zone — same fixed height as Feature Image -->
									<div style="height:160px;background:#f8f9fa;display:flex;align-items:center;justify-content:center;border-bottom:1px solid var(--lk-border);">
										<div style="text-align:center;">
											<span class="dashicons dashicons-video-alt3" style="font-size:40px;width:40px;height:40px;color:#c5c9d6;display:block;margin:0 auto 6px;"></span>
											<span style="font-size:12px;color:var(--lk-text-muted);"><?php 
esc_html_e( 'Upload Video', 'learnkit' );
?></span>
										</div>
									</div>
									<!-- Controls below placeholder -->
									<div style="padding:12px 14px;">
										<p style="margin:0 0 2px;font-size:12px;font-weight:600;color:var(--lk-text);"><?php 
esc_html_e( 'Course video intro', 'learnkit' );
?></p>
										<p style="margin:0 0 10px;font-size:11px;color:#6c5ecf;"><?php 
esc_html_e( 'Support: HTML5 MP4', 'learnkit' );
?></p>
										<select name="learnkit_intro_source" id="lk-intro-source" class="lk-select" style="width:100%;box-sizing:border-box;">
											<option value=""><?php 
esc_html_e( 'Select Video Source', 'learnkit' );
?></option>
											<option value="youtube"   <?php 
selected( $meta['intro_source'] ?? '', 'youtube' );
?>><?php 
esc_html_e( 'Youtube', 'learnkit' );
?></option>
											<option value="vimeo"     <?php 
selected( $meta['intro_source'] ?? '', 'vimeo' );
?>><?php 
esc_html_e( 'Vimeo', 'learnkit' );
?></option>
											<option value="external"  <?php 
selected( $meta['intro_source'] ?? '', 'external' );
?>><?php 
esc_html_e( 'External URL', 'learnkit' );
?></option>
											<option value="embedded"  <?php 
selected( $meta['intro_source'] ?? '', 'embedded' );
?>><?php 
esc_html_e( 'Embedded', 'learnkit' );
?></option>
											<option value="html5"     <?php 
selected( $meta['intro_source'] ?? '', 'html5' );
?>><?php 
esc_html_e( 'HTML5 (mp4)', 'learnkit' );
?></option>
											<option value="shortcode" <?php 
selected( $meta['intro_source'] ?? '', 'shortcode' );
?>><?php 
esc_html_e( 'Short Code', 'learnkit' );
?></option>
										</select>
										<div id="lk-intro-url-wrap" style="margin-top:8px;<?php 
echo ( empty( $meta['intro_source'] ) ? 'display:none;' : '' );
?>">
											<input type="text" name="learnkit_intro_url" id="lk-intro-url"
											       value="<?php 
echo esc_attr( $meta['intro_url'] ?? '' );
?>"
											       class="lk-input" style="width:100%;box-sizing:border-box;"
											       placeholder="<?php 
esc_attr_e( 'Paste video URL here…', 'learnkit' );
?>">
											<p class="lk-media-hint" style="margin:6px 0 0;font-size:11px;color:var(--lk-text-muted);"><?php 
echo esc_html( \LearnKit\Modules\MediaEmbed::hint() );
?></p>
										</div>
									</div>
								</div>
							</div>

						</div>
					</div>
				</div>

				<!-- Course Settings -->
				<div class="lk-card">
					<div class="lk-card-head"><h3><?php 
esc_html_e( 'Course Settings', 'learnkit' );
?></h3></div>
					<div class="lk-card-body">

						<!-- Inner tabs -->
						<div class="lk-inner-tabs" style="margin-top:-8px;">
							<button type="button" class="lk-inner-tab active" data-inner-tab="general"><?php 
esc_html_e( 'General', 'learnkit' );
?></button>
							<button type="button" class="lk-inner-tab" data-inner-tab="additional"><?php 
esc_html_e( 'Additional Info', 'learnkit' );
?></button>
<?php 
?>
						</div>

						<!-- General tab -->
						<div class="lk-inner-tab-panel active" id="lk-itab-general">
							<!-- Q&A -->
							<div class="lk-toggle-row">
								<div class="lk-toggle-row-info">
									<strong><?php 
esc_html_e( 'Question and Answer', 'learnkit' );
?></strong>
									<span><?php 
esc_html_e( 'Enable/Disable Q&A section for this course.', 'learnkit' );
?></span>
								</div>
								<label class="lk-toggle">
									<input type="checkbox" name="learnkit_enable_qa" value="1" <?php 
checked( '1', $meta['enable_qa'] ?? '' );
?>>
									<span class="lk-toggle__slider"></span>
								</label>
							</div>
							<!-- Announcements -->
							<div class="lk-toggle-row">
								<div class="lk-toggle-row-info">
									<strong><?php 
esc_html_e( 'Announcements', 'learnkit' );
?></strong>
									<span><?php 
esc_html_e( 'Enable/Disable Announcements section for this course.', 'learnkit' );
?></span>
								</div>
								<label class="lk-toggle">
									<input type="checkbox" name="learnkit_enable_announcements" value="1" <?php 
checked( '1', $meta['enable_announcements'] ?? '' );
?>>
									<span class="lk-toggle__slider"></span>
								</label>
							</div>
							<!-- Sequential — hidden when Content Drip is enabled for this
							     course (the drip module's 'sequential' drip_type takes
							     authority then). The field stays in the DOM so the meta
							     stays writeable; the JS in this template syncs the
							     hide/show state when the admin toggles Content Drip
							     without saving the page. -->
							<?php 
$lk_hide_seq = false;
?>
							<div class="lk-toggle-row" id="lk-general-sequential-row"<?php 
echo ( $lk_hide_seq ? ' style="display:none;"' : '' );
?>>
								<div class="lk-toggle-row-info">
									<strong><?php 
esc_html_e( 'Sequential Lessons', 'learnkit' );
?></strong>
									<span><?php 
esc_html_e( 'Students must complete lessons in order.', 'learnkit' );
?></span>
								</div>
								<label class="lk-toggle">
									<input type="checkbox" name="learnkit_sequential" value="1" <?php 
checked( '1', $meta['sequential'] ?? '' );
?>>
									<span class="lk-toggle__slider"></span>
								</label>
							</div>
<?php 
?>
							<!-- Duration -->
							<div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:16px;margin-top:16px;">
								<div class="lk-field">
									<label><?php 
esc_html_e( 'Duration', 'learnkit' );
?> (<?php 
esc_html_e( 'hrs', 'learnkit' );
?>)</label>
									<input type="number" name="learnkit_duration_hrs" min="0" value="<?php 
echo esc_attr( $meta['duration_hrs'] ?? 0 );
?>" class="lk-input">
								</div>
								<div class="lk-field">
									<label><?php 
esc_html_e( 'Duration', 'learnkit' );
?> (<?php 
esc_html_e( 'min', 'learnkit' );
?>)</label>
									<input type="number" name="learnkit_duration_mins" min="0" max="59" value="<?php 
echo esc_attr( $meta['duration_mins'] ?? 0 );
?>" class="lk-input">
								</div>
								<div class="lk-field">
									<label><?php 
esc_html_e( 'Duration', 'learnkit' );
?> (<?php 
esc_html_e( 'sec', 'learnkit' );
?>)</label>
									<input type="number" name="learnkit_duration_secs" min="0" max="59" value="<?php 
echo esc_attr( $meta['duration_secs'] ?? 0 );
?>" class="lk-input">
								</div>
							</div>
							<div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:16px;">
								<div class="lk-field">
									<label><?php 
esc_html_e( 'Maximum Students', 'learnkit' );
?></label>
									<input type="number" name="learnkit_max_students" min="0" value="<?php 
echo esc_attr( $meta['max_students'] ?? 0 );
?>" class="lk-input" placeholder="0 = <?php 
esc_attr_e( 'Unlimited', 'learnkit' );
?>">
								</div>
								<div class="lk-field">
									<label><?php 
esc_html_e( 'Expire Enrollment (days)', 'learnkit' );
?></label>
									<input type="number" name="learnkit_access_expiry_days" min="0" value="<?php 
echo esc_attr( $meta['access_expiry_days'] ?? 0 );
?>" class="lk-input" placeholder="0 = <?php 
esc_attr_e( 'Lifetime', 'learnkit' );
?>">
								</div>
								<div class="lk-field">
									<label><?php 
esc_html_e( 'Students', 'learnkit' );
?></label>
									<input type="number" name="learnkit_fake_students" min="0" value="<?php 
echo esc_attr( $meta['fake_students'] ?? 0 );
?>" class="lk-input" placeholder="<?php 
esc_attr_e( 'e.g. 1500', 'learnkit' );
?>">
									<span style="font-size:11px;color:var(--lk-text-muted);margin-top:4px;display:block;"><?php 
esc_html_e( 'Shown as enrolled count on course page', 'learnkit' );
?></span>
								</div>
							</div>
							<div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;">
								<div class="lk-field">
									<label><?php 
esc_html_e( 'Difficulty Level', 'learnkit' );
?></label>
									<select name="learnkit_level" class="lk-select" style="width:100%;box-sizing:border-box;">
										<option value=""><?php 
esc_html_e( 'Select Level', 'learnkit' );
?></option>
										<?php 
foreach ( [
    'beginner'     => __( 'Beginner', 'learnkit' ),
    'intermediate' => __( 'Intermediate', 'learnkit' ),
    'advanced'     => __( 'Advanced', 'learnkit' ),
    'all_levels'   => __( 'All Levels', 'learnkit' ),
] as $v => $l ) {
    ?>
										<option value="<?php 
    echo esc_attr( $v );
    ?>" <?php 
    selected( $meta['level'], $v );
    ?>><?php 
    echo esc_html( $l );
    ?></option>
										<?php 
}
?>
									</select>
								</div>
								<div class="lk-field">
									<label><?php 
esc_html_e( 'Language', 'learnkit' );
?></label>
									<input type="text" name="learnkit_language" value="<?php 
echo esc_attr( $meta['language'] );
?>" class="lk-input" placeholder="<?php 
esc_attr_e( 'e.g. English', 'learnkit' );
?>">
								</div>
							</div>
<?php 
?>
								<!-- Disable Reviews -->
							<div class="lk-toggle-row">
								<div class="lk-toggle-row-info">
									<strong><?php 
esc_html_e( 'Disable Review', 'learnkit' );
?></strong>
									<span><?php 
esc_html_e( 'Disable ratings for this course only.', 'learnkit' );
?></span>
								</div>
								<label class="lk-toggle">
									<input type="checkbox" name="learnkit_disable_review" value="1" <?php 
checked( '1', $meta['disable_review'] ?? '' );
?>>
									<span class="lk-toggle__slider"></span>
								</label>
							</div>
							<?php 
if ( get_option( 'learnkit_prelaunch_timer', 0 ) ) {
    ?>
							<!-- Pre-launch: course start date + early enrollment -->
							<div class="lk-field" style="margin-top:16px;">
								<label for="lk-course-start-date"><?php 
    esc_html_e( 'Course Start Date', 'learnkit' );
    ?></label>
								<input type="datetime-local" id="lk-course-start-date" name="learnkit_course_start_date" class="lk-input"
								       value="<?php 
    echo esc_attr( $meta['course_start_date'] ?? '' );
    ?>">
								<span style="font-size:11px;color:var(--lk-text-muted);margin-top:4px;display:block;"><?php 
    esc_html_e( 'A countdown shows on the course page until this date. Leave empty for none.', 'learnkit' );
    ?></span>
							</div>
							<div class="lk-toggle-row">
								<div class="lk-toggle-row-info">
									<strong><?php 
    esc_html_e( 'Allow Early Enrollment', 'learnkit' );
    ?></strong>
									<span><?php 
    esc_html_e( 'Let students enroll before the start date. When off, enrollment opens on the start date.', 'learnkit' );
    ?></span>
								</div>
								<label class="lk-toggle">
									<input type="hidden" name="learnkit_enrollment_before_start" value="0">
									<input type="checkbox" name="learnkit_enrollment_before_start" value="1" <?php 
    checked( '1', $meta['enrollment_before_start'] ?? '' );
    ?>>
									<span class="lk-toggle__slider"></span>
								</label>
							</div>
							<?php 
}
?>
						</div>

						<!-- Additional Info tab -->
						<div class="lk-inner-tab-panel" id="lk-itab-additional">
							<?php 
$additional_fields = [
    [
        'name'  => 'learnkit_outcomes',
        'label' => __( 'Benefits of the course', 'learnkit' ),
        'desc'  => __( 'Write benefits of this course. (one per line)', 'learnkit' ),
        'meta'  => 'outcomes',
        'ph'    => __( 'e.g. Build real-world projects', 'learnkit' ),
    ],
    [
        'name'  => 'learnkit_target_audience',
        'label' => __( 'Targeted Audience', 'learnkit' ),
        'desc'  => __( 'Specify the target audience that will benefit the most from the course. (one per line)', 'learnkit' ),
        'meta'  => 'target_audience',
        'ph'    => __( 'e.g. Beginner developers', 'learnkit' ),
    ],
    [
        'name'  => 'learnkit_requirements',
        'label' => __( 'Requirements', 'learnkit' ),
        'desc'  => __( 'Are there any course requirements? (one per line)', 'learnkit' ),
        'meta'  => 'requirements',
        'ph'    => __( 'e.g. Basic HTML knowledge', 'learnkit' ),
    ],
    [
        'name'  => 'learnkit_materials',
        'label' => __( 'Materials Included', 'learnkit' ),
        'desc'  => __( 'A list of assets you will be providing for the students in this course (One per line)', 'learnkit' ),
        'meta'  => 'materials',
        'ph'    => __( 'e.g. Source files, cheat sheets', 'learnkit' ),
    ]
];
?>
							<?php 
foreach ( $additional_fields as $f ) {
    ?>
							<div class="lk-field lk-additional-row">
								<div class="lk-additional-row__info">
									<strong><?php 
    echo esc_html( $f['label'] );
    ?></strong>
									<p><?php 
    echo esc_html( $f['desc'] );
    ?></p>
								</div>
								<textarea name="<?php 
    echo esc_attr( $f['name'] );
    ?>" rows="4" class="lk-input"
								          placeholder="<?php 
    echo esc_attr( $f['ph'] );
    ?>"><?php 
    echo esc_textarea( $meta[$f['meta']] ?? '' );
    ?></textarea>
							</div>
							<?php 
}
?>
						</div>

<?php 
?>

<?php 
?>

					</div>
				</div>

				<!-- Course Builder -->
				<div class="lk-card" id="lk-curriculum-card">
					<div class="lk-card-head">
						<h3><?php 
esc_html_e( 'Course Builder', 'learnkit' );
?></h3>
					</div>
					<div class="lk-card-body lk-curriculum-wrap">
						<!-- Always render builder div; JS handles empty state -->
						<div id="lk-curriculum-builder" class="lk-curriculum"></div>

						<?php 
if ( $course_id && !$_lk_sections_table_exists ) {
    ?>
						<div style="background:#fef3c7;border:1px solid #f59e0b;border-radius:6px;padding:14px 16px;margin-bottom:12px;font-size:13px;">
							<strong style="color:#92400e;"><?php 
    esc_html_e( 'Database table missing', 'learnkit' );
    ?></strong>
							<p style="margin:6px 0 0;color:#78350f;"><?php 
    esc_html_e( 'The learnkit_sections table does not exist. Please deactivate and reactivate the LearnKit plugin to create all required database tables, then reload this page.', 'learnkit' );
    ?></p>
						</div>
						<?php 
} elseif ( $course_id && $_lk_sections_count === 0 && !$is_new ) {
    ?>
						<div class="lk-curriculum-empty-notice" style="background:#eff6ff;border:1px solid #bfdbfe;border-radius:6px;padding:14px 16px;margin-bottom:12px;font-size:13px;color:#1e40af;">
							<?php 
    esc_html_e( 'No curriculum sections found for this course. Use the "Add New Curriculum" button below to create your first section, then add lessons, quizzes, or assignments to it.', 'learnkit' );
    ?>
						</div>
						<?php 
}
?>

						<!-- Inline "Add Curriculum" form (shown when button below is clicked) -->
						<div id="lk-add-section-form" class="lk-ci-new-section-form" style="display:none;">
							<input type="text" id="lk-new-section-title" class="lk-ci-new-section-input"
							       placeholder="<?php 
esc_attr_e( 'Add title here', 'learnkit' );
?>">
							<div id="lk-section-summary-wrap" style="display:none;position:relative;">
								<textarea id="lk-new-section-summary" class="lk-ci-new-section-textarea"
								          placeholder="<?php 
esc_attr_e( 'Add a summary…', 'learnkit' );
?>" rows="3"></textarea>
								<button type="button" id="lk-section-summary-remove" class="lk-ci-summary-remove" title="<?php 
esc_attr_e( 'Remove', 'learnkit' );
?>">&#10005;</button>
							</div>
							<button type="button" id="lk-section-add-summary" class="lk-ci-add-summary-link">
								+ <?php 
esc_html_e( 'Add Summary', 'learnkit' );
?>
							</button>
							<p id="lk-section-error" style="display:none;color:#991b1b;font-size:12px;margin:8px 0 0;"></p>
							<div class="lk-ci-new-section-actions">
								<button type="button" id="lk-cancel-section" class="lk-btn lk-btn-ghost lk-btn-sm">
									<?php 
esc_html_e( 'Cancel', 'learnkit' );
?>
								</button>
								<button type="button" id="lk-submit-section" class="lk-btn lk-btn-primary lk-btn-sm">
									<?php 
esc_html_e( 'Add Curriculum', 'learnkit' );
?>
								</button>
							</div>
						</div>

						<div style="text-align:center;padding:16px 0 24px;">
							<button type="button" id="lk-add-section" class="lk-btn lk-btn-primary">
								+ <?php 
esc_html_e( 'Add New Curriculum', 'learnkit' );
?>
							</button>
						</div>
					</div>
				</div>

				<!-- Instructor -->
				<div class="lk-card">
					<div class="lk-card-head"><h3><?php 
esc_html_e( 'Instructor', 'learnkit' );
?></h3></div>
					<div class="lk-card-body">
						<div class="lk-field">
							<?php 
$instructor_id = ( $course_id ? (int) get_post_field( 'post_author', $course_id ) : get_current_user_id() );
$instructors = get_users( [
    'role__in' => ['learnkit_instructor', 'administrator'],
    'number'   => 100,
] );
?>
							<label><?php 
esc_html_e( 'Instructor', 'learnkit' );
?></label>
							<div style="display:flex;align-items:center;gap:10px;">
								<?php 
echo get_avatar( $instructor_id, 36 );
?>
								<select name="post_author" class="lk-select" style="flex:1;">
									<?php 
foreach ( $instructors as $u ) {
    ?>
									<option value="<?php 
    echo (int) $u->ID;
    ?>" <?php 
    selected( $instructor_id, $u->ID );
    ?>><?php 
    echo esc_html( $u->display_name );
    ?></option>
									<?php 
}
?>
								</select>
							</div>
						</div>
					</div>
				</div>

<?php 
?>

			</div><!-- .lk-editor-main -->

			<!-- ── SIDEBAR ──────────────────────────────────────────────── -->
			<div class="lk-editor-sidebar">

				<!-- Course Type -->
				<div class="lk-card">
					<div class="lk-card-head"><h3><?php 
esc_html_e( 'Course Type', 'learnkit' );
?></h3></div>
					<div class="lk-card-body">
						<div class="lk-price-types" id="lk-price-types">
							<?php 
foreach ( [
    'free'   => [
        'label' => __( 'Free', 'learnkit' ),
        'icon'  => '🎁',
    ],
    'paid'   => [
        'label' => __( 'Paid', 'learnkit' ),
        'icon'  => '💳',
    ],
    'invite' => [
        'label' => __( 'Public', 'learnkit' ),
        'icon'  => '🔗',
    ],
] as $v => $opt ) {
    ?>
							<label class="lk-price-type-option <?php 
    echo ( $meta['price_type'] === $v ? 'active' : '' );
    ?>" data-value="<?php 
    echo esc_attr( $v );
    ?>">
								<span class="lk-pt-icon"><?php 
    echo esc_html( $opt['icon'] );
    ?></span>
								<span class="lk-pt-label"><?php 
    echo esc_html( $opt['label'] );
    ?></span>
								<input type="radio" name="learnkit_price_type" value="<?php 
    echo esc_attr( $v );
    ?>"
								       <?php 
    checked( $meta['price_type'], $v );
    ?> style="margin-top:6px;">
							</label>
							<?php 
}
?>
						</div>

						<!-- Price fields (show when paid) -->
						<div id="lk-price-fields" style="margin-top:16px;<?php 
echo ( 'paid' === $meta['price_type'] ? '' : 'display:none' );
?>">
							<div class="lk-field">
								<label for="lk-regular-price"><?php 
esc_html_e( 'Regular Price', 'learnkit' );
?></label>
								<div class="lk-price-input-wrap">
									<span class="lk-price-input-prefix"><?php 
echo esc_html( learnkit_get_currency_symbol() );
?></span>
									<input type="number" id="lk-regular-price" class="lk-price-input" name="learnkit_price" value="<?php 
echo esc_attr( $meta['price'] ?? '' );
?>" min="0" step="0.01" inputmode="decimal">
								</div>
							</div>
							<div class="lk-field">
								<label for="lk-sale-price"><?php 
esc_html_e( 'Sale Price', 'learnkit' );
?></label>
								<div id="lk-sale-price-wrap" class="lk-price-input-wrap">
									<span class="lk-price-input-prefix"><?php 
echo esc_html( learnkit_get_currency_symbol() );
?></span>
									<input type="number" id="lk-sale-price" class="lk-price-input" name="learnkit_sale_price" value="<?php 
echo esc_attr( $meta['sale_price'] ?? '' );
?>" min="0" step="0.01" inputmode="decimal">
								</div>
								<p id="lk-sale-price-error" style="display:none;margin:6px 0 0;font-size:11px;color:#dc2626;">
									<?php 
esc_html_e( 'Sale price must be less than regular price.', 'learnkit' );
?>
								</p>
							</div>


							<!-- Schedule sale trigger (hidden until sale price entered) -->
							<?php 
$_has_dates = !empty( $meta['sale_start_date'] ) || !empty( $meta['sale_end_date'] );
$_sp = (float) ($meta['sale_price'] ?? 0);
?>
							<div id="lk-sale-schedule-row" class="lk-field" style="<?php 
echo ( $_sp > 0 ? '' : 'display:none;' );
?>">
								<button type="button" id="lk-sale-schedule-btn" class="button" style="display:inline-flex;align-items:center;gap:6px;">
									<span class="dashicons dashicons-calendar-alt" style="font-size:16px;width:16px;height:16px;"></span>
									<span id="lk-sale-schedule-label">
										<?php 
echo ( $_has_dates ? esc_html__( 'Edit Sale Schedule', 'learnkit' ) : esc_html__( 'Schedule Sale Dates', 'learnkit' ) );
?>
									</span>
								</button>
								<span id="lk-sale-schedule-summary" style="margin-left:10px;font-size:12px;color:var(--lk-text-muted);">
									<?php 
if ( $_has_dates ) {
    /* translators: 1: start date, 2: end date */
    echo esc_html( sprintf( __( '%1$s → %2$s', 'learnkit' ), ( $meta['sale_start_date'] ?: __( 'Any', 'learnkit' ) ), ( $meta['sale_end_date'] ?: __( 'Any', 'learnkit' ) ) ) );
}
?>
								</span>
								<input type="hidden" id="lk-sale-start-date" name="learnkit_sale_start_date" value="<?php 
echo esc_attr( $meta['sale_start_date'] ?? '' );
?>">
								<input type="hidden" id="lk-sale-end-date"   name="learnkit_sale_end_date"   value="<?php 
echo esc_attr( $meta['sale_end_date'] ?? '' );
?>">
							</div>

							<!-- Sale schedule modal -->
							<div id="lk-sale-schedule-modal" style="display:none;position:fixed;inset:0;z-index:100000;align-items:center;justify-content:center;background:rgba(15,23,42,0.55);">
								<div style="background:#fff;width:92%;max-width:460px;border-radius:10px;overflow:hidden;box-shadow:0 20px 50px rgba(0,0,0,0.25);">
									<div style="padding:16px 20px;background:linear-gradient(135deg,#4f46e5,#6366f1);color:#fff;display:flex;align-items:center;justify-content:space-between;">
										<h3 style="margin:0;font-size:15px;color:#fff;"><?php 
esc_html_e( 'Schedule Sale', 'learnkit' );
?></h3>
										<button type="button" class="lk-sale-modal-close" style="background:transparent;border:0;color:#fff;font-size:20px;cursor:pointer;line-height:1;">&times;</button>
									</div>
									<div style="padding:20px;">
										<div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;">
											<div class="lk-field">
												<label><?php 
esc_html_e( 'Start Date', 'learnkit' );
?></label>
												<input type="date" id="lk-sale-start-date-input" style="width:100%;padding:8px 10px;border:1px solid var(--lk-border);border-radius:5px;font-size:13px;">
											</div>
											<div class="lk-field">
												<label><?php 
esc_html_e( 'End Date', 'learnkit' );
?></label>
												<input type="date" id="lk-sale-end-date-input" style="width:100%;padding:8px 10px;border:1px solid var(--lk-border);border-radius:5px;font-size:13px;">
											</div>
										</div>
										<p style="margin:8px 0 0;font-size:11px;color:var(--lk-text-muted);">
											<?php 
esc_html_e( 'Leave blank for always-on sale. End date must be after start date.', 'learnkit' );
?>
										</p>
										<p id="lk-sale-date-error" style="display:none;margin:8px 0 0;font-size:12px;color:#dc2626;"></p>
									</div>
									<div style="padding:12px 20px;background:#f8fafc;border-top:1px solid var(--lk-border);display:flex;justify-content:space-between;align-items:center;gap:8px;">
										<button type="button" id="lk-sale-schedule-clear" class="button button-link-delete" style="color:#dc2626;"><?php 
esc_html_e( 'Clear', 'learnkit' );
?></button>
										<div style="display:flex;gap:8px;">
											<button type="button" class="button lk-sale-modal-close"><?php 
esc_html_e( 'Cancel', 'learnkit' );
?></button>
											<button type="button" id="lk-sale-schedule-save" class="button button-primary"><?php 
esc_html_e( 'Save', 'learnkit' );
?></button>
										</div>
									</div>
								</div>
							</div>

							<?php 
wp_enqueue_script( 'learnkit-course-pricing' );
wp_add_inline_script( 'learnkit-course-pricing', 'var learnkitCoursePricing = ' . wp_json_encode( [
    'i18n' => [
        'scheduleSaleDates' => __( 'Schedule Sale Dates', 'learnkit' ),
        'any'               => __( 'Any', 'learnkit' ),
        'editSaleSchedule'  => __( 'Edit Sale Schedule', 'learnkit' ),
        'endDateMustBe'     => __( 'End date must be on or after start date.', 'learnkit' ),
    ],
] ) . ';', 'before' );
?>
						</div>
					</div>
				</div>

				<?php 
/**
 * WooCommerce add-on injects its product-selector card here and
 * hides the native price fields when engine = woocommerce.
 */
do_action( 'learnkit_course_edit_pricing', $course_id, $meta );
?>

<?php 
?>

				<!-- Course Taxonomy -->
				<div class="lk-card">
					<div class="lk-card-head"><h3><?php 
esc_html_e( 'Course Taxonomy', 'learnkit' );
?></h3></div>
					<div class="lk-card-body">

						<!-- Category -->
						<div class="lk-field">
							<label><?php 
esc_html_e( 'Course Category', 'learnkit' );
?></label>
							<input type="search" class="lk-cat-search" placeholder="<?php 
esc_attr_e( 'Search…', 'learnkit' );
?>" id="lk-cat-search">
							<div class="lk-cat-list" id="lk-cat-list">
								<?php 
if ( $all_cats && !is_wp_error( $all_cats ) ) {
    ?>
								<?php 
    foreach ( $all_cats as $cat ) {
        ?>
								<label class="lk-cat-item">
									<input type="checkbox" name="learnkit_course_cat[]"
									       value="<?php 
        echo (int) $cat->term_id;
        ?>"
									       <?php 
        checked( in_array( $cat->term_id, (array) $selected_cats, true ) );
        ?>>
									<?php 
        echo esc_html( $cat->name );
        ?>
								</label>
								<?php 
    }
    ?>
								<?php 
}
?>
							</div>

							<!-- Inline "Add New Category" toggle -->
							<button type="button" id="lk-cat-add-toggle" class="lk-cat-add-new">
								+ <?php 
esc_html_e( 'Add New Category', 'learnkit' );
?>
							</button>

							<div id="lk-cat-inline-form" style="display:none;">
								<div class="lk-cat-inline-fields">
									<input type="text" id="lk-new-cat-name" class="lk-input lk-input-sm"
									       placeholder="<?php 
esc_attr_e( 'Category name', 'learnkit' );
?>">
									<select id="lk-new-cat-parent" class="lk-input lk-input-sm">
										<option value="0"><?php 
esc_html_e( '— No parent —', 'learnkit' );
?></option>
										<?php 
if ( $all_cats && !is_wp_error( $all_cats ) ) {
    ?>
										<?php 
    foreach ( $all_cats as $cat ) {
        if ( $cat->parent ) {
            continue;
        }
        ?>
										<option value="<?php 
        echo (int) $cat->term_id;
        ?>"><?php 
        echo esc_html( $cat->name );
        ?></option>
										<?php 
    }
    ?>
										<?php 
}
?>
									</select>
								</div>
								<div class="lk-cat-inline-actions">
									<button type="button" id="lk-new-cat-submit" class="lk-btn lk-btn-primary lk-btn-sm">
										<?php 
esc_html_e( 'Add', 'learnkit' );
?>
									</button>
									<button type="button" id="lk-new-cat-cancel" class="lk-btn lk-btn-outline lk-btn-sm">
										<?php 
esc_html_e( 'Cancel', 'learnkit' );
?>
									</button>
									<span id="lk-new-cat-msg" class="lk-cat-inline-msg"></span>
								</div>
							</div>
						</div>

						<!-- Tags -->
						<div class="lk-field" style="margin-top:16px;">
							<label><?php 
esc_html_e( 'Course Tags', 'learnkit' );
?></label>
							<input type="text" id="lk-tags-input" class="lk-input"
							       placeholder="<?php 
esc_attr_e( 'Separate with commas or Enter key', 'learnkit' );
?>"
							       value="<?php 
echo esc_attr( $selected_tags );
?>">
							<input type="hidden" name="learnkit_course_tag" id="lk-tags-value" value="<?php 
echo esc_attr( $selected_tags );
?>">
							<span class="lk-field-hint"><?php 
esc_html_e( 'Separate with commas or the Enter key.', 'learnkit' );
?></span>
						</div>

						<!-- Excerpt -->
						<div class="lk-field" style="margin-top:16px;">
							<label><?php 
esc_html_e( 'Excerpt', 'learnkit' );
?></label>
							<textarea name="post_excerpt" rows="3" class="lk-input"
							          placeholder="<?php 
esc_attr_e( 'Short course description (max 100 characters)…', 'learnkit' );
?>"
							><?php 
echo esc_textarea( ( $course ? $course->post_excerpt : '' ) );
?></textarea>
							<span class="lk-field-hint"><?php 
esc_html_e( 'This allows a maximum of 100 characters.', 'learnkit' );
?></span>
						</div>

					</div>
				</div>

				<!-- Featured -->
				<div class="lk-card">
					<div class="lk-card-body lk-card-body--compact">
						<div class="lk-toggle-row" style="border:none;padding:4px 0;">
							<div class="lk-toggle-row-info">
								<strong><?php 
esc_html_e( 'Featured Course', 'learnkit' );
?></strong>
							</div>
							<label class="lk-toggle">
								<input type="checkbox" name="learnkit_is_featured" value="1" <?php 
checked( '1', $meta['is_featured'] ?? '' );
?>>
								<span class="lk-toggle__slider"></span>
							</label>
						</div>
					</div>
				</div>

<?php 
?>

			</div><!-- .lk-editor-sidebar -->

		</div><!-- .lk-editor-body -->
	</form>

</div>

<?php 
wp_enqueue_script( 'learnkit-course-settings' );
wp_add_inline_script( 'learnkit-course-settings', 'var learnkitCourseSettings = ' . wp_json_encode( [
    'termNonce' => wp_create_nonce( 'learnkit_term_nonce' ),
    'i18n'      => [
        'adding'                => __( 'Adding…', 'learnkit' ),
        'error'                 => __( 'Error.', 'learnkit' ),
        'requestFailed'         => __( 'Request failed.', 'learnkit' ),
        'add'                   => __( 'Add', 'learnkit' ),
        'selectCourseThumbnail' => __( 'Select Course Thumbnail', 'learnkit' ),
        'useThisImage'          => __( 'Use this image', 'learnkit' ),
    ],
] ) . ';', 'before' );
?>

<!-- ══ ADD CONTENT POPUP ══════════════════════════════════════════════════ -->
<div id="lk-add-content-popup" style="display:none;position:fixed;inset:0;z-index:99999;display:none;align-items:center;justify-content:center;">
	<div style="position:absolute;inset:0;background:rgba(0,0,0,.5);" id="lk-add-content-backdrop"></div>
	<div style="position:relative;background:#fff;border-radius:12px;width:600px;max-width:95vw;padding:0;overflow:hidden;box-shadow:0 20px 60px rgba(0,0,0,.25);">
		<!-- Tabs -->
		<div style="display:flex;border-bottom:2px solid #f0f0f0;padding:0 24px;">
			<button type="button" class="lk-popup-tab active" data-popup-tab="scratch"
			        style="padding:16px 16px 14px;font-size:14px;font-weight:500;border:none;background:none;cursor:pointer;color:#333;border-bottom:2px solid #6c5ecf;margin-bottom:-2px;">
				<?php 
esc_html_e( 'Start from Scratch', 'learnkit' );
?>
			</button>
			<button type="button" class="lk-popup-tab" data-popup-tab="existing"
			        style="padding:16px 16px 14px;font-size:14px;font-weight:500;border:none;background:none;cursor:pointer;color:#999;border-bottom:2px solid transparent;margin-bottom:-2px;">
				<?php 
esc_html_e( 'Build from Existing', 'learnkit' );
?>
			</button>
			<button type="button" id="lk-add-content-close"
			        style="margin-left:auto;padding:16px 8px;border:none;background:none;cursor:pointer;font-size:18px;color:#999;line-height:1;">&#10005;</button>
		</div>
		<!-- Tab: Start from Scratch -->
		<div id="lk-popup-tab-scratch" style="padding:32px 24px;">
			<div style="display:flex;gap:16px;justify-content:center;">
				<button type="button" class="lk-content-type-card" data-content-type="lesson"
				        style="flex:1;max-width:160px;border:2px solid #e5e7eb;border-radius:10px;padding:24px 16px;text-align:center;cursor:pointer;background:#fff;transition:border-color .15s,box-shadow .15s;">
					<div style="width:60px;height:60px;border-radius:10px;background:#eef0ff;border:2px solid #c5c9f7;margin:0 auto 12px;display:flex;align-items:center;justify-content:center;">
						<svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="#5058e5" stroke-width="1.8"><path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"/><path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"/></svg>
					</div>
					<span style="font-size:13px;font-weight:500;color:#333;"><?php 
esc_html_e( 'Add Lesson', 'learnkit' );
?></span>
				</button>
				<button type="button" class="lk-content-type-card" data-content-type="quiz"
				        style="flex:1;max-width:160px;border:2px solid #e5e7eb;border-radius:10px;padding:24px 16px;text-align:center;cursor:pointer;background:#fff;transition:border-color .15s,box-shadow .15s;">
					<div style="width:60px;height:60px;border-radius:10px;background:#e6fff7;border:2px solid #a7f3d0;margin:0 auto 12px;display:flex;align-items:center;justify-content:center;">
						<svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="#059669" stroke-width="1.8"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
					</div>
					<span style="font-size:13px;font-weight:500;color:#333;"><?php 
esc_html_e( 'Add Quiz', 'learnkit' );
?></span>
				</button>
				<button type="button" class="lk-content-type-card" data-content-type="assignment"
				        style="flex:1;max-width:160px;border:2px solid #e5e7eb;border-radius:10px;padding:24px 16px;text-align:center;cursor:pointer;background:#fff;transition:border-color .15s,box-shadow .15s;">
					<div style="width:60px;height:60px;border-radius:10px;background:#fffbeb;border:2px solid #fde68a;margin:0 auto 12px;display:flex;align-items:center;justify-content:center;">
						<svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="#d97706" stroke-width="1.8"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/><polyline points="10 9 9 9 8 9"/></svg>
					</div>
					<span style="font-size:13px;font-weight:500;color:#333;"><?php 
esc_html_e( 'New Assignment', 'learnkit' );
?></span>
				</button>
			</div>
		</div>
		<!-- Tab: Build from Existing -->
		<div id="lk-popup-tab-existing" style="display:none;padding:20px 24px 24px;">
			<div style="position:relative;margin-bottom:12px;">
				<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="#9ca3af" stroke-width="2" style="position:absolute;left:12px;top:50%;transform:translateY(-50%);pointer-events:none;"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
				<input type="text" id="lk-existing-search"
				       placeholder="<?php 
esc_attr_e( 'Search lessons, quizzes, assignments…', 'learnkit' );
?>"
				       style="width:100%;box-sizing:border-box;padding:10px 12px 10px 36px;border:1px solid #e5e7eb;border-radius:8px;font-size:13px;outline:none;">
			</div>
			<div id="lk-existing-filter" style="display:flex;gap:6px;margin-bottom:12px;">
				<button type="button" class="lk-ex-filter active" data-type="all"
				        style="padding:4px 12px;border-radius:20px;border:1px solid #6c5ecf;font-size:12px;cursor:pointer;background:#6c5ecf;color:#fff;">
					<?php 
esc_html_e( 'All', 'learnkit' );
?>
				</button>
				<button type="button" class="lk-ex-filter" data-type="lesson"
				        style="padding:4px 12px;border-radius:20px;border:1px solid #e5e7eb;font-size:12px;cursor:pointer;background:#fff;color:#555;">
					<?php 
esc_html_e( 'Lessons', 'learnkit' );
?>
				</button>
				<button type="button" class="lk-ex-filter" data-type="quiz"
				        style="padding:4px 12px;border-radius:20px;border:1px solid #e5e7eb;font-size:12px;cursor:pointer;background:#fff;color:#555;">
					<?php 
esc_html_e( 'Quizzes', 'learnkit' );
?>
				</button>
				<button type="button" class="lk-ex-filter" data-type="assignment"
				        style="padding:4px 12px;border-radius:20px;border:1px solid #e5e7eb;font-size:12px;cursor:pointer;background:#fff;color:#555;">
					<?php 
esc_html_e( 'Assignments', 'learnkit' );
?>
				</button>
			</div>
			<div id="lk-existing-results" style="max-height:260px;overflow-y:auto;border:1px solid #f3f4f6;border-radius:8px;">
				<p id="lk-existing-placeholder" style="margin:0;padding:20px;text-align:center;font-size:13px;color:#9ca3af;">
					<?php 
esc_html_e( 'Start typing to search…', 'learnkit' );
?>
				</p>
			</div>
		</div>
	</div>
</div>

<!-- ══ LESSON MODAL (for curriculum builder context) ══════════════════════ -->
<?php 
$lk_lesson_nonce_course = wp_create_nonce( 'learnkit_save_lesson' );
$video_sources_course = [
    ''         => __( 'Select Video Source', 'learnkit' ),
    'youtube'  => __( 'YouTube', 'learnkit' ),
    'vimeo'    => __( 'Vimeo', 'learnkit' ),
    'bunnycdn' => __( 'BunnyCDN', 'learnkit' ),
    'self'     => __( 'Self Hosted', 'learnkit' ),
    'external' => __( 'External URL', 'learnkit' ),
    'embed'    => __( 'Embed / Iframe', 'learnkit' ),
];
?>
<div id="lk-cb-lesson-overlay" class="lk-modal-overlay" style="display:none;" role="dialog" aria-modal="true">
	<div class="lk-lesson-modal" id="lk-cb-lesson-modal">
		<div class="lk-lesson-modal__header">
			<h2 class="lk-lesson-modal__title">
				<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="margin-right:6px;vertical-align:middle;opacity:.7"><path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"/><path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"/></svg>
				<?php 
esc_html_e( 'Add Lesson', 'learnkit' );
?>
			</h2>
			<div class="lk-lesson-modal__header-actions">
				<button type="button" id="lk-cb-modal-fullscreen" class="lk-modal-icon-btn" title="<?php 
esc_attr_e( 'Expand', 'learnkit' );
?>">
					<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="15 3 21 3 21 9"/><polyline points="9 21 3 21 3 15"/><line x1="21" y1="3" x2="14" y2="10"/><line x1="3" y1="21" x2="10" y2="14"/></svg>
				</button>
				<button type="button" id="lk-cb-modal-close" class="lk-modal-icon-btn lk-modal-close-btn">
					<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
				</button>
			</div>
		</div>
		<div class="lk-lesson-modal__body">
			<form id="lk-cb-lesson-form" novalidate>
				<?php 
wp_nonce_field( 'learnkit_save_lesson', 'learnkit_cb_lesson_nonce' );
?>
				<input type="hidden" id="lk_cb_lesson_id" name="lesson_id" value="0">
				<div class="lk-modal-field">
					<label class="lk-modal-label"><?php 
esc_html_e( 'Lesson Title', 'learnkit' );
?></label>
					<input type="text" id="lk_cb_lesson_title" name="title" class="lk-modal-input"
					       placeholder="<?php 
esc_attr_e( 'Add lesson title here', 'learnkit' );
?>" required autocomplete="off">
				</div>
				<div class="lk-modal-field">
					<label class="lk-modal-label"><?php 
esc_html_e( 'Lesson Slug', 'learnkit' );
?></label>
					<input type="text" id="lk_cb_lesson_slug" name="slug" class="lk-modal-input"
					       placeholder="<?php 
esc_attr_e( 'lesson-slug', 'learnkit' );
?>" autocomplete="off">
				</div>
				<div class="lk-modal-field">
					<label class="lk-modal-label"><?php 
esc_html_e( 'Lesson Content', 'learnkit' );
?></label>
					<div class="lk-editor-wrap" id="lk-cb-editor-container">
						<div class="lk-editor-toolbar">
							<div class="lk-editor-toolbar-group">
								<select class="lk-editor-select" data-cmd="fontName"><option value="">Sans Serif</option><option value="Arial, sans-serif">Arial</option><option value="Georgia, serif">Georgia</option></select>
								<select class="lk-editor-select" data-cmd="formatBlock"><option value="p">Normal</option><option value="h1">Heading 1</option><option value="h2">Heading 2</option><option value="h3">Heading 3</option></select>
							</div>
							<div class="lk-editor-toolbar-group">
								<button type="button" class="lk-editor-btn" data-cmd="bold"><b>B</b></button>
								<button type="button" class="lk-editor-btn" data-cmd="italic"><i>I</i></button>
								<button type="button" class="lk-editor-btn" data-cmd="underline"><u>U</u></button>
								<button type="button" class="lk-editor-btn" data-cmd="strikeThrough"><s>S</s></button>
							</div>
							<div class="lk-editor-toolbar-group">
								<button type="button" class="lk-editor-btn" data-cmd="insertUnorderedList">&#8226;&#8212;</button>
								<button type="button" class="lk-editor-btn" data-cmd="insertOrderedList">1.</button>
							</div>
							<div class="lk-editor-toolbar-group">
								<button type="button" class="lk-editor-btn lk-editor-btn--label lk-editor-btn--html" id="lk-cb-toggle-html">HTML &lt;&gt;</button>
							</div>
						</div>
						<div class="lk-editor-area" id="lk_cb_content_editor" contenteditable="true"
						     aria-label="<?php 
esc_attr_e( 'Lesson content', 'learnkit' );
?>"></div>
						<textarea id="lk_cb_content_html" class="lk-editor-html-source" style="display:none;"
						          placeholder="<?php 
esc_attr_e( 'Enter raw HTML…', 'learnkit' );
?>"></textarea>
						<input type="hidden" id="lk_cb_content" name="content">
					</div>
				</div>
				<div class="lk-modal-settings-section">
					<h3 class="lk-modal-settings-title"><?php 
esc_html_e( 'Lesson Settings', 'learnkit' );
?></h3>
					<div class="lk-modal-setting-row">
						<div class="lk-modal-setting-info">
							<span class="lk-modal-setting-label"><?php 
esc_html_e( 'Preview Lesson', 'learnkit' );
?></span>
							<span class="lk-modal-setting-desc"><?php 
esc_html_e( 'Students can view this lesson without enrolling.', 'learnkit' );
?></span>
						</div>
						<label class="lk-toggle"><input type="checkbox" id="lk_cb_preview" name="preview_lesson" value="1"><span class="lk-toggle__slider"></span></label>
					</div>
					<div class="lk-modal-setting-row" style="align-items:flex-start;gap:16px;">
						<div style="flex:0 0 45%;display:flex;flex-direction:column;gap:8px;">
							<div class="lk-modal-setting-info">
								<span class="lk-modal-setting-label"><?php 
esc_html_e( 'Video Source', 'learnkit' );
?></span>
								<span class="lk-modal-setting-desc"><?php 
esc_html_e( 'Select your preferred video type.', 'learnkit' );
?></span>
							</div>
							<select name="video_source" id="lk_cb_video_source" class="lk-modal-select">
								<?php 
foreach ( $video_sources_course as $val => $label ) {
    ?>
								<option value="<?php 
    echo esc_attr( $val );
    ?>"><?php 
    echo esc_html( $label );
    ?></option>
								<?php 
}
?>
							</select>
						</div>
						<div id="lk-cb-video-url-wrap" style="display:none;flex:1;flex-direction:column;gap:6px;justify-content:flex-end;">
							<span class="lk-modal-setting-label"><?php 
esc_html_e( 'Video URL', 'learnkit' );
?></span>
							<span class="lk-modal-setting-desc"><?php 
esc_html_e( 'Your video link', 'learnkit' );
?></span>
							<input type="text" name="video_url" id="lk_cb_video_url" class="lk-modal-input" style="width:100%;box-sizing:border-box;"
							       placeholder="<?php 
esc_attr_e( 'Paste video URL here…', 'learnkit' );
?>">
							<p class="lk-media-hint" style="margin:4px 0 0;font-size:11px;color:#6b7280;"><?php 
echo esc_html( \LearnKit\Modules\MediaEmbed::hint() );
?></p>
							<p class="lk-field-error" id="lk_cb_video_url_error" role="alert" style="display:none;margin:4px 0 0;font-size:12px;color:#b91c1c;"></p>
						</div>
					</div>
					<div class="lk-modal-setting-row lk-modal-setting-row--stacked">
						<div class="lk-modal-setting-info">
							<span class="lk-modal-setting-label"><?php 
esc_html_e( 'Video Playback Time', 'learnkit' );
?></span>
							<span class="lk-modal-setting-desc"><?php 
esc_html_e( 'Set the expected time duration for this lesson.', 'learnkit' );
?></span>
						</div>
						<div class="lk-duration-inputs">
							<div class="lk-duration-unit"><input type="number" name="duration_h" id="lk_cb_duration_h" class="lk-modal-input lk-duration-input" value="0" min="0" max="99"><span class="lk-duration-label"><?php 
esc_html_e( 'Hrs', 'learnkit' );
?></span></div>
							<div class="lk-duration-unit"><input type="number" name="duration_m" id="lk_cb_duration_m" class="lk-modal-input lk-duration-input" value="0" min="0" max="59"><span class="lk-duration-label"><?php 
esc_html_e( 'Min', 'learnkit' );
?></span></div>
							<div class="lk-duration-unit"><input type="number" name="duration_s" id="lk_cb_duration_s" class="lk-modal-input lk-duration-input" value="0" min="0" max="59"><span class="lk-duration-label"><?php 
esc_html_e( 'Sec', 'learnkit' );
?></span></div>
						</div>
					</div>
					<div class="lk-modal-field">
						<label class="lk-modal-label"><?php 
esc_html_e( 'Status', 'learnkit' );
?></label>
						<select name="status" id="lk_cb_status" class="lk-modal-select">
							<option value="publish"><?php 
esc_html_e( 'Published', 'learnkit' );
?></option>
							<option value="draft"><?php 
esc_html_e( 'Draft', 'learnkit' );
?></option>
						</select>
					</div>

<?php 
?>
				</div>

<?php 
?>
			</form>
		</div>
		<div class="lk-lesson-modal__footer">
			<div id="lk-cb-save-msg" class="lk-lesson-save-msg" style="display:none;"></div>
			<button type="button" class="lk-btn lk-btn-ghost" id="lk-cb-modal-cancel"><?php 
esc_html_e( 'Cancel', 'learnkit' );
?></button>
			<button type="button" class="lk-btn lk-btn-primary" id="lk-cb-modal-save"><?php 
esc_html_e( 'Add Lesson', 'learnkit' );
?></button>
		</div>
	</div>
</div>

<?php 
wp_enqueue_script( 'learnkit-course-builder' );
wp_add_inline_script( 'learnkit-course-builder', 'var learnkitCourseBuilder = ' . wp_json_encode( [
    'i18n' => [
        'startTypingToSearch'    => __( 'Start typing to search…', 'learnkit' ),
        'searching'              => __( 'Searching…', 'learnkit' ),
        'noResultsFound'         => __( 'No results found.', 'learnkit' ),
        'searchFailed'           => __( 'Search failed.', 'learnkit' ),
        'addLesson'              => __( 'Add Lesson', 'learnkit' ),
        'saving'                 => __( 'Saving…', 'learnkit' ),
        'errorSavingLesson'      => __( 'Error saving lesson.', 'learnkit' ),
        'updateLesson'           => __( 'Update Lesson', 'learnkit' ),
        'requestFailedPleaseTry' => __( 'Request failed. Please try again.', 'learnkit' ),
        'loading'                => __( 'Loading…', 'learnkit' ),
        'couldNotLoadLesson'     => __( 'Could not load lesson.', 'learnkit' ),
        'requestFailed'          => __( 'Request failed.', 'learnkit' ),
    ],
] ) . ';', 'before' );
?>

<!-- ══ QUIZ MODAL (full 3-step wizard — curriculum builder context) ════════ -->
<div id="lk-quiz-modal-overlay" class="lk-modal-overlay lk-quiz-modal-overlay" style="display:none;" role="dialog" aria-modal="true">
<div class="lk-lesson-modal lk-quiz-modal" id="lk-quiz-modal">

	<!-- Header -->
	<div class="lk-lesson-modal__header">
		<h2 class="lk-lesson-modal__title">
			<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="margin-right:6px;vertical-align:middle;opacity:.7"><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
			<?php 
esc_html_e( 'Quiz', 'learnkit' );
?>
		</h2>
		<div class="lk-lesson-modal__header-actions">
			<button type="button" id="lk-quiz-modal-fullscreen" class="lk-modal-icon-btn" title="<?php 
esc_attr_e( 'Expand', 'learnkit' );
?>">
				<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="15 3 21 3 21 9"/><polyline points="9 21 3 21 3 15"/><line x1="21" y1="3" x2="14" y2="10"/><line x1="3" y1="21" x2="10" y2="14"/></svg>
			</button>
			<button type="button" id="lk-quiz-modal-close" class="lk-modal-icon-btn lk-modal-close-btn" title="<?php 
esc_attr_e( 'Close', 'learnkit' );
?>">
				<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
			</button>
		</div>
	</div>

	<!-- Step indicator -->
	<div class="lk-quiz-steps">
		<div class="lk-quiz-step lk-quiz-step--active" data-step="1">
			<span class="lk-quiz-step__num">
				<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><polyline points="20 6 9 17 4 12"/></svg>
			</span>
			<span class="lk-quiz-step__label"><?php 
esc_html_e( 'Quiz Info', 'learnkit' );
?></span>
		</div>
		<div class="lk-quiz-step__line"></div>
		<div class="lk-quiz-step" data-step="2">
			<span class="lk-quiz-step__num">2</span>
			<span class="lk-quiz-step__label"><?php 
esc_html_e( 'Questions', 'learnkit' );
?></span>
		</div>
		<div class="lk-quiz-step__line"></div>
		<div class="lk-quiz-step" data-step="3">
			<span class="lk-quiz-step__num">3</span>
			<span class="lk-quiz-step__label"><?php 
esc_html_e( 'Settings', 'learnkit' );
?></span>
		</div>
	</div>

	<!-- Body -->
	<div class="lk-lesson-modal__body lk-quiz-modal__body">

		<!-- ── STEP 1: Quiz Info ──────────────────────────────────────────── -->
		<div class="lk-quiz-step-panel" id="lk-qstep-1">
			<div class="lk-quiz-step-inner">

				<div class="lk-modal-field">
					<label class="lk-modal-label" for="lk_quiz_title"><?php 
esc_html_e( 'Quiz Title', 'learnkit' );
?></label>
					<input type="text" id="lk_quiz_title" class="lk-modal-input"
					       placeholder="<?php 
esc_attr_e( 'Add Quiz title here', 'learnkit' );
?>" autocomplete="off">
				</div>

				<div class="lk-modal-field" id="lk-desc-wrap" style="display:none;">
					<div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:7px;">
						<label class="lk-modal-label" style="margin:0;" for="lk_quiz_description">
							<?php 
esc_html_e( 'Description (Optional)', 'learnkit' );
?>
						</label>
						<button type="button" id="lk-hide-desc" style="background:none;border:none;cursor:pointer;color:#78829d;font-size:18px;line-height:1;padding:0;" title="Remove">&#10005;</button>
					</div>
					<textarea id="lk_quiz_description" class="lk-modal-input" rows="4"
					          placeholder="<?php 
esc_attr_e( 'Add Quiz summary here', 'learnkit' );
?>"
					          style="resize:vertical;"></textarea>
				</div>

				<button type="button" id="lk-show-desc" class="lk-quiz-add-link">
					+ <?php 
esc_html_e( 'Add Description', 'learnkit' );
?>
				</button>

<?php 
?>

			</div>
		</div>

		<!-- ── STEP 2: Questions ─────────────────────────────────────────── -->
		<div class="lk-quiz-step-panel" id="lk-qstep-2" style="display:none;">
			<div class="lk-quiz-questions-layout">

				<!-- Left: Question list -->
				<div class="lk-quiz-qlist-col">
					<div class="lk-quiz-qlist-header">
						<?php 
esc_html_e( 'Question List', 'learnkit' );
?>
					</div>
					<div class="lk-quiz-qlist-body">
						<div class="lk-quiz-qlist-search">
							<span class="dashicons dashicons-search" style="color:#9ca3af;font-size:15px;width:15px;height:15px;"></span>
							<input type="search" id="lk-qlist-search" placeholder="<?php 
esc_attr_e( 'Search Questions', 'learnkit' );
?>">
						</div>
						<div id="lk-qlist-items" class="lk-qlist-items">
							<div class="lk-qlist-empty" id="lk-qlist-empty">
								<div class="lk-qlist-empty-icon">
									<svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="#d1d5db" stroke-width="1.5"><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
								</div>
								<p style="font-size:13px;font-weight:600;color:#374151;margin:8px 0 4px;"><?php 
esc_html_e( 'Add your questions here', 'learnkit' );
?></p>
								<p style="font-size:12px;color:#6b7280;margin:0;">
									<?php 
esc_html_e( "You haven't added any questions yet", 'learnkit' );
?><br>
									<?php 
esc_html_e( 'Start by adding one!', 'learnkit' );
?>
								</p>
								<button type="button" class="lk-btn lk-btn-primary lk-btn-sm" id="lk-add-first-question" style="margin-top:14px;">
									<?php 
esc_html_e( 'Add Questions +', 'learnkit' );
?>
								</button>
							</div>
						</div>
					</div>
				</div>

				<!-- Right: Question editor -->
				<div class="lk-quiz-qeditor-col">
					<div class="lk-quiz-qlist-header">
						<?php 
esc_html_e( 'Question List', 'learnkit' );
?>
					</div>
					<div class="lk-quiz-qeditor-body" id="lk-qeditor-body">

						<!-- Title + Image -->
						<div class="lk-quiz-qeditor-row lk-quiz-qeditor-row--2col">
							<div>
								<label class="lk-modal-label"><?php 
esc_html_e( 'Question Title', 'learnkit' );
?></label>
								<input type="text" id="lk_question_title" class="lk-modal-input"
								       placeholder="<?php 
esc_attr_e( 'Add question title here', 'learnkit' );
?>">
							</div>
							<div>
								<label class="lk-modal-label"><?php 
esc_html_e( 'Image', 'learnkit' );
?></label>
								<button type="button" id="lk-upload-question-image" class="lk-btn lk-btn-outline lk-btn-sm" style="width:100%;">
									<span class="dashicons dashicons-upload" style="font-size:14px;width:14px;height:14px;vertical-align:middle;margin-right:4px;"></span>
									<?php 
esc_html_e( 'Upload Image', 'learnkit' );
?>
								</button>
								<input type="hidden" id="lk_question_image_id" value="">
							</div>
						</div>

						<!-- Add Description / Explanations -->
						<div class="lk-quiz-qeditor-row" style="gap:16px;display:flex;">
							<button type="button" class="lk-quiz-add-link" id="lk-add-q-desc">
								+ <?php 
esc_html_e( 'Add Description', 'learnkit' );
?>
							</button>
							<button type="button" class="lk-quiz-add-link" id="lk-add-q-expl">
								+ <?php 
esc_html_e( 'Add Explanations', 'learnkit' );
?>
							</button>
						</div>
						<div id="lk-q-desc-wrap" class="lk-quiz-qeditor-row" style="display:none;">
							<label class="lk-modal-label"><?php 
esc_html_e( 'Description', 'learnkit' );
?></label>
							<textarea id="lk_question_description" class="lk-modal-input" rows="2" style="resize:vertical;"></textarea>
						</div>
						<div id="lk-q-expl-wrap" class="lk-quiz-qeditor-row" style="display:none;">
							<label class="lk-modal-label"><?php 
esc_html_e( 'Explanation', 'learnkit' );
?></label>
							<textarea id="lk_question_explanation" class="lk-modal-input" rows="2" style="resize:vertical;"></textarea>
						</div>

						<!-- Type + Points -->
						<div class="lk-quiz-qeditor-row lk-quiz-qeditor-row--2col">
							<div>
								<label class="lk-modal-label"><?php 
esc_html_e( 'Question Type', 'learnkit' );
?></label>
								<select id="lk_question_type" class="lk-modal-select">
									<?php 
foreach ( $q_types as $val => $label ) {
    ?>
									<option value="<?php 
    echo esc_attr( $val );
    ?>"><?php 
    echo esc_html( $label );
    ?></option>
									<?php 
}
?>
								</select>
							</div>
							<div>
								<label class="lk-modal-label"><?php 
esc_html_e( 'Point(s)', 'learnkit' );
?></label>
								<input type="number" id="lk_question_points" class="lk-modal-input" value="1" min="0" step="0.5">
							</div>
						</div>

						<!-- Dynamic answer area -->
						<div id="lk-answer-area"></div>

						<!-- Question Settings -->
						<div class="lk-modal-settings-section" style="margin-top:16px;">
							<h3 class="lk-modal-settings-title"><?php 
esc_html_e( 'Question settings', 'learnkit' );
?></h3>

							<div class="lk-modal-setting-row">
								<div class="lk-modal-setting-info">
									<span class="lk-modal-setting-label"><?php 
esc_html_e( 'Answer required', 'learnkit' );
?></span>
								</div>
								<label class="lk-toggle">
									<input type="checkbox" id="lk_q_required">
									<span class="lk-toggle__slider"></span>
								</label>
							</div>

							<div class="lk-modal-setting-row">
								<div class="lk-modal-setting-info">
									<span class="lk-modal-setting-label"><?php 
esc_html_e( 'Randomize Answer', 'learnkit' );
?></span>
								</div>
								<label class="lk-toggle">
									<input type="checkbox" id="lk_q_randomize">
									<span class="lk-toggle__slider"></span>
								</label>
							</div>

							<div class="lk-modal-setting-row">
								<div class="lk-modal-setting-info">
									<span class="lk-modal-setting-label"><?php 
esc_html_e( 'Display points', 'learnkit' );
?></span>
								</div>
								<label class="lk-toggle">
									<input type="checkbox" id="lk_q_display_points" checked>
									<span class="lk-toggle__slider"></span>
								</label>
							</div>

							<div class="lk-modal-setting-row lk-modal-setting-row--stacked">
								<div class="lk-modal-setting-info">
									<span class="lk-modal-setting-label"><?php 
esc_html_e( 'Negative Marking', 'learnkit' );
?></span>
									<span class="lk-modal-setting-desc"><?php 
esc_html_e( 'Enter a value to deduct points for wrong quiz answers. Use 0 to avoid marking.', 'learnkit' );
?></span>
								</div>
								<input type="number" id="lk_q_negative_marks" class="lk-modal-input" value="0" min="0" step="0.5" style="width:80px;text-align:center;">
							</div>
						</div>

					</div><!-- .lk-quiz-qeditor-body -->

					<!-- Editor footer -->
					<div class="lk-quiz-qeditor-footer">
						<button type="button" class="lk-btn lk-btn-ghost" id="lk-reset-question"><?php 
esc_html_e( 'Reset', 'learnkit' );
?></button>
						<button type="button" class="lk-btn lk-btn-primary" id="lk-add-question"><?php 
esc_html_e( 'Add Question', 'learnkit' );
?></button>
					</div>
				</div><!-- .lk-quiz-qeditor-col -->

			</div><!-- .lk-quiz-questions-layout -->
		</div><!-- #lk-qstep-2 -->

		<!-- ── STEP 3: Settings ──────────────────────────────────────────── -->
		<div class="lk-quiz-step-panel" id="lk-qstep-3" style="display:none;">
			<div class="lk-quiz-step-inner">

				<div class="lk-modal-setting-row">
					<div class="lk-modal-setting-info">
						<span class="lk-modal-setting-label"><?php 
esc_html_e( 'Hide question number', 'learnkit' );
?></span>
						<span class="lk-modal-setting-desc"><?php 
esc_html_e( 'Show/hide question number during attempt.', 'learnkit' );
?></span>
					</div>
					<label class="lk-toggle"><input type="checkbox" id="lk_s_hide_number"><span class="lk-toggle__slider"></span></label>
				</div>

				<div class="lk-modal-setting-row">
					<div class="lk-modal-setting-info">
						<span class="lk-modal-setting-label"><?php 
esc_html_e( 'Hide quiz time', 'learnkit' );
?></span>
						<span class="lk-modal-setting-desc"><?php 
esc_html_e( 'Show/hide quiz time', 'learnkit' );
?></span>
					</div>
					<label class="lk-toggle"><input type="checkbox" id="lk_s_hide_timer"><span class="lk-toggle__slider"></span></label>
				</div>

				<div class="lk-modal-setting-row">
					<div class="lk-modal-setting-info">
						<span class="lk-modal-setting-label"><?php 
esc_html_e( 'Time Limit', 'learnkit' );
?></span>
						<span class="lk-modal-setting-desc"><?php 
esc_html_e( 'Time limit for this quiz. 0 means no time limit.', 'learnkit' );
?></span>
					</div>
					<div style="display:flex;gap:8px;align-items:center;">
						<input type="number" id="lk_s_time_limit" class="lk-modal-input" value="0" min="0" style="width:80px;text-align:center;">
						<select id="lk_s_time_unit" class="lk-modal-select" style="width:120px;">
							<option value="minutes"><?php 
esc_html_e( 'Minutes', 'learnkit' );
?></option>
							<option value="hours"><?php 
esc_html_e( 'Hours', 'learnkit' );
?></option>
						</select>
					</div>
				</div>

				<div class="lk-modal-setting-row">
					<div class="lk-modal-setting-info">
						<span class="lk-modal-setting-label"><?php 
esc_html_e( 'Questions Order', 'learnkit' );
?></span>
						<span class="lk-modal-setting-desc"><?php 
esc_html_e( 'Question order type', 'learnkit' );
?></span>
					</div>
					<select id="lk_s_q_order" class="lk-modal-select" style="width:160px;">
						<option value="random"><?php 
esc_html_e( 'Random', 'learnkit' );
?></option>
						<option value="sequential"><?php 
esc_html_e( 'Sequential', 'learnkit' );
?></option>
					</select>
				</div>

				<div class="lk-modal-setting-row">
					<div class="lk-modal-setting-info">
						<span class="lk-modal-setting-label"><?php 
esc_html_e( 'Passing Grade (%)', 'learnkit' );
?></span>
						<span class="lk-modal-setting-desc"><?php 
esc_html_e( 'Set the passing percentage for this quiz.', 'learnkit' );
?></span>
					</div>
					<div style="display:flex;gap:0;align-items:stretch;">
						<input type="number" id="lk_s_pass_pct" class="lk-modal-input" value="80" min="0" max="100"
						       style="width:80px;text-align:center;border-radius:8px 0 0 8px;border-right:none;">
						<span style="display:flex;align-items:center;padding:0 12px;background:#f3f4f6;border:1px solid #e2e2ef;border-radius:0 8px 8px 0;font-size:13px;font-weight:600;color:#374151;">%</span>
					</div>
				</div>

				<div class="lk-modal-setting-row lk-modal-setting-row--stacked">
					<div class="lk-modal-setting-info">
						<span class="lk-modal-setting-label"><?php 
esc_html_e( 'Quiz Feedback Mode', 'learnkit' );
?></span>
						<span class="lk-modal-setting-desc"><?php 
esc_html_e( '(Pick the quiz system\'s behaviour on choice based questions.)', 'learnkit' );
?></span>
					</div>
					<div class="lk-quiz-feedback-modes">
						<label class="lk-quiz-feedback-option lk-quiz-feedback-option--selected" id="lk-mode-default">
							<input type="radio" name="lk_s_feedback_mode" value="default" checked style="display:none;">
							<span class="lk-quiz-feedback-radio"></span>
							<div>
								<strong><?php 
esc_html_e( 'Default', 'learnkit' );
?></strong>
								<p><?php 
esc_html_e( 'Answers are shown after the quiz is finished', 'learnkit' );
?></p>
							</div>
						</label>
						<label class="lk-quiz-feedback-option" id="lk-mode-retry">
							<input type="radio" name="lk_s_feedback_mode" value="retry" style="display:none;">
							<span class="lk-quiz-feedback-radio"></span>
							<div>
								<strong><?php 
esc_html_e( 'Retry Mode', 'learnkit' );
?></strong>
								<p><?php 
esc_html_e( 'Unlimited attempts on each question.', 'learnkit' );
?></p>
							</div>
						</label>
					</div>
				</div>

				<div class="lk-modal-setting-row">
					<div class="lk-modal-setting-info">
						<span class="lk-modal-setting-label"><?php 
esc_html_e( 'Max Questions allowed', 'learnkit' );
?></span>
						<span class="lk-modal-setting-desc"><?php 
esc_html_e( 'Specify the number of questions you would like to display on the learning page. 0 for no limit.', 'learnkit' );
?></span>
					</div>
					<input type="number" id="lk_s_max_questions" class="lk-modal-input" value="0" min="0"
					       style="width:80px;text-align:center;">
				</div>

			</div>
		</div><!-- #lk-qstep-3 -->

	</div><!-- .lk-quiz-modal__body -->

	<!-- Footer -->
	<div class="lk-lesson-modal__footer" id="lk-quiz-footer">
		<button type="button" class="lk-btn lk-btn-ghost" id="lk-quiz-back" style="margin-right:auto;visibility:hidden;">
			<?php 
esc_html_e( 'Back', 'learnkit' );
?>
		</button>
		<div id="lk-quiz-save-msg" class="lk-lesson-save-msg" style="display:none;"></div>
		<button type="button" class="lk-btn lk-btn-ghost" id="lk-quiz-cancel"><?php 
esc_html_e( 'Cancel', 'learnkit' );
?></button>
		<button type="button" class="lk-btn lk-btn-primary" id="lk-quiz-next">
			<?php 
esc_html_e( 'Save & Continue', 'learnkit' );
?>
		</button>
	</div>

</div><!-- .lk-quiz-modal -->
</div><!-- .lk-quiz-modal-overlay -->

<!-- ══ ASSIGNMENT MODAL (full form — curriculum builder context) ═══════════ -->
<div id="lk-asgn-modal-overlay" class="lk-modal-overlay" style="display:none;" role="dialog" aria-modal="true">
	<div class="lk-lesson-modal" id="lk-asgn-modal" style="max-width:720px;">

		<div class="lk-lesson-modal__header">
			<h2 class="lk-lesson-modal__title" id="lk-asgn-modal-title">
				<span class="dashicons dashicons-clipboard" style="margin-right:6px;opacity:.7;vertical-align:middle;"></span>
				<?php 
esc_html_e( 'Add Assignment', 'learnkit' );
?>
			</h2>
			<div class="lk-lesson-modal__header-actions">
				<button type="button" id="lk-asgn-modal-close" class="lk-modal-icon-btn lk-modal-close-btn">
					<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
				</button>
			</div>
		</div>

		<div class="lk-lesson-modal__body">
			<form id="lk-asgn-form" novalidate>
				<?php 
wp_nonce_field( 'learnkit_assignment_modal', 'learnkit_asgn_nonce' );
?>
				<input type="hidden" id="lk_asgn_id" name="assignment_id" value="0">

				<div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;">
					<div class="lk-modal-field" style="grid-column:1/-1;">
						<label class="lk-modal-label"><?php 
esc_html_e( 'Title', 'learnkit' );
?> <span style="color:red;">*</span></label>
						<input type="text" id="lk_asgn_title" name="title" class="lk-modal-input"
						       placeholder="<?php 
esc_attr_e( 'Assignment title', 'learnkit' );
?>" required>
					</div>
					<div class="lk-modal-field" style="grid-column:1/-1;">
						<label class="lk-modal-label"><?php 
esc_html_e( 'Description', 'learnkit' );
?></label>
						<textarea id="lk_asgn_desc" name="description" class="lk-modal-input" rows="3"
						          placeholder="<?php 
esc_attr_e( 'Brief overview…', 'learnkit' );
?>"></textarea>
					</div>
					<div class="lk-modal-field" style="grid-column:1/-1;">
						<label class="lk-modal-label"><?php 
esc_html_e( 'Student Instructions', 'learnkit' );
?></label>
						<textarea id="lk_asgn_instructions" name="instructions" class="lk-modal-input" rows="4"
						          placeholder="<?php 
esc_attr_e( 'Detailed instructions…', 'learnkit' );
?>"></textarea>
					</div>

					<!-- Course & Lesson -->
					<?php 
$_course_is_draft = $course_id && $post_status !== 'publish';
?>
					<div class="lk-modal-field">
						<label class="lk-modal-label"><?php 
esc_html_e( 'Course', 'learnkit' );
?></label>
						<select id="lk_asgn_course" name="course_id" class="lk-modal-select"
						        <?php 
if ( $course_id ) {
    echo 'disabled style="opacity:.75;pointer-events:none;cursor:not-allowed;"';
}
?>>
							<?php 
if ( $_course_is_draft ) {
    ?>
								<option value="<?php 
    echo esc_attr( $course_id );
    ?>" selected>
									<?php 
    echo esc_html( ( $course->post_title ?: __( 'Current Course', 'learnkit' ) ) );
    ?>
									— <?php 
    esc_html_e( '(Draft)', 'learnkit' );
    ?>
								</option>
							<?php 
} elseif ( $course_id ) {
    ?>
								<?php 
    foreach ( $_modal_courses as $c ) {
        ?>
								<option value="<?php 
        echo (int) $c->ID;
        ?>"<?php 
        selected( $c->ID, $course_id );
        ?>><?php 
        echo esc_html( $c->post_title );
        ?></option>
								<?php 
    }
    ?>
							<?php 
} else {
    ?>
								<option value=""><?php 
    esc_html_e( 'Select Course', 'learnkit' );
    ?></option>
								<?php 
    foreach ( $_modal_courses as $c ) {
        ?>
								<option value="<?php 
        echo (int) $c->ID;
        ?>"><?php 
        echo esc_html( $c->post_title );
        ?></option>
								<?php 
    }
    ?>
							<?php 
}
?>
						</select>
						<?php 
if ( $_course_is_draft ) {
    ?>
						<span class="lk-field-hint" style="color:#f59e0b;margin-top:4px;display:block;">
							<?php 
    esc_html_e( 'Publish or save the course first so it can be linked to this assignment.', 'learnkit' );
    ?>
						</span>
						<?php 
}
?>
					</div>
					<div class="lk-modal-field">
						<label class="lk-modal-label"><?php 
esc_html_e( 'Lesson (optional)', 'learnkit' );
?></label>
						<select id="lk_asgn_lesson" name="lesson_id" class="lk-modal-select">
							<option value=""><?php 
esc_html_e( 'No specific lesson', 'learnkit' );
?></option>
						</select>
					</div>

					<!-- Grading -->
					<div class="lk-modal-field">
						<label class="lk-modal-label"><?php 
esc_html_e( 'Total Points', 'learnkit' );
?></label>
						<input type="number" id="lk_asgn_total_pts" name="total_points" class="lk-modal-input" value="100" min="0" step="0.5">
					</div>
					<div class="lk-modal-field">
						<label class="lk-modal-label"><?php 
esc_html_e( 'Passing Points', 'learnkit' );
?></label>
						<input type="number" id="lk_asgn_pass_pts" name="passing_points" class="lk-modal-input" value="50" min="0" step="0.5">
					</div>

					<!-- Submission settings -->
					<div class="lk-modal-field">
						<label class="lk-modal-label"><?php 
esc_html_e( 'Max File Size (MB)', 'learnkit' );
?></label>
						<input type="number" name="max_file_size" class="lk-modal-input" value="10" min="1" max="500">
					</div>
					<div class="lk-modal-field">
						<label class="lk-modal-label"><?php 
esc_html_e( 'Max Files', 'learnkit' );
?></label>
						<input type="number" name="max_files" class="lk-modal-input" value="5" min="1" max="20">
					</div>
					<div class="lk-modal-field">
						<label class="lk-modal-label"><?php 
esc_html_e( 'Max Attempts', 'learnkit' );
?></label>
						<input type="number" id="lk_asgn_max_attempts" name="max_attempts" class="lk-modal-input" value="0" min="0">
						<span class="lk-field-hint"><?php 
esc_html_e( '0 = unlimited', 'learnkit' );
?></span>
					</div>
					<div class="lk-modal-field">
						<label class="lk-modal-label"><?php 
esc_html_e( 'Due Date', 'learnkit' );
?></label>
						<input type="datetime-local" id="lk_asgn_due" name="due_date" class="lk-modal-input">
					</div>

					<!-- Allowed File Types -->
					<div class="lk-modal-field" style="grid-column:1/-1;">
						<label class="lk-modal-label"><?php 
esc_html_e( 'Allowed File Types', 'learnkit' );
?></label>
						<div id="lk-asgn-filetypes" style="display:flex;flex-direction:column;gap:10px;margin-top:6px;">
							<?php 
foreach ( $_modal_file_type_groups as $_grp => $_exts ) {
    ?>
							<div>
								<p style="font-size:11px;font-weight:600;color:var(--lk-text-muted);text-transform:uppercase;letter-spacing:.5px;margin:0 0 5px;"><?php 
    echo esc_html( $_grp );
    ?></p>
								<div style="display:flex;flex-wrap:wrap;gap:6px;">
									<?php 
    foreach ( $_exts as $_ext ) {
        $_def = in_array( $_ext, [
            'pdf',
            'doc',
            'docx',
            'zip'
        ], true );
        ?>
									<label style="display:inline-flex;align-items:center;gap:4px;font-size:12px;cursor:pointer;padding:4px 10px;border:1px solid <?php 
        echo ( $_def ? 'var(--lk-primary)' : 'var(--lk-border)' );
        ?>;border-radius:20px;background:<?php 
        echo ( $_def ? 'var(--lk-primary)' : '#fff' );
        ?>;color:<?php 
        echo ( $_def ? '#fff' : 'var(--lk-text)' );
        ?>;" class="lk-asgn-ft-label<?php 
        echo ( $_def ? ' is-checked' : '' );
        ?>">
										<input type="checkbox" name="asgn_ft_cb[]" value="<?php 
        echo esc_attr( $_ext );
        ?>" style="display:none;" <?php 
        checked( $_def );
        ?>>
										<span>.<?php 
        echo esc_html( $_ext );
        ?></span>
									</label>
									<?php 
    }
    ?>
								</div>
							</div>
							<?php 
}
?>
						</div>
						<input type="hidden" name="allowed_file_types" id="lk-asgn-ft-hidden" value="pdf,doc,docx,zip">
					</div>

					<!-- Toggles -->
					<div class="lk-modal-field" style="grid-column:1/-1;display:flex;gap:24px;flex-wrap:wrap;">
						<label style="display:flex;align-items:center;gap:8px;cursor:pointer;">
							<input type="checkbox" name="allow_late_submission" id="lk_asgn_late" value="1" checked>
							<span><?php 
esc_html_e( 'Allow late submissions', 'learnkit' );
?></span>
						</label>
						<label style="display:flex;align-items:center;gap:8px;cursor:pointer;">
							<input type="checkbox" name="plagiarism_check" id="lk_asgn_plagiarism" value="1">
							<span><?php 
esc_html_e( 'Enable plagiarism check hook', 'learnkit' );
?></span>
						</label>
					</div>

					<!-- Status -->
					<div class="lk-modal-field">
						<label class="lk-modal-label"><?php 
esc_html_e( 'Status', 'learnkit' );
?></label>
						<select id="lk_asgn_status" name="status" class="lk-modal-select">
							<option value="publish"><?php 
esc_html_e( 'Published', 'learnkit' );
?></option>
							<option value="draft"><?php 
esc_html_e( 'Draft', 'learnkit' );
?></option>
						</select>
					</div>

<?php 
?>
				</div>
			</form>
		</div><!-- .lk-lesson-modal__body -->

		<div class="lk-lesson-modal__footer">
			<div id="lk-asgn-save-msg" style="display:none;font-size:13px;"></div>
			<button type="button" class="lk-btn lk-btn-ghost" id="lk-asgn-modal-cancel"><?php 
esc_html_e( 'Cancel', 'learnkit' );
?></button>
			<button type="button" class="lk-btn lk-btn-primary" id="lk-asgn-modal-save"><?php 
esc_html_e( 'Create Assignment', 'learnkit' );
?></button>
		</div>

	</div><!-- #lk-asgn-modal -->
</div><!-- #lk-asgn-modal-overlay -->

<!-- ══ QUIZ WIZARD JS ══════════════════════════════════════════════════════ -->
<?php 
wp_enqueue_script( 'learnkit-course-quiz-modal' );
wp_add_inline_script( 'learnkit-course-quiz-modal', 'var learnkitCourseQuizModal = ' . wp_json_encode( [
    'quizModalNonce' => wp_create_nonce( 'learnkit_quiz_modal' ),
    'ajaxUrl'        => admin_url( 'admin-ajax.php' ),
    'courseId'       => (int) $course_id,
    'quizzesEditUrl' => \LearnKit\Admin\Screens::url( 'learnkit-quizzes', [
        'action' => 'edit',
    ] ) . '&quiz_id=',
    'qTypes'         => $q_types,
    'i18n'           => [
        'loading'                          => __( 'Loading…', 'learnkit' ),
        'saveContinue'                     => __( 'Save & Continue', 'learnkit' ),
        'finish'                           => __( 'Finish', 'learnkit' ),
        'saving'                           => __( 'Saving…', 'learnkit' ),
        'error'                            => __( 'Error.', 'learnkit' ),
        'quizSavedSuccessfully'            => __( 'Quiz saved successfully!', 'learnkit' ),
        'edit'                             => __( 'Edit', 'learnkit' ),
        'delete'                           => __( 'Delete', 'learnkit' ),
        'updateQuestion'                   => __( 'Update Question', 'learnkit' ),
        'option'                           => __( 'Option', 'learnkit' ),
        'correctAnswer'                    => __( 'Correct answer', 'learnkit' ),
        'selectOrAddAn'                    => __( 'Select or add an option for this question, then select the correct answer.', 'learnkit' ),
        'addAnOption'                      => __( 'Add An Option', 'learnkit' ),
        'inputOptionsForThis'              => __( 'Input options for this question with {dash} variable.', 'learnkit' ),
        'answerTitle'                      => __( 'Answer Title', 'learnkit' ),
        'useTheDashVariable'               => __( 'Use the {dash} variable in your question title to show the blanks.', 'learnkit' ),
        'answer'                           => __( 'Answer', 'learnkit' ),
        'eGAppleBanana'                    => __( 'e.g. Apple | Banana | Orange', 'learnkit' ),
        'oneAnswerPerDash'                 => __( 'One answer per {dash} variable. Separate multiple accepted answers with |.', 'learnkit' ),
        'saveAndUpdateAnswer'              => __( 'Save And Update Answer', 'learnkit' ),
        'answerSaved'                      => __( 'Answer saved!', 'learnkit' ),
        'addImageChoicesBelow'             => __( 'Add image choices below. Mark the correct one. Minimum 2 choices required.', 'learnkit' ),
        'enterAnswerText'                  => __( 'Enter answer text', 'learnkit' ),
        'upload'                           => __( 'Upload', 'learnkit' ),
        'selectImage'                      => __( 'Select Image', 'learnkit' ),
        'useImage'                         => __( 'Use Image', 'learnkit' ),
        'pleaseEnterAnAnswer'              => __( 'Please enter an answer title.', 'learnkit' ),
        'correct'                          => __( 'Correct', 'learnkit' ),
        'pleaseAddAtLeast'                 => __( 'Please add at least 2 answer options.', 'learnkit' ),
        'pleaseSelectTheCorrect'           => __( 'Please select the correct answer before saving.', 'learnkit' ),
        'pleaseFillInAll'                  => __( 'Please fill in all answer option texts.', 'learnkit' ),
        'pleaseSelectTheCorrectAnswerTrue' => __( 'Please select the correct answer (True or False).', 'learnkit' ),
        'pleaseEnterTheAnswer'             => __( 'Please enter the answer for this question.', 'learnkit' ),
        'pleaseAddAtLeast2Image'           => __( 'Please add at least 2 image choices.', 'learnkit' ),
        'pleaseMarkTheCorrect'             => __( 'Please mark the correct answer from the image choices.', 'learnkit' ),
        'addQuestion'                      => __( 'Add Question', 'learnkit' ),
        'errorSavingQuestion'              => __( 'Error saving question.', 'learnkit' ),
    ],
] ) . ';', 'before' );
?>

<!-- ══ ASSIGNMENT MODAL JS ════════════════════════════════════════════════ -->
<?php 
wp_enqueue_script( 'learnkit-course-assignment-modal' );
wp_add_inline_script( 'learnkit-course-assignment-modal', 'var learnkitCourseAssignmentModal = ' . wp_json_encode( [
    'ajaxUrl'              => admin_url( 'admin-ajax.php' ),
    'assignmentModalNonce' => wp_create_nonce( 'learnkit_assignment_modal' ),
    'hasCourse'            => (bool) $course_id,
    'courseId'             => (string) $course_id,
    'getLessonsNonce'      => wp_create_nonce( 'learnkit_get_lessons' ),
    'assignmentsEditUrl'   => admin_url( 'admin.php?page=learnkit-assignments&action=edit&assignment_id=' ),
    'i18n'                 => [
        'noSpecificLesson'   => __( 'No specific lesson', 'learnkit' ),
        'createAssignment'   => __( 'Create Assignment', 'learnkit' ),
        'addAssignment'      => __( 'Add Assignment', 'learnkit' ),
        'loading'            => __( 'Loading…', 'learnkit' ),
        'updateAssignment'   => __( 'Update Assignment', 'learnkit' ),
        'editAssignment'     => __( 'Edit Assignment', 'learnkit' ),
        'saving'             => __( 'Saving…', 'learnkit' ),
        'assignmentUpdated'  => __( 'Assignment updated!', 'learnkit' ),
        'assignmentCreated'  => __( 'Assignment created!', 'learnkit' ),
        'somethingWentWrong' => __( 'Something went wrong.', 'learnkit' ),
        'requestFailed'      => __( 'Request failed.', 'learnkit' ),
    ],
] ) . ';', 'before' );
?>

<!-- ══ CONTENT MODAL ROUTER ═══════════════════════════════════════════════ -->
<?php 
wp_enqueue_script( 'learnkit-course-content-modal' );