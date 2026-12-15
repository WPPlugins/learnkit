<?php

/**
 * Manual Enrollment popup — admin-side flow:
 *   Step 1: lookup or create student
 *   Step 2: select course + enroll
 *
 * Included from student-list.php behind a Module_Registry::is_active() check.
 *
 * @package LearnKit
 */
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
// Own name: this partial is included inside other screens, whose $nonce must stay intact.
$learnkit_me_modal_nonce = wp_create_nonce( \LearnKit\Modules\ManualEnrollment::NONCE );
// Pull a small list of courses for the dropdown (admins typically have <500).
$courses = get_posts( [
    'post_type'      => 'learnkit_course',
    'post_status'    => ['publish', 'draft', 'private'],
    'posts_per_page' => 200,
    'orderby'        => 'title',
    'order'          => 'ASC',
] );
?>
<div id="lk-me-modal" class="lk-me-modal" role="dialog" aria-modal="true" aria-labelledby="lk-me-title">
	<div class="lk-me-dialog">
		<button type="button" class="lk-me-close" aria-label="<?php 
esc_attr_e( 'Close', 'learnkit' );
?>">&times;</button>

		<header class="lk-me-header">
			<h2 id="lk-me-title"><?php 
esc_html_e( 'Add / Enroll Student', 'learnkit' );
?></h2>
			<div class="lk-me-modes" role="tablist">
				<button type="button" class="lk-me-mode is-active" data-mode="single" role="tab" aria-selected="true"><?php 
esc_html_e( 'Single', 'learnkit' );
?></button>
				<button type="button" class="lk-me-mode" data-mode="bulk" role="tab" aria-selected="false"><?php 
esc_html_e( 'Bulk Enroll', 'learnkit' );
?></button>
			</div>
			<ol class="lk-me-steps">
				<li class="is-active" data-step="1"><span>1</span><?php 
esc_html_e( 'Student', 'learnkit' );
?></li>
				<li data-step="2"><span>2</span><?php 
esc_html_e( 'Course', 'learnkit' );
?></li>
			</ol>
		</header>

		<div class="lk-me-notice" style="display:none;"></div>

		<!-- ─── Step 1 ──────────────────────────────────────────────── -->
		<section class="lk-me-step is-active" data-step="1">
			<label class="lk-me-label"><?php 
esc_html_e( 'Student Email', 'learnkit' );
?></label>
			<div class="lk-me-search">
				<input type="email" id="lk-me-email" autocomplete="off"
				       placeholder="<?php 
esc_attr_e( 'Type an email or name…', 'learnkit' );
?>">
				<ul id="lk-me-suggest" class="lk-me-suggest" role="listbox"></ul>
			</div>
			<p class="lk-me-hint"><?php 
esc_html_e( 'Existing students appear as you type. If no match, fill in the form to create a new account.', 'learnkit' );
?></p>

			<!-- Selected existing user -->
			<div id="lk-me-existing" class="lk-me-existing" style="display:none;">
				<div class="lk-me-existing__icon">✓</div>
				<div class="lk-me-existing__info">
					<strong id="lk-me-existing-name"></strong>
					<span id="lk-me-existing-email"></span>
				</div>
				<button type="button" class="button-link" id="lk-me-existing-clear"><?php 
esc_html_e( 'Change', 'learnkit' );
?></button>
			</div>

			<!-- New user form -->
			<div id="lk-me-newform" class="lk-me-newform" style="display:none;">
				<h3><?php 
esc_html_e( 'Add Student', 'learnkit' );
?></h3>
				<p id="lk-me-email-warn" class="lk-me-fielderr" hidden></p>

				<div class="lk-me-row">
					<label class="lk-me-label"><?php 
esc_html_e( 'Name', 'learnkit' );
?> *</label>
					<input type="text" id="lk-me-name" required disabled>
				</div>

				<div class="lk-me-row">
					<label class="lk-me-label"><?php 
esc_html_e( 'Contact Number', 'learnkit' );
?> *</label>
					<?php 
