<?php
/**
 * Add Instructor popup — single-step variant of the Add/Enroll Student flow.
 * Type-ahead search → existing pick → or fill form → create with instructor role.
 *
 * @package LearnKit
 */
if ( ! defined( 'ABSPATH' ) ) exit;

// Own name: this partial is included inside instructor-list.php, whose $nonce (approve / reject) must stay intact.
$learnkit_me_modal_nonce = wp_create_nonce( \LearnKit\Modules\ManualEnrollment::NONCE );
?>


<?php \LearnKit\Modules\ManualEnrollment::print_phone_assets(); ?>

<div id="lk-mi-modal" class="lk-me-modal" role="dialog" aria-modal="true" aria-labelledby="lk-mi-title">
	<div class="lk-me-dialog">
		<button type="button" class="lk-me-close" aria-label="<?php esc_attr_e( 'Close', 'learnkit' ); ?>">&times;</button>

		<header class="lk-me-header">
			<h2 id="lk-mi-title"><?php esc_html_e( 'Add Instructor', 'learnkit' ); ?></h2>
			<p style="margin:0;color:#64748b;font-size:12.5px;"><?php esc_html_e( 'Search for an existing user, or fill in the form to create a new instructor account.', 'learnkit' ); ?></p>
		</header>

		<div class="lk-me-notice" style="display:none;"></div>

		<section class="lk-me-step is-active" data-step="1">
			<label class="lk-me-label"><?php esc_html_e( 'Email', 'learnkit' ); ?></label>
			<div class="lk-me-search">
				<input type="email" id="lk-mi-email" autocomplete="off"
				       placeholder="<?php esc_attr_e( 'Type an email or name…', 'learnkit' ); ?>">
				<ul id="lk-mi-suggest" class="lk-me-suggest" role="listbox"></ul>
			</div>
			<p class="lk-me-hint"><?php esc_html_e( 'Existing users appear as you type. If no match, fill in the form to create a new instructor.', 'learnkit' ); ?></p>

			<div id="lk-mi-existing" class="lk-me-existing" style="display:none;">
				<div class="lk-me-existing__icon">✓</div>
				<div class="lk-me-existing__info">
					<strong id="lk-mi-existing-name"></strong>
					<span id="lk-mi-existing-email"></span>
				</div>
				<button type="button" class="button-link" id="lk-mi-existing-clear"><?php esc_html_e( 'Change', 'learnkit' ); ?></button>
			</div>

			<div id="lk-mi-newform" class="lk-me-newform" style="display:none;">
				<h3><?php esc_html_e( 'Create Instructor', 'learnkit' ); ?></h3>
				<p id="lk-mi-email-warn" class="lk-me-fielderr" hidden></p>

				<div class="lk-me-row">
					<label class="lk-me-label"><?php esc_html_e( 'Name', 'learnkit' ); ?> *</label>
					<input type="text" id="lk-mi-name" required disabled maxlength="40">
				</div>

				<div class="lk-me-row">
					<label class="lk-me-label"><?php esc_html_e( 'Contact Number', 'learnkit' ); ?> *</label>
					<?php \LearnKit\Modules\ManualEnrollment::render_phone_field( 'mi_phone', '', '', [ 'required' => true ] ); ?>
					<p id="lk-mi-phone-warn" class="lk-me-fielderr" hidden></p>
				</div>

				<!-- Gender (button group) -->
				<div class="lk-me-row">
					<label class="lk-me-label"><?php esc_html_e( 'Gender', 'learnkit' ); ?></label>
					<div class="lk-mi-btngroup" role="radiogroup" aria-label="<?php esc_attr_e( 'Gender', 'learnkit' ); ?>">
						<?php foreach ( [ 'male' => __( 'Male', 'learnkit' ), 'female' => __( 'Female', 'learnkit' ), 'other' => __( 'Others', 'learnkit' ) ] as $val => $lbl ) : ?>
						<button type="button" class="lk-mi-btn" data-gender="<?php echo esc_attr( $val ); ?>" role="radio" aria-checked="false">
							<?php echo esc_html( $lbl ); ?>
						</button>
						<?php endforeach; ?>
					</div>
					<input type="hidden" id="lk-mi-gender" name="gender" value="">
				</div>

				<div class="lk-mi-grid">
					<div>
						<label class="lk-me-label"><?php esc_html_e( 'Date of Birth', 'learnkit' ); ?></label>
						<input type="date" id="lk-mi-dob">
					</div>
					<div>
						<label class="lk-me-label"><?php esc_html_e( 'Qualification', 'learnkit' ); ?></label>
						<input type="text" id="lk-mi-qual" maxlength="20" placeholder="<?php esc_attr_e( 'e.g. M.Sc.', 'learnkit' ); ?>">
					</div>
				</div>

				<div class="lk-mi-grid">
					<div>
						<label class="lk-me-label"><?php esc_html_e( 'Country', 'learnkit' ); ?></label>
						<select id="lk-mi-country">
							<option value=""><?php esc_html_e( '— Select —', 'learnkit' ); ?></option>
							<?php foreach ( \LearnKit\Modules\ManualEnrollment::countries() as $iso => $info ) : ?>
							<option value="<?php echo esc_attr( $iso ); ?>"><?php echo esc_html( $info['flag'] . ' ' . $info['name'] ); ?></option>
							<?php endforeach; ?>
						</select>
					</div>
					<div>
						<label class="lk-me-label"><?php esc_html_e( 'City', 'learnkit' ); ?></label>
						<input type="text" id="lk-mi-city" maxlength="20">
					</div>
				</div>

				<div class="lk-me-row">
					<label class="lk-me-label"><?php esc_html_e( 'Expert Area', 'learnkit' ); ?></label>
					<input type="text" id="lk-mi-expertise" maxlength="20" placeholder="<?php esc_attr_e( 'e.g. Web Development', 'learnkit' ); ?>">
				</div>

				<div class="lk-me-row">
					<label class="lk-me-label"><?php esc_html_e( 'Password', 'learnkit' ); ?></label>
					<div class="lk-me-pwd">
						<input type="text" id="lk-mi-password" autocomplete="off" placeholder="<?php esc_attr_e( 'Will be auto-generated', 'learnkit' ); ?>" disabled>
						<button type="button" class="button" id="lk-mi-pwd-gen" disabled><?php esc_html_e( 'Auto-generate', 'learnkit' ); ?></button>
					</div>
					<label class="lk-me-check">
						<input type="checkbox" id="lk-mi-pwd-auto" checked disabled>
						<?php esc_html_e( 'Auto-generate a strong password and email it to the instructor', 'learnkit' ); ?>
					</label>
				</div>

				<button type="button" class="lk-btn lk-btn-primary" id="lk-mi-create" disabled><?php esc_html_e( 'Add Instructor', 'learnkit' ); ?></button>
			</div>

			<div id="lk-mi-promote-row" class="lk-me-actions" style="display:none;">
				<button type="button" class="lk-btn lk-btn-primary" id="lk-mi-promote"><?php esc_html_e( 'Promote to Instructor', 'learnkit' ); ?></button>
			</div>
		</section>
	</div>
