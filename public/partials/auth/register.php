<?php
/**
 * LearnKit — Register Page Template
 *
 * Fields are rendered dynamically from the form-builder settings
 * (learnkit_student_form_fields / learnkit_instructor_form_fields).
 *
 * @package LearnKit
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! get_option( 'users_can_register' ) ) {
	learnkit_get_header();
	echo '<div class="lk-auth-page"><div class="lk-auth-wrap"><div class="lk-auth-card" style="text-align:center;padding:40px 32px">';
	echo '<p>' . esc_html__( 'User registration is currently disabled on this site.', 'learnkit' ) . '</p>';
	if ( current_user_can( 'manage_options' ) ) {
		// Only administrators see where to switch it on.
		/* translators: 1: Settings > General URL, 2: Setup Wizard URL */
		$learnkit_reg_hint = __( 'Administrators: turn on "Anyone can register" under <a href="%1$s">Settings &gt; General</a> (Membership), or in the LearnKit <a href="%2$s">Setup Wizard</a>.', 'learnkit' );
		echo '<p style="font-size:13px;color:#666">' . wp_kses( sprintf( $learnkit_reg_hint, esc_url( admin_url( 'options-general.php' ) ), esc_url( admin_url( 'admin.php?page=learnkit-setup' ) ) ), [ 'a' => [ 'href' => [] ] ] ) . '</p>';
	}
	echo '</div></div></div>';
	learnkit_get_footer();
	return;
}

$login_url        = \LearnKit\Modules\AuthPages::login_url();
$lostpassword_url = \LearnKit\Modules\AuthPages::lostpassword_url();
$site_name        = get_bloginfo( 'name' );
$logo_url         = get_site_icon_url( 80 );

$allow_instructor = apply_filters( 'learnkit_allow_instructor_registration', false );
$student_enabled  = (int) get_option( 'learnkit_student_form_enabled', 1 ) !== 0;

$student_fields    = \LearnKit\Modules\AuthPages::get_enabled_fields( 'student' );
$instructor_fields = $allow_instructor ? \LearnKit\Modules\AuthPages::get_enabled_fields( 'instructor' ) : [];

/**
 * Render a single field. Core auth fields (first_name, last_name, email,
 * password) retain their special styled markup for icons / password strength.
 */
