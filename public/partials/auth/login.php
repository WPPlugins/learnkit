<?php
/**
 * LearnKit — Login Page Template
 *
 * Rendered when the configured login page is visited.
 * Uses a full WordPress page wrapper (header/footer from active theme).
 *
 * @package LearnKit
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Allow pre-filling the redirect after login: public query var learnkit_redirect_to (legacy
// ?redirect_to= is mapped to it on this page). Validated as a same-site URL, and again after login.
$learnkit_redirect_qv = get_query_var( 'learnkit_redirect_to' );
$redirect_to      = is_string( $learnkit_redirect_qv ) && '' !== $learnkit_redirect_qv ? wp_validate_redirect( esc_url_raw( wp_unslash( $learnkit_redirect_qv ) ), '' ) : '';
$register_url     = \LearnKit\Modules\AuthPages::register_url();
$lostpassword_url = \LearnKit\Modules\AuthPages::lostpassword_url();
$site_name        = get_bloginfo( 'name' );
$logo_url         = get_site_icon_url( 80 );

learnkit_get_header();
?>
<div class="lk-auth-page lk-login-page">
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
			<h2 class="lk-auth-title"><?php esc_html_e( 'Welcome back', 'learnkit' ); ?></h2>
			<p class="lk-auth-subtitle"><?php esc_html_e( 'Sign in to continue learning', 'learnkit' ); ?></p>

			<!-- Notices -->
			<div id="lk-login-notice" class="lk-auth-notice" style="display:none" role="alert"></div>

			<?php \LearnKit\Modules\AuthPages::render_social_buttons( 'login' ); ?>

			<form id="lk-login-form" class="lk-auth-form" novalidate>
				<?php wp_nonce_field( 'learnkit_auth_nonce', 'nonce' ); ?>
				<input type="hidden" name="redirect_to" value="<?php echo esc_attr( $redirect_to ); ?>">

				<!-- Username / Email -->
				<div class="lk-auth-field">
					<label for="lk-login-log" class="lk-auth-label">
						<?php esc_html_e( 'Username or Email', 'learnkit' ); ?>
					</label>
					<div class="lk-auth-input-wrap">
						<span class="lk-auth-input-icon">
							<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
						</span>
						<input
							type="text"
							id="lk-login-log"
							name="log"
							class="lk-auth-input"
							placeholder="<?php esc_attr_e( 'Enter your username or email', 'learnkit' ); ?>"
							autocomplete="username"
							required
						>
					</div>
				</div>

				<!-- Password -->
				<div class="lk-auth-field">
					<div class="lk-auth-label-row">
						<label for="lk-login-pwd" class="lk-auth-label">
							<?php esc_html_e( 'Password', 'learnkit' ); ?>
						</label>
						<a href="<?php echo esc_url( $lostpassword_url ); ?>" class="lk-auth-forgot">
							<?php esc_html_e( 'Forgot password?', 'learnkit' ); ?>
						</a>
					</div>
					<div class="lk-auth-input-wrap">
						<span class="lk-auth-input-icon">
							<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
						</span>
						<input
							type="password"
							id="lk-login-pwd"
							name="pwd"
							class="lk-auth-input"
							placeholder="<?php esc_attr_e( 'Enter your password', 'learnkit' ); ?>"
							autocomplete="current-password"
							required
						>
						<button type="button" class="lk-auth-toggle-pwd" aria-label="<?php esc_attr_e( 'Show/hide password', 'learnkit' ); ?>">
							<svg class="lk-eye-show" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
							<svg class="lk-eye-hide" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="display:none"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94"/><path d="M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19"/><line x1="1" y1="1" x2="23" y2="23"/></svg>
						</button>
					</div>
				</div>

				<!-- Remember Me -->
				<div class="lk-auth-check-row">
					<label class="lk-auth-check-label">
						<input type="checkbox" name="rememberme" id="lk-rememberme" value="forever">
						<?php esc_html_e( 'Keep me signed in', 'learnkit' ); ?>
					</label>
				</div>

				<!-- Submit -->
				<button type="submit" id="lk-login-btn" class="lk-auth-btn">
					<span class="lk-btn-text"><?php esc_html_e( 'Sign In', 'learnkit' ); ?></span>
					<span class="lk-btn-spinner" style="display:none"></span>
				</button>
			</form>

			<!-- Register link -->
			<?php if ( $register_url ) : ?>
			<p class="lk-auth-switch">
				<?php esc_html_e( "Don't have an account?", 'learnkit' ); ?>
				<a href="<?php echo esc_url( $register_url ); ?>"><?php esc_html_e( 'Create one', 'learnkit' ); ?></a>
			</p>
			<?php endif; ?>
		</div>

	</div>
</div>
<?php learnkit_get_footer();
