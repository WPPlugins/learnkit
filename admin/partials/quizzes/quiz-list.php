<?php
/**
 * Admin — Quiz List page with Add New Quiz modal wizard.
 *
 * @package LearnKit
 */

if ( ! defined( 'ABSPATH' ) ) exit;
if ( ! current_user_can( 'learnkit_manage_lms' ) && ! current_user_can( 'manage_options' ) ) {
	wp_die( esc_html__( 'Insufficient permissions.', 'learnkit' ) );
}

// ── Filters & Pagination ───────────────────────────────────────────────────────
$learnkit_args = \LearnKit\Admin\Screens::args( 'learnkit-quizzes' );
$course_filter = (int) $learnkit_args['course_id'];
$status_filter = $learnkit_args['status'];
$search        = $learnkit_args['s'];
$paged         = max( 1, (int) $learnkit_args['paged'] );
$per_page      = (int) $learnkit_args['per_page'];
$per_page      = in_array( $per_page, [ 10, 25, 50, 100 ], true ) ? $per_page : 10;

// Current filters, carried into tab / pagination / per-page links.
$learnkit_filters  = [
	'course_id' => $course_filter,
	'status'    => $status_filter,
	's'         => $search,
	'per_page'  => 10 === $per_page ? '' : $per_page,
];
$learnkit_page_url = static function ( $n ) use ( $learnkit_filters ) {
	return \LearnKit\Admin\Screens::url( 'learnkit-quizzes', array_merge( $learnkit_filters, [ 'paged' => (int) $n ] ) );
};

$data      = \LearnKit\Modules\QuizManager::list( [ 'course_id' => $course_filter, 'status' => $status_filter, 'per_page' => $per_page, 'page' => $paged ] );
$quizzes   = $data['quizzes'];
$total     = $data['total'];
$num_pages = $total > 0 ? (int) ceil( $total / $per_page ) : 1;

global $wpdb;
$status_counts = [];
foreach ( [ 'published', 'draft' ] as $s ) {
	$status_counts[ $s ] = (int) $wpdb->get_var( $wpdb->prepare(
		"SELECT COUNT(*) FROM {$wpdb->prefix}learnkit_quizzes WHERE status = %s", $s
	) );
}
$status_counts['all'] = array_sum( $status_counts );

$status_labels  = [ '' => __( 'All', 'learnkit' ), 'published' => __( 'Publish', 'learnkit' ), 'draft' => __( 'Draft', 'learnkit' ) ];
$status_classes = [ 'published' => 'lk-status-pill--published', 'draft' => 'lk-status-pill--draft' ];

$courses = get_posts( [ 'post_type' => 'learnkit_course', 'posts_per_page' => -1, 'post_status' => 'publish', 'orderby' => 'title', 'order' => 'ASC' ] );

// Question type labels
$q_types = [
	'mcq'             => __( 'Multiple Choice', 'learnkit' ),
	'multiple_select' => __( 'Multiple Select', 'learnkit' ),
	'true_false'      => __( 'True/False', 'learnkit' ),
	'fill_blank'      => __( 'Fill In The Blanks', 'learnkit' ),
	'image_choice'    => __( 'Image Answer', 'learnkit' ),
];
?>
<div class="wrap learnkit-page">

<?php echo wp_kses_post( \LearnKit\Admin\Screens::notice( 'learnkit-quizzes' ) ); ?>
<?php if ( $learnkit_args['deleted'] ) : ?>
<div class="lk-flash-notice lk-flash-notice--success" role="alert">
	<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>
	<span><?php esc_html_e( 'Quiz deleted.', 'learnkit' ); ?></span>
	<button type="button" class="lk-flash-notice__close" aria-label="<?php esc_attr_e( 'Dismiss', 'learnkit' ); ?>"><svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg></button>
</div>
<?php endif; ?>
<?php if ( $learnkit_args['saved'] ) : ?>
<div class="lk-flash-notice lk-flash-notice--success" role="alert">
	<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>
	<span><?php esc_html_e( 'Quiz saved successfully.', 'learnkit' ); ?></span>
	<button type="button" class="lk-flash-notice__close" aria-label="<?php esc_attr_e( 'Dismiss', 'learnkit' ); ?>"><svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg></button>
</div>
<?php endif; ?>
<?php if ( $learnkit_args['duplicated'] ) : ?>
<div class="lk-flash-notice lk-flash-notice--success" role="alert">
	<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>
	<span><?php esc_html_e( 'Quiz duplicated successfully.', 'learnkit' ); ?></span>
	<button type="button" class="lk-flash-notice__close" aria-label="<?php esc_attr_e( 'Dismiss', 'learnkit' ); ?>"><svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg></button>
