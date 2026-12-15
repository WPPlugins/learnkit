<?php
/**
 * Admin — Quiz Attempt Review.
 *
 * Read-only breakdown of every question in a student's attempt:
 * shows what the student selected and whether it was correct/wrong.
 *
 * @package LearnKit
 */

if ( ! defined( 'ABSPATH' ) ) exit;
if ( ! current_user_can( 'learnkit_manage_lms' ) && ! current_user_can( 'manage_options' ) ) {
	wp_die( esc_html__( 'Insufficient permissions.', 'learnkit' ) );
}

$learnkit_args = \LearnKit\Admin\Screens::args( 'learnkit-quizzes' );
$attempt_id    = (int) $learnkit_args['attempt_id'];
if ( ! $attempt_id ) {
	wp_die( esc_html__( 'No attempt specified.', 'learnkit' ) );
}

$attempt = \LearnKit\Modules\QuizAttempt::get_attempt( $attempt_id );
if ( ! $attempt ) {
	wp_die( esc_html__( 'Attempt not found.', 'learnkit' ) );
}

$quiz    = \LearnKit\Modules\QuizManager::get( $attempt->quiz_id );
$answers = \LearnKit\Modules\QuizAttempt::get_answers( $attempt_id );
$student = get_userdata( $attempt->user_id );

// Decode answers
foreach ( $answers as $ans ) {
	$ans->choices_data    = $ans->choices ? json_decode( $ans->choices, true ) : [];
	$ans->student_answer  = $ans->answer  ? json_decode( $ans->answer,  true ) : null;
}

$score_pct   = (float) $attempt->score_pct;
$passed      = $score_pct >= (float) ( $quiz->pass_percent ?? 60 );
$back_url    = admin_url( 'admin.php?page=learnkit-quiz-attempts' );

