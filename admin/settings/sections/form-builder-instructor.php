<?php
/**
 * Settings section: Form Builder → Instructor Registration Form
 * @package LearnKit
 */
if ( ! defined( 'ABSPATH' ) ) exit;

learnkit_heading( __( 'Instructor Registration Form', 'learnkit' ) );
learnkit_toggle_row( 'learnkit_instructor_form_enabled', __( 'Enable Instructor Registration Form', 'learnkit' ), __( 'Show a custom registration form for instructor applications.', 'learnkit' ) );
?>
<p style="font-size:12px;color:#6b7280;margin:0 0 12px;">
	<?php esc_html_e( 'Registering through this form creates a student account and an instructor application. Review applications on LearnKit > Instructors; the Instructor role is added when you approve one.', 'learnkit' ); ?>
</p>
<?php

learnkit_heading( __( 'Form Fields', 'learnkit' ) );
?>
<p style="font-size:12px;color:#6b7280;margin:0 0 12px;">
	<?php esc_html_e( 'Enable or disable individual fields in the instructor registration form. Drag to reorder.', 'learnkit' ); ?>
</p>

<?php
$instructor_fields = [
	'first_name'    => [ 'label' => __( 'First Name', 'learnkit' ),           'core' => true ],
	'last_name'     => [ 'label' => __( 'Last Name', 'learnkit' ),            'core' => true ],
	'email'         => [ 'label' => __( 'Email Address', 'learnkit' ),        'core' => true ],
	'password'      => [ 'label' => __( 'Password', 'learnkit' ),             'core' => true ],
	'phone'         => [ 'label' => __( 'Phone Number', 'learnkit' ),         'core' => false ],
	'bio'           => [ 'label' => __( 'Biography / Introduction', 'learnkit' ), 'core' => false ],
	'expertise'     => [ 'label' => __( 'Areas of Expertise', 'learnkit' ),   'core' => false ],
	'facebook'      => [ 'label' => __( 'Facebook URL', 'learnkit' ),         'core' => false ],
	'twitter'       => [ 'label' => __( 'Twitter / X URL', 'learnkit' ),      'core' => false ],
	'linkedin'      => [ 'label' => __( 'LinkedIn URL', 'learnkit' ),         'core' => false ],
	'website'       => [ 'label' => __( 'Personal Website', 'learnkit' ),     'core' => false ],
	'profile_photo' => [ 'label' => __( 'Profile Photo Upload', 'learnkit' ), 'core' => false ],
	'resume'        => [ 'label' => __( 'Resume / CV Upload', 'learnkit' ),   'core' => false ],
	'agreement'     => [ 'label' => __( 'Terms & Conditions Agreement', 'learnkit' ), 'core' => false ],
];

$saved_fields = learnkit_decode_json_by_schema( learnkit_opt( 'learnkit_instructor_form_fields', '{}' ), [ 'type' => 'map', 'value' => [ 'type' => 'flag' ] ] ) ?: [];
?>
<div style="border:1px solid #e5e7eb;border-radius:8px;overflow:hidden;">
<?php foreach ( $instructor_fields as $field_key => $field ) :
	$default = $field['core'] ? 1 : ( isset( $saved_fields[ $field_key ] ) ? (int) $saved_fields[ $field_key ] : 0 );
	$val     = isset( $saved_fields[ $field_key ] ) ? (int) $saved_fields[ $field_key ] : $default;
?>
<div style="display:flex;align-items:center;justify-content:space-between;padding:10px 16px;border-bottom:1px solid #f3f4f6;">
	<div style="display:flex;align-items:center;gap:10px;">
		<span class="dashicons dashicons-menu" style="color:#9ca3af;cursor:grab;font-size:16px;width:16px;height:16px;"></span>
		<span style="font-size:13px;font-weight:500;color:#111827;">
			<?php echo esc_html( $field['label'] ); ?>
			<?php if ( $field['core'] ) : ?><span style="font-size:10px;color:#6b7280;margin-left:6px;"><?php esc_html_e( 'Required', 'learnkit' ); ?></span><?php endif; ?>
		</span>
	</div>
	<label class="lk-toggle" <?php echo $field['core'] ? 'style="pointer-events:none;opacity:.7;"' : ''; ?>>
		<input type="checkbox"
		       name="learnkit_instructor_form_field_<?php echo esc_attr( $field_key ); ?>"
		       value="1"
		       <?php checked( $field['core'] ? 1 : $val ); ?>
		       <?php echo $field['core'] ? 'disabled' : ''; ?>>
		<span class="lk-toggle__slider"></span>
	</label>
</div>
<?php endforeach; ?>
</div>

<?php
learnkit_heading( __( 'After Submission', 'learnkit' ) );
learnkit_textarea_row( 'learnkit_instructor_form_success_msg', __( 'Success Message', 'learnkit' ), __( 'Message shown to the instructor after submitting the registration form.', 'learnkit' ), 3 );
learnkit_toggle_row( 'learnkit_instructor_form_redirect',      __( 'Redirect After Submission', 'learnkit' ), __( 'Redirect the instructor to a specific page instead of showing the success message.', 'learnkit' ) );
learnkit_page_row( 'learnkit_instructor_form_redirect_page',   __( 'Redirect Page', 'learnkit' ), __( 'Page to redirect to after successful form submission.', 'learnkit' ) );
