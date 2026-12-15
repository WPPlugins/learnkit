<?php

/**
 * Admin — Question Bank page.
 *
 * @package LearnKit
 */
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
// Bank create / delete are handled before output by Admin::handle_question_bank_actions().
// Instructors work in their own banks only (a bank's questions carry the answer keys).
$banks = \LearnKit\Core\Access::own_rows( (array) \LearnKit\Modules\QuestionBank::list_banks() );
$learnkit_args = \LearnKit\Admin\Screens::args( 'learnkit-quizzes' );
$active_bank = \LearnKit\Core\Access::allowed_bank( (int) $learnkit_args['bank_id'], $banks );
$learnkit_bank_scoped = !\LearnKit\Core\Access::is_lms_manager();
$search = $learnkit_args['s'];
$type_filter = $learnkit_args['type'];
$paged = max( 1, (int) $learnkit_args['paged'] );
$per_page = 20;
$learnkit_page_url = static function ( $n ) use($active_bank, $search, $type_filter) {
    return \LearnKit\Admin\Screens::url( 'learnkit-quizzes', [
        'action'  => 'question-bank',
        'bank_id' => $active_bank,
        's'       => $search,
        'type'    => $type_filter,
        'paged'   => (int) $n,
    ] );
};
$questions_data = ( $learnkit_bank_scoped && !$active_bank ? [
    'questions' => [],
    'total'     => 0,
] : \LearnKit\Modules\QuestionBank::list( [
    'bank_id'  => $active_bank,
    'type'     => $type_filter,
    'search'   => $search,
    'per_page' => $per_page,
    'page'     => $paged,
] ) );
$questions = $questions_data['questions'];
$total = $questions_data['total'];
$num_pages = ( $total > 0 ? (int) ceil( $total / $per_page ) : 1 );
$back_url = admin_url( 'admin.php?page=learnkit-quizzes' );
$type_labels = [
    'mcq'             => 'MCQ',
    'multiple_select' => 'Multiple Select',
    'true_false'      => 'True / False',
    'fill_blank'      => 'Fill Blank',
    'image_choice'    => 'Image Choice',
    'hotspot'         => 'Hotspot',
];
?>
<div class="wrap learnkit-page">

	<?php 
echo wp_kses_post( \LearnKit\Admin\Screens::notice( 'learnkit-quizzes' ) );
?>
	<?php 
if ( $learnkit_args['bank_created'] ) {
    ?>
	<div class="notice notice-success is-dismissible" style="margin:10px 0 0"><p><?php 
    esc_html_e( 'Bank created.', 'learnkit' );
    ?></p></div>
	<?php 
}
?>
	<?php 
if ( $learnkit_args['bank_deleted'] ) {
    ?>
	<div class="notice notice-success is-dismissible" style="margin:10px 0 0"><p><?php 
    esc_html_e( 'Bank deleted.', 'learnkit' );
    ?></p></div>
	<?php 
}
?>

	<div style="display:grid;grid-template-columns:240px 1fr;gap:20px;align-items:flex-start;">

		<!-- Bank sidebar -->
		<div>
			<!-- Create Bank -->
			<div class="lk-card" style="margin-bottom:16px;">
				<div class="lk-card-head"><h3><?php 
esc_html_e( 'New Bank', 'learnkit' );
?></h3></div>
				<div class="lk-card-body">
					<form method="post">
						<?php 
wp_nonce_field( 'learnkit_create_bank', 'learnkit_create_bank_nonce' );
?>
						<div class="lk-field" style="margin-bottom:10px;">
							<input type="text" name="bank_name" class="lk-input" placeholder="<?php 
esc_attr_e( 'Bank name…', 'learnkit' );
?>" required>
						</div>
						<div class="lk-field" style="margin-bottom:10px;">
							<textarea name="bank_description" class="lk-input" rows="2" placeholder="<?php 
esc_attr_e( 'Description (optional)', 'learnkit' );
?>"></textarea>
						</div>
						<button type="submit" class="lk-btn lk-btn-primary" style="width:100%;"><?php 
esc_html_e( 'Create Bank', 'learnkit' );
?></button>
					</form>
				</div>
			</div>

			<!-- Bank list -->
			<div class="lk-card">
				<div class="lk-card-head"><h3><?php 
esc_html_e( 'Banks', 'learnkit' );
?></h3></div>
				<div style="padding:8px 0;">
					<a href="<?php 
echo esc_url( \LearnKit\Admin\Screens::url( 'learnkit-quizzes', [
    'action' => 'question-bank',
] ) );
?>"
					   class="lk-dash-nav-item <?php 
echo ( !$active_bank ? 'lk-dash-nav-item--active' : '' );
?>"
					   style="padding:8px 16px;display:flex;align-items:center;justify-content:space-between;">
						<?php 
esc_html_e( 'All Questions', 'learnkit' );
?>
						<span class="lk-tab-count"><?php 