\LearnKit\Modules\ManualEnrollment::render_phone_field(
    'me_phone',
    '',
    '',
    [
        'required' => true,
    ]
);
?>
					<p id="lk-me-phone-warn" class="lk-me-fielderr" hidden></p>
				</div>

				<div class="lk-me-row">
					<label class="lk-me-label"><?php 
esc_html_e( 'Password', 'learnkit' );
?></label>
					<div class="lk-me-pwd">
						<input type="text" id="lk-me-password" autocomplete="off" placeholder="<?php 
esc_attr_e( 'Enter or auto-generate', 'learnkit' );
?>" disabled>
						<button type="button" class="button" id="lk-me-pwd-gen" disabled><?php 
esc_html_e( 'Auto-generate', 'learnkit' );
?></button>
					</div>
					<label class="lk-me-check">
						<input type="checkbox" id="lk-me-pwd-auto" checked disabled>
						<?php 
esc_html_e( 'Auto-generate a strong password and email it to the student', 'learnkit' );
?>
					</label>
				</div>

				<button type="button" class="lk-btn lk-btn-primary" id="lk-me-create" disabled><?php 
esc_html_e( 'Add Student', 'learnkit' );
?></button>
			</div>

			<div class="lk-me-actions">
				<button type="button" class="lk-btn lk-btn-primary" id="lk-me-next" disabled><?php 
esc_html_e( 'Continue → Select Course', 'learnkit' );
?></button>
			</div>
		</section>

		<!-- ─── Step 2 ──────────────────────────────────────────────── -->
		<section class="lk-me-step" data-step="2">
			<p class="lk-me-summary">
				<?php 
esc_html_e( 'Enrolling:', 'learnkit' );
?>
				<strong id="lk-me-summary-name"></strong>
				<span id="lk-me-summary-email" class="lk-me-summary__email"></span>
			</p>

			<label class="lk-me-label"><?php 
esc_html_e( 'Course', 'learnkit' );
?> *</label>
			<select id="lk-me-course" class="lk-me-input">
				<option value=""><?php 
esc_html_e( '— Select a course —', 'learnkit' );
?></option>
				<?php 
foreach ( $courses as $c ) {
    ?>
				<option value="<?php 
    echo (int) $c->ID;
    ?>"><?php 
    echo esc_html( $c->post_title );
    ?></option>
				<?php 
}
?>
			</select>

<?php 
?>

			<div class="lk-me-actions">
				<button type="button" class="lk-btn lk-btn-outline" id="lk-me-back"><?php 
esc_html_e( '← Back', 'learnkit' );
?></button>
				<button type="button" class="lk-btn lk-btn-primary" id="lk-me-enroll"><?php 
esc_html_e( 'Enroll', 'learnkit' );
?></button>
			</div>
		</section>

		<!-- ─── Bulk Enroll panel (hidden until tab is clicked) ───────── -->
		<section class="lk-me-bulk" data-mode-panel="bulk" hidden>
			<label class="lk-me-label"><?php 
esc_html_e( 'Student Emails', 'learnkit' );
?> *</label>
			<textarea id="lk-me-bulk-emails" rows="6" class="lk-me-input"
			          placeholder="<?php 
esc_attr_e( "one email per line, e.g.\nalice@example.com\nbob@example.com", 'learnkit' );
?>"></textarea>
			<p class="lk-me-hint"><?php 
esc_html_e( 'Each student must already be registered. Use the Single tab to add a brand-new account.', 'learnkit' );
?></p>

			<div id="lk-me-bulk-errors" class="lk-me-bulk-errors" hidden></div>

			<label class="lk-me-label"><?php 
esc_html_e( 'Course', 'learnkit' );
?> *</label>
			<select id="lk-me-bulk-course" class="lk-me-input">
				<option value=""><?php 
esc_html_e( '— Select a course —', 'learnkit' );
?></option>
				<?php 
foreach ( $courses as $c ) {
    ?>
				<option value="<?php 
    echo (int) $c->ID;
    ?>"><?php 
    echo esc_html( $c->post_title );
    ?></option>
				<?php 
}
?>
			</select>