</div>
<?php endif; ?>

<!-- ────────────────────────── MAIN CARD ──────────────────────────────────── -->
<div class="lk-main-card">

	<div class="lk-card-page-header">
		<div class="lk-card-page-header-main">
			<h1 class="lk-page-title"><?php esc_html_e( 'All Quizzes', 'learnkit' ); ?></h1>
			<div class="lk-page-actions">
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=learnkit-quiz-attempts' ) ); ?>" class="lk-btn lk-btn-outline">
					<?php esc_html_e( 'Quiz Attempts', 'learnkit' ); ?>
				</a>
				<button type="button" class="lk-btn lk-btn-primary" id="lk-open-quiz-modal">
					+ <?php esc_html_e( 'Add New Quiz', 'learnkit' ); ?>
				</button>
			</div>
		</div>
	</div>

	<div class="lk-card-toolbar">
		<nav class="lk-tabs">
			<?php foreach ( $status_labels as $slug => $label ) :
				$active = ( $status_filter === $slug ) ? 'active' : '';
				$url    = \LearnKit\Admin\Screens::url( 'learnkit-quizzes', [ 'status' => $slug, 'course_id' => $course_filter, 'per_page' => $learnkit_filters['per_page'] ] );
				$count  = $slug ? ( $status_counts[ $slug ] ?? 0 ) : $status_counts['all'];
			?>
			<a href="<?php echo esc_url( $url ); ?>" class="lk-tab-link <?php echo esc_attr( $active ); ?>">
				<?php echo esc_html( $label ); ?>
			</a>
			<?php endforeach; ?>
		</nav>
		<div class="lk-toolbar-right">
			<div class="lk-search-box">
				<span class="dashicons dashicons-search"></span>
				<input type="search" id="lk-quiz-search" value="<?php echo esc_attr( $search ); ?>"
				       placeholder="<?php esc_attr_e( 'Search Quizzes', 'learnkit' ); ?>">
			</div>
			<button type="button" class="lk-columns-btn">
				<span class="dashicons dashicons-menu-alt3"></span>
				<?php esc_html_e( 'Columns', 'learnkit' ); ?>
			</button>
		</div>
	</div>

	<table class="lk-data-table" id="lk-quiz-table">
		<thead>
			<tr>
				<th><input type="checkbox" id="lk-select-all"></th>
				<th><?php esc_html_e( 'Title', 'learnkit' ); ?></th>
				<th><?php esc_html_e( 'Questions Count', 'learnkit' ); ?></th>
				<th><?php esc_html_e( 'Created', 'learnkit' ); ?></th>
				<th><?php esc_html_e( 'Author', 'learnkit' ); ?></th>
				<th><?php esc_html_e( 'Status', 'learnkit' ); ?></th>
				<th><?php esc_html_e( 'Action', 'learnkit' ); ?></th>
			</tr>
		</thead>
		<tbody id="lk-quiz-tbody">
		<?php if ( $quizzes ) : foreach ( $quizzes as $quiz ) :
			$edit_url  = \LearnKit\Admin\Screens::url( 'learnkit-quizzes', [ 'action' => 'edit', 'quiz_id' => $quiz->id ] );
			$grade_url = \LearnKit\Admin\Screens::url( 'learnkit-quizzes', [ 'action' => 'manual-grading', 'quiz_id' => $quiz->id ] );
			$dup_url   = wp_nonce_url( admin_url( 'admin.php?page=learnkit-quizzes&action=duplicate&quiz_id=' . $quiz->id ), 'learnkit_duplicate_quiz_' . $quiz->id );
			$del_url   = wp_nonce_url( admin_url( 'admin.php?page=learnkit-quizzes&action=delete&quiz_id=' . $quiz->id ), 'learnkit_delete_quiz_' . $quiz->id );
			$st_cls    = $status_classes[ $quiz->status ] ?? 'lk-status-pill--draft';
			$st_label  = 'published' === $quiz->status ? __( 'Published', 'learnkit' ) : __( 'Draft', 'learnkit' );
			$created   = $quiz->created_at ? wp_date( 'M d, Y g:i A', strtotime( $quiz->created_at ) ) : '—';
		?>
		<tr data-type="quiz">
			<td><input type="checkbox" class="lk-row-check" value="<?php echo (int) $quiz->id; ?>"></td>
			<td class="lk-cell-title">
				<a href="#" class="lk-quiz-edit-modal" data-quiz-id="<?php echo (int) $quiz->id; ?>"><?php echo esc_html( $quiz->title ); ?></a>
			</td>
			<td style="font-size:13px;font-weight:600;"><?php echo (int) $quiz->question_count; ?></td>
			<td style="color:var(--lk-text-muted,#6b7280);font-size:12px;"><?php echo esc_html( $created ); ?></td>
			<td style="font-size:13px;"><?php echo esc_html( $quiz->author_name ?? __( 'Admin', 'learnkit' ) ); ?></td>
			<td>
				<button class="lk-status-pill <?php echo esc_attr( $st_cls ); ?>" type="button">
					<?php echo esc_html( $st_label ); ?>
					<span class="lk-caret">&#9662;</span>
				</button>
			</td>
			<td>
				<div class="lk-action-cell">
					<a href="#" class="lk-action-icon-btn lk-quiz-edit-modal" data-quiz-id="<?php echo (int) $quiz->id; ?>" title="<?php esc_attr_e( 'Edit', 'learnkit' ); ?>">
						<span class="dashicons dashicons-edit"></span>
					</a>
					<div class="lk-dots-wrap">
						<button type="button" class="lk-dots-btn" aria-label="<?php esc_attr_e( 'More actions', 'learnkit' ); ?>">•••</button>
						<div class="lk-dots-menu">
							<a href="#" class="lk-quiz-edit-modal" data-quiz-id="<?php echo (int) $quiz->id; ?>">
								<span class="dashicons dashicons-edit"></span>
								<?php esc_html_e( 'Edit', 'learnkit' ); ?>
							</a>
							<a href="<?php echo esc_url( $grade_url ); ?>">
								<span class="dashicons dashicons-welcome-write-blog"></span>
								<?php esc_html_e( 'Manual Grading', 'learnkit' ); ?>
							</a>
							<a href="<?php echo esc_url( $dup_url ); ?>">
								<span class="dashicons dashicons-admin-page"></span>
								<?php esc_html_e( 'Duplicate', 'learnkit' ); ?>
							</a>
							<hr>
							<a href="<?php echo esc_url( $del_url ); ?>" class="lk-menu-danger lk-confirm-delete">
								<span class="dashicons dashicons-trash"></span>
								<?php esc_html_e( 'Trash', 'learnkit' ); ?>
							</a>
						</div>
					</div>
				</div>
			</td>
		</tr>
		<?php endforeach; else : ?>
		<tr class="lk-empty-table">
			<td colspan="7">
				<div class="lk-empty-state">
					<span class="dashicons dashicons-clipboard" style="font-size:48px;width:48px;height:48px;color:#d1d5db;"></span>
					<h3><?php esc_html_e( 'No Quizzes Found', 'learnkit' ); ?></h3>
					<p><?php esc_html_e( 'Create quizzes to assess your students\' knowledge.', 'learnkit' ); ?></p>
					<button type="button" class="lk-btn lk-btn-primary lk-btn-sm" id="lk-open-quiz-modal-empty">
						+ <?php esc_html_e( 'Add New Quiz', 'learnkit' ); ?>
					</button>
				</div>
			</td>
		</tr>
		<?php endif; ?>
		</tbody>
	</table>

	<div class="lk-table-footer">
		<span>
			<?php
			/* translators: 1: number shown, 2: total */
			echo esc_html( sprintf( __( 'Showing result %1$d out of %2$d', 'learnkit' ), count( $quizzes ), (int) $total ) );
			?>
		</span>
		<div class="lk-table-footer-right">
			<div class="lk-rows-per-page">
				<span><?php esc_html_e( 'Rows per page', 'learnkit' ); ?></span>
				<select onchange="location.href='<?php echo esc_url( \LearnKit\Admin\Screens::url( 'learnkit-quizzes', array_merge( $learnkit_filters, [ 'per_page' => '__PP__' ] ) ) ); ?>'.replace('__PP__',this.value)">
					<?php foreach ( [ 10, 25, 50, 100 ] as $pp ) : ?>
					<option value="<?php echo (int) $pp; ?>" <?php selected( $per_page, $pp ); ?>><?php echo (int) $pp; ?></option>
					<?php endforeach; ?>
				</select>
			</div>
			<?php if ( $num_pages > 1 ) : ?>
			<div class="lk-pagination">
				<?php if ( $paged > 1 ) : ?>
				<a href="<?php echo esc_url( $learnkit_page_url(1 ) ); ?>">&laquo;</a>
				<a href="<?php echo esc_url( $learnkit_page_url(max( 1, $paged - 1 ) ) ); ?>">&lsaquo;</a>
				<?php endif; ?>
				<?php for ( $i = max(1,$paged-2); $i <= min($num_pages,$paged+2); $i++ ) : ?>
				<a href="<?php echo esc_url( $learnkit_page_url($i ) ); ?>" class="<?php echo $i === $paged ? 'lk-page-active' : ''; ?>"><?php echo (int) $i; ?></a>
				<?php endfor; ?>
				<?php if ( $paged < $num_pages ) : ?>
				<a href="<?php echo esc_url( $learnkit_page_url(min( $num_pages, $paged + 1 ) ) ); ?>">&rsaquo;</a>
				<a href="<?php echo esc_url( $learnkit_page_url($num_pages ) ); ?>">&raquo;</a>
				<?php endif; ?>
			</div>
			<?php endif; ?>
		</div>
	</div>

