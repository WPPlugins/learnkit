<?php
/**
 * LearnKit — Forgot Password Page Template
 *
 * @package LearnKit
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$login_url    = \LearnKit\Modules\AuthPages::login_url();
$register_url = \LearnKit\Modules\AuthPages::register_url();
$site_name    = get_bloginfo( 'name' );
$logo_url     = get_site_icon_url( 80 );

// ── Reset-password state ──────────────────────────────────────────────────
// The custom retrieve_password_message filter rewrites the WP reset email so
// users land here with ?learnkit_rp_action=rp&learnkit_rp_key=…&learnkit_rp_login=…
// (public query vars; the key itself is the verification, as in core). The
// new-password form is processed before output by AuthPages::handle_reset_password(),
// which redirects back with learnkit_rp_error (short | mismatch) or learnkit_rp_done=1.
$learnkit_rp_state = \LearnKit\Modules\AuthPages::reset_link_state();
$lk_rp_action = $learnkit_rp_state['action'];
$lk_rp_key    = $learnkit_rp_state['key'];
$lk_rp_login  = $learnkit_rp_state['login'];
$lk_rp_success = '1' === get_query_var( 'learnkit_rp_done' );
$lk_rp_mode   = $lk_rp_success || ( ( 'rp' === $lk_rp_action || 'resetpass' === $lk_rp_action ) && $lk_rp_key && $lk_rp_login );

$lk_rp_user        = null;
$lk_rp_invalid_key = '';
$lk_rp_error       = '';

if ( $lk_rp_mode && ! $lk_rp_success ) {
	$lk_rp_user = check_password_reset_key( $lk_rp_key, $lk_rp_login );
	if ( is_wp_error( $lk_rp_user ) ) {
		$lk_rp_invalid_key = $lk_rp_user->get_error_message();
		$lk_rp_user        = null;
	}

	$learnkit_rp_error_code = get_query_var( 'learnkit_rp_error' );
	if ( 'short' === $learnkit_rp_error_code ) {
		$lk_rp_error = __( 'Password must be at least 8 characters.', 'learnkit' );
	} elseif ( 'mismatch' === $learnkit_rp_error_code ) {
		$lk_rp_error = __( 'Passwords do not match.', 'learnkit' );
	}
}

learnkit_get_header();
?>
<div class="lk-auth-page lk-forgot-page">
	<div class="lk-auth-wrap">

		<!-- ── Brand ──────────────────────────────────────────────────── -->
		<div class="lk-auth-brand">
			<?php if ( $logo_url ) : ?>
			<img src="<?php echo esc_url( $logo_url ); ?>" alt="<?php echo esc_attr( $site_name ); ?>" class="lk-auth-logo">
			<?php endif; ?>
			<h1 class="lk-auth-site-name"><?php echo esc_html( $site_name ); ?></h1>
		</div>

		<!-- ── Card ───────────────────────────────────────────────────── -->
		<div class="lk-auth-card">

		<?php if ( $lk_rp_mode ) : ?>
			<!-- ════════ Reset password mode (link from email) ════════ -->
			<div class="lk-auth-icon-header">
				<span class="lk-auth-lock-icon">🔑</span>
			</div>

			<?php if ( $lk_rp_success ) : ?>
				<h2 class="lk-auth-title"><?php esc_html_e( 'Password updated', 'learnkit' ); ?></h2>
				<p class="lk-auth-subtitle"><?php esc_html_e( 'Your password has been reset. You can now sign in with your new password.', 'learnkit' ); ?></p>
				<a href="<?php echo esc_url( $login_url ); ?>" class="lk-auth-btn" style="display:block;text-align:center;text-decoration:none;margin-top:14px;">
					<?php esc_html_e( 'Login', 'learnkit' ); ?>
				</a>
			<?php elseif ( $lk_rp_invalid_key ) : ?>
				<h2 class="lk-auth-title"><?php esc_html_e( 'Reset link expired', 'learnkit' ); ?></h2>
				<p class="lk-auth-subtitle">
					<?php esc_html_e( 'This password reset link is invalid or has expired. Request a fresh one below.', 'learnkit' ); ?>
				</p>
				<?php
				$lk_rp_url = remove_query_arg( [ 'learnkit_rp_action', 'learnkit_rp_key', 'learnkit_rp_login', 'learnkit_rp_error', 'action', 'key', 'login' ] );
				?>
				<a href="<?php echo esc_url( $lk_rp_url ); ?>" class="lk-auth-btn" style="display:block;text-align:center;text-decoration:none;margin-top:14px;">
					<?php esc_html_e( 'Request a new link', 'learnkit' ); ?>
				</a>
			<?php else : ?>
				<h2 class="lk-auth-title"><?php esc_html_e( 'Set a new password', 'learnkit' ); ?></h2>
				<p class="lk-auth-subtitle">
					<?php
					/* translators: %s: account login/email */
					printf( esc_html__( 'Choose a new password for %s.', 'learnkit' ), '<strong>' . esc_html( $lk_rp_login ) . '</strong>' );
					?>
				</p>

				<?php if ( $lk_rp_error ) : ?>
				<div class="lk-auth-notice lk-auth-notice--error" role="alert" style="display:block;color:#b91c1c;background:#fef2f2;border:1px solid #fecaca;padding:10px 12px;border-radius:8px;margin-bottom:14px;font-size:13px;">
					<?php echo esc_html( $lk_rp_error ); ?>
				</div>
				<?php endif; ?>

				<form method="post" class="lk-auth-form" novalidate>
					<input type="hidden" name="lk_rp_nonce" value="<?php echo esc_attr( wp_create_nonce( 'learnkit_reset_password_' . $lk_rp_login ) ); ?>">

					<div class="lk-auth-field">
						<label for="lk-rp-pwd" class="lk-auth-label">
							<?php esc_html_e( 'New password', 'learnkit' ); ?> <span class="lk-req">*</span>
						</label>
						<input type="password" id="lk-rp-pwd" name="new_password" class="lk-auth-input lk-reg-pwd" autocomplete="new-password" minlength="8" required>
						<div class="lk-pwd-strength">
							<div class="lk-pwd-bar"><div class="lk-pwd-bar-fill lk-reg-pwd-bar"></div></div>
							<span class="lk-pwd-label lk-reg-pwd-label"></span>
						</div>
						<p class="lk-auth-hint" style="margin:4px 0 0;font-size:12px;color:#9ca3af;"><?php esc_html_e( 'Minimum 8 characters.', 'learnkit' ); ?></p>
					</div>

					<div class="lk-auth-field">
						<label for="lk-rp-pwd2" class="lk-auth-label">
							<?php esc_html_e( 'Confirm new password', 'learnkit' ); ?> <span class="lk-req">*</span>
						</label>
						<input type="password" id="lk-rp-pwd2" name="new_password_confirm" class="lk-auth-input" autocomplete="new-password" minlength="8" required>
					</div>

					<button type="submit" class="lk-auth-btn">
						<span class="lk-btn-text"><?php esc_html_e( 'Reset password', 'learnkit' ); ?></span>
					</button>
				</form>
			<?php endif; ?>

		<?php else : ?>
			<!-- ════════ Default mode — request reset link ════════ -->
			<div class="lk-auth-icon-header">
				<span class="lk-auth-lock-icon">🔒</span>
			</div>
			<h2 class="lk-auth-title"><?php esc_html_e( 'Forgot your password?', 'learnkit' ); ?></h2>
			<p class="lk-auth-subtitle"><?php esc_html_e( "Enter your email and we'll send you a reset link.", 'learnkit' ); ?></p>

			<!-- Notice -->
			<div id="lk-fp-notice" class="lk-auth-notice" style="display:none" role="alert"></div>

			<!-- Request form -->
			<form id="lk-fp-form" class="lk-auth-form" novalidate>
				<?php wp_nonce_field( 'learnkit_auth_nonce', 'nonce' ); ?>

				<div class="lk-auth-field">
					<label for="lk-fp-email" class="lk-auth-label">
						<?php esc_html_e( 'Email Address', 'learnkit' ); ?> <span class="lk-req">*</span>
					</label>
					<div class="lk-auth-input-wrap">
						<span class="lk-auth-input-icon">
							<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/><polyline points="22,6 12,13 2,6"/></svg>
						</span>
						<input
							type="email"
							id="lk-fp-email"
							name="user_login"
							class="lk-auth-input"
							placeholder="<?php esc_attr_e( 'Enter your account email', 'learnkit' ); ?>"
							autocomplete="email"
							required
						>
					</div>
				</div>

				<button type="submit" id="lk-fp-btn" class="lk-auth-btn">
					<span class="lk-btn-text"><?php esc_html_e( 'Send Reset Link', 'learnkit' ); ?></span>
					<span class="lk-btn-spinner" style="display:none"></span>
				</button>
			</form>

			<!-- Success state (shown after form submit, hides form) -->
			<div id="lk-fp-success" class="lk-fp-success-box" style="display:none">
				<div class="lk-fp-success-icon">📧</div>
				<h3><?php esc_html_e( 'Check your inbox!', 'learnkit' ); ?></h3>
				<p id="lk-fp-success-msg"></p>
				<p class="lk-auth-hint"><?php esc_html_e( "Didn't receive it? Check your spam folder or", 'learnkit' ); ?> <a href="#" id="lk-fp-retry"><?php esc_html_e( 'try again', 'learnkit' ); ?></a>.</p>
			</div>

			<!-- Back to login -->
			<p class="lk-auth-switch">
				<a href="<?php echo esc_url( $login_url ); ?>" class="lk-auth-back-link">
					← <?php esc_html_e( 'Back to Sign In', 'learnkit' ); ?>
				</a>
				<?php if ( get_option( 'users_can_register' ) && $register_url ) : ?>
				&nbsp;&nbsp;·&nbsp;&nbsp;
				<a href="<?php echo esc_url( $register_url ); ?>"><?php esc_html_e( 'Create an account', 'learnkit' ); ?></a>
				<?php endif; ?>
			</p>
		<?php endif; // $lk_rp_mode ?>
		</div>

	</div>
</div>
<?php learnkit_get_footer();