<?php 
?>

			<!-- Live progress (revealed while a chunked enrolment is running) -->
			<div id="lk-me-bulk-progress" class="lk-me-progress" hidden aria-live="polite">
				<div class="lk-me-progress-head">
					<span class="lk-me-progress-label" id="lk-me-bulk-progress-label"><?php 
esc_html_e( 'Enrolling…', 'learnkit' );
?></span>
					<span class="lk-me-progress-counter" id="lk-me-bulk-progress-counter">0 / 0</span>
				</div>
				<div class="lk-me-progress-track" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0">
					<div class="lk-me-progress-fill" id="lk-me-bulk-progress-fill" style="width:0%;"></div>
				</div>
			</div>

			<div class="lk-me-actions">
				<button type="button" class="lk-btn lk-btn-primary" id="lk-me-bulk-enroll"><?php 
esc_html_e( 'Enroll', 'learnkit' );
?></button>
			</div>
		</section>
	</div>
</div>


<?php 
\LearnKit\Modules\ManualEnrollment::print_phone_assets();
?>

<?php 
wp_enqueue_script( 'learnkit-manual-enrollment' );
wp_add_inline_script( 'learnkit-manual-enrollment', 'var learnkitManualEnrollment = ' . wp_json_encode( [
    'ajaxUrl' => admin_url( 'admin-ajax.php' ),
    'nonce'   => $learnkit_me_modal_nonce,
    'i18n'    => [
        'willBeAutoGenerated'      => __( 'Will be auto-generated', 'learnkit' ),
        'thisEmailIsAlready'       => __( 'This email is already registered. Search above to pick the existing student.', 'learnkit' ),
        'thisContactNumberIs'      => __( 'This contact number is already registered.', 'learnkit' ),
        'min6Characters'           => __( 'Min. 6 characters', 'learnkit' ),
        'emailAndNameAre'          => __( 'Email and name are required.', 'learnkit' ),
        'adding'                   => __( 'Adding…', 'learnkit' ),
        'addStudent'               => __( 'Add Student', 'learnkit' ),
        'studentCreatedLoginEmail' => __( 'Student created. Login email sent. Continue to select a course.', 'learnkit' ),
        'studentCreatedButThe'     => __( 'Student created, but the login email could not be sent. Check your SMTP configuration. Continue to select a course.', 'learnkit' ),
        'couldNotCreateThe'        => __( 'Could not create the student.', 'learnkit' ),
        'networkError'             => __( 'Network error.', 'learnkit' ),
        'pleasePickACourse'        => __( 'Please pick a course.', 'learnkit' ),
        'enrolling'                => __( 'Enrolling…', 'learnkit' ),
        'enroll'                   => __( 'Enroll', 'learnkit' ),
        'enrolled'                 => __( 'Enrolled.', 'learnkit' ),
        'couldNotEnrollThe'        => __( 'Could not enroll the student.', 'learnkit' ),
        'text'                     => __( "These emails aren't registered students:", 'learnkit' ),
        'linesThatAreNot'          => __( 'Lines that are not valid emails:', 'learnkit' ),
        'alreadyEnrolledSkipped'   => __( 'Already enrolled (skipped):', 'learnkit' ),
        'addAtLeastOne'            => __( 'Add at least one email.', 'learnkit' ),
        'pleaseSelectACourse'      => __( 'Please select a course.', 'learnkit' ),
        'noValidEmailsFound'       => __( 'No valid emails found.', 'learnkit' ),
        'bulkEnrollFailed'         => __( 'Bulk enroll failed.', 'learnkit' ),
        'stoppedDueToError'        => __( 'Stopped due to error', 'learnkit' ),
        'studentSEnrolled'         => __( 'student(s) enrolled.', 'learnkit' ),
        'skippedSeeDetailsBelow'   => __( 'skipped — see details below.', 'learnkit' ),
        'completed'                => __( 'Completed', 'learnkit' ),
    ],
] ) . ';', 'before' );