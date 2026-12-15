<?php

/**
 * Admin — Lesson List page.
 *
 * Shows all learnkit_lesson posts in a styled table.
 * "Add New Lesson" opens a slide-in modal with a rich-text editor.
 *
 * @package LearnKit
 */
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
global $wpdb;
// ── Query params ───────────────────────────────────────────────────────────────
$learnkit_args = \LearnKit\Admin\Screens::args( 'learnkit-lessons' );
$search = $learnkit_args['s'];
$status_filter = ( $learnkit_args['status'] ? $learnkit_args['status'] : 'any' );
$course_filter = (int) $learnkit_args['course_id'];
$paged = max( 1, (int) $learnkit_args['paged'] );
$per_page = (int) $learnkit_args['per_page'];
$per_page = ( in_array( $per_page, [
    10,
    25,
    50,
    100
], true ) ? $per_page : 10 );
// Current filters, carried into tab / pagination / per-page links.
$learnkit_filters = [
    's'         => $search,
    'status'    => ( 'any' === $status_filter ? '' : $status_filter ),
    'course_id' => $course_filter,
    'per_page'  => ( 10 === $per_page ? '' : $per_page ),
];
$learnkit_page_url = static function ( $n ) use($learnkit_filters) {
    return \LearnKit\Admin\Screens::url( 'learnkit-lessons', array_merge( $learnkit_filters, [
        'paged' => (int) $n,
    ] ) );
};
// ── WP_Query ───────────────────────────────────────────────────────────────────
$args = [
    'post_type'      => 'learnkit_lesson',
    'post_status'    => ( 'any' === $status_filter ? ['publish', 'draft', 'pending'] : [$status_filter] ),
    'posts_per_page' => $per_page,
    'paged'          => $paged,
    'orderby'        => 'date',
    'order'          => 'DESC',
];
if ( $search ) {
    $args['s'] = $search;
}
if ( !current_user_can( 'learnkit_manage_lms' ) ) {
    $args['author'] = get_current_user_id();
}
// Restrict to lessons in this course's curriculum when the filter is active.
if ( $course_filter ) {
    $in_lesson_ids = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT lesson_id FROM {$wpdb->prefix}learnkit_curriculum WHERE course_id = %d AND lesson_type NOT IN ( 'quiz', 'assignment' )", $course_filter ) );
    $args['post__in'] = ( !empty( $in_lesson_ids ) ? array_map( 'absint', $in_lesson_ids ) : [0] );
}
$query = new WP_Query($args);
$lessons = $query->posts;
$total = $query->found_posts;
$n_pages = $query->max_num_pages;
// Status counts
// Non-managers count their own lessons only (flag 1 + their user ID).
$learnkit_own = ( current_user_can( 'learnkit_manage_lms' ) ? [0, 0] : [1, get_current_user_id()] );
$tab_statuses = [
    'any'     => ['publish', 'draft', 'pending'],
    'publish' => ['publish'],
    'draft'   => ['draft'],
    'pending' => ['pending'],
    'trash'   => ['trash'],
];
$counts = [];
foreach ( $tab_statuses as $slug => $s_list ) {
    $counts[$slug] = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'learnkit_lesson' AND post_status IN (" . implode( ', ', array_fill( 0, count( $s_list ), '%s' ) ) . ') AND ( %d = 0 OR post_author = %d )', array_merge( $s_list, $learnkit_own ) ) );
}
// ── Course filter options: courses that have curriculum entries ─────────────────
$filter_courses = null;
if ( null === $filter_courses ) {
    $filter_courses = $wpdb->get_results( "SELECT DISTINCT c.course_id,\n\t\t        p.post_title AS course_title\n\t\t FROM {$wpdb->prefix}learnkit_curriculum c\n\t\t INNER JOIN {$wpdb->posts} p ON p.ID = c.course_id\n\t\t WHERE p.post_type = 'learnkit_course' AND p.post_status NOT IN ('trash','auto-draft')\n\t\t ORDER BY p.post_title ASC" );
}
// ── Per-page Course / Batch data for the current lesson rows ───────────────────
$lesson_course_map = [];
if ( $lessons ) {
    // One %d placeholder per lesson; all rows of a lesson come from one chunk.
    $curriculum_rows = [];
    foreach ( \LearnKit\Core\Sql::chunks( wp_list_pluck( $lessons, 'ID' ) ) as $learnkit_chunk ) {
        $curriculum_rows = array_merge( $curriculum_rows, (array) $wpdb->get_results( $wpdb->prepare( "SELECT c.lesson_id, c.course_id, p.post_title AS course_title\n\t\t\t\t FROM {$wpdb->prefix}learnkit_curriculum c\n\t\t\t\t INNER JOIN {$wpdb->posts} p ON p.ID = c.course_id\n\t\t\t\t WHERE c.lesson_id IN (" . implode( ', ', array_fill( 0, count( $learnkit_chunk ), '%d' ) ) . ") AND c.lesson_type NOT IN ( 'quiz', 'assignment' )\n\t\t\t\t ORDER BY c.lesson_id, c.id ASC", $learnkit_chunk ) ) );
    }
    // First course per lesson wins (a lesson can theoretically appear in multiple).
    $course_ids = [];
    foreach ( $curriculum_rows as $row ) {
        if ( !isset( $lesson_course_map[$row->lesson_id] ) ) {
            $lesson_course_map[$row->lesson_id] = [
                'course_id'    => (int) $row->course_id,
                'course_title' => $row->course_title,
            ];
            $course_ids[] = (int) $row->course_id;
        }
    }
}
// Status display map
$status_map = [
    'publish' => [
        'label' => __( 'Published', 'learnkit' ),
        'cls'   => 'lk-status-pill--published',
    ],
    'draft'   => [
        'label' => __( 'Draft', 'learnkit' ),
        'cls'   => 'lk-status-pill--draft',
    ],
    'pending' => [
        'label' => __( 'Pending', 'learnkit' ),
        'cls'   => 'lk-status-pill--pending',
    ],
    'trash'   => [
        'label' => __( 'Trash', 'learnkit' ),
        'cls'   => 'lk-status-pill--trash',
    ],
];
// Video source choices
$video_sources = [
    ''         => __( 'Select Video Source', 'learnkit' ),
    'youtube'  => __( 'YouTube', 'learnkit' ),
    'vimeo'    => __( 'Vimeo', 'learnkit' ),
    'bunnycdn' => __( 'BunnyCDN', 'learnkit' ),
    'self'     => __( 'Self Hosted', 'learnkit' ),
    'external' => __( 'External URL', 'learnkit' ),
    'embed'    => __( 'Embed / Iframe', 'learnkit' ),
];
?>
<div class="wrap learnkit-page">

<?php 
echo wp_kses_post( \LearnKit\Admin\Screens::notice( 'learnkit-lessons' ) );
if ( $learnkit_args['deleted'] ) {
    ?>
<div class="notice notice-success is-dismissible" style="margin:10px 0 0"><p><?php 
    esc_html_e( 'Lesson moved to trash.', 'learnkit' );
    ?></p></div>
<?php 
}
?>

<!-- ─────────────────────────────── MAIN CARD ─────────────────────────────── -->
<div class="lk-main-card">

	<!-- Card header -->
	<div class="lk-card-page-header">
		<div class="lk-card-page-header-main">
			<h1 class="lk-page-title"><?php 
esc_html_e( 'All Lessons', 'learnkit' );
?></h1>
			<div class="lk-page-actions">
				<button type="button" class="lk-btn lk-btn-primary" id="lk-open-add-lesson">
					+ <?php 
esc_html_e( 'Add New Lesson', 'learnkit' );
?>
				</button>
			</div>
		</div>
	</div>

	<!-- Toolbar: tabs + search + columns -->
	<div class="lk-card-toolbar">
		<nav class="lk-tabs">
			<?php 
$tab_labels = [
    'any'     => __( 'All', 'learnkit' ),
    'publish' => __( 'Publish', 'learnkit' ),
    'draft'   => __( 'Draft', 'learnkit' ),
    'pending' => __( 'Pending', 'learnkit' ),
    'trash'   => __( 'Trash', 'learnkit' ),
];
foreach ( $tab_labels as $slug => $label ) {
    $active = ( $status_filter === $slug ? 'active' : '' );
    $tab_args = [
        'status'    => ( 'any' === $slug ? '' : $slug ),
        'course_id' => $course_filter,
        'per_page'  => $learnkit_filters['per_page'],
    ];
    $url = \LearnKit\Admin\Screens::url( 'learnkit-lessons', $tab_args );
    ?>
			<a href="<?php 
    echo esc_url( $url );
    ?>" class="lk-tab-link <?php 
    echo esc_attr( $active );
    ?>">
				<?php 
    echo esc_html( $label );
    ?>
			</a>
			<?php 
}
?>
		</nav>
		<div class="lk-toolbar-right">
			<form method="get" action="<?php 
echo esc_url( admin_url( 'admin.php' ) );
?>" style="display:flex;gap:8px;align-items:center;">
				<?php 
echo wp_kses( \LearnKit\Admin\Screens::form_fields( 'learnkit-lessons' ), [
    'input' => [
        'type'  => [],
        'name'  => [],
        'value' => [],
    ],
] );
?>
				<input type="hidden" name="status" value="<?php 
echo esc_attr( $status_filter );
?>">
				<?php 
if ( $filter_courses ) {
    ?>
				<select name="course_id" class="lk-input lk-input-sm" style="min-width:160px;" onchange="this.form.submit()">
					<option value=""><?php 
    esc_html_e( 'All Courses', 'learnkit' );
    ?></option>
					<?php 
    // Instructors filter by the courses they manage only.
    foreach ( \LearnKit\Core\Access::scope_rows( (array) $filter_courses ) as $fc ) {
        $label = $fc->course_title;
        ?>
					<option value="<?php 
        echo (int) $fc->course_id;
        ?>" <?php 
        selected( $course_filter, $fc->course_id );
        ?>>
						<?php 
        echo esc_html( $label );
        ?>
					</option>
					<?php 
    }
    ?>
				</select>
				<?php 
}
?>
				<div class="lk-search-box">
					<span class="dashicons dashicons-search"></span>
					<input type="search" name="s" value="<?php 
echo esc_attr( $search );
?>"
					       placeholder="<?php 
esc_attr_e( 'Search Lesson', 'learnkit' );
?>">
				</div>
			</form>
			<button type="button" class="lk-columns-btn">
				<span class="dashicons dashicons-menu-alt3"></span>
				<?php 
esc_html_e( 'Columns', 'learnkit' );
?>
			</button>
		</div>
	</div>

	<!-- Bulk Action Bar – visible when ≥1 row is checked -->
	<div id="lk-bulk-bar" style="display:none;align-items:center;gap:10px;padding:10px 16px;border-bottom:1px solid var(--lk-border,#e5e7eb);background:var(--lk-blue-50,#eff6ff);">
		<span id="lk-bulk-count" style="font-size:13px;font-weight:500;color:var(--lk-text,#111827);min-width:130px;"></span>
		<select id="lk-bulk-action" class="lk-input lk-input-sm" style="min-width:165px;">
			<option value=""><?php 
esc_html_e( '— Bulk Action —', 'learnkit' );
?></option>
			<option value="add_to_course"><?php 
esc_html_e( 'Add to Course', 'learnkit' );
?></option>
			<option value="delete"><?php 
esc_html_e( 'Delete', 'learnkit' );
?></option>
		</select>
		<button type="button" id="lk-bulk-apply" class="lk-btn lk-btn-sm lk-btn-primary"><?php 
esc_html_e( 'Apply', 'learnkit' );
?></button>
		<button type="button" id="lk-bulk-deselect" class="lk-btn lk-btn-sm lk-btn-outline"><?php 
esc_html_e( 'Deselect All', 'learnkit' );
?></button>
	</div>

	<!-- Table -->
	<table class="lk-data-table" id="lk-lessons-table">
		<thead>
			<tr>
				<th><input type="checkbox" id="lk-select-all"></th>
				<th><?php 
esc_html_e( 'Title', 'learnkit' );
?></th>
				<th><?php 
esc_html_e( 'Date', 'learnkit' );
?></th>
				<th><?php 
esc_html_e( 'Author', 'learnkit' );
?></th>
				<th><?php 
$lk_course_col = __( 'Course', 'learnkit' );
echo esc_html( $lk_course_col );
?></th>
				<th><?php 
esc_html_e( 'Status', 'learnkit' );
?></th>
				<th><?php 
esc_html_e( 'Action', 'learnkit' );
?></th>
			</tr>
		</thead>
		<tbody id="lk-lessons-tbody">
		<?php 
if ( $lessons ) {
    foreach ( $lessons as $lesson ) {
        $author = get_userdata( $lesson->post_author );
        $del_url = wp_nonce_url( admin_url( 'admin.php?page=learnkit-lessons&action=delete&lesson_id=' . $lesson->ID ), 'learnkit_delete_lesson_' . $lesson->ID );
        $st = $status_map[$lesson->post_status] ?? [
            'label' => $lesson->post_status,
            'cls'   => 'lk-status-pill--draft',
        ];
        ?>
		<tr data-lesson-row="<?php 
        echo (int) $lesson->ID;
        ?>">
			<td><input type="checkbox" class="lk-row-check" value="<?php 
        echo (int) $lesson->ID;
        ?>"></td>
			<td class="lk-cell-title">
				<a href="#" class="lk-lesson-edit-btn" data-lesson-id="<?php 
        echo (int) $lesson->ID;
        ?>"><?php 
        echo esc_html( ( $lesson->post_title ?: __( '(no title)', 'learnkit' ) ) );
        ?></a>
				<div class="lk-cell-meta">
					<span>ID: <?php 
        echo (int) $lesson->ID;
        ?></span>
					<?php 
        if ( 'invalid' === \LearnKit\Modules\MediaEmbed::lesson_media_status( (int) $lesson->ID ) ) {
            ?>
					<span class="lk-media-badge lk-media-badge--invalid" title="<?php 
            echo esc_attr( \LearnKit\Modules\MediaEmbed::hint() );
            ?>" style="display:inline-block;margin-left:6px;padding:1px 7px;border-radius:9px;background:#fef3c7;color:#92400e;font-size:11px;font-weight:600;">
						<?php 
            esc_html_e( 'Media URL unsupported — not shown to students', 'learnkit' );
            ?>
					</span>
					<?php 
        }
        ?>
				</div>
			</td>
			<td style="color:var(--lk-text-muted,#6b7280);font-size:12px;">
				<?php 
        echo esc_html( get_the_date( 'M d, Y', $lesson ) );
        ?><br>
				<?php 
        echo esc_html( get_the_date( 'g:i A', $lesson ) );
        ?>
			</td>
			<td style="font-size:13px;"><?php 
        echo ( $author ? esc_html( $author->display_name ) : '—' );
        ?></td>
			<td style="font-size:13px;max-width:180px;">
				<?php 
        $lc = $lesson_course_map[$lesson->ID] ?? null;
        if ( $lc ) {
            $course_edit_url = \LearnKit\Admin\Screens::url( 'learnkit-courses', [
                'action'    => 'edit',
                'course_id' => $lc['course_id'],
            ] );
            ?>
				<a href="<?php 
            echo esc_url( $course_edit_url );
            ?>" style="font-weight:500;color:var(--lk-primary,#2563eb);text-decoration:none;" title="<?php 
            echo esc_attr( $lc['course_title'] );
            ?>">
					<?php 
            echo esc_html( wp_trim_words( $lc['course_title'], 6, '…' ) );
            ?>
				</a>
<?php 
            ?>
				<?php 
        } else {
            ?>
				<span style="color:var(--lk-text-muted,#6b7280);">—</span>
				<?php 
        }
        ?>
			</td>
			<td>
				<button class="lk-status-pill <?php 
        echo esc_attr( $st['cls'] );
        ?>" type="button">
					<?php 
        echo esc_html( $st['label'] );
        ?>
					<span class="lk-caret">&#9662;</span>
				</button>
			</td>
			<td>
				<div class="lk-action-cell">
					<button type="button" class="lk-action-icon-btn lk-lesson-edit-btn" data-lesson-id="<?php 
        echo (int) $lesson->ID;
        ?>" title="<?php 
        esc_attr_e( 'Edit', 'learnkit' );
        ?>">
						<span class="dashicons dashicons-edit"></span>
					</button>
					<div class="lk-dots-wrap">
						<button type="button" class="lk-dots-btn" aria-label="<?php 
        esc_attr_e( 'More actions', 'learnkit' );
        ?>">•••</button>
						<div class="lk-dots-menu">
							<a href="#" class="lk-lesson-edit-btn" data-lesson-id="<?php 
        echo (int) $lesson->ID;
        ?>">
								<span class="dashicons dashicons-edit"></span>
								<?php 
        esc_html_e( 'Edit', 'learnkit' );
        ?>
							</a>
							<a href="<?php 
        echo esc_url( get_permalink( $lesson->ID ) );
        ?>" target="_blank">
								<span class="dashicons dashicons-external"></span>
								<?php 
        esc_html_e( 'View', 'learnkit' );
        ?>
							</a>
							<hr>
							<a href="<?php 
        echo esc_url( $del_url );
        ?>" class="lk-menu-danger lk-confirm-delete">
								<span class="dashicons dashicons-trash"></span>
								<?php 
        esc_html_e( 'Trash', 'learnkit' );
        ?>
							</a>
						</div>
					</div>
				</div>
			</td>
		</tr>
		<?php 
    }
} else {
    ?>
		<tr class="lk-empty-table">
			<td colspan="7">
				<div class="lk-empty-state">
					<span class="dashicons dashicons-welcome-learn-more" style="font-size:48px;width:48px;height:48px;color:#d1d5db;"></span>
					<h3><?php 
    esc_html_e( 'No Lessons Found', 'learnkit' );
    ?></h3>
					<p><?php 
    esc_html_e( 'Create your first lesson to get started.', 'learnkit' );
    ?></p>
					<button type="button" class="lk-btn lk-btn-primary lk-btn-sm" id="lk-open-add-lesson-empty">
						+ <?php 
    esc_html_e( 'Add New Lesson', 'learnkit' );
    ?>
					</button>
				</div>
			</td>
		</tr>
		<?php 
}
?>
		</tbody>
	</table>

	<!-- Table footer -->
	<div class="lk-table-footer">
		<span>
			<?php 
printf( 
    /* translators: 1: number shown, 2: total */
    esc_html__( 'Showing result %1$d out of %2$d', 'learnkit' ),
    count( $lessons ),
    (int) $total
 );
?>
		</span>
		<div class="lk-table-footer-right">
			<div class="lk-rows-per-page">
				<span><?php 
esc_html_e( 'Rows per page', 'learnkit' );
?></span>
				<select id="lk-per-page" onchange="location.href='<?php 
echo esc_url( \LearnKit\Admin\Screens::url( 'learnkit-lessons', array_merge( $learnkit_filters, [
    'per_page' => '__PP__',
] ) ) );
?>'.replace('__PP__',this.value)">
					<?php 
foreach ( [
    10,
    25,
    50,
    100
] as $pp ) {
    ?>
					<option value="<?php 
    echo (int) $pp;
    ?>" <?php 
    selected( $per_page, $pp );
    ?>><?php 
    echo (int) $pp;
    ?></option>
					<?php 
}
?>
				</select>
			</div>
			<?php 
if ( $n_pages > 1 ) {
    ?>
			<div class="lk-pagination">
				<?php 
    if ( $paged > 1 ) {
        ?>
				<a href="<?php 
        echo esc_url( $learnkit_page_url( 1 ) );
        ?>">&laquo;</a>
				<a href="<?php 
        echo esc_url( $learnkit_page_url( max( 1, $paged - 1 ) ) );
        ?>">&lsaquo;</a>
				<?php 
    }
    ?>
				<?php 
    $start = max( 1, $paged - 2 );
    $end = min( $n_pages, $paged + 2 );
    if ( $start > 1 ) {
        echo '<span class="lk-page-dots">...</span>';
    }
    for ($i = $start; $i <= $end; $i++) {
        $cls = ( $i === $paged ? 'lk-page-active' : '' );
        ?>
				<a href="<?php 
        echo esc_url( $learnkit_page_url( $i ) );
        ?>" class="<?php 
        echo esc_attr( $cls );
        ?>"><?php 
        echo (int) $i;
        ?></a>
				<?php 
    }
    if ( $end < $n_pages ) {
        echo '<span class="lk-page-dots">...</span>';
    }
    ?>
				<?php 
    if ( $paged < $n_pages ) {
        ?>
				<a href="<?php 
        echo esc_url( $learnkit_page_url( min( $n_pages, $paged + 1 ) ) );
        ?>">&rsaquo;</a>
				<a href="<?php 
        echo esc_url( $learnkit_page_url( $n_pages ) );
        ?>">&raquo;</a>
				<?php 
    }
    ?>
			</div>
			<?php 
}
?>
		</div>
	</div>

</div><!-- .lk-main-card -->


<!-- ═══════════════════════════ ADD LESSON MODAL ═════════════════════════════ -->
<div id="lk-lesson-modal-overlay" class="lk-modal-overlay" style="display:none;" role="dialog" aria-modal="true" aria-labelledby="lk-modal-title">
	<div class="lk-lesson-modal" id="lk-lesson-modal">

		<!-- Modal header -->
		<div class="lk-lesson-modal__header">
			<h2 class="lk-lesson-modal__title" id="lk-modal-title">
				<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="margin-right:6px;vertical-align:middle;opacity:.7"><path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"/><path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"/></svg>
				<?php 
esc_html_e( 'Lesson', 'learnkit' );
?>
			</h2>
			<div class="lk-lesson-modal__header-actions">
				<button type="button" id="lk-modal-fullscreen" class="lk-modal-icon-btn" title="<?php 
esc_attr_e( 'Expand', 'learnkit' );
?>">
					<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="15 3 21 3 21 9"/><polyline points="9 21 3 21 3 15"/><line x1="21" y1="3" x2="14" y2="10"/><line x1="3" y1="21" x2="10" y2="14"/></svg>
				</button>
				<button type="button" id="lk-modal-close" class="lk-modal-icon-btn lk-modal-close-btn" title="<?php 
esc_attr_e( 'Close', 'learnkit' );
?>">
					<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
				</button>
			</div>
		</div>

		<!-- Modal body (scrollable) -->
		<div class="lk-lesson-modal__body">
			<form id="lk-add-lesson-form" novalidate>
				<?php 
wp_nonce_field( 'learnkit_save_lesson', 'learnkit_lesson_nonce' );
?>
				<input type="hidden" id="lk_lesson_id" name="lesson_id" value="0">

				<!-- Lesson Title -->
				<div class="lk-modal-field">
					<label class="lk-modal-label" for="lk_lesson_title">
						<?php 
esc_html_e( 'Lesson Title', 'learnkit' );
?>
					</label>
					<input type="text" id="lk_lesson_title" name="title"
					       class="lk-modal-input"
					       placeholder="<?php 
esc_attr_e( 'Add lesson title here', 'learnkit' );
?>"
					       required autocomplete="off">
				</div>

				<!-- Lesson Slug -->
				<div class="lk-modal-field">
					<label class="lk-modal-label" for="lk_lesson_slug">
						<?php 
esc_html_e( 'Lesson Slug', 'learnkit' );
?>
					</label>
					<input type="text" id="lk_lesson_slug" name="slug"
					       class="lk-modal-input"
					       placeholder="<?php 
esc_attr_e( 'lesson-slug', 'learnkit' );
?>"
					       autocomplete="off">
				</div>

				<!-- Lesson Content -->
				<div class="lk-modal-field">
					<label class="lk-modal-label"><?php 
esc_html_e( 'Lesson Content', 'learnkit' );
?></label>
					<div class="lk-editor-wrap" id="lk-editor-container">
						<!-- Custom toolbar -->
						<div class="lk-editor-toolbar">
							<div class="lk-editor-toolbar-group">
								<select class="lk-editor-select" data-cmd="fontName" title="<?php 
esc_attr_e( 'Font Family', 'learnkit' );
?>">
									<option value="">Sans Serif</option>
									<option value="Arial, sans-serif">Arial</option>
									<option value="Georgia, serif">Georgia</option>
									<option value="'Courier New', monospace">Courier New</option>
									<option value="Verdana, sans-serif">Verdana</option>
								</select>
								<select class="lk-editor-select" data-cmd="formatBlock" title="<?php 
esc_attr_e( 'Format', 'learnkit' );
?>">
									<option value="p">Normal</option>
									<option value="h1">Heading 1</option>
									<option value="h2">Heading 2</option>
									<option value="h3">Heading 3</option>
									<option value="h4">Heading 4</option>
									<option value="pre">Preformatted</option>
								</select>
							</div>
							<div class="lk-editor-toolbar-group">
								<button type="button" class="lk-editor-btn" data-cmd="bold"          title="Bold"><b>B</b></button>
								<button type="button" class="lk-editor-btn" data-cmd="italic"        title="Italic"><i>I</i></button>
								<button type="button" class="lk-editor-btn" data-cmd="underline"     title="Underline"><u>U</u></button>
								<button type="button" class="lk-editor-btn" data-cmd="strikeThrough" title="Strikethrough"><s>S</s></button>
								<button type="button" class="lk-editor-btn lk-editor-btn--code" data-cmd="formatBlock" data-val="pre" title="Code">&lt;/&gt;</button>
							</div>
							<div class="lk-editor-toolbar-group">
								<button type="button" class="lk-editor-btn" data-cmd="foreColor"     title="Text Color" id="lk-btn-forecolor">
									<span style="font-weight:700;font-size:13px;">A</span>
									<input type="color" id="lk-forecolor-pick" style="width:0;height:0;opacity:0;position:absolute;" value="#000000">
								</button>
								<button type="button" class="lk-editor-btn" data-cmd="hiliteColor"  title="Highlight" id="lk-btn-hilite">
									<span style="background:#ff0;padding:0 2px;font-size:11px;font-weight:700;">A</span>
									<input type="color" id="lk-hilite-pick" style="width:0;height:0;opacity:0;position:absolute;" value="#ffff00">
								</button>
							</div>
							<div class="lk-editor-toolbar-group">
								<button type="button" class="lk-editor-btn" data-cmd="insertUnorderedList" title="Bullet List">&#8226;&#8212;</button>
								<button type="button" class="lk-editor-btn" data-cmd="insertOrderedList"   title="Numbered List">1.</button>
								<button type="button" class="lk-editor-btn" data-cmd="indent"              title="Indent">&#8677;</button>
								<button type="button" class="lk-editor-btn" data-cmd="justifyLeft"         title="Align Left">&#8676;</button>
								<button type="button" class="lk-editor-btn" data-cmd="justifyCenter"       title="Align Center">&#8195;</button>
								<button type="button" class="lk-editor-btn" data-cmd="justifyRight"        title="Align Right">&#8677;</button>
							</div>
							<div class="lk-editor-toolbar-group">
								<button type="button" class="lk-editor-btn" data-cmd="subscript"   title="Subscript">X<sub>2</sub></button>
								<button type="button" class="lk-editor-btn" data-cmd="superscript" title="Superscript">X<sup>2</sup></button>
							</div>
							<div class="lk-editor-toolbar-group">
								<button type="button" class="lk-editor-btn lk-editor-btn--special" id="lk-insert-link"   title="Link">&#128279;</button>
								<button type="button" class="lk-editor-btn lk-editor-btn--special" id="lk-insert-image"  title="Image">&#128247;</button>
								<button type="button" class="lk-editor-btn lk-editor-btn--special" id="lk-insert-table"  title="Table">&#9781;</button>
							</div>
							<div class="lk-editor-toolbar-group">
								<button type="button" class="lk-editor-btn lk-editor-btn--label lk-editor-btn--pdf"   id="lk-insert-pdf"   title="Insert PDF">PDF</button>
								<button type="button" class="lk-editor-btn lk-editor-btn--label lk-editor-btn--audio" id="lk-insert-audio" title="Insert Audio">AUDIO</button>
								<button type="button" class="lk-editor-btn lk-editor-btn--label lk-editor-btn--html"  id="lk-toggle-html"  title="HTML Source">HTML &lt;&gt;</button>
							</div>
						</div>
						<!-- Editable area -->
						<div class="lk-editor-area" id="lk_lesson_content_editor" contenteditable="true" aria-multiline="true"
						     aria-label="<?php 
esc_attr_e( 'Lesson content', 'learnkit' );
?>"></div>
						<!-- Raw HTML fallback textarea (shown when HTML toggle is active) -->
						<textarea id="lk_lesson_content_html" class="lk-editor-html-source" style="display:none;"
						          placeholder="<?php 
esc_attr_e( 'Enter raw HTML…', 'learnkit' );
?>"></textarea>
						<!-- Hidden input carries the value -->
						<input type="hidden" id="lk_lesson_content" name="content">
					</div>
				</div>

				<!-- Feature Image -->
				<div class="lk-modal-field">
					<label class="lk-modal-label"><?php 
esc_html_e( 'Feature Image', 'learnkit' );
?></label>
					<div class="lk-upload-zone" id="lk-feature-image-zone">
						<div class="lk-upload-zone__preview" id="lk-feature-preview" style="display:none;">
							<img id="lk-feature-img" src="" alt="" style="max-height:80px;border-radius:6px;">
							<button type="button" class="lk-upload-zone__remove" id="lk-remove-feature-image" title="<?php 
esc_attr_e( 'Remove', 'learnkit' );
?>">&#10005;</button>
						</div>
						<div class="lk-upload-zone__placeholder" id="lk-feature-placeholder">
							<span class="lk-upload-zone__icon">
								<svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="#9ca3af" stroke-width="1.5"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg>
							</span>
							<button type="button" class="lk-btn lk-btn-outline lk-btn-sm" id="lk-upload-feature-btn">
								<span class="dashicons dashicons-upload" style="font-size:14px;width:14px;height:14px;margin-right:4px;vertical-align:middle;"></span>
								<?php 
esc_html_e( 'Upload Image', 'learnkit' );
?>
							</button>
							<p class="lk-upload-zone__hint">
								<?php 
esc_html_e( 'File Support: .jpg, .jpeg, .gif, or .png', 'learnkit' );
?><br>
								<?php 
esc_html_e( 'Recommended size: 700×430 pixels', 'learnkit' );
?>
							</p>
						</div>
						<input type="hidden" id="lk_feature_image_id" name="feature_image_id" value="0">
					</div>
				</div>

				<!-- Lesson Settings -->
				<div class="lk-modal-settings-section">
					<h3 class="lk-modal-settings-title"><?php 
esc_html_e( 'Lesson Settings', 'learnkit' );
?></h3>

					<!-- Preview Lesson toggle -->
					<div class="lk-modal-setting-row">
						<div class="lk-modal-setting-info">
							<span class="lk-modal-setting-label"><?php 
esc_html_e( 'Preview Lesson', 'learnkit' );
?></span>
							<span class="lk-modal-setting-desc"><?php 
esc_html_e( 'If the preview lesson is marked on, then students can view course content without enrolling in the course.', 'learnkit' );
?></span>
						</div>
						<label class="lk-toggle" for="lk_preview_lesson">
							<input type="checkbox" id="lk_preview_lesson" name="preview_lesson" value="1">
							<span class="lk-toggle__slider"></span>
						</label>
					</div>

					<!-- Video Source -->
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
							<select name="video_source" id="lk_video_source" class="lk-modal-select">
								<?php 
foreach ( $video_sources as $val => $label ) {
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
						<div id="lk-video-url-wrap" style="display:none;flex:1;flex-direction:column;gap:6px;justify-content:flex-end;">
							<span class="lk-modal-setting-label"><?php 
esc_html_e( 'Video URL', 'learnkit' );
?></span>
							<span class="lk-modal-setting-desc"><?php 
esc_html_e( 'Your video link', 'learnkit' );
?></span>
							<input type="text" name="video_url" id="lk_video_url" class="lk-modal-input"
							       style="width:100%;box-sizing:border-box;"
							       placeholder="<?php 
esc_attr_e( 'Paste video URL here…', 'learnkit' );
?>">
							<p class="lk-media-hint" style="margin:4px 0 0;font-size:11px;color:#6b7280;"><?php 
echo esc_html( \LearnKit\Modules\MediaEmbed::hint() );
?></p>
							<p class="lk-field-error" id="lk_video_url_error" role="alert" style="display:none;margin:4px 0 0;font-size:12px;color:#b91c1c;"></p>
						</div>
					</div>

					<!-- Video Playback Time -->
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
							<div class="lk-duration-unit">
								<input type="number" name="duration_h" id="lk_duration_h" class="lk-modal-input lk-duration-input" value="0" min="0" max="99">
								<span class="lk-duration-label"><?php 
esc_html_e( 'Hrs', 'learnkit' );
?></span>
							</div>
							<div class="lk-duration-unit">
								<input type="number" name="duration_m" id="lk_duration_m" class="lk-modal-input lk-duration-input" value="0" min="0" max="59">
								<span class="lk-duration-label"><?php 
esc_html_e( 'Min', 'learnkit' );
?></span>
							</div>
							<div class="lk-duration-unit">
								<input type="number" name="duration_s" id="lk_duration_s" class="lk-modal-input lk-duration-input" value="0" min="0" max="59">
								<span class="lk-duration-label"><?php 
esc_html_e( 'Sec', 'learnkit' );
?></span>
							</div>
						</div>
					</div>

<?php 
?>

				</div><!-- .lk-modal-settings-section -->
			</form>
		</div><!-- .lk-lesson-modal__body -->

		<!-- Modal footer -->
		<div class="lk-lesson-modal__footer">
			<div id="lk-lesson-save-msg" class="lk-lesson-save-msg" style="display:none;"></div>
			<button type="button" class="lk-btn lk-btn-ghost" id="lk-modal-cancel">
				<?php 
esc_html_e( 'Cancel', 'learnkit' );
?>
			</button>
			<button type="button" class="lk-btn lk-btn-primary" id="lk-modal-save">
				<?php 
esc_html_e( 'Add Lesson', 'learnkit' );
?>
			</button>
		</div>

	</div><!-- .lk-lesson-modal -->
</div><!-- .lk-modal-overlay -->


<!-- ════════════════════════ ADD-TO-COURSE MODAL ════════════════════════════ -->
<div id="lk-atc-overlay" class="lk-modal-overlay" style="display:none;" role="dialog" aria-modal="true" aria-labelledby="lk-atc-title">
	<div class="lk-lesson-modal" id="lk-atc-modal" style="max-width:480px;max-height:80vh;display:flex;flex-direction:column;">

		<div class="lk-lesson-modal__header">
			<h2 class="lk-lesson-modal__title" id="lk-atc-title">
				<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="margin-right:6px;vertical-align:middle;opacity:.7"><path d="M22 10v6M2 10l10-5 10 5-10 5z"/><path d="M6 12v5c3 3 9 3 12 0v-5"/></svg>
				<?php 
esc_html_e( 'Add to Course', 'learnkit' );
?>
			</h2>
			<div class="lk-lesson-modal__header-actions">
				<button type="button" id="lk-atc-close" class="lk-modal-icon-btn lk-modal-close-btn" title="<?php 
esc_attr_e( 'Close', 'learnkit' );
?>">
					<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
				</button>
			</div>
		</div>

		<div class="lk-lesson-modal__body" style="padding:20px;overflow-y:auto;flex:1;">
			<p style="margin:0 0 14px;font-size:13px;color:var(--lk-text-muted,#6b7280);">
				<?php 
esc_html_e( 'Adding', 'learnkit' );
?> <strong id="lk-atc-count">0</strong> <?php 
esc_html_e( 'lesson(s) to the selected course.', 'learnkit' );
?>
			</p>

			<div class="lk-search-box" style="margin-bottom:10px;">
				<span class="dashicons dashicons-search"></span>
				<input type="search" id="lk-atc-search" placeholder="<?php 
esc_attr_e( 'Search courses…', 'learnkit' );
?>">
			</div>

			<div id="lk-atc-list" style="max-height:260px;overflow-y:auto;border:1px solid var(--lk-border,#e5e7eb);border-radius:6px;">
				<p id="lk-atc-loading" style="padding:16px;text-align:center;margin:0;font-size:13px;color:var(--lk-text-muted,#6b7280);">
					<?php 
esc_html_e( 'Loading courses…', 'learnkit' );
?>
				</p>
			</div>

			<p id="lk-atc-error" style="display:none;margin:10px 0 0;padding:8px 12px;background:#fef2f2;border-radius:4px;color:#b91c1c;font-size:13px;"></p>
		</div>

		<div class="lk-lesson-modal__footer">
			<div></div>
			<div style="display:flex;gap:8px;">
				<button type="button" id="lk-atc-cancel" class="lk-btn lk-btn-ghost"><?php 
esc_html_e( 'Cancel', 'learnkit' );
?></button>
				<button type="button" id="lk-atc-confirm" class="lk-btn lk-btn-primary" disabled><?php 
esc_html_e( 'Add to Course', 'learnkit' );
?></button>
			</div>
		</div>

	</div>
</div><!-- #lk-atc-overlay -->


</div><!-- .wrap -->

<?php 
wp_enqueue_script( 'learnkit-lesson-list' );
wp_add_inline_script( 'learnkit-lesson-list', 'var learnkitLessonList = ' . wp_json_encode( [
    'ajaxUrl'         => admin_url( 'admin-ajax.php' ),
    'lessonBulkNonce' => wp_create_nonce( 'learnkit_lesson_bulk' ),
    'i18n'            => [
        'addLesson'                 => __( 'Add Lesson', 'learnkit' ),
        'addNewLesson'              => __( 'Add New Lesson', 'learnkit' ),
        'collapse'                  => __( 'Collapse', 'learnkit' ),
        'expand'                    => __( 'Expand', 'learnkit' ),
        'pasteYoutubeUrl'           => __( 'Paste YouTube URL…', 'learnkit' ),
        'pasteVimeoUrl'             => __( 'Paste Vimeo URL…', 'learnkit' ),
        'pasteBunnycdnUrl'          => __( 'Paste BunnyCDN URL…', 'learnkit' ),
        'pasteSelfHostedVideo'      => __( 'Paste self-hosted video URL…', 'learnkit' ),
        'pasteExternalUrl'          => __( 'Paste external URL…', 'learnkit' ),
        'pasteEmbedIframeCode'      => __( 'Paste embed/iframe code…', 'learnkit' ),
        'pasteVideoUrl'             => __( 'Paste video URL…', 'learnkit' ),
        'enterUrl'                  => __( 'Enter URL:', 'learnkit' ),
        'insertImage'               => __( 'Insert Image', 'learnkit' ),
        'insert'                    => __( 'Insert', 'learnkit' ),
        'selectPdf'                 => __( 'Select PDF', 'learnkit' ),
        'selectAudio'               => __( 'Select Audio', 'learnkit' ),
        'selectFeatureImage'        => __( 'Select Feature Image', 'learnkit' ),
        'useAsFeatureImage'         => __( 'Use as Feature Image', 'learnkit' ),
        'loading'                   => __( 'Loading…', 'learnkit' ),
        'failedToLoadLesson'        => __( 'Failed to load lesson.', 'learnkit' ),
        'editLesson'                => __( 'Edit Lesson', 'learnkit' ),
        'updateLesson'              => __( 'Update Lesson', 'learnkit' ),
        'requestFailed'             => __( 'Request failed.', 'learnkit' ),
        'saving'                    => __( 'Saving…', 'learnkit' ),
        'lessonUpdatedSuccessfully' => __( 'Lesson updated successfully!', 'learnkit' ),
        'lessonAddedSuccessfully'   => __( 'Lesson added successfully!', 'learnkit' ),
        'somethingWentWrong'        => __( 'Something went wrong.', 'learnkit' ),
        'requestFailedPleaseTry'    => __( 'Request failed. Please try again.', 'learnkit' ),
        'published'                 => __( 'Published', 'learnkit' ),
        'draft'                     => __( 'Draft', 'learnkit' ),
        'lessonSelected'            => __( 'lesson selected', 'learnkit' ),
        'lessonsSelected'           => __( 'lessons selected', 'learnkit' ),
        'pleaseSelectABulk'         => __( 'Please select a bulk action.', 'learnkit' ),
        'pleaseSelectAtLeast'       => __( 'Please select at least one lesson.', 'learnkit' ),
        'moveToTrash'               => __( 'Move to trash?', 'learnkit' ),
        'theSelectedLessonS'        => __( 'The selected lesson(s) will be moved to trash.', 'learnkit' ),
        'moveToTrash2'              => __( 'Move to trash', 'learnkit' ),
        'deleting'                  => __( 'Deleting…', 'learnkit' ),
        'apply'                     => __( 'Apply', 'learnkit' ),
        'lessonSMovedTo'            => __( 'lesson(s) moved to trash.', 'learnkit' ),
        'deleteFailed'              => __( 'Delete failed.', 'learnkit' ),
        'loadingCourses'            => __( 'Loading courses…', 'learnkit' ),
        'couldNotLoadCourses'       => __( 'Could not load courses.', 'learnkit' ),
        'noCoursesFound'            => __( 'No courses found.', 'learnkit' ),
        'pleaseSelectACourse'       => __( 'Please select a course.', 'learnkit' ),
        'adding'                    => __( 'Adding…', 'learnkit' ),
        'addToCourse'               => __( 'Add to Course', 'learnkit' ),
        'lessonSAddedTo'            => __( 'lesson(s) added to the course curriculum.', 'learnkit' ),
        'failedToAddLessons'        => __( 'Failed to add lessons to course.', 'learnkit' ),
    ],
] ) . ';', 'before' );