<?php
/**
 * Student Dashboard — Assignments tab.
 *
 * Shows all assignments the student has submitted or has pending.
 *
 * @package LearnKit
 */

if ( ! defined( 'ABSPATH' ) ) exit;

$user_id = get_current_user_id();
if ( ! $user_id ) return;

$learnkit_args = \LearnKit\Core\ViewRequest::args(
	[
		'asgn_page'   => [ 'int', 1 ],
		'asgn_status' => [ 'key', 'all' ],
	],
	'dashboard-assignments'
);
$current_page  = max( 1, (int) $learnkit_args['asgn_page'] );
$status_filter = $learnkit_args['asgn_status'];

$result      = \LearnKit\Modules\AssignmentManager::get_user_submissions( $user_id, [
	'per_page' => 10,
	'page'     => $current_page,
	'status'   => $status_filter,
] );
$submissions = $result['submissions'];
$total       = $result['total'];
$total_pages = (int) ceil( $total / 10 );
?>
<div class="lk-dash-assignments">

	<?php echo wp_kses_post( \LearnKit\Core\ViewRequest::notice( 'dashboard-assignments' ) ); ?>

	<!-- Filter tabs -->
	<div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:20px;">
		<?php foreach ( [
			'all'     => __( 'All', 'learnkit' ),
			'pending' => __( 'Pending', 'learnkit' ),
			'late'    => __( 'Late', 'learnkit' ),
			'graded'  => __( 'Graded', 'learnkit' ),
		] as $slug => $label ) : ?>
		<a href="<?php echo esc_url( \LearnKit\Modules\StudentDashboard::tab_url( 'assignments', [ 'asgn_status' => $slug, 'asgn_page' => 1 ] ) ); ?>"
		   style="padding:6px 14px;border-radius:20px;font-size:13px;font-weight:600;text-decoration:none;
		          background:<?php echo $status_filter === $slug ? 'var(--lk-primary)' : 'var(--lk-bg)'; ?>;
		          color:<?php echo $status_filter === $slug ? '#fff' : 'var(--lk-text-muted)'; ?>;
		          border:1px solid <?php echo $status_filter === $slug ? 'var(--lk-primary)' : 'var(--lk-border)'; ?>;">
			<?php echo esc_html( $label ); ?>
		</a>
		<?php endforeach; ?>
	</div>

	<?php if ( empty( $submissions ) ) : ?>
	<div class="lk-empty-state" style="padding:48px 24px;text-align:center;">
		<span class="dashicons dashicons-media-document" style="font-size:40px;width:40px;height:40px;color:var(--lk-primary);margin-bottom:12px;"></span>
		<h3 style="margin:0 0 8px;font-size:16px;"><?php esc_html_e( 'No Assignments Yet', 'learnkit' ); ?></h3>
		<p style="color:var(--lk-text-muted);margin:0;"><?php esc_html_e( 'You have not submitted any assignments yet. Complete your course lessons to find assignments.', 'learnkit' ); ?></p>
	</div>
	<?php else : ?>

	<div style="display:flex;flex-direction:column;gap:14px;">
	<?php foreach ( $submissions as $sub ) :
		$status_map = [
			'pending'  => [ 'label' => __( 'Awaiting Grade', 'learnkit' ), 'color' => '#f59e0b', 'bg' => '#fef3c7', 'icon' => 'dashicons-hourglass' ],
			'late'     => [ 'label' => __( 'Late',           'learnkit' ), 'color' => '#ef4444', 'bg' => '#fef2f2', 'icon' => 'dashicons-warning'  ],
			'graded'   => [ 'label' => __( 'Graded',         'learnkit' ), 'color' => '#10b981', 'bg' => '#f0fdf4', 'icon' => 'dashicons-yes-alt'  ],
			'rejected' => [ 'label' => __( 'Rejected',       'learnkit' ), 'color' => '#6b7280', 'bg' => '#f9fafb', 'icon' => 'dashicons-dismiss'  ],
		];
		$s_meta   = $status_map[ $sub->status ] ?? $status_map['pending'];
		$file_cnt = is_array( $sub->file_urls ) ? count( $sub->file_urls ) : 0;
		$passed   = 'graded' === $sub->status && $sub->grade !== null && (float) $sub->grade >= (float) $sub->passing_points;
	?>
	<div style="background:#fff;border:1px solid var(--lk-border);border-radius:10px;overflow:hidden;">
		<!-- Card header -->
		<div style="padding:12px 18px;background:var(--lk-bg);border-bottom:1px solid var(--lk-border);display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;">
			<div style="display:flex;align-items:center;gap:8px;">
				<span class="dashicons dashicons-media-document" style="color:var(--lk-primary);font-size:16px;width:16px;height:16px;"></span>
				<span style="font-size:12px;font-weight:600;color:var(--lk-text-muted);text-transform:uppercase;letter-spacing:.04em;">
					<?php echo $sub->course_title ? esc_html( $sub->course_title ) : esc_html__( 'Assignment', 'learnkit' ); ?>
				</span>
			</div>
			<span style="display:inline-flex;align-items:center;gap:5px;font-size:12px;font-weight:700;padding:3px 10px;border-radius:20px;background:<?php echo esc_attr( $s_meta['bg'] ); ?>;color:<?php echo esc_attr( $s_meta['color'] ); ?>;">
				<span class="dashicons <?php echo esc_attr( $s_meta['icon'] ); ?>" style="font-size:13px;width:13px;height:13px;"></span>
				<?php echo esc_html( $s_meta['label'] ); ?>
			</span>
		</div>
		<!-- Card body -->
		<div style="padding:16px 18px;">
			<h4 style="margin:0 0 6px;font-size:15px;font-weight:600;"><?php echo esc_html( $sub->assignment_title ); ?></h4>
			<div style="font-size:13px;color:var(--lk-text-muted);display:flex;gap:16px;flex-wrap:wrap;margin-bottom:10px;">
				<span>
					<span class="dashicons dashicons-calendar-alt" style="font-size:13px;width:13px;height:13px;vertical-align:middle;"></span>
					<?php
					/* translators: %s: value */
					echo esc_html( sprintf( __( 'Submitted: %s', 'learnkit' ), esc_html( date_i18n( get_option( 'date_format' ), strtotime( $sub->submitted_at ) ) ) ) );
					?>
				</span>
				<span>
					<span class="dashicons dashicons-controls-repeat" style="font-size:13px;width:13px;height:13px;vertical-align:middle;"></span>
					<?php
					/* translators: %d: attempt number */
					echo esc_html( sprintf( __( 'Attempt #%d', 'learnkit' ), (int) $sub->attempt_number ) );
					?>
				</span>
				<?php if ( $file_cnt ) : ?>
				<span>
					<span class="dashicons dashicons-media-default" style="font-size:13px;width:13px;height:13px;vertical-align:middle;"></span>
					<?php
					/* translators: %d: count */
					echo esc_html( sprintf( __( '%d file(s)', 'learnkit' ), $file_cnt ) );
					?>
				</span>
				<?php endif; ?>
			</div>

			<?php if ( 'graded' === $sub->status && $sub->grade !== null ) : ?>
			<div style="display:flex;align-items:center;gap:16px;padding:12px 16px;border-radius:8px;background:<?php echo esc_attr( $s_meta['bg'] ); ?>;margin-bottom:10px;">
				<div>
					<div style="font-size:22px;font-weight:700;color:<?php echo esc_attr( $s_meta['color'] ); ?>;">
						<?php echo esc_html( number_format( (float) $sub->grade, 1 ) ); ?> <span style="font-size:14px;font-weight:400;">/ <?php echo esc_html( number_format( (float) $sub->total_points, 0 ) ); ?></span>
					</div>
					<div style="font-size:11px;color:var(--lk-text-muted);">
						<?php
						/* translators: %s: value */
						echo esc_html( sprintf( __( 'Pass: %s pts', 'learnkit' ), number_format( (float) $sub->passing_points, 0 ) ) );
						?>
					</div>
				</div>
				<div style="padding:6px 14px;border-radius:20px;font-size:12px;font-weight:700;background:<?php echo $passed ? '#10b981' : '#ef4444'; ?>;color:#fff;">
					<?php echo $passed ? esc_html__( 'Passed', 'learnkit' ) : esc_html__( 'Failed', 'learnkit' ); ?>
				</div>
			</div>
			<?php if ( $sub->feedback ) : ?>
			<div style="font-size:13px;padding:10px 14px;background:#f0fdf4;border-radius:8px;color:#065f46;line-height:1.65;border:1px solid #bbf7d0;">
				<strong><?php esc_html_e( 'Instructor Feedback:', 'learnkit' ); ?></strong><br>
				<?php echo wp_kses_post( nl2br( $sub->feedback ) ); ?>
			</div>
			<?php endif; ?>
			<?php endif; ?>

			<?php if ( 'rejected' === $sub->status && $sub->feedback ) : ?>
			<div style="font-size:13px;padding:10px 14px;background:#fef2f2;border-radius:8px;color:#991b1b;line-height:1.65;">
				<strong><?php esc_html_e( 'Feedback:', 'learnkit' ); ?></strong> <?php echo esc_html( $sub->feedback ); ?>
			</div>
			<?php endif; ?>
		</div>
	</div>
	<?php endforeach; ?>
	</div>

	<?php if ( $total_pages > 1 ) : ?>
	<div style="margin-top:20px;display:flex;gap:6px;">
		<?php for ( $p = 1; $p <= $total_pages; $p++ ) : ?>
		<a href="<?php echo esc_url( \LearnKit\Modules\StudentDashboard::tab_url( 'assignments', [ 'asgn_status' => $status_filter, 'asgn_page' => $p ] ) ); ?>"
		   style="padding:6px 12px;border-radius:6px;font-size:13px;font-weight:600;text-decoration:none;
		          background:<?php echo $p === $current_page ? 'var(--lk-primary)' : 'var(--lk-bg)'; ?>;
		          color:<?php echo $p === $current_page ? '#fff' : 'var(--lk-text)'; ?>;
		          border:1px solid <?php echo $p === $current_page ? 'var(--lk-primary)' : 'var(--lk-border)'; ?>;">
			<?php echo (int) $p; ?>
		</a>
		<?php endfor; ?>
	</div>
	<?php endif; ?>

	<?php endif; ?>

</div>
