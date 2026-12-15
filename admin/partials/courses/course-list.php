<?php
/**
 * Admin — Course List page (Academy LMS Pro style).
 *
 * @package LearnKit
 */

if ( ! defined( 'ABSPATH' ) ) exit;


// ── Query params ──────────────────────────────────────────────────────────
$learnkit_args  = \LearnKit\Admin\Screens::args( 'learnkit-courses' );
$search         = $learnkit_args['s'];
$status_filter  = $learnkit_args['status'] ? $learnkit_args['status'] : 'any';
$paged          = max( 1, (int) $learnkit_args['paged'] );
$per_page       = (int) $learnkit_args['per_page'];
$per_page       = in_array( $per_page, [ 10, 25, 50, 100 ], true ) ? $per_page : 10;

// Current filters, carried into tab / pagination / per-page links.
$learnkit_filters = [
	's'        => $search,
	'status'   => 'any' === $status_filter ? '' : $status_filter,
	'per_page' => 10 === $per_page ? '' : $per_page,
];
$learnkit_page_url = static function ( $n ) use ( $learnkit_filters ) {
	return \LearnKit\Admin\Screens::url( 'learnkit-courses', array_merge( $learnkit_filters, [ 'paged' => (int) $n ] ) );
};

// ── WP_Query ──────────────────────────────────────────────────────────────
$args = [
	'post_type'      => 'learnkit_course',
	'post_status'    => ( 'any' === $status_filter ) ? [ 'publish', 'draft', 'pending', 'private' ] : [ $status_filter ],
	'posts_per_page' => $per_page,
	'paged'          => $paged,
	'orderby'        => 'date',
	'order'          => 'DESC',
];
if ( $search )                                    { $args['s'] = $search; }
if ( ! current_user_can( 'learnkit_manage_lms' ) ){ $args['author'] = get_current_user_id(); }

$query     = new WP_Query( $args );
$courses   = $query->posts;
$total     = $query->found_posts;
$num_pages = $query->max_num_pages;