echo (int) array_sum( array_column( $banks, 'question_count' ) );
?></span>
					</a>
					<?php 
foreach ( $banks as $bank ) {
    $bank_url = \LearnKit\Admin\Screens::url( 'learnkit-quizzes', [
        'action'  => 'question-bank',
        'bank_id' => $bank->id,
    ] );
    $del_url = admin_url( 'admin.php?page=learnkit-quizzes&action=question-bank&delete_bank=' . $bank->id . '&_wpnonce=' . wp_create_nonce( 'learnkit_delete_bank_' . $bank->id ) );
    ?>
					<div style="display:flex;align-items:center;justify-content:space-between;padding:8px 16px;<?php 
    echo ( $active_bank === (int) $bank->id ? 'background:var(--lk-bg);' : '' );
    ?>">
						<a href="<?php 
    echo esc_url( $bank_url );
    ?>" style="text-decoration:none;font-size:13px;color:var(--lk-text);flex:1;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">
							<?php 
    echo esc_html( $bank->name );
    ?>
							<span class="lk-tab-count" style="margin-left:6px;"><?php 
    echo (int) $bank->question_count;
    ?></span>
						</a>
						<a href="<?php 
    echo esc_url( $del_url );
    ?>"
						   data-lk-confirm="<?php 
    esc_attr_e( 'All questions in this bank will be removed.', 'learnkit' );
    ?>"
						   data-lk-confirm-title="<?php 
    esc_attr_e( 'Delete bank?', 'learnkit' );
    ?>"
						   data-lk-confirm-ok="<?php 
    esc_attr_e( 'Delete', 'learnkit' );
    ?>"
						   data-lk-confirm-danger="1"
						   style="color:#ef4444;margin-left:8px;" title="<?php 
    esc_attr_e( 'Delete bank', 'learnkit' );
    ?>">
							<span class="dashicons dashicons-trash" style="font-size:14px;width:14px;height:14px;"></span>
						</a>
					</div>
					<?php 
}
?>
					<?php 
if ( empty( $banks ) ) {
    ?>
					<div style="padding:12px 16px;font-size:13px;color:var(--lk-text-muted);"><?php 
    esc_html_e( 'No banks yet.', 'learnkit' );
    ?></div>
					<?php 
}
?>
				</div>
			</div>
		</div>

		<!-- Questions panel -->
		<div>
			<div class="lk-main-card">
				<div class="lk-card-page-header">
					<div class="lk-card-page-header-main">
						<h1 class="lk-page-title"><?php 
esc_html_e( 'Question Bank', 'learnkit' );
?></h1>
						<div class="lk-page-actions">
<?php 
?>
							<button type="button" class="lk-btn lk-btn-primary" id="lk-new-question-btn">+ <?php 
esc_html_e( 'New Question', 'learnkit' );
?></button>
						</div>
					</div>
				</div>

<?php 
?>

				<div class="lk-card-toolbar">
					<div style="display:flex;align-items:center;gap:8px;">
						<form method="get" action="<?php 
echo esc_url( admin_url( 'admin.php' ) );
?>" style="display:flex;gap:8px;">
							<?php 
echo wp_kses( \LearnKit\Admin\Screens::form_fields( 'learnkit-quizzes' ), [
    'input' => [
        'type'  => [],
        'name'  => [],
        'value' => [],
    ],
] );
?>
							<input type="hidden" name="action" value="question-bank">
							<?php 
if ( $active_bank ) {
    ?>
							<input type="hidden" name="bank_id" value="<?php 
    echo (int) $active_bank;
    ?>">
							<?php 
}
?>
							<select name="type" class="lk-select" onchange="this.form.submit()" style="font-size:13px;padding:6px 28px 6px 10px;">
								<option value=""><?php 
esc_html_e( 'All Types', 'learnkit' );
?></option>
								<?php 
foreach ( $type_labels as $val => $lbl ) {
    ?>
								<option value="<?php 
    echo esc_attr( $val );
    ?>" <?php 
    selected( $type_filter, $val );
    ?>><?php 
    echo esc_html( $lbl );
    ?></option>
								<?php 
}
?>
							</select>
						</form>
					</div>
					<div class="lk-toolbar-right">
						<form method="get" action="<?php 
echo esc_url( admin_url( 'admin.php' ) );
?>" style="display:flex;gap:8px;">
							<?php 
echo wp_kses( \LearnKit\Admin\Screens::form_fields( 'learnkit-quizzes' ), [
    'input' => [
        'type'  => [],
        'name'  => [],
        'value' => [],
    ],
] );
?>
							<input type="hidden" name="action" value="question-bank">
							<?php 
if ( $active_bank ) {
    ?><input type="hidden" name="bank_id" value="<?php 
    echo (int) $active_bank;
    ?>"><?php 
}
?>
							<input type="search" name="s" value="<?php 
echo esc_attr( $search );
?>" class="lk-input" placeholder="<?php 
esc_attr_e( 'Search questions…', 'learnkit' );
?>" style="font-size:13px;padding:6px 10px;width:200px;">
							<button type="submit" class="lk-btn lk-btn-sm"><?php 
