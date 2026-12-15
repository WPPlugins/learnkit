<?php
/**
 * Admin — Assignments list page.
 *
 * @package LearnKit
 */

if ( ! defined( 'ABSPATH' ) ) exit;

// Delete is handled by handle_assignment_actions() on admin_init.
// Route to sub-views.
$learnkit_args = \LearnKit\Admin\Screens::args( 'learnkit-assignments' );
$action        = $learnkit_args['action'];
if ( 'submissions' === $action ) {
	require __DIR__ . '/assignment-submissions.php';
	return;
}

// ── Filters ────────────────────────────────────────────────────────────────────
$status_filter = $learnkit_args['status'] ? $learnkit_args['status'] : 'all';
$course_filter = $learnkit_args['course_id'];
$current_page  = max( 1, $learnkit_args['paged'] );
$per_page      = 20;

$learnkit_filters  = [
	'status'    => 'all' !== $status_filter ? $status_filter : '',
	'course_id' => $course_filter,
];
$learnkit_page_url = static function ( $n ) use ( $learnkit_filters ) {
	return \LearnKit\Admin\Screens::url( 'learnkit-assignments', array_merge( $learnkit_filters, [ 'paged' => $n ] ) );
};

// Instructors list the assignments of the courses they manage (and their own unattached ones).
$learnkit_is_manager = \LearnKit\Core\Access::is_lms_manager();
$result = \LearnKit\Modules\AssignmentManager::list( [
	'status'     => $status_filter,
	'course_id'  => $course_filter,
	'per_page'   => $per_page,
	'page'       => $current_page,
	'scope_user' => $learnkit_is_manager ? 0 : get_current_user_id(),
] );

$assignments = $result['assignments'];
$total       = $result['total'];
$total_pages = (int) ceil( $total / $per_page );

// Course filter: every course for LMS managers, the managed courses for anyone else (none when they manage none).
$learnkit_scope = \LearnKit\Modules\AssignmentManager::scope_for();
$courses        = ( null === $learnkit_scope || $learnkit_scope['courses'] ) ? get_posts( [
	'post_type'      => 'learnkit_course',
	'post__in'       => null === $learnkit_scope ? [] : $learnkit_scope['courses'],
	'posts_per_page' => -1,
	'post_status'    => 'publish',
	'orderby'        => 'title',
	'order'          => 'ASC',
] ) : [];

// Status tab counts (same scope as the list)
global $wpdb;
$status_counts = [];
foreach ( [ 'publish', 'draft' ] as $s ) {
	$status_counts[ $s ] = (int) \LearnKit\Modules\AssignmentManager::list( [
		'status'     => $s,
		'per_page'   => 1,
		'scope_user' => $learnkit_is_manager ? 0 : get_current_user_id(),
	] )['total'];
}
$status_counts['all'] = array_sum( $status_counts );