// Status counts
global $wpdb;
// Non-managers count their own courses only (flag 1 + their user ID).
$learnkit_own = current_user_can( 'learnkit_manage_lms' ) ? [ 0, 0 ] : [ 1, get_current_user_id() ];
$statuses = [ 'any' => [ 'publish', 'draft', 'pending', 'private' ], 'publish' => [ 'publish' ], 'draft' => [ 'draft' ], 'pending' => [ 'pending' ], 'private' => [ 'private' ], 'trash' => [ 'trash' ] ];
$counts = [];
foreach ( $statuses as $slug => $s_list ) {
	$counts[ $slug ] = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'learnkit_course' AND post_status IN (" . implode( ', ', array_fill( 0, count( $s_list ), '%s' ) ) . ') AND ( %d = 0 OR post_author = %d )', array_merge( $s_list, $learnkit_own ) ) );
}
?>
<div class="wrap learnkit-page">

	<?php echo wp_kses_post( \LearnKit\Admin\Screens::notice( 'learnkit-courses' ) ); ?>
	<?php if ( $learnkit_args['deleted'] ) : ?>
	<div class="lk-flash-notice lk-flash-notice--success" role="alert">
		<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>
		<span><?php esc_html_e( 'Course moved to trash.', 'learnkit' ); ?></span>
		<button type="button" class="lk-flash-notice__close" aria-label="<?php esc_attr_e( 'Dismiss', 'learnkit' ); ?>">
			<svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
		</button>
	</div>
	<?php endif; ?>
	<?php if ( $learnkit_args['duplicated'] ) : ?>
	<div class="lk-flash-notice lk-flash-notice--success" role="alert">
		<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>
		<span><?php esc_html_e( 'Course duplicated successfully as draft.', 'learnkit' ); ?></span>
		<button type="button" class="lk-flash-notice__close" aria-label="<?php esc_attr_e( 'Dismiss', 'learnkit' ); ?>">
			<svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
		</button>
	</div>
	<?php endif; ?>

	<!-- Main card -->
	<div class="lk-main-card">

		<!-- Card page header (breadcrumb + title + actions) -->
		<div class="lk-card-page-header">
			<div class="lk-card-page-header-main">
				<h1 class="lk-page-title"><?php esc_html_e( 'Courses', 'learnkit' ); ?></h1>
				<div class="lk-page-actions">
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=learnkit-course-new' ) ); ?>" class="lk-btn lk-btn-primary">
						+ <?php esc_html_e( 'Add New Course', 'learnkit' ); ?>
					</a>
				</div>
			</div>
		</div>

		<!-- Toolbar: tabs + search -->
		<div class="lk-card-toolbar">
			<nav class="lk-tabs">
				<?php
				$tab_defs = [
					'any'     => __( 'All', 'learnkit' ),
					'publish' => __( 'Publish', 'learnkit' ),
					'draft'   => __( 'Draft', 'learnkit' ),
					'pending' => __( 'Pending', 'learnkit' ),
					'private' => __( 'Private', 'learnkit' ),
					'trash'   => __( 'Trash', 'learnkit' ),
				];
				foreach ( $tab_defs as $slug => $label ) :
					$active = ( $status_filter === $slug ) ? 'active' : '';
					$url    = \LearnKit\Admin\Screens::url( 'learnkit-courses', [ 'status' => 'any' === $slug ? '' : $slug, 'per_page' => $learnkit_filters['per_page'] ] );
				?>
				<a href="<?php echo esc_url( $url ); ?>" class="lk-tab-link <?php echo esc_attr( $active ); ?>">
					<?php echo esc_html( $label ); ?>
					<span class="lk-tab-count"><?php echo (int) ( $counts[ $slug ] ?? 0 ); ?></span>
				</a>
				<?php endforeach; ?>
			</nav>
			<div class="lk-toolbar-right">
				<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" style="display:flex;gap:8px;align-items:center;">
					<?php echo wp_kses( \LearnKit\Admin\Screens::form_fields( 'learnkit-courses' ), [ 'input' => [ 'type' => [], 'name' => [], 'value' => [] ] ] ); ?>
					<input type="hidden" name="status" value="<?php echo esc_attr( $status_filter ); ?>">
					<div class="lk-search-box">
						<span class="dashicons dashicons-search"></span>
						<input type="search" name="s" value="<?php echo esc_attr( $search ); ?>"
						       placeholder="<?php esc_attr_e( 'Search Course', 'learnkit' ); ?>">
					</div>
					<?php if ( $search ) : ?>
					<button type="submit" class="lk-btn lk-btn-outline lk-btn-sm"><?php esc_html_e( 'Search', 'learnkit' ); ?></button>
					<?php endif; ?>
				</form>
				<button type="button" class="lk-columns-btn">
					<span class="dashicons dashicons-menu-alt3"></span>
					<?php esc_html_e( 'Columns', 'learnkit' ); ?>
				</button>
			</div>
		</div>

		<!-- Table -->
		<table class="lk-data-table" id="lk-courses-table">
			<thead>
				<tr>
					<th><input type="checkbox" id="lk-select-all"></th>
					<th><?php esc_html_e( 'Title', 'learnkit' ); ?></th>
					<th><?php esc_html_e( 'Categories', 'learnkit' ); ?></th>
					<th><?php esc_html_e( 'Enrolled Students', 'learnkit' ); ?></th>
					<th><?php esc_html_e( 'Price', 'learnkit' ); ?></th>
					<th><?php esc_html_e( 'Date', 'learnkit' ); ?></th>
					<th><?php esc_html_e( 'Author', 'learnkit' ); ?></th>
					<th><?php esc_html_e( 'Status', 'learnkit' ); ?></th>
					<th><?php esc_html_e( 'Action', 'learnkit' ); ?></th>
				</tr>
			</thead>
			<tbody>
			<?php if ( $courses ) : foreach ( $courses as $course ) :
				$cats       = get_the_terms( $course->ID, 'learnkit_course_cat' );
				$author     = get_userdata( $course->post_author );
				$students   = \LearnKit\Modules\CourseManager::get_enrollment_count( $course->ID );
				$price_type = get_post_meta( $course->ID, '_learnkit_price_type', true ) ?: 'free';
				$price      = (float) get_post_meta( $course->ID, '_learnkit_price', true );
				$sale_price = (float) get_post_meta( $course->ID, '_learnkit_sale_price', true );
				// Show what students currently pay — expired/future sales fall back to regular price.
				$sale_active = ! empty( \LearnKit\Modules\OrderManager::get_course_price( $course->ID )['sale_active'] );
				$lesson_count = 0;
				foreach ( \LearnKit\Modules\CurriculumBuilder::get_curriculum( $course->ID ) as $s ) {
					$lesson_count += count( $s['items'] );
				}
				$edit_url  = \LearnKit\Admin\Screens::url( 'learnkit-courses', [ 'action' => 'edit', 'course_id' => $course->ID ] );
				$del_url   = wp_nonce_url( admin_url( 'admin.php?page=learnkit-courses&action=delete&course_id=' . $course->ID ), 'learnkit_delete_course_' . $course->ID );
				$dup_url   = wp_nonce_url( admin_url( 'admin.php?page=learnkit-courses&action=duplicate&course_id=' . $course->ID ), 'learnkit_duplicate_course_' . $course->ID );

				$status_map = [
					'publish' => [ 'label' => __( 'Published', 'learnkit' ), 'cls' => 'lk-status-pill--published' ],
					'draft'   => [ 'label' => __( 'Draft', 'learnkit' ),     'cls' => 'lk-status-pill--draft' ],
					'pending' => [ 'label' => __( 'Pending', 'learnkit' ),   'cls' => 'lk-status-pill--pending' ],
					'private' => [ 'label' => __( 'Private', 'learnkit' ),   'cls' => 'lk-status-pill--private' ],
					'trash'   => [ 'label' => __( 'Trash', 'learnkit' ),     'cls' => 'lk-status-pill--trash' ],
				];
				$st = $status_map[ $course->post_status ] ?? [ 'label' => $course->post_status, 'cls' => 'lk-status-pill--draft' ];
			?>
			<tr data-type="course">
				<td><input type="checkbox" class="lk-row-check" value="<?php echo (int) $course->ID; ?>"></td>
				<td class="lk-cell-title">
					<a href="<?php echo esc_url( $edit_url ); ?>"><?php echo esc_html( $course->post_title ); ?></a>
					<a href="<?php echo esc_url( get_permalink( $course->ID ) ); ?>" target="_blank" class="lk-cell-ext-link" title="<?php esc_attr_e( 'View course', 'learnkit' ); ?>">&#8599;</a>
					<div class="lk-cell-meta">
						<span>ID: <?php echo (int) $course->ID; ?></span>
						<span class="sep">|</span>
						<span><?php
							/* translators: %d: count */
							echo esc_html( sprintf( __( '%d Topics', 'learnkit' ), $lesson_count ) );
							?></span>
						<span class="sep">|</span>
						<span><?php
							/* translators: %d: number of students */
							echo esc_html( sprintf( __( '%d Students', 'learnkit' ), $students ) );
							?></span>
					</div>
				</td>
				<td>
					<?php if ( $cats && ! is_wp_error( $cats ) ) :
						foreach ( $cats as $cat ) {
							echo '<a href="' . esc_url( \LearnKit\Admin\Screens::url( 'learnkit-courses', [ 'cat' => $cat->term_id ] ) ) . '" style="color:var(--lk-primary);text-decoration:none;font-size:13px;">' . esc_html( $cat->name ) . '</a> ';
						}
					else : ?>
					<span style="color:#b5b5c3">N/A</span>
					<?php endif; ?>
				</td>
				<td>
					<a href="<?php echo esc_url( \LearnKit\Admin\Screens::url( 'learnkit-enrollments', [ 'course_id' => $course->ID ] ) ); ?>"
					   style="display:inline-flex;align-items:center;gap:6px;padding:3px 10px;border-radius:999px;background:#eef2ff;color:#4338ca;font-weight:600;font-size:12.5px;text-decoration:none;font-variant-numeric:tabular-nums;"
					   title="<?php esc_attr_e( 'View enrollments', 'learnkit' ); ?>">
						<span class="dashicons dashicons-groups" style="font-size:14px;width:14px;height:14px;"></span>
						<?php echo (int) $students; ?>
					</a>
				</td>
				<td>
					<?php if ( 'free' === $price_type ) : ?>
					<span style="color:var(--lk-success);font-weight:600;"><?php esc_html_e( 'Free', 'learnkit' ); ?></span>
					<?php elseif ( $sale_active ) : ?>
					<span style="font-weight:600;"><?php echo esc_html( learnkit_format_price( $sale_price ) ); ?></span>
					<span style="text-decoration:line-through;color:#b5b5c3;font-size:12px;margin-left:4px;"><?php echo esc_html( learnkit_format_price( $price ) ); ?></span>
					<?php else : ?>
					<span style="font-weight:600;"><?php echo $price > 0 ? esc_html( learnkit_format_price( $price ) ) : '<span style="color:#b5b5c3">N/A</span>'; ?></span>
					<?php endif; ?>
				</td>
				<td style="color:var(--lk-text-muted);font-size:12px;">
					<?php echo esc_html( get_the_date( 'M d, Y', $course ) ); ?><br>
					<?php echo esc_html( get_the_date( 'g:i A', $course ) ); ?>
				</td>
				<td style="font-size:13px;"><?php echo $author ? esc_html( $author->display_name ) : ''; ?></td>
				<td>
					<button class="lk-status-pill <?php echo esc_attr( $st['cls'] ); ?>" type="button">
						<?php echo esc_html( $st['label'] ); ?>
						<span class="lk-caret">&#9662;</span>
					</button>
				</td>
				<td>
					<div class="lk-action-cell">
						<a href="<?php echo esc_url( $edit_url ); ?>" class="lk-action-icon-btn" title="<?php esc_attr_e( 'Edit', 'learnkit' ); ?>">
							<span class="dashicons dashicons-edit"></span>
						</a>
						<div class="lk-dots-wrap">
							<button type="button" class="lk-dots-btn" aria-label="<?php esc_attr_e( 'More actions', 'learnkit' ); ?>">•••</button>
							<div class="lk-dots-menu">
								<a href="<?php echo esc_url( $edit_url ); ?>">
									<span class="dashicons dashicons-edit"></span>
									<?php esc_html_e( 'Edit', 'learnkit' ); ?>
								</a>
								<a href="<?php echo esc_url( get_permalink( $course->ID ) ); ?>" target="_blank">
									<span class="dashicons dashicons-visibility"></span>
									<?php esc_html_e( 'View', 'learnkit' ); ?>
								</a>
								<a href="<?php echo esc_url( \LearnKit\Admin\Screens::url( 'learnkit-courses', [ 'action' => 'report', 'course_id' => $course->ID ] ) ); ?>">
									<span class="dashicons dashicons-chart-bar"></span>
									<?php esc_html_e( 'View Progress', 'learnkit' ); ?>
								</a>
								<a href="<?php echo esc_url( $dup_url ); ?>">
									<span class="dashicons dashicons-admin-page"></span>
									<?php esc_html_e( 'Duplicate', 'learnkit' ); ?>
								</a>
								<a href="#" class="lk-dup-curriculum"
								   data-id="<?php echo (int) $course->ID; ?>"
								   data-nonce="<?php echo esc_attr( wp_create_nonce( 'learnkit_admin_nonce' ) ); ?>">
									<span class="dashicons dashicons-layout"></span>
									<?php esc_html_e( 'Duplicate With Curriculum', 'learnkit' ); ?>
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
				<td colspan="8">
					<div class="lk-empty-state">
						<span class="dashicons dashicons-welcome-learn-more"></span>
						<h3><?php esc_html_e( 'No Courses Found', 'learnkit' ); ?></h3>
						<p><?php esc_html_e( 'Create your first course to get started.', 'learnkit' ); ?></p>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=learnkit-course-new' ) ); ?>" class="lk-btn lk-btn-primary lk-btn-sm">
							+ <?php esc_html_e( 'Add New Course', 'learnkit' ); ?>
						</a>
					</div>
				</td>
			</tr>
			<?php endif; ?>
			</tbody>
		</table>

		<!-- Table footer -->
		<div class="lk-table-footer">
			<span>
				<?php printf(
					/* translators: 1: number shown, 2: total */
					esc_html__( 'Showing result %1$d out of %2$d', 'learnkit' ),
					count( $courses ),
					(int) $total
				); ?>
			</span>
			<div class="lk-table-footer-right">
				<div class="lk-rows-per-page">
					<span><?php esc_html_e( 'Rows per page', 'learnkit' ); ?></span>
					<select id="lk-per-page" onchange="location.href='<?php echo esc_url( \LearnKit\Admin\Screens::url( 'learnkit-courses', array_merge( $learnkit_filters, [ 'per_page' => '__PP__' ] ) ) ); ?>'.replace('__PP__',this.value)">
						<?php foreach ( [ 10, 25, 50, 100 ] as $pp ) : ?>
						<option value="<?php echo (int) $pp; ?>" <?php selected( $per_page, $pp ); ?>><?php echo (int) $pp; ?></option>
						<?php endforeach; ?>
					</select>
				</div>
				<?php if ( $num_pages > 1 ) : ?>
				<div class="lk-pagination">
					<!-- First -->
					<?php if ( $paged > 1 ) : ?>
					<a href="<?php echo esc_url( $learnkit_page_url(1 ) ); ?>">&laquo;</a>
					<a href="<?php echo esc_url( $learnkit_page_url(max( 1, $paged - 1 ) ) ); ?>">&lsaquo;</a>
					<?php endif; ?>

					<?php
					// Show page numbers around current
					$start = max( 1, $paged - 2 );
					$end   = min( $num_pages, $paged + 2 );
					if ( $start > 1 ) echo '<span class="lk-page-dots">...</span>';
					for ( $i = $start; $i <= $end; $i++ ) :
						$cls = ( $i === $paged ) ? 'lk-page-active' : '';
					?>
					<a href="<?php echo esc_url( $learnkit_page_url($i ) ); ?>" class="<?php echo esc_attr( $cls ); ?>"><?php echo (int) $i; ?></a>
					<?php endfor;
					if ( $end < $num_pages ) echo '<span class="lk-page-dots">...</span>';
					?>

					<?php if ( $paged < $num_pages ) : ?>
					<a href="<?php echo esc_url( $learnkit_page_url(min( $num_pages, $paged + 1 ) ) ); ?>">&rsaquo;</a>
					<a href="<?php echo esc_url( $learnkit_page_url($num_pages ) ); ?>">&raquo;</a>
					<?php endif; ?>
				</div>
				<?php endif; ?>
			</div>
		</div>

	</div><!-- .lk-main-card -->
</div>