</div>

<?php
wp_enqueue_script( 'learnkit-manual-instructor' );
wp_add_inline_script(
	'learnkit-manual-instructor',
	'var learnkitManualInstructor = ' . wp_json_encode(
		[
			'ajaxUrl' => admin_url( 'admin-ajax.php' ),
			'nonce'   => $learnkit_me_modal_nonce,
			'i18n'    => [
				'thisEmailIsAlready'        => __( 'This email is already registered. Pick the existing user from the list above.', 'learnkit' ),
				'thisContactNumberIs'       => __( 'This contact number is already registered.', 'learnkit' ),
				'willBeAutoGenerated'       => __( 'Will be auto-generated', 'learnkit' ),
				'min6Characters'            => __( 'Min. 6 characters', 'learnkit' ),
				'adding'                    => __( 'Adding…', 'learnkit' ),
				'addInstructor'             => __( 'Add Instructor', 'learnkit' ),
				'instructorAddedLoginEmail' => __( 'Instructor added. Login email sent. Reloading…', 'learnkit' ),
				'instructorAddedButThe'     => __( 'Instructor added, but the login email could not be sent. Check SMTP configuration.', 'learnkit' ),
				'couldNotCreateThe'         => __( 'Could not create the instructor.', 'learnkit' ),
				'thisUserAlreadyExists'     => __( 'This user already exists. Promote them via the Users screen → set role "Instructor".', 'learnkit' ),
			],
		]
	) . ';',
	'before'
);
?>