$status_pill_map = [
	'publish' => 'lk-status-pill--published',
	'draft'   => 'lk-status-pill--draft',
];
?>
<div class="wrap learnkit-page">
<div class="lk-main-card">

	<div class="lk-card-page-header">
		<div class="lk-card-page-header-main">
			<h1 class="lk-page-title"><?php esc_html_e( 'Assignments', 'learnkit' ); ?></h1>
			<div class="lk-page-actions">
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=learnkit-submitted-assignments' ) ); ?>" class="lk-btn lk-btn-outline">
					<?php esc_html_e( 'Submitted Assignments', 'learnkit' ); ?>
				</a>
				<button type="button" class="lk-btn lk-btn-primary" id="lk-open-add-assignment">
					<span class="dashicons dashicons-plus-alt2" style="font-size:16px;width:16px;height:16px;margin-right:4px;"></span>
					<?php esc_html_e( 'Add Assignment', 'learnkit' ); ?>
				</button>
			</div>
		</div>
	</div>

	<?php echo wp_kses_post( \LearnKit\Admin\Screens::notice( 'learnkit-assignments' ) ); ?>

	<?php if ( $learnkit_args['deleted'] ) : ?>
	<div class="notice notice-success is-dismissible" style="margin:0 0 16px;"><p><?php esc_html_e( 'Assignment deleted.', 'learnkit' ); ?></p></div>
	<?php endif; ?>

	<div class="lk-card-toolbar">
		<nav class="lk-tabs">
			<?php foreach ( [
				'all'     => __( 'All', 'learnkit' ),
				'publish' => __( 'Published', 'learnkit' ),
				'draft'   => __( 'Draft', 'learnkit' ),
			] as $slug => $label ) :
				$active = ( $status_filter === $slug ) ? 'active' : '';
				$url    = \LearnKit\Admin\Screens::url( 'learnkit-assignments', [ 'status' => $slug, 'paged' => 1 ] );
			?>
			<a href="<?php echo esc_url( $url ); ?>" class="lk-tab-link <?php echo esc_attr( $active ); ?>">
				<?php echo esc_html( $label ); ?>
				<span class="lk-tab-count"><?php echo (int) ( $status_counts[ $slug ] ?? 0 ); ?></span>
			</a>
			<?php endforeach; ?>
		</nav>
		<div class="lk-toolbar-right">
			<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" style="display:flex;gap:8px;align-items:center;">
				<?php echo wp_kses( \LearnKit\Admin\Screens::form_fields( 'learnkit-assignments' ), [ 'input' => [ 'type' => [], 'name' => [], 'value' => [] ] ] ); ?>
				<?php if ( $status_filter && 'all' !== $status_filter ) : ?>
				<input type="hidden" name="status" value="<?php echo esc_attr( $status_filter ); ?>">
				<?php endif; ?>
				<select name="course_id" class="lk-modal-select" style="width:160px;" onchange="this.form.submit()">
					<option value=""><?php esc_html_e( 'All Courses', 'learnkit' ); ?></option>
					<?php foreach ( $courses as $c ) : ?>
					<option value="<?php echo (int) $c->ID; ?>" <?php selected( $course_filter, $c->ID ); ?>><?php echo esc_html( $c->post_title ); ?></option>
					<?php endforeach; ?>
				</select>
			</form>
		</div>
	</div>

	<table class="lk-data-table">
		<thead>
			<tr>
				<th><input type="checkbox" id="lk-select-all"></th>
				<th><?php esc_html_e( 'Title', 'learnkit' ); ?></th>
				<th><?php esc_html_e( 'Course', 'learnkit' ); ?></th>
				<th><?php esc_html_e( 'Points', 'learnkit' ); ?></th>
				<th><?php esc_html_e( 'Due Date', 'learnkit' ); ?></th>
				<th><?php esc_html_e( 'Submissions', 'learnkit' ); ?></th>
				<th><?php esc_html_e( 'Status', 'learnkit' ); ?></th>
				<th><?php esc_html_e( 'Action', 'learnkit' ); ?></th>
			</tr>
		</thead>
		<tbody>
		<?php if ( ! empty( $assignments ) ) : foreach ( $assignments as $a ) :
			$due_str    = $a->due_date ? date_i18n( get_option( 'date_format' ), strtotime( $a->due_date ) ) : '';
			$is_overdue = $a->due_date && strtotime( $a->due_date ) < time();
			$pill_cls   = $status_pill_map[ $a->status ] ?? 'lk-status-pill--draft';
			$status_label = 'publish' === $a->status ? __( 'Published', 'learnkit' ) : __( 'Draft', 'learnkit' );
			$subs_url     = \LearnKit\Admin\Screens::url( 'learnkit-assignments', [ 'action' => 'submissions', 'id' => $a->id ] );
			$del_url      = wp_nonce_url( admin_url( 'admin.php?page=learnkit-assignments&action=delete&id=' . $a->id ), 'learnkit_delete_assignment_' . $a->id );
		?>
		<tr data-asgn-row="<?php echo (int) $a->id; ?>">
			<td><input type="checkbox" class="lk-row-check" value="<?php echo (int) $a->id; ?>"></td>
			<td class="lk-cell-title">
				<a href="#" class="lk-asgn-edit-btn" data-asgn-id="<?php echo (int) $a->id; ?>"><?php echo esc_html( $a->title ); ?></a>
				<?php if ( $a->max_attempts > 0 ) : ?>
				<div class="lk-cell-meta">
					<?php
					/* translators: %d: attempt number */
					echo esc_html( sprintf( __( '%d attempt(s)', 'learnkit' ), (int) $a->max_attempts ) );
					?>
				</div>
				<?php endif; ?>
			</td>
			<td style="font-size:13px;">
				<?php echo $a->course_title ? esc_html( $a->course_title ) : '<span style="color:var(--lk-text-muted);">—</span>'; ?>
			</td>
			<td style="font-size:13px;">
				<strong><?php echo esc_html( number_format( (float) $a->total_points, 0 ) ); ?></strong> pts
				<div style="font-size:11px;color:var(--lk-text-muted);"><?php
					/* translators: %s: value */
					echo esc_html( sprintf( __( 'pass: %s', 'learnkit' ), number_format( (float) $a->passing_points, 0 ) ) );
					?></div>
			</td>
			<td style="font-size:12px;<?php echo $is_overdue ? 'color:#ef4444;' : 'color:var(--lk-text-muted);'; ?>">
				<?php echo $due_str ? esc_html( $due_str ) : '—'; ?>
			</td>
			<td>
				<a href="<?php echo esc_url( $subs_url ); ?>" style="font-weight:600;font-size:13px;">
					<?php echo (int) $a->submission_count; ?>
				</a>
			</td>
			<td>
				<span class="lk-status-pill <?php echo esc_attr( $pill_cls ); ?>" style="cursor:default;">
					<?php echo esc_html( $status_label ); ?>
				</span>
			</td>
			<td>
				<div class="lk-action-cell">
					<button type="button" class="lk-action-icon-btn lk-asgn-edit-btn" data-asgn-id="<?php echo (int) $a->id; ?>" title="<?php esc_attr_e( 'Edit', 'learnkit' ); ?>">
						<span class="dashicons dashicons-edit"></span>
					</button>
					<div class="lk-dots-wrap">
						<button type="button" class="lk-dots-btn">•••</button>
						<div class="lk-dots-menu">
							<a href="#" class="lk-asgn-edit-btn" data-asgn-id="<?php echo (int) $a->id; ?>">
								<span class="dashicons dashicons-edit"></span>
								<?php esc_html_e( 'Edit', 'learnkit' ); ?>
							</a>
							<a href="<?php echo esc_url( $subs_url ); ?>">
								<span class="dashicons dashicons-clipboard"></span>
								<?php esc_html_e( 'Submissions', 'learnkit' ); ?>
							</a>
							<hr>
							<a href="<?php echo esc_url( $del_url ); ?>" class="lk-menu-danger lk-confirm-delete">
								<span class="dashicons dashicons-trash"></span>
								<?php esc_html_e( 'Delete', 'learnkit' ); ?>
							</a>
						</div>
					</div>
				</div>
			</td>
		</tr>
		<?php endforeach; else : ?>
		<tr class="lk-empty-table">
			<td colspan="8">
				<div class="lk-empty-state">
					<span class="dashicons dashicons-clipboard" style="font-size:48px;width:48px;height:48px;color:#d1d5db;"></span>
					<h3><?php esc_html_e( 'No Assignments Found', 'learnkit' ); ?></h3>
					<p><?php esc_html_e( 'Create your first assignment to start collecting student submissions.', 'learnkit' ); ?></p>
					<button type="button" class="lk-btn lk-btn-primary lk-btn-sm" id="lk-open-add-assignment-empty">
						+ <?php esc_html_e( 'Add Assignment', 'learnkit' ); ?>
					</button>
				</div>
			</td>
		</tr>
		<?php endif; ?>
		</tbody>
	</table>

	<div class="lk-table-footer">
		<span><?php
			/* translators: 1: number shown, 2: total */
			echo esc_html( sprintf( __( 'Showing %1$d out of %2$d', 'learnkit' ), count( $assignments ), (int) $total ) );
			?></span>
		<div class="lk-table-footer-right">
			<?php if ( $total_pages > 1 ) : ?>
			<div class="lk-pagination">
				<?php if ( $current_page > 1 ) : ?>
				<a href="<?php echo esc_url( $learnkit_page_url( 1 ) ); ?>">&laquo;</a>
				<a href="<?php echo esc_url( $learnkit_page_url( $current_page - 1 ) ); ?>">&lsaquo;</a>
				<?php endif; ?>
				<?php for ( $i = max( 1, $current_page - 2 ); $i <= min( $total_pages, $current_page + 2 ); $i++ ) : ?>
				<a href="<?php echo esc_url( $learnkit_page_url( $i ) ); ?>" class="<?php echo $i === $current_page ? 'lk-page-active' : ''; ?>"><?php echo (int) $i; ?></a>
				<?php endfor; ?>
				<?php if ( $current_page < $total_pages ) : ?>
				<a href="<?php echo esc_url( $learnkit_page_url( $current_page + 1 ) ); ?>">&rsaquo;</a>
				<a href="<?php echo esc_url( $learnkit_page_url( $total_pages ) ); ?>">&raquo;</a>
				<?php endif; ?>
			</div>
			<?php endif; ?>
		</div>
	</div>