</div><!-- .lk-main-card -->


<!-- ══════════════════════════ QUIZ WIZARD MODAL ═════════════════════════════ -->
<div id="lk-quiz-modal-overlay" class="lk-modal-overlay lk-quiz-modal-overlay" style="display:none;" role="dialog" aria-modal="true">
<div class="lk-lesson-modal lk-quiz-modal" id="lk-quiz-modal">

	<!-- Header -->
	<div class="lk-lesson-modal__header">
		<h2 class="lk-lesson-modal__title">
			<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="margin-right:6px;vertical-align:middle;opacity:.7"><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
			<?php esc_html_e( 'Quiz', 'learnkit' ); ?>
		</h2>
		<div class="lk-lesson-modal__header-actions">
			<button type="button" id="lk-quiz-modal-fullscreen" class="lk-modal-icon-btn" title="<?php esc_attr_e( 'Expand', 'learnkit' ); ?>">
				<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="15 3 21 3 21 9"/><polyline points="9 21 3 21 3 15"/><line x1="21" y1="3" x2="14" y2="10"/><line x1="3" y1="21" x2="10" y2="14"/></svg>
			</button>
			<button type="button" id="lk-quiz-modal-close" class="lk-modal-icon-btn lk-modal-close-btn" title="<?php esc_attr_e( 'Close', 'learnkit' ); ?>">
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
			<span class="lk-quiz-step__label"><?php esc_html_e( 'Quiz Info', 'learnkit' ); ?></span>
		</div>
		<div class="lk-quiz-step__line"></div>
		<div class="lk-quiz-step" data-step="2">
			<span class="lk-quiz-step__num">2</span>
			<span class="lk-quiz-step__label"><?php esc_html_e( 'Questions', 'learnkit' ); ?></span>
		</div>
		<div class="lk-quiz-step__line"></div>
		<div class="lk-quiz-step" data-step="3">
			<span class="lk-quiz-step__num">3</span>
			<span class="lk-quiz-step__label"><?php esc_html_e( 'Settings', 'learnkit' ); ?></span>
		</div>
	</div>

	<!-- Body -->
	<div class="lk-lesson-modal__body lk-quiz-modal__body">

		<!-- ── STEP 1: Quiz Info ──────────────────────────────────────────── -->
		<div class="lk-quiz-step-panel" id="lk-qstep-1">
			<div class="lk-quiz-step-inner">

				<div class="lk-modal-field">
					<label class="lk-modal-label" for="lk_quiz_title"><?php esc_html_e( 'Quiz Title', 'learnkit' ); ?></label>
					<input type="text" id="lk_quiz_title" class="lk-modal-input"
					       placeholder="<?php esc_attr_e( 'Add Quiz title here', 'learnkit' ); ?>" autocomplete="off">
				</div>

				<div class="lk-modal-field" id="lk-desc-wrap" style="display:none;">
					<div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:7px;">
						<label class="lk-modal-label" style="margin:0;" for="lk_quiz_description">
							<?php esc_html_e( 'Description (Optional)', 'learnkit' ); ?>
						</label>
						<button type="button" id="lk-hide-desc" style="background:none;border:none;cursor:pointer;color:#78829d;font-size:18px;line-height:1;padding:0;" title="Remove">&#10005;</button>
					</div>
					<textarea id="lk_quiz_description" class="lk-modal-input" rows="4"
					          placeholder="<?php esc_attr_e( 'Add Quiz summary here', 'learnkit' ); ?>"
					          style="resize:vertical;"></textarea>
				</div>

				<button type="button" id="lk-show-desc" class="lk-quiz-add-link">
					+ <?php esc_html_e( 'Add Description', 'learnkit' ); ?>
				</button>

			</div>
		</div>

		<!-- ── STEP 2: Questions ─────────────────────────────────────────── -->
		<div class="lk-quiz-step-panel" id="lk-qstep-2" style="display:none;">
			<div class="lk-quiz-questions-layout">

				<!-- Left: Question list -->
				<div class="lk-quiz-qlist-col">
					<div class="lk-quiz-qlist-header">
						<?php esc_html_e( 'Question List', 'learnkit' ); ?>
					</div>
					<div class="lk-quiz-qlist-body">
						<div class="lk-quiz-qlist-search">
							<span class="dashicons dashicons-search" style="color:#9ca3af;font-size:15px;width:15px;height:15px;"></span>
							<input type="search" id="lk-qlist-search" placeholder="<?php esc_attr_e( 'Search Questions', 'learnkit' ); ?>">
						</div>
						<div id="lk-qlist-items" class="lk-qlist-items">
							<div class="lk-qlist-empty" id="lk-qlist-empty">
								<div class="lk-qlist-empty-icon">
									<svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="#d1d5db" stroke-width="1.5"><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
								</div>
								<p style="font-size:13px;font-weight:600;color:#374151;margin:8px 0 4px;"><?php esc_html_e( 'Add your questions here', 'learnkit' ); ?></p>
								<p style="font-size:12px;color:#6b7280;margin:0;">
									<?php esc_html_e( "You haven't added any questions yet", 'learnkit' ); ?><br>
									<?php esc_html_e( 'Start by adding one!', 'learnkit' ); ?>
								</p>
								<button type="button" class="lk-btn lk-btn-primary lk-btn-sm" id="lk-add-first-question" style="margin-top:14px;">
									<?php esc_html_e( 'Add Questions +', 'learnkit' ); ?>
								</button>
							</div>
						</div>
					</div>
				</div>

				<!-- Right: Question editor -->
				<div class="lk-quiz-qeditor-col">
					<div class="lk-quiz-qlist-header">
						<?php esc_html_e( 'Question List', 'learnkit' ); ?>
					</div>
					<div class="lk-quiz-qeditor-body" id="lk-qeditor-body">

						<!-- Title + Image -->
						<div class="lk-quiz-qeditor-row lk-quiz-qeditor-row--2col">
							<div>
								<label class="lk-modal-label"><?php esc_html_e( 'Question Title', 'learnkit' ); ?></label>
								<input type="text" id="lk_question_title" class="lk-modal-input"
								       placeholder="<?php esc_attr_e( 'Add question title here', 'learnkit' ); ?>">
							</div>
							<div>
								<label class="lk-modal-label"><?php esc_html_e( 'Image', 'learnkit' ); ?></label>
								<button type="button" id="lk-upload-question-image" class="lk-btn lk-btn-outline lk-btn-sm" style="width:100%;">
									<span class="dashicons dashicons-upload" style="font-size:14px;width:14px;height:14px;vertical-align:middle;margin-right:4px;"></span>
									<?php esc_html_e( 'Upload Image', 'learnkit' ); ?>
								</button>
								<input type="hidden" id="lk_question_image_id" value="">
							</div>
						</div>

						<!-- Add Description / Explanations -->
						<div class="lk-quiz-qeditor-row" style="gap:16px;display:flex;">
							<button type="button" class="lk-quiz-add-link" id="lk-add-q-desc">
								+ <?php esc_html_e( 'Add Description', 'learnkit' ); ?>
							</button>
							<button type="button" class="lk-quiz-add-link" id="lk-add-q-expl">
								+ <?php esc_html_e( 'Add Explanations', 'learnkit' ); ?>
							</button>
						</div>
						<div id="lk-q-desc-wrap" class="lk-quiz-qeditor-row" style="display:none;">
							<label class="lk-modal-label"><?php esc_html_e( 'Description', 'learnkit' ); ?></label>
							<textarea id="lk_question_description" class="lk-modal-input" rows="2" style="resize:vertical;"></textarea>
						</div>
						<div id="lk-q-expl-wrap" class="lk-quiz-qeditor-row" style="display:none;">
							<label class="lk-modal-label"><?php esc_html_e( 'Explanation', 'learnkit' ); ?></label>
							<textarea id="lk_question_explanation" class="lk-modal-input" rows="2" style="resize:vertical;"></textarea>
						</div>

						<!-- Type + Points -->
						<div class="lk-quiz-qeditor-row lk-quiz-qeditor-row--2col">
							<div>
								<label class="lk-modal-label"><?php esc_html_e( 'Question Type', 'learnkit' ); ?></label>
								<select id="lk_question_type" class="lk-modal-select">
									<?php foreach ( $q_types as $val => $label ) : ?>
									<option value="<?php echo esc_attr( $val ); ?>"><?php echo esc_html( $label ); ?></option>
									<?php endforeach; ?>
								</select>
							</div>
							<div>
								<label class="lk-modal-label"><?php esc_html_e( 'Point(s)', 'learnkit' ); ?></label>
								<input type="number" id="lk_question_points" class="lk-modal-input" value="1" min="0" step="0.5">
							</div>
						</div>

						<!-- Dynamic answer area -->
						<div id="lk-answer-area"></div>

						<!-- Question Settings -->
						<div class="lk-modal-settings-section" style="margin-top:16px;">
							<h3 class="lk-modal-settings-title"><?php esc_html_e( 'Question settings', 'learnkit' ); ?></h3>

							<div class="lk-modal-setting-row">
								<div class="lk-modal-setting-info">
									<span class="lk-modal-setting-label"><?php esc_html_e( 'Answer required', 'learnkit' ); ?></span>
								</div>
								<label class="lk-toggle">
									<input type="checkbox" id="lk_q_required">
									<span class="lk-toggle__slider"></span>
								</label>
							</div>

							<div class="lk-modal-setting-row">
								<div class="lk-modal-setting-info">
									<span class="lk-modal-setting-label"><?php esc_html_e( 'Randomize Answer', 'learnkit' ); ?></span>
								</div>
								<label class="lk-toggle">
									<input type="checkbox" id="lk_q_randomize">
									<span class="lk-toggle__slider"></span>
								</label>
							</div>

							<div class="lk-modal-setting-row">
								<div class="lk-modal-setting-info">
									<span class="lk-modal-setting-label"><?php esc_html_e( 'Display points', 'learnkit' ); ?></span>
								</div>
								<label class="lk-toggle">
									<input type="checkbox" id="lk_q_display_points" checked>
									<span class="lk-toggle__slider"></span>
								</label>
							</div>

							<div class="lk-modal-setting-row lk-modal-setting-row--stacked">
								<div class="lk-modal-setting-info">
									<span class="lk-modal-setting-label"><?php esc_html_e( 'Negative Marking', 'learnkit' ); ?></span>
									<span class="lk-modal-setting-desc"><?php esc_html_e( 'Enter a value to deduct points for wrong quiz answers. Use 0 to avoid marking.', 'learnkit' ); ?></span>
								</div>
								<input type="number" id="lk_q_negative_marks" class="lk-modal-input" value="0" min="0" step="0.5" style="width:80px;text-align:center;">
							</div>
						</div>

					</div><!-- .lk-quiz-qeditor-body -->

					<!-- Editor footer -->
					<div class="lk-quiz-qeditor-footer">
						<button type="button" class="lk-btn lk-btn-ghost" id="lk-reset-question"><?php esc_html_e( 'Reset', 'learnkit' ); ?></button>
						<button type="button" class="lk-btn lk-btn-primary" id="lk-add-question"><?php esc_html_e( 'Add Question', 'learnkit' ); ?></button>
					</div>
				</div><!-- .lk-quiz-qeditor-col -->

			</div><!-- .lk-quiz-questions-layout -->
		</div><!-- #lk-qstep-2 -->

		<!-- ── STEP 3: Settings ──────────────────────────────────────────── -->
		<div class="lk-quiz-step-panel" id="lk-qstep-3" style="display:none;">
			<div class="lk-quiz-step-inner">

				<div class="lk-modal-setting-row">
					<div class="lk-modal-setting-info">
						<span class="lk-modal-setting-label"><?php esc_html_e( 'Hide question number', 'learnkit' ); ?></span>
						<span class="lk-modal-setting-desc"><?php esc_html_e( 'Show/hide question number during attempt.', 'learnkit' ); ?></span>
					</div>
					<label class="lk-toggle"><input type="checkbox" id="lk_s_hide_number"><span class="lk-toggle__slider"></span></label>
				</div>

				<div class="lk-modal-setting-row">
					<div class="lk-modal-setting-info">
						<span class="lk-modal-setting-label"><?php esc_html_e( 'Hide quiz time', 'learnkit' ); ?></span>
						<span class="lk-modal-setting-desc"><?php esc_html_e( 'Show/hide quiz time', 'learnkit' ); ?></span>
					</div>
					<label class="lk-toggle"><input type="checkbox" id="lk_s_hide_timer"><span class="lk-toggle__slider"></span></label>
				</div>

				<div class="lk-modal-setting-row">
					<div class="lk-modal-setting-info">
						<span class="lk-modal-setting-label"><?php esc_html_e( 'Time Limit', 'learnkit' ); ?></span>
						<span class="lk-modal-setting-desc"><?php esc_html_e( 'Time limit for this quiz. 0 means no time limit.', 'learnkit' ); ?></span>
					</div>
					<div style="display:flex;gap:8px;align-items:center;">
						<input type="number" id="lk_s_time_limit" class="lk-modal-input" value="0" min="0" style="width:80px;text-align:center;">
						<select id="lk_s_time_unit" class="lk-modal-select" style="width:120px;">
							<option value="minutes"><?php esc_html_e( 'Minutes', 'learnkit' ); ?></option>
							<option value="hours"><?php esc_html_e( 'Hours', 'learnkit' ); ?></option>
						</select>
					</div>
				</div>

				<div class="lk-modal-setting-row">
					<div class="lk-modal-setting-info">
						<span class="lk-modal-setting-label"><?php esc_html_e( 'Questions Order', 'learnkit' ); ?></span>
						<span class="lk-modal-setting-desc"><?php esc_html_e( 'Question order type', 'learnkit' ); ?></span>
					</div>
					<select id="lk_s_q_order" class="lk-modal-select" style="width:160px;">
						<option value="random"><?php esc_html_e( 'Random', 'learnkit' ); ?></option>
						<option value="sequential"><?php esc_html_e( 'Sequential', 'learnkit' ); ?></option>
					</select>
				</div>

				<div class="lk-modal-setting-row">
					<div class="lk-modal-setting-info">
						<span class="lk-modal-setting-label"><?php esc_html_e( 'Passing Grade (%)', 'learnkit' ); ?></span>
						<span class="lk-modal-setting-desc"><?php esc_html_e( 'Set the passing percentage for this quiz.', 'learnkit' ); ?></span>
					</div>
					<div style="display:flex;gap:0;align-items:stretch;">
						<input type="number" id="lk_s_pass_pct" class="lk-modal-input" value="80" min="0" max="100"
						       style="width:80px;text-align:center;border-radius:8px 0 0 8px;border-right:none;">
						<span style="display:flex;align-items:center;padding:0 12px;background:#f3f4f6;border:1px solid #e2e2ef;border-radius:0 8px 8px 0;font-size:13px;font-weight:600;color:#374151;">%</span>
					</div>
				</div>

				<div class="lk-modal-setting-row lk-modal-setting-row--stacked">
					<div class="lk-modal-setting-info">
						<span class="lk-modal-setting-label"><?php esc_html_e( 'Quiz Feedback Mode', 'learnkit' ); ?></span>
						<span class="lk-modal-setting-desc"><?php esc_html_e( '(Pick the quiz system\'s behaviour on choice based questions.)', 'learnkit' ); ?></span>
					</div>
					<div class="lk-quiz-feedback-modes">
						<label class="lk-quiz-feedback-option lk-quiz-feedback-option--selected" id="lk-mode-default">
							<input type="radio" name="lk_s_feedback_mode" value="default" checked style="display:none;">
							<span class="lk-quiz-feedback-radio"></span>
							<div>
								<strong><?php esc_html_e( 'Default', 'learnkit' ); ?></strong>
								<p><?php esc_html_e( 'Answers are shown after the quiz is finished', 'learnkit' ); ?></p>
							</div>
						</label>
						<label class="lk-quiz-feedback-option" id="lk-mode-retry">
							<input type="radio" name="lk_s_feedback_mode" value="retry" style="display:none;">
							<span class="lk-quiz-feedback-radio"></span>
							<div>
								<strong><?php esc_html_e( 'Retry Mode', 'learnkit' ); ?></strong>
								<p><?php esc_html_e( 'Unlimited attempts on each question.', 'learnkit' ); ?></p>
							</div>
						</label>
					</div>
				</div>

				<div class="lk-modal-setting-row">
					<div class="lk-modal-setting-info">
						<span class="lk-modal-setting-label"><?php esc_html_e( 'Max Questions allowed', 'learnkit' ); ?></span>
						<span class="lk-modal-setting-desc"><?php esc_html_e( 'Specify the number of questions you would like to display on the learning page. 0 for no limit.', 'learnkit' ); ?></span>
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
			<?php esc_html_e( 'Back', 'learnkit' ); ?>
		</button>
		<div id="lk-quiz-save-msg" class="lk-lesson-save-msg" style="display:none;"></div>
		<button type="button" class="lk-btn lk-btn-ghost" id="lk-quiz-cancel"><?php esc_html_e( 'Cancel', 'learnkit' ); ?></button>
		<button type="button" class="lk-btn lk-btn-primary" id="lk-quiz-next">
			<?php esc_html_e( 'Save & Continue', 'learnkit' ); ?>
		</button>
	</div>

