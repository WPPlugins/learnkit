<?php

/**
 * Dashboard tab — Profile.
 *
 * @package LearnKit
 */
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
$user = wp_get_current_user();
$phone = get_user_meta( $user->ID, 'learnkit_phone', true );
$bio = get_user_meta( $user->ID, 'description', true );
?>
<div class="lk-dash-tab" id="lk-tab-profile">

	<div class="lk-dash-tab-header">
		<h2><?php 
esc_html_e( 'My Profile', 'learnkit' );
?></h2>
	</div>

	<div id="lk-profile-msg" class="lk-notice" style="display:none;"></div>

	<div class="lk-profile-layout">

		<!-- Avatar column -->
		<div class="lk-profile-avatar-col">
			<img src="<?php 
echo esc_url( get_avatar_url( $user->ID, [
    'size' => 120,
] ) );
?>"
			     alt="<?php 
echo esc_attr( $user->display_name );
?>"
			     class="lk-profile-avatar" id="lk-profile-avatar-img">
			<p class="lk-profile-avatar-hint">
				<?php 
esc_html_e( 'Avatar is managed via', 'learnkit' );
?>
				<a href="https://en.gravatar.com/" target="_blank" rel="noopener">Gravatar</a>.
			</p>
		</div>

		<!-- Form column -->
		<form class="lk-profile-form" id="lk-profile-form">
			<?php 
wp_nonce_field( 'learnkit_dashboard', 'nonce' );
?>

			<div class="lk-field-row">
				<label class="lk-label" for="lk-display-name"><?php 
esc_html_e( 'Display Name', 'learnkit' );
?></label>
				<input type="text" id="lk-display-name" name="display_name"
				       class="lk-input" value="<?php 
echo esc_attr( $user->display_name );
?>" required>
			</div>

			<div class="lk-field-row">
				<label class="lk-label"><?php 
esc_html_e( 'Email Address', 'learnkit' );
?></label>
				<input type="email" class="lk-input" value="<?php 
echo esc_attr( $user->user_email );
?>" disabled>
				<span class="lk-field-hint"><?php 
esc_html_e( 'Contact your administrator to change email.', 'learnkit' );
?></span>
			</div>

			<div class="lk-field-row">
				<label class="lk-label" for="lk-phone"><?php 
esc_html_e( 'Phone', 'learnkit' );
?></label>
				<input type="tel" id="lk-phone" name="phone"
				       class="lk-input" value="<?php 
echo esc_attr( $phone );
?>">
			</div>

			<div class="lk-field-row">
				<label class="lk-label" for="lk-bio"><?php 
esc_html_e( 'Bio', 'learnkit' );
?></label>
				<textarea id="lk-bio" name="bio" class="lk-input" rows="4"><?php 
echo esc_textarea( $bio );
?></textarea>
			</div>

			<button type="submit" class="lk-btn lk-btn-primary" id="lk-profile-submit">
				<?php 
esc_html_e( 'Save Profile', 'learnkit' );
?>
			</button>
		</form>

<?php 
?>

	</div>

	<?php 
wp_enqueue_script( 'learnkit-dashboard-profile' );
wp_add_inline_script( 'learnkit-dashboard-profile', 'var learnkitDashboardProfile = ' . wp_json_encode( [
    'i18n' => [
        'saveProfile' => __( 'Save Profile', 'learnkit' ),
    ],
] ) . ';', 'before' );
?>

</div>