$render_field = function ( $key, $meta, $role ) {
	$id    = 'lk-reg-' . $role . '-' . str_replace( '_', '-', $key );
	$name  = $key; // posted name stays canonical
	$label = $meta['label'];
	$core  = ! empty( $meta['core'] );
	$type  = $meta['type'] ?? 'text';

	if ( 'first_name' === $key ) {
		?>
		<div class="lk-auth-field">
			<label for="<?php echo esc_attr( $id ); ?>" class="lk-auth-label"><?php echo esc_html( $label ); ?> <span class="lk-req">*</span></label>
			<input type="text" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" class="lk-auth-input" autocomplete="given-name" required>
		</div>
		<?php return;
	}
	if ( 'last_name' === $key ) {
		?>
		<div class="lk-auth-field">
			<label for="<?php echo esc_attr( $id ); ?>" class="lk-auth-label"><?php echo esc_html( $label ); ?></label>
			<input type="text" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" class="lk-auth-input" autocomplete="family-name">
		</div>
		<?php return;
	}
	if ( 'email' === $key ) {
		?>
		<div class="lk-auth-field">
			<label for="<?php echo esc_attr( $id ); ?>" class="lk-auth-label"><?php echo esc_html( $label ); ?> <span class="lk-req">*</span></label>
			<input type="email" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" class="lk-auth-input" autocomplete="email" required>
		</div>
		<?php return;
	}
	if ( 'password' === $key ) {
		?>
		<div class="lk-auth-field">
			<label for="<?php echo esc_attr( $id ); ?>" class="lk-auth-label"><?php echo esc_html( $label ); ?> <span class="lk-req">*</span></label>
			<input type="password" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" class="lk-auth-input lk-reg-pwd" autocomplete="new-password" required minlength="6">
			<div class="lk-pwd-strength">
				<div class="lk-pwd-bar"><div class="lk-pwd-bar-fill lk-reg-pwd-bar"></div></div>
				<span class="lk-pwd-label lk-reg-pwd-label"></span>
			</div>
		</div>
		<div class="lk-auth-field">
			<label for="<?php echo esc_attr( $id ); ?>-confirm" class="lk-auth-label"><?php esc_html_e( 'Confirm Password', 'learnkit' ); ?> <span class="lk-req">*</span></label>
			<input type="password" id="<?php echo esc_attr( $id ); ?>-confirm" name="password_confirm" class="lk-auth-input" autocomplete="new-password" required>
		</div>
		<?php return;
	}
	if ( 'textarea' === $type ) {
		?>
		<div class="lk-auth-field">
			<label for="<?php echo esc_attr( $id ); ?>" class="lk-auth-label"><?php echo esc_html( $label ); ?><?php if ( $core ) echo ' <span class="lk-req">*</span>'; ?></label>
			<textarea id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" class="lk-auth-input" rows="3"<?php echo $core ? ' required' : ''; ?>></textarea>
		</div>
		<?php return;
	}
	if ( 'select' === $type ) {
		?>
		<div class="lk-auth-field">
			<label for="<?php echo esc_attr( $id ); ?>" class="lk-auth-label"><?php echo esc_html( $label ); ?><?php if ( $core ) echo ' <span class="lk-req">*</span>'; ?></label>
			<select id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" class="lk-auth-input"<?php echo $core ? ' required' : ''; ?>>
				<option value=""><?php esc_html_e( 'Select…', 'learnkit' ); ?></option>
				<?php foreach ( ( $meta['options'] ?? [] ) as $v => $lbl ) : ?>
					<option value="<?php echo esc_attr( $v ); ?>"><?php echo esc_html( $lbl ); ?></option>
				<?php endforeach; ?>
			</select>
		</div>
		<?php return;
	}
	if ( 'file' === $type ) {
		?>
		<div class="lk-auth-field">
			<label for="<?php echo esc_attr( $id ); ?>" class="lk-auth-label"><?php echo esc_html( $label ); ?></label>
			<input type="file" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" class="lk-auth-input">
		</div>
		<?php return;
	}
	if ( 'checkbox' === $type ) {
		?>
		<div class="lk-auth-check-row">
			<label class="lk-auth-check-label">
				<input type="checkbox" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" value="1"<?php echo ( 'agreement' === $key ) ? ' required' : ''; ?>>
				<?php echo esc_html( $label ); ?>
			</label>
		</div>
		<?php return;
	}
	// text / email / url / tel / date / number
	$input_type = in_array( $type, [ 'text', 'email', 'url', 'tel', 'date', 'number' ], true ) ? $type : 'text';

	// Use the international phone widget for the configured "phone" field.
	if ( ( 'phone' === $key || 'tel' === $type ) && class_exists( '\LearnKit\Modules\ManualEnrollment' ) ) {
		?>
		<div class="lk-auth-field">
			<label class="lk-auth-label"><?php echo esc_html( $label ); ?><?php if ( $core ) echo ' <span class="lk-req">*</span>'; ?></label>
			<?php \LearnKit\Modules\ManualEnrollment::render_phone_field( $name, '', '', [ 'required' => $core ] ); ?>
		</div>
		<?php
		return;
	}
	// 20-char limit applies to free-text instructor profile fields per spec.
	$capped_keys = [ 'qualification', 'country', 'city', 'expertise' ];
	$maxlen      = in_array( $key, $capped_keys, true );
	?>
	<div class="lk-auth-field">
		<label for="<?php echo esc_attr( $id ); ?>" class="lk-auth-label"><?php echo esc_html( $label ); ?><?php if ( $core ) echo ' <span class="lk-req">*</span>'; ?></label>
		<input type="<?php echo esc_attr( $input_type ); ?>" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" class="lk-auth-input"<?php echo $core ? ' required' : ''; ?><?php echo $maxlen ? ' maxlength="20"' : ''; ?>>
	</div>
	<?php
};