esc_html_e( 'Search', 'learnkit' );
?></button>
						</form>
					</div>
				</div>

				<table class="lk-data-table">
					<thead>
						<tr>
							<th style="width:40px;">#</th>
							<th><?php 
esc_html_e( 'Question', 'learnkit' );
?></th>
							<th><?php 
esc_html_e( 'Type', 'learnkit' );
?></th>
							<th><?php 
esc_html_e( 'Difficulty', 'learnkit' );
?></th>
							<th><?php 
esc_html_e( 'Topic', 'learnkit' );
?></th>
							<th><?php 
esc_html_e( 'Points', 'learnkit' );
?></th>
							<th><?php 
esc_html_e( 'Action', 'learnkit' );
?></th>
						</tr>
					</thead>
					<tbody>
					<?php 
$offset = ($paged - 1) * $per_page;
if ( $questions ) {
    foreach ( $questions as $i => $q ) {
        $diff_cls = [
            'easy'   => 'color:#10b981',
            'medium' => 'color:#f59e0b',
            'hard'   => 'color:#ef4444',
        ];
        ?>
						<tr>
							<td style="font-size:12px;color:var(--lk-text-muted);"><?php 
        echo absint( $offset + $i + 1 );
        ?></td>
							<td>
								<div class="lk-cell-title" style="font-size:13px;max-width:340px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">
									<?php 
        echo esc_html( wp_strip_all_tags( $q->question_text ) );
        ?>
								</div>
							</td>
							<td style="font-size:13px;"><?php 
        echo esc_html( $type_labels[$q->type] ?? $q->type );
        ?></td>
							<td><span style="font-size:13px;font-weight:600;<?php 
        echo esc_attr( $diff_cls[$q->difficulty] ?? '' );
        ?>"><?php 
        echo esc_html( ucfirst( $q->difficulty ) );
        ?></span></td>
							<td style="font-size:13px;color:var(--lk-text-muted);"><?php 
        echo ( $q->topic_tag ? esc_html( $q->topic_tag ) : '' );
        ?></td>
							<td style="font-size:13px;font-weight:600;"><?php 
        echo (float) $q->points;
        ?></td>
							<td>
								<div class="lk-action-cell">
									<button type="button" class="lk-action-icon-btn lk-bank-edit-q" data-id="<?php 
        echo (int) $q->id;
        ?>" title="<?php 
        esc_attr_e( 'Edit', 'learnkit' );
        ?>"><span class="dashicons dashicons-edit"></span></button>
									<button type="button" class="lk-action-icon-btn lk-bank-delete-q" data-id="<?php 
        echo (int) $q->id;
        ?>" style="color:#ef4444;" title="<?php 
        esc_attr_e( 'Delete', 'learnkit' );
        ?>"><span class="dashicons dashicons-trash"></span></button>
								</div>
							</td>
						</tr>
					<?php 
    }
} else {
    ?>
						<tr class="lk-empty-table"><td colspan="7">
							<div class="lk-empty-state">
								<span class="dashicons dashicons-archive"></span>
								<h3><?php 
    esc_html_e( 'No Questions Found', 'learnkit' );
    ?></h3>
								<p><?php 
    $learnkit_qb_empty = __( 'Create reusable questions here.', 'learnkit' );
    echo esc_html( $learnkit_qb_empty );
    ?></p>
							</div>
						</td></tr>
					<?php 
}
?>
					</tbody>
				</table>

				<div class="lk-table-footer">
					<span><?php 
if ( $total > 0 ) {
    /* translators: 1: number shown, 2: total */
    echo esc_html( sprintf( __( 'Showing %1$d of %2$d', 'learnkit' ), count( $questions ), $total ) );
} else {
    esc_html_e( 'No results', 'learnkit' );
}
?></span>
					<?php 
if ( $num_pages > 1 ) {
    ?>
					<div class="lk-table-footer-right"><div class="lk-pagination">
						<?php 
    if ( $paged > 1 ) {
        ?><a href="<?php 
        echo esc_url( $learnkit_page_url( $paged - 1 ) );
        ?>">&lsaquo;</a><?php 
    }
    ?>
						<?php 
    for ($p = 1; $p <= $num_pages; $p++) {
        ?>
						<a href="<?php 
        echo esc_url( $learnkit_page_url( $p ) );
        ?>" class="<?php 
        echo ( $p === $paged ? 'lk-page-active' : '' );
        ?>"><?php 
        echo (int) $p;
        ?></a>
						<?php 
    }
    ?>
						<?php 
    if ( $paged < $num_pages ) {
        ?><a href="<?php 
        echo esc_url( $learnkit_page_url( $paged + 1 ) );
        ?>">&rsaquo;</a><?php 
    }
    ?>
					</div></div>
					<?php 
}
?>
				</div>
			</div>
		</div>
	</div>
</div>

