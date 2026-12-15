<?php
/**
 * Admin partial: Question & Answer
 *
 * @package LearnKit
 */
if ( ! defined( 'ABSPATH' ) ) exit;

$learnkit_args = \LearnKit\Admin\Screens::args( 'learnkit-qa' );
$status        = $learnkit_args['status'];
$course_id     = $learnkit_args['course_id'];
$paged         = max( 1, $learnkit_args['paged'] );
$per_page      = 20;

$args = [
	'post_type'      => 'learnkit_qa',
	'post_status'    => $status ?: [ 'publish', 'pending', 'draft' ],
	'posts_per_page' => $per_page,
	'paged'          => $paged,
	'orderby'        => 'date',
	'order'          => 'DESC',
];
if ( $course_id ) {
	$args['meta_query'] = [ [ 'key' => '_learnkit_qa_course_id', 'value' => $course_id, 'compare' => '=' ] ];
}

$query = new WP_Query( $args );
$questions = $query->posts;
?>
<div class="wrap learnkit-wrap">
	<h1 class="wp-heading-inline"><?php esc_html_e( 'Question & Answer', 'learnkit' ); ?></h1>
	<hr class="wp-header-end">

	<?php echo wp_kses_post( \LearnKit\Admin\Screens::notice( 'learnkit-qa' ) ); ?>

	<ul class="subsubsub">
		<li><a href="<?php echo esc_url( \LearnKit\Admin\Screens::url( 'learnkit-qa', [ 'course_id' => $course_id ] ) ); ?>" <?php echo !$status ? 'class="current"' : ''; ?>><?php esc_html_e( 'All', 'learnkit' ); ?></a> |</li>
		<li><a href="<?php echo esc_url( \LearnKit\Admin\Screens::url( 'learnkit-qa', [ 'course_id' => $course_id, 'status' => 'pending' ] ) ); ?>" <?php echo 'pending' === $status ? 'class="current"' : ''; ?>><?php esc_html_e( 'Unanswered', 'learnkit' ); ?></a> |</li>
		<li><a href="<?php echo esc_url( \LearnKit\Admin\Screens::url( 'learnkit-qa', [ 'course_id' => $course_id, 'status' => 'publish' ] ) ); ?>" <?php echo 'publish' === $status ? 'class="current"' : ''; ?>><?php esc_html_e( 'Answered', 'learnkit' ); ?></a></li>
	</ul>

	<?php if ( empty( $questions ) ) : ?>
		<p><?php esc_html_e( 'No questions found.', 'learnkit' ); ?></p>
	<?php else : ?>
	<table class="wp-list-table widefat fixed striped">
		<thead>
			<tr>
				<th style="width:40%"><?php esc_html_e( 'Question', 'learnkit' ); ?></th>
				<th><?php esc_html_e( 'Student', 'learnkit' ); ?></th>
				<th><?php esc_html_e( 'Course', 'learnkit' ); ?></th>
				<th><?php esc_html_e( 'Replies', 'learnkit' ); ?></th>
				<th><?php esc_html_e( 'Status', 'learnkit' ); ?></th>
				<th><?php esc_html_e( 'Date', 'learnkit' ); ?></th>
			</tr>
		</thead>
		<tbody>
		<?php foreach ( $questions as $q ) :
			$course_id_q = (int) get_post_meta( $q->ID, '_learnkit_qa_course_id', true );
			$replies     = (int) get_comments_number( $q->ID );
			$author      = get_userdata( $q->post_author );
		?>
			<tr>
				<td><strong><a href="<?php echo esc_url( \LearnKit\Admin\Screens::url( 'learnkit-qa', [ 'action' => 'view', 'id' => $q->ID ] ) ); ?>"><?php echo esc_html( $q->post_title ); ?></a></strong></td>
				<td><?php echo esc_html( $author ? $author->display_name : '—' ); ?></td>
				<td><?php echo $course_id_q ? esc_html( get_the_title( $course_id_q ) ) : '—'; ?></td>
				<td><?php echo esc_html( $replies ); ?></td>
				<td><span class="lk-status-badge lk-status-<?php echo esc_attr( $q->post_status ); ?>"><?php echo 'publish' === $q->post_status ? esc_html__( 'Answered', 'learnkit' ) : esc_html__( 'Pending', 'learnkit' ); ?></span></td>
				<td><?php echo esc_html( date_i18n( get_option( 'date_format' ), strtotime( $q->post_date ) ) ); ?></td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
	<?php
	echo wp_kses_post( paginate_links( [
		'total'   => $query->max_num_pages,
		'current' => $paged,
		'format'  => '',
		'base'    => str_replace( '999999999', '%#%', esc_url( \LearnKit\Admin\Screens::url( 'learnkit-qa', [ 'status' => $status, 'course_id' => $course_id, 'paged' => 999999999 ] ) ) ),
	] ) );
	?>
	<?php endif; ?>
</div>