// Question type labels (objective only)
$type_labels = [
	'mcq'             => __( 'MCQ', 'learnkit' ),
	'multiple_select' => __( 'Multiple Select', 'learnkit' ),
	'true_false'      => __( 'True / False', 'learnkit' ),
	'fill_blank'      => __( 'Fill in the Blank', 'learnkit' ),
	'image_choice'    => __( 'Image Choice', 'learnkit' ),
	'hotspot'         => __( 'Hotspot', 'learnkit' ),
];
?>
<div class="wrap learnkit-page">
<div class="lk-main-card">

	<!-- Header -->
	<div class="lk-card-page-header" style="border-bottom:1px solid var(--lk-border);padding-bottom:16px;margin-bottom:0;">
		<div class="lk-card-page-header-main">
			<a href="<?php echo esc_url( $back_url ); ?>" style="display:inline-flex;align-items:center;gap:6px;color:var(--lk-text-muted);font-size:13px;text-decoration:none;margin-bottom:8px;">
				<span class="dashicons dashicons-arrow-left-alt" style="font-size:16px;width:16px;height:16px;"></span>
				<?php esc_html_e( 'Back to Attempts', 'learnkit' ); ?>
			</a>
			<h1 class="lk-page-title" style="margin:0;"><?php esc_html_e( 'Attempt Review', 'learnkit' ); ?></h1>
		</div>
	</div>

	<!-- Summary bar -->
	<div style="display:flex;flex-wrap:wrap;gap:0;border-bottom:1px solid var(--lk-border);">
		<?php
		$meta = [
			[ __( 'Student', 'learnkit' ),  $student ? esc_html( $student->display_name ) : '—' ],
			[ __( 'Email', 'learnkit' ),    $student ? esc_html( $student->user_email )    : '—' ],
			[ __( 'Quiz', 'learnkit' ),     $quiz    ? esc_html( $quiz->title )            : '—' ],
			[ __( 'Score', 'learnkit' ),    esc_html( number_format( (float) $attempt->score, 1 ) ) . ' / ' . esc_html( number_format( (float) $attempt->max_score, 1 ) ) . ' (' . esc_html( number_format( $score_pct, 1 ) ) . '%)' ],
			[ __( 'Result', 'learnkit' ),   $passed ? '<span style="color:#10b981;font-weight:700;">' . esc_html__( 'Passed', 'learnkit' ) . '</span>' : '<span style="color:#ef4444;font-weight:700;">' . esc_html__( 'Failed', 'learnkit' ) . '</span>' ],
			[ __( 'Submitted', 'learnkit' ), $attempt->submitted_at ? esc_html( date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $attempt->submitted_at ) ) ) : esc_html__( 'In Progress', 'learnkit' ) ],
		];
		foreach ( $meta as $item ) :
		?>
		<div style="padding:14px 20px;border-right:1px solid var(--lk-border);min-width:140px;">
			<div style="font-size:11px;color:var(--lk-text-muted);text-transform:uppercase;letter-spacing:.5px;margin-bottom:4px;"><?php echo esc_html( $item[0] ); ?></div>
			<div style="font-size:13px;font-weight:600;"><?php echo wp_kses( $item[1], [ 'span' => [ 'style' => [] ] ] ); ?></div>
		</div>
		<?php endforeach; ?>
	</div>

	<!-- Questions -->
	<div style="padding:24px;display:flex;flex-direction:column;gap:20px;">
	<?php if ( $answers ) : foreach ( $answers as $i => $ans ) :

		$is_correct    = isset( $ans->is_correct ) ? (int) $ans->is_correct : null;
		$student_ans   = $ans->student_answer;
		$choices       = $ans->choices_data;
		$type_label    = $type_labels[ $ans->type ] ?? ucfirst( $ans->type );
		$earned        = (float) $ans->points_earned;
		$max_pts       = (float) $ans->points;

		// Border colour based on correctness
		if ( 1 === $is_correct ) {
			$border_color = '#10b981';
			$bg_color     = '#f0fdf4';
			$icon         = '✅';
		} elseif ( 0 === $is_correct ) {
			$border_color = '#ef4444';
			$bg_color     = '#fef2f2';
			$icon         = '❌';
		} else {
			$border_color = 'var(--lk-border)';
			$bg_color     = 'var(--lk-bg)';
			$icon         = '—';
		}
	?>
	<div style="border:1px solid <?php echo esc_attr( $border_color ); ?>;border-radius:10px;overflow:hidden;">

		<!-- Question header -->
		<div style="background:<?php echo esc_attr( $bg_color ); ?>;padding:14px 18px;display:flex;align-items:flex-start;justify-content:space-between;gap:12px;">
			<div style="flex:1;">
				<div style="font-size:12px;color:var(--lk-text-muted);margin-bottom:4px;">
					<?php
					/* translators: %d: count */
					echo esc_html( sprintf( __( 'Q%d', 'learnkit' ), $i + 1 ) );
					?>
					&middot; <span><?php echo esc_html( $type_label ); ?></span>
				</div>
				<div style="font-size:14px;font-weight:600;line-height:1.5;"><?php echo wp_kses_post( $ans->question_text ); ?></div>
			</div>
			<div style="text-align:right;white-space:nowrap;flex-shrink:0;">
				<div style="font-size:20px;line-height:1;"><?php echo esc_html( $icon ); ?></div>
				<div style="font-size:12px;color:var(--lk-text-muted);margin-top:2px;">
					<?php
					/* translators: 1: points earned for this question, 2: maximum points for this question */
					echo esc_html( sprintf( __( '%1$s / %2$s pts', 'learnkit' ), number_format( $earned, 1 ), number_format( $max_pts, 1 ) ) );
					?>
				</div>
			</div>
		</div>

		<!-- Answer breakdown -->
		<div style="padding:14px 18px;display:flex;flex-direction:column;gap:8px;">
		<?php

		// ── MCQ / True-False / Image Choice ─────────────────────────────────
		if ( in_array( $ans->type, [ 'mcq', 'true_false', 'image_choice' ], true ) ) :
			foreach ( $choices as $choice ) :
				$is_this_correct  = ! empty( $choice['correct'] ) || ! empty( $choice['is_correct'] );
				$student_selected = ( (string) $student_ans === (string) $choice['text'] );
				$row_bg = '';
				$row_label = '';
				if ( $student_selected && $is_this_correct ) {
					$row_bg = '#dcfce7'; $row_label = '✅ ' . __( 'Your answer — Correct', 'learnkit' );
				} elseif ( $student_selected && ! $is_this_correct ) {
					$row_bg = '#fee2e2'; $row_label = '❌ ' . __( 'Your answer — Wrong', 'learnkit' );
				} elseif ( ! $student_selected && $is_this_correct ) {
					$row_bg = '#f0fdf4'; $row_label = '✓ ' . __( 'Correct answer', 'learnkit' );
				}
			?>
			<div style="display:flex;align-items:center;gap:10px;padding:8px 12px;border-radius:6px;background:<?php echo $row_bg ? esc_attr( $row_bg ) : 'transparent'; ?>;border:1px solid <?php echo $row_bg ? 'transparent' : 'var(--lk-border)'; ?>;">
				<span style="font-size:13px;flex:1;"><?php echo esc_html( $choice['text'] ?? '' ); ?></span>
				<?php if ( $row_label ) : ?>
				<span style="font-size:11px;font-weight:600;white-space:nowrap;color:<?php echo $student_selected && ! $is_this_correct ? '#991b1b' : '#065f46'; ?>;"><?php echo esc_html( $row_label ); ?></span>
				<?php endif; ?>
			</div>
			<?php endforeach;

		// ── Multiple Select ──────────────────────────────────────────────────
		elseif ( 'multiple_select' === $ans->type ) :
			$selected_arr = is_array( $student_ans ) ? $student_ans : [];
			foreach ( $choices as $choice ) :
				$is_this_correct  = ! empty( $choice['correct'] ) || ! empty( $choice['is_correct'] );
				$student_selected = in_array( (string) $choice['text'], $selected_arr, true );
				$row_bg = ''; $row_label = '';
				if ( $student_selected && $is_this_correct ) {
					$row_bg = '#dcfce7'; $row_label = '✅ ' . __( 'Selected — Correct', 'learnkit' );
				} elseif ( $student_selected && ! $is_this_correct ) {
					$row_bg = '#fee2e2'; $row_label = '❌ ' . __( 'Selected — Wrong', 'learnkit' );
				} elseif ( ! $student_selected && $is_this_correct ) {
					$row_bg = '#f0fdf4'; $row_label = '✓ ' . __( 'Correct (not selected)', 'learnkit' );
				}
			?>
			<div style="display:flex;align-items:center;gap:10px;padding:8px 12px;border-radius:6px;background:<?php echo $row_bg ? esc_attr( $row_bg ) : 'transparent'; ?>;border:1px solid <?php echo $row_bg ? 'transparent' : 'var(--lk-border)'; ?>;">
				<span style="font-size:13px;flex:1;"><?php echo esc_html( $choice['text'] ?? '' ); ?></span>
				<?php if ( $row_label ) : ?>
				<span style="font-size:11px;font-weight:600;white-space:nowrap;color:<?php echo $student_selected && ! $is_this_correct ? '#991b1b' : '#065f46'; ?>;"><?php echo esc_html( $row_label ); ?></span>
				<?php endif; ?>
			</div>
			<?php endforeach;

		// ── Fill in the Blank ────────────────────────────────────────────────
		elseif ( 'fill_blank' === $ans->type ) :
			$student_blanks = is_array( $student_ans ) ? $student_ans : [ $student_ans ];
			foreach ( $choices as $bi => $blank ) :
				$expected = $blank['answer'] ?? '';
				$given    = $student_blanks[ $bi ] ?? '';
				$correct  = strtolower( trim( $expected ) ) === strtolower( trim( $given ) );
		?>
			<div style="display:grid;grid-template-columns:1fr 1fr auto;gap:10px;align-items:center;padding:8px 12px;border-radius:6px;background:<?php echo $correct ? '#dcfce7' : '#fee2e2'; ?>;border:1px solid transparent;">
				<div style="font-size:12px;">
					<span style="color:var(--lk-text-muted);"><?php esc_html_e( 'Student:', 'learnkit' ); ?></span>
					<strong><?php echo esc_html( $given ?: __( '(blank)', 'learnkit' ) ); ?></strong>
				</div>
				<div style="font-size:12px;">
					<span style="color:var(--lk-text-muted);"><?php esc_html_e( 'Expected:', 'learnkit' ); ?></span>
					<strong><?php echo esc_html( $expected ); ?></strong>
				</div>
				<span style="font-size:16px;"><?php echo $correct ? '✅' : '❌'; ?></span>
			</div>
		<?php endforeach;

		// ── Other / Unknown ──────────────────────────────────────────────────
		else : ?>
			<div style="padding:8px 12px;font-size:13px;color:var(--lk-text-muted);">
				<?php esc_html_e( 'Answer preview not available for this question type.', 'learnkit' ); ?>
			</div>
		<?php endif; ?>

		<!-- Explanation (if any) -->
		<?php if ( ! empty( $ans->explanation ) ) : ?>
		<div style="margin-top:8px;padding:10px 14px;background:#fffbeb;border:1px solid #fde68a;border-radius:6px;font-size:13px;line-height:1.6;">
			<strong style="color:#92400e;"><?php esc_html_e( 'Explanation:', 'learnkit' ); ?></strong>
			<?php echo wp_kses_post( $ans->explanation ); ?>
		</div>
		<?php endif; ?>

		</div><!-- /answer breakdown -->
	</div><!-- /question card -->
	<?php endforeach;

	else : ?>
	<div style="text-align:center;padding:40px;color:var(--lk-text-muted);">
		<span class="dashicons dashicons-editor-help" style="font-size:48px;width:48px;height:48px;display:block;margin:0 auto 12px;"></span>
		<p><?php esc_html_e( 'No answers recorded for this attempt.', 'learnkit' ); ?></p>
	</div>
	<?php endif; ?>
	</div><!-- /questions -->

</div><!-- /.lk-main-card -->
</div><!-- /.wrap -->
