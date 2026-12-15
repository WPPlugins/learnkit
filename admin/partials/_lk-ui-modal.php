<?php
/**
 * Reusable themed UI modal helper.
 *
 * Drops a single global `window.learnkitUI` with three Promise-returning methods:
 *   learnkitUI.alert({ title, message, okLabel })           -> Promise<void>
 *   learnkitUI.confirm({ title, message, okLabel, danger }) -> Promise<bool>
 *   learnkitUI.select({ title, message, options, okLabel }) -> Promise<value|null>
 *
 * Replaces native `alert()`, `confirm()`, and `prompt()` calls so admin
 * dialogs match the plugin's color scheme and chrome.
 *
 * Safe to include multiple times per page — initialisation is guarded.
 *
 * Styles and script: admin/css/learnkit-ui.css + admin/js/learnkit-ui.js
 * (handle learnkit-ui, registered by Admin::register_shared_assets()).
 *
 * @package LearnKit
 */
if ( ! defined( 'ABSPATH' ) ) exit;
?>
<div id="lk-ui-modal" class="lk-ui-modal" role="dialog" aria-modal="true" hidden>
	<div class="lk-ui-modal__dialog" role="document">
		<button type="button" class="lk-ui-modal__close" aria-label="<?php esc_attr_e( 'Close', 'learnkit' ); ?>">&times;</button>
		<h3 class="lk-ui-modal__title"></h3>
		<div class="lk-ui-modal__body"></div>
		<div class="lk-ui-modal__list" hidden></div>
		<div class="lk-ui-modal__actions">
			<button type="button" class="lk-ui-modal__cancel"><?php esc_html_e( 'Cancel', 'learnkit' ); ?></button>
			<button type="button" class="lk-ui-modal__ok"><?php esc_html_e( 'OK', 'learnkit' ); ?></button>
		</div>
	</div>
</div>
<?php
wp_enqueue_script( 'learnkit-ui' );
// Admin screens enqueue the stylesheet in <head>; a front-end template that
// includes this partial after <head> prints the stylesheet link here.
if ( did_action( 'wp_head' ) || did_action( 'admin_head' ) ) {
	wp_print_styles( 'learnkit-ui' );
} else {
	wp_enqueue_style( 'learnkit-ui' );
}
