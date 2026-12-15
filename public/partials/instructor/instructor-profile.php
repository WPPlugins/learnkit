<?php
/**
 * Public Instructor Profile Page
 *
 * URL: /instructor/{username}/
 * Accessed via $learnkit_instructor_profile global set in \LearnKit\Modules\InstructorManager::template_include()
 *
 * @package LearnKit
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

global $learnkit_instructor_profile;
$user = $learnkit_instructor_profile;

if ( ! $user || ! $user->ID ) {
	wp_safe_redirect( home_url() );
	exit;
}

$profile      = \LearnKit\Modules\InstructorManager::get_profile( $user->ID );
$course_ids   = \LearnKit\Modules\InstructorManager::get_instructor_courses( $user->ID );
$avatar_url   = get_avatar_url( $user->ID, [ 'size' => 120 ] );
$stats        = \LearnKit\Modules\InstructorManager::get_dashboard_stats( $user->ID );

// The social links and the empty-courses notice use dashicons, which WordPress loads on the
// front end only with the toolbar (logged-in users).
wp_enqueue_style( 'dashicons' );

learnkit_get_header();
?>

<div class="lk-instructor-profile" style="max-width:960px;margin:40px auto;padding:0 16px;">

	<!-- Profile Header -->
	<div style="background:#fff;border:1px solid #e0e0e0;border-radius:10px;padding:32px;margin-bottom:24px;display:flex;gap:28px;flex-wrap:wrap;align-items:flex-start;">

		<img src="<?php echo esc_url( $avatar_url ); ?>" alt="<?php echo esc_attr( $user->display_name ); ?>"
			style="width:120px;height:120px;border-radius:50%;object-fit:cover;flex-shrink:0;">

		<div style="flex:1;min-width:200px;">
			<h1 style="margin:0 0 4px;font-size:26px;"><?php echo esc_html( $user->display_name ); ?></h1>

			<?php if ( $profile['expertise'] ) : ?>
			<p style="margin:0 0 12px;font-size:14px;color:#3b82f6;font-weight:600;">
				<?php echo esc_html( $profile['expertise'] ); ?>
			</p>
			<?php endif; ?>

			<!-- Stats row -->
			<div style="display:flex;gap:24px;flex-wrap:wrap;margin-bottom:16px;">
				<div style="text-align:center;">
					<strong style="display:block;font-size:20px;"><?php echo esc_html( count( $course_ids ) ); ?></strong>
					<span style="font-size:12px;color:#888;"><?php esc_html_e( 'Courses', 'learnkit' ); ?></span>
				</div>
				<div style="text-align:center;">
					<strong style="display:block;font-size:20px;"><?php echo esc_html( number_format( $stats['student_count'] ) ); ?></strong>
					<span style="font-size:12px;color:#888;"><?php esc_html_e( 'Students', 'learnkit' ); ?></span>
				</div>
				<div style="text-align:center;">
					<strong style="display:block;font-size:20px;">
						<?php echo esc_html( number_format( (float) ( $stats['avg_rating'] ?? 0 ), 1 ) ); ?>
						<span style="color:#f59e0b;">★</span>
					</strong>
					<span style="font-size:12px;color:#888;"><?php esc_html_e( 'Rating', 'learnkit' ); ?></span>
				</div>
			</div>

			<?php if ( $profile['bio'] ) : ?>
			<p style="margin:0;color:#444;line-height:1.7;font-size:14px;">
				<?php echo wp_kses_post( $profile['bio'] ); ?>
			</p>
			<?php endif; ?>

			<!-- Social links -->
			<?php
			$socials = [
				'twitter'  => [ __( 'Twitter', 'learnkit' ),  'dashicons-twitter' ],
				'linkedin' => [ __( 'LinkedIn', 'learnkit' ), 'dashicons-linkedin' ],
				'github'   => [ __( 'GitHub', 'learnkit' ),   'dashicons-code-standards' ],
				'youtube'  => [ __( 'YouTube', 'learnkit' ),  'dashicons-video-alt3' ],
			];
			$has_social = false;
			foreach ( $socials as $key => $_ ) {
				if ( ! empty( $profile[ 'social_' . $key ] ) ) { $has_social = true; break; }
			}
			if ( $has_social ) :
			?>
			<div style="margin-top:14px;display:flex;gap:10px;flex-wrap:wrap;">
				<?php foreach ( $socials as $key => [ $label, $icon ] ) :
					$url = $profile[ 'social_' . $key ] ?? '';
					if ( ! $url ) continue;
				?>
				<a href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener noreferrer"
					style="display:inline-flex;align-items:center;gap:4px;font-size:12px;color:#555;border:1px solid #d0d0d0;border-radius:4px;padding:4px 10px;text-decoration:none;">
					<span class="dashicons <?php echo esc_attr( $icon ); ?>" style="font-size:14px;width:14px;height:14px;"></span>
					<?php echo esc_html( $label ); ?>
				</a>
				<?php endforeach; ?>
				<?php if ( $profile['website'] ) : ?>
				<a href="<?php echo esc_url( $profile['website'] ); ?>" target="_blank" rel="noopener noreferrer"
					style="display:inline-flex;align-items:center;gap:4px;font-size:12px;color:#555;border:1px solid #d0d0d0;border-radius:4px;padding:4px 10px;text-decoration:none;">
					<span class="dashicons dashicons-admin-site" style="font-size:14px;width:14px;height:14px;"></span>
					<?php esc_html_e( 'Website', 'learnkit' ); ?>
				</a>
				<?php endif; ?>
			</div>
			<?php endif; ?>
		</div>
	</div>

	<!-- Courses by this instructor -->
	<?php if ( ! empty( $course_ids ) ) : ?>
	<h2 style="font-size:20px;margin-bottom:16px;"><?php esc_html_e( 'Courses', 'learnkit' ); ?></h2>
	<div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(260px,1fr));gap:20px;">
		<?php foreach ( $course_ids as $course_id ) :
			$course = get_post( $course_id );
			if ( ! $course || 'publish' !== $course->post_status ) continue;
			$thumb = get_the_post_thumbnail_url( $course_id, 'medium' );
			$price = (float) get_post_meta( $course_id, '_learnkit_price', true );
		?>
		<a href="<?php echo esc_url( get_permalink( $course_id ) ); ?>"
			style="display:block;background:#fff;border:1px solid #e0e0e0;border-radius:8px;overflow:hidden;text-decoration:none;color:inherit;transition:box-shadow .2s;"
			onmouseover="this.style.boxShadow='0 4px 12px rgba(0,0,0,.1)'"
			onmouseout="this.style.boxShadow='none'">
			<?php if ( $thumb ) : ?>
			<img src="<?php echo esc_url( $thumb ); ?>" alt="<?php echo esc_attr( $course->post_title ); ?>"
				style="width:100%;height:150px;object-fit:cover;display:block;">
			<?php else : ?>
			<div style="height:150px;background:#f0f0f0;display:flex;align-items:center;justify-content:center;">
				<span class="dashicons dashicons-welcome-learn-more" style="font-size:40px;color:#ccc;"></span>
			</div>
			<?php endif; ?>
			<div style="padding:14px 16px;">
				<h3 style="margin:0 0 6px;font-size:15px;font-weight:600;line-height:1.3;">
					<?php echo esc_html( $course->post_title ); ?>
				</h3>
				<p style="margin:0;font-weight:700;font-size:14px;color:#1d4ed8;">
					<?php echo $price > 0
						? esc_html( get_option( 'learnkit_currency_symbol', '$' ) . number_format( $price, 2 ) )
						: esc_html__( 'Free', 'learnkit' ); ?>
				</p>
			</div>
		</a>
		<?php endforeach; ?>
	</div>
	<?php endif; ?>

</div>

<?php learnkit_get_footer();