learnkit_get_header();
?>
<div class="lk-auth-page lk-register-page">
	<div class="lk-auth-wrap">

		<div class="lk-auth-brand">
			<?php if ( $logo_url ) : ?>
				<img src="<?php echo esc_url( $logo_url ); ?>" alt="<?php echo esc_attr( $site_name ); ?>" class="lk-auth-logo">
			<?php endif; ?>
			<h1 class="lk-auth-site-name"><?php echo esc_html( $site_name ); ?></h1>
		</div>

		<div class="lk-auth-card">
			<h2 class="lk-auth-title"><?php esc_html_e( 'Create your account', 'learnkit' ); ?></h2>
			<p class="lk-auth-subtitle"><?php esc_html_e( 'Join thousands of learners today', 'learnkit' ); ?></p>

			<div id="lk-register-notice" class="lk-auth-notice" style="display:none" role="alert"></div>

			<?php \LearnKit\Modules\AuthPages::render_social_buttons( 'register' ); ?>

			<form id="lk-register-form" class="lk-auth-form" novalidate enctype="multipart/form-data">
				<?php wp_nonce_field( 'learnkit_auth_nonce', 'nonce' ); ?>

				<?php if ( $allow_instructor && $student_enabled ) : ?>
					<!-- Role toggle -->
					<div class="lk-auth-field">
						<label class="lk-auth-label"><?php esc_html_e( 'I want to join as', 'learnkit' ); ?></label>
						<div class="lk-auth-role-toggle">
							<label class="lk-role-option">
								<input type="radio" name="role" value="learnkit_student" checked>
								<span class="lk-role-card">
									<span class="lk-role-icon">🎓</span>
									<span class="lk-role-name"><?php esc_html_e( 'Student', 'learnkit' ); ?></span>
									<span class="lk-role-desc"><?php esc_html_e( 'Enroll in courses', 'learnkit' ); ?></span>
								</span>
							</label>
							<label class="lk-role-option">
								<input type="radio" name="role" value="learnkit_instructor">
								<span class="lk-role-card">
									<span class="lk-role-icon">🧑‍🏫</span>
									<span class="lk-role-name"><?php esc_html_e( 'Instructor', 'learnkit' ); ?></span>
									<span class="lk-role-desc"><?php esc_html_e( 'Create & sell courses', 'learnkit' ); ?></span>
								</span>
							</label>
						</div>
					</div>
				<?php elseif ( $allow_instructor && ! $student_enabled ) : ?>
					<input type="hidden" name="role" value="learnkit_instructor">
				<?php else : ?>
					<input type="hidden" name="role" value="learnkit_student">
				<?php endif; ?>

				<!-- Student fields -->
				<?php if ( $student_enabled ) : ?>
					<div class="lk-role-fields lk-role-fields--student">
						<?php foreach ( $student_fields as $key => $meta ) { $render_field( $key, $meta, 'student' ); } ?>
					</div>
				<?php endif; ?>

				<!-- Instructor fields -->
				<?php if ( $allow_instructor ) : ?>
					<div class="lk-role-fields lk-role-fields--instructor" style="<?php echo $student_enabled ? 'display:none' : ''; ?>">
						<?php foreach ( $instructor_fields as $key => $meta ) { $render_field( $key, $meta, 'instructor' ); } ?>
					</div>
				<?php endif; ?>

				<button type="submit" id="lk-register-btn" class="lk-auth-btn">
					<span class="lk-btn-text"><?php esc_html_e( 'Create Account', 'learnkit' ); ?></span>
					<span class="lk-btn-spinner" style="display:none"></span>
				</button>
			</form>

			<p class="lk-auth-switch">
				<?php esc_html_e( 'Already have an account?', 'learnkit' ); ?>
				<a href="<?php echo esc_url( $login_url ); ?>"><?php esc_html_e( 'Sign in', 'learnkit' ); ?></a>
			</p>
			<?php if ( $lostpassword_url ) : ?>
				<p class="lk-auth-switch" style="margin-top:8px">
					<a href="<?php echo esc_url( $lostpassword_url ); ?>" class="lk-auth-forgot">
						<?php esc_html_e( 'Forgot your password?', 'learnkit' ); ?>
					</a>
				</p>
			<?php endif; ?>
		</div>
	</div>
</div>

<?php wp_enqueue_script( 'learnkit-register-role' ); ?>
<?php
if ( class_exists( '\LearnKit\Modules\ManualEnrollment' ) ) {
	\LearnKit\Modules\ManualEnrollment::print_phone_assets();
}
learnkit_get_footer();