</div><!-- .lk-quiz-modal -->
</div><!-- .lk-quiz-modal-overlay -->

</div><!-- .wrap -->

<?php
wp_enqueue_script( 'learnkit-quiz-list' );
wp_add_inline_script(
	'learnkit-quiz-list',
	'var learnkitQuizList = ' . wp_json_encode(
		[
			'quizModalNonce'          => wp_create_nonce( 'learnkit_quiz_modal' ),
			'ajaxUrl'                 => admin_url( 'admin-ajax.php' ),
			'qTypes'                  => $q_types,
			'quizzesDeleteUrl'        => admin_url( "admin.php?page=learnkit-quizzes&action=delete&quiz_id=" ),
			// The script appends the quiz ID; the page nonce comes before it.
			'quizzesManualGradingUrl' => \LearnKit\Admin\Screens::url( 'learnkit-quizzes', [ 'action' => 'manual-grading' ] ) . '&quiz_id=',
			'i18n'                    => [
				'finish'                           => __( 'Finish', 'learnkit' ),
				'saveContinue'                     => __( 'Save & Continue', 'learnkit' ),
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
				'useTheDashVariable'               => __( 'Use the {dash} variable in your question title to show the blanks. You can use multiple {dash} variables in one question.', 'learnkit' ),
				'answer'                           => __( 'Answer', 'learnkit' ),
				'eGAppleBanana'                    => __( 'e.g. Apple | Banana | Orange', 'learnkit' ),
				'oneAnswerPerDash'                 => __( 'One answer per {dash} variable. Separate multiple accepted answers with |.', 'learnkit' ),
				'saveAndUpdateAnswer'              => __( 'Save And Update Answer', 'learnkit' ),
				'answerSaved'                      => __( 'Answer saved!', 'learnkit' ),
				'addImageChoicesBelow'             => __( 'Add image choices below. Mark the correct one. Minimum 2 choices required.', 'learnkit' ),
				'enterAnswerText'                  => __( 'Enter answer text', 'learnkit' ),
				'theAnswersThatStudents'           => __( 'The answers that students enter should match with this text.', 'learnkit' ),
				'clickToUpload'                    => __( 'Click to upload', 'learnkit' ),
				'uploadImage'                      => __( 'Upload Image', 'learnkit' ),
				'fileSupportJpgJpeg'               => __( 'File Support: .jpg, .jpeg, .gif, .png.', 'learnkit' ),
				'recommendedSize700430'            => __( 'Recommended size: 700×430 pixels', 'learnkit' ),
				'upload'                           => __( 'Upload', 'learnkit' ),
				'displayFormatForAnswer'           => __( 'Display format for answer options', 'learnkit' ),
				'onlyText'                         => __( 'Only Text', 'learnkit' ),
				'onlyImage'                        => __( 'Only Image', 'learnkit' ),
				'textImageBoth'                    => __( 'Text & Image Both', 'learnkit' ),
				'selectImage'                      => __( 'Select Image', 'learnkit' ),
				'useImage'                         => __( 'Use Image', 'learnkit' ),
				'pleaseEnterAnAnswer'              => __( 'Please enter an answer title.', 'learnkit' ),
				'correct'                          => __( 'Correct', 'learnkit' ),
				'pleaseAddAtLeast'                 => __( 'Please add at least 2 answer options.', 'learnkit' ),
				'pleaseSelectTheCorrect'           => __( 'Please select the correct answer before saving.', 'learnkit' ),
				'pleaseFillInAll'                  => __( 'Please fill in all answer option texts.', 'learnkit' ),
				'pleaseSelectTheCorrectAnswerTrue' => __( 'Please select the correct answer (True or False).', 'learnkit' ),
				'pleaseEnterTheAnswer'             => __( 'Please enter the answer for this question.', 'learnkit' ),
				'pleaseAddAtLeast2Image'           => __( 'Please add at least 2 image choices using "Save And Update Answer".', 'learnkit' ),
				'pleaseMarkTheCorrect'             => __( 'Please mark the correct answer from the image choices.', 'learnkit' ),
				'addQuestion'                      => __( 'Add Question', 'learnkit' ),
				'errorSavingQuestion'              => __( 'Error saving question.', 'learnkit' ),
				'manualGrading'                    => __( 'Manual Grading', 'learnkit' ),
				'trash'                            => __( 'Trash', 'learnkit' ),
				'loading'                          => __( 'Loading…', 'learnkit' ),
				'errorLoadingQuiz'                 => __( 'Error loading quiz.', 'learnkit' ),
			],
		]
	) . ';',
	'before'
);
?>