</div><!-- .lk-main-card -->

<!-- ═══════════════════════════ ASSIGNMENT MODAL ═══════════════════════════ -->
<?php
$_modal_courses = get_posts( [ 'post_type' => 'learnkit_course', 'posts_per_page' => -1, 'post_status' => 'publish', 'orderby' => 'title', 'order' => 'ASC' ] );
$_modal_file_type_groups = [
	__( 'Documents', 'learnkit' ) => [ 'pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'txt', 'csv', 'odt', 'rtf' ],
	__( 'Archives',  'learnkit' ) => [ 'zip', 'rar', '7z', 'tar' ],
	__( 'Images',    'learnkit' ) => [ 'jpg', 'jpeg', 'png', 'gif', 'webp' ],
	__( 'Media',     'learnkit' ) => [ 'mp4', 'mp3', 'avi', 'mov', 'wav', 'webm' ],
];
?>
<div id="lk-asgn-modal-overlay" class="lk-modal-overlay" style="display:none;" role="dialog" aria-modal="true">
	<div class="lk-lesson-modal" id="lk-asgn-modal" style="max-width:720px;">

		<div class="lk-lesson-modal__header">
			<h2 class="lk-lesson-modal__title" id="lk-asgn-modal-title">
				<span class="dashicons dashicons-clipboard" style="margin-right:6px;opacity:.7;vertical-align:middle;"></span>
				<?php esc_html_e( 'Add Assignment', 'learnkit' ); ?>
			</h2>
			<div class="lk-lesson-modal__header-actions">
				<button type="button" id="lk-asgn-modal-close" class="lk-modal-icon-btn lk-modal-close-btn">
					<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
				</button>
			</div>
		</div>

		<div class="lk-lesson-modal__body">
			<form id="lk-asgn-form" novalidate>
				<?php wp_nonce_field( 'learnkit_assignment_modal', 'learnkit_asgn_nonce' ); ?>
				<input type="hidden" id="lk_asgn_id" name="assignment_id" value="0">

				<div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;">
					<div class="lk-modal-field" style="grid-column:1/-1;">
						<label class="lk-modal-label"><?php esc_html_e( 'Title', 'learnkit' ); ?> <span style="color:red;">*</span></label>
						<input type="text" id="lk_asgn_title" name="title" class="lk-modal-input"
						       placeholder="<?php esc_attr_e( 'Assignment title', 'learnkit' ); ?>" required>
					</div>
					<div class="lk-modal-field" style="grid-column:1/-1;">
						<label class="lk-modal-label"><?php esc_html_e( 'Description', 'learnkit' ); ?></label>
						<textarea id="lk_asgn_desc" name="description" class="lk-modal-input" rows="3"
						          placeholder="<?php esc_attr_e( 'Brief overview…', 'learnkit' ); ?>"></textarea>
					</div>
					<div class="lk-modal-field" style="grid-column:1/-1;">
						<label class="lk-modal-label"><?php esc_html_e( 'Student Instructions', 'learnkit' ); ?></label>
						<textarea id="lk_asgn_instructions" name="instructions" class="lk-modal-input" rows="4"
						          placeholder="<?php esc_attr_e( 'Detailed instructions…', 'learnkit' ); ?>"></textarea>
					</div>

					<!-- Course & Lesson -->
					<div class="lk-modal-field">
						<label class="lk-modal-label"><?php esc_html_e( 'Course', 'learnkit' ); ?></label>
						<select id="lk_asgn_course" name="course_id" class="lk-modal-select">
							<option value=""><?php esc_html_e( 'Select Course', 'learnkit' ); ?></option>
							<?php foreach ( $_modal_courses as $c ) : ?>
							<option value="<?php echo (int) $c->ID; ?>"><?php echo esc_html( $c->post_title ); ?></option>
							<?php endforeach; ?>
						</select>
					</div>
					<div class="lk-modal-field">
						<label class="lk-modal-label"><?php esc_html_e( 'Lesson (optional)', 'learnkit' ); ?></label>
						<select id="lk_asgn_lesson" name="lesson_id" class="lk-modal-select">
							<option value=""><?php esc_html_e( 'No specific lesson', 'learnkit' ); ?></option>
						</select>
					</div>

					<!-- Grading -->
					<div class="lk-modal-field">
						<label class="lk-modal-label"><?php esc_html_e( 'Total Points', 'learnkit' ); ?></label>
						<input type="number" id="lk_asgn_total_pts" name="total_points" class="lk-modal-input" value="100" min="0" step="0.5">
					</div>
					<div class="lk-modal-field">
						<label class="lk-modal-label"><?php esc_html_e( 'Passing Points', 'learnkit' ); ?></label>
						<input type="number" id="lk_asgn_pass_pts" name="passing_points" class="lk-modal-input" value="50" min="0" step="0.5">
					</div>

					<!-- Submission settings -->
					<div class="lk-modal-field">
						<label class="lk-modal-label"><?php esc_html_e( 'Max File Size (MB)', 'learnkit' ); ?></label>
						<input type="number" name="max_file_size" class="lk-modal-input" value="10" min="1" max="500">
					</div>
					<div class="lk-modal-field">
						<label class="lk-modal-label"><?php esc_html_e( 'Max Files', 'learnkit' ); ?></label>
						<input type="number" name="max_files" class="lk-modal-input" value="1" min="1" max="20">
					</div>
					<div class="lk-modal-field">
						<label class="lk-modal-label"><?php esc_html_e( 'Max Attempts', 'learnkit' ); ?></label>
						<input type="number" id="lk_asgn_max_attempts" name="max_attempts" class="lk-modal-input" value="1" min="0">
						<span class="lk-field-hint"><?php esc_html_e( '1 = one attempt (default). 0 = unlimited.', 'learnkit' ); ?></span>
					</div>
					<div class="lk-modal-field">
						<label class="lk-modal-label"><?php esc_html_e( 'Due Date', 'learnkit' ); ?></label>
						<input type="datetime-local" id="lk_asgn_due" name="due_date" class="lk-modal-input" min="<?php echo esc_attr( gmdate( 'Y-m-d\TH:i', strtotime( 'tomorrow' ) ) ); ?>">
					</div>

					<!-- Allowed File Types -->
					<div class="lk-modal-field" style="grid-column:1/-1;">
						<label class="lk-modal-label"><?php esc_html_e( 'Allowed File Types', 'learnkit' ); ?></label>
						<div id="lk-asgn-filetypes" style="display:flex;flex-direction:column;gap:10px;margin-top:6px;">
							<?php foreach ( $_modal_file_type_groups as $_grp => $_exts ) : ?>
							<div>
								<p style="font-size:11px;font-weight:600;color:var(--lk-text-muted);text-transform:uppercase;letter-spacing:.5px;margin:0 0 5px;"><?php echo esc_html( $_grp ); ?></p>
								<div style="display:flex;flex-wrap:wrap;gap:6px;">
									<?php foreach ( $_exts as $_ext ) :
										$_def = in_array( $_ext, [ 'pdf', 'doc', 'docx', 'jpg', 'jpeg', 'png', 'webp' ], true );
									?>
									<label style="display:inline-flex;align-items:center;gap:4px;font-size:12px;cursor:pointer;padding:4px 10px;border:1px solid <?php echo $_def ? 'var(--lk-primary)' : 'var(--lk-border)'; ?>;border-radius:20px;background:<?php echo $_def ? 'var(--lk-primary)' : '#fff'; ?>;color:<?php echo $_def ? '#fff' : 'var(--lk-text)'; ?>;" class="lk-asgn-ft-label<?php echo $_def ? ' is-checked' : ''; ?>">
										<input type="checkbox" name="asgn_ft_cb[]" value="<?php echo esc_attr( $_ext ); ?>" style="display:none;" <?php checked( $_def ); ?>>
										<span>.<?php echo esc_html( $_ext ); ?></span>
									</label>
									<?php endforeach; ?>
								</div>
							</div>
							<?php endforeach; ?>
						</div>
						<input type="hidden" name="allowed_file_types" id="lk-asgn-ft-hidden" value="pdf,doc,docx,jpg,jpeg,png,webp">
					</div>

					<!-- Toggles -->
					<div class="lk-modal-field" style="grid-column:1/-1;display:flex;gap:24px;flex-wrap:wrap;">
						<label style="display:flex;align-items:center;gap:8px;cursor:pointer;">
							<input type="checkbox" name="allow_late_submission" id="lk_asgn_late" value="1" checked>
							<span><?php esc_html_e( 'Allow late submissions', 'learnkit' ); ?></span>
						</label>
						<label style="display:flex;align-items:center;gap:8px;cursor:pointer;">
							<input type="checkbox" name="plagiarism_check" id="lk_asgn_plagiarism" value="1">
							<span><?php esc_html_e( 'Enable plagiarism check hook', 'learnkit' ); ?></span>
						</label>
					</div>

					<!-- Status -->
					<div class="lk-modal-field">
						<label class="lk-modal-label"><?php esc_html_e( 'Status', 'learnkit' ); ?></label>
						<select id="lk_asgn_status" name="status" class="lk-modal-select">
							<option value="publish"><?php esc_html_e( 'Published', 'learnkit' ); ?></option>
							<option value="draft"><?php esc_html_e( 'Draft', 'learnkit' ); ?></option>
						</select>
					</div>
				</div>
			</form>
		</div><!-- .lk-lesson-modal__body -->

		<div class="lk-lesson-modal__footer">
			<div id="lk-asgn-save-msg" style="display:none;font-size:13px;"></div>
			<button type="button" class="lk-btn lk-btn-ghost" id="lk-asgn-modal-cancel"><?php esc_html_e( 'Cancel', 'learnkit' ); ?></button>
			<button type="button" class="lk-btn lk-btn-primary" id="lk-asgn-modal-save"><?php esc_html_e( 'Create Assignment', 'learnkit' ); ?></button>
		</div>

	</div><!-- #lk-asgn-modal -->
</div><!-- #lk-asgn-modal-overlay -->

<?php
wp_enqueue_script( 'learnkit-assignment-list' );
wp_add_inline_script(
	'learnkit-assignment-list',
	'var learnkitAssignmentList = ' . wp_json_encode(
		[
			'ajaxUrl'              => admin_url( 'admin-ajax.php' ),
			'assignmentModalNonce' => wp_create_nonce( 'learnkit_assignment_modal' ),
			'getLessonsNonce'      => wp_create_nonce( 'learnkit_get_lessons' ),
			'assignmentsDeleteUrl' => esc_url( admin_url( 'admin.php?page=learnkit-assignments&action=delete&id=' ) ),
			'i18n'                 => [
				'noSpecificLesson'       => __( 'No specific lesson', 'learnkit' ),
				'createAssignment'       => __( 'Create Assignment', 'learnkit' ),
				'addAssignment'          => __( 'Add Assignment', 'learnkit' ),
				'loading'                => __( 'Loading…', 'learnkit' ),
				'failedToLoadAssignment' => __( 'Failed to load assignment.', 'learnkit' ),
				'editAssignment'         => __( 'Edit Assignment', 'learnkit' ),
				'updateAssignment'       => __( 'Update Assignment', 'learnkit' ),
				'requestFailed'          => __( 'Request failed.', 'learnkit' ),
				'saving'                 => __( 'Saving…', 'learnkit' ),
				'assignmentUpdated'      => __( 'Assignment updated!', 'learnkit' ),
				'assignmentCreated'      => __( 'Assignment created!', 'learnkit' ),
				'somethingWentWrong'     => __( 'Something went wrong.', 'learnkit' ),
				'published'              => __( 'Published', 'learnkit' ),
				'draft'                  => __( 'Draft', 'learnkit' ),
				'attemptS'               => __( 'attempt(s)', 'learnkit' ),
				'edit'                   => __( 'Edit', 'learnkit' ),
				'submissions'            => __( 'Submissions', 'learnkit' ),
				'delete'                 => __( 'Delete', 'learnkit' ),
			],
		]
	) . ';',
	'before'
);
?>

</div><!-- .wrap -->
