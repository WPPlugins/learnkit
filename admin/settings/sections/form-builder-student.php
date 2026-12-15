<?php

/**
 * Settings section: Form Builder → Student Registration Form
 * @package LearnKit
 */
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
learnkit_heading( __( 'Student Registration Form', 'learnkit' ) );
learnkit_toggle_row( 'learnkit_student_form_enabled', __( 'Enable Student Registration Form', 'learnkit' ), __( 'Show a custom registration form for new students.', 'learnkit' ) );
learnkit_select_row( 'learnkit_student_approval', __( 'Student Approval Mode', 'learnkit' ), [
    'automatic' => __( 'Automatic (Instant approval)', 'learnkit' ),
    'manual'    => __( 'Manual Approval (Admin reviews each registration)', 'learnkit' ),
    'email'     => __( 'Email Verification Required', 'learnkit' ),
] );
learnkit_heading( __( 'Form Fields', 'learnkit' ) );
?>
<p style="font-size:12px;color:#6b7280;margin:0 0 12px;">
	<?php 
esc_html_e( 'Enable or disable individual fields in the student registration form. Drag to reorder.', 'learnkit' );
?>
</p>

<?php 
$student_fields = [
    'first_name'    => [
        'label' => __( 'First Name', 'learnkit' ),
        'core'  => true,
    ],
    'last_name'     => [
        'label' => __( 'Last Name', 'learnkit' ),
        'core'  => true,
    ],
    'email'         => [
        'label' => __( 'Email Address', 'learnkit' ),
        'core'  => true,
    ],
    'password'      => [
        'label' => __( 'Password', 'learnkit' ),
        'core'  => true,
    ],
    'phone'         => [
        'label' => __( 'Phone Number', 'learnkit' ),
        'core'  => false,
    ],
    'date_of_birth' => [
        'label' => __( 'Date of Birth', 'learnkit' ),
        'core'  => false,
    ],
    'gender'        => [
        'label' => __( 'Gender', 'learnkit' ),
        'core'  => false,
    ],
    'address'       => [
        'label' => __( 'Address', 'learnkit' ),
        'core'  => false,
    ],
    'city'          => [
        'label' => __( 'City', 'learnkit' ),
        'core'  => false,
    ],
    'country'       => [
        'label' => __( 'Country', 'learnkit' ),
        'core'  => false,
    ],
    'profile_photo' => [
        'label' => __( 'Profile Photo Upload', 'learnkit' ),
        'core'  => false,
    ],
    'bio'           => [
        'label' => __( 'Short Bio', 'learnkit' ),
        'core'  => false,
    ],
    'agreement'     => [
        'label' => __( 'Terms & Conditions Agreement', 'learnkit' ),
        'core'  => false,
    ],
    'newsletter'    => [
        'label' => __( 'Newsletter Opt-In', 'learnkit' ),
        'core'  => false,
    ],
];
$saved_fields = ( learnkit_decode_json_by_schema( learnkit_opt( 'learnkit_student_form_fields', '{}' ), [
    'type'  => 'map',
    'value' => [
        'type' => 'flag',
    ],
] ) ?: [] );
?>
<div style="border:1px solid #e5e7eb;border-radius:8px;overflow:hidden;">
<?php 
foreach ( $student_fields as $field_key => $field ) {
    $default = ( $field['core'] ? 1 : (( isset( $saved_fields[$field_key] ) ? (int) $saved_fields[$field_key] : 0 )) );
    $val = ( isset( $saved_fields[$field_key] ) ? (int) $saved_fields[$field_key] : $default );
    ?>
<div style="display:flex;align-items:center;justify-content:space-between;padding:10px 16px;border-bottom:1px solid #f3f4f6;">
	<div style="display:flex;align-items:center;gap:10px;">
		<span class="dashicons dashicons-menu" style="color:#9ca3af;cursor:grab;font-size:16px;width:16px;height:16px;"></span>
		<span style="font-size:13px;font-weight:500;color:#111827;">
			<?php 
    echo esc_html( $field['label'] );
    ?>
			<?php 
    if ( $field['core'] ) {
        ?><span style="font-size:10px;color:#6b7280;margin-left:6px;"><?php 
        esc_html_e( 'Required', 'learnkit' );
        ?></span><?php 
    }
    ?>
		</span>
	</div>
	<label class="lk-toggle" <?php 
    echo ( $field['core'] ? 'style="pointer-events:none;opacity:.7;"' : '' );
    ?>>
		<input type="checkbox"
		       name="learnkit_student_form_field_<?php 
    echo esc_attr( $field_key );
    ?>"
		       value="1"
		       <?php 
    checked( ( $field['core'] ? 1 : $val ) );
    ?>
		       <?php 
    echo ( $field['core'] ? 'disabled' : '' );
    ?>>
		<span class="lk-toggle__slider"></span>
	</label>
</div>
<?php 
}
?>
</div>

<?php 
// Social Login is paid; these settings are removed from the free edition.
if ( function_exists( 'learnkit_fs' ) ) {
}
learnkit_heading( __( 'After Registration', 'learnkit' ) );
learnkit_textarea_row(
    'learnkit_student_form_success_msg',
    __( 'Success Message', 'learnkit' ),
    __( 'Message shown to the student after completing registration.', 'learnkit' ),
    3
);
learnkit_toggle_row( 'learnkit_student_form_redirect', __( 'Redirect After Registration', 'learnkit' ), __( 'Redirect the student to a specific page instead of showing the success message.', 'learnkit' ) );
learnkit_page_row( 'learnkit_student_form_redirect_page', __( 'Redirect Page', 'learnkit' ), __( 'Page to redirect to after successful student registration.', 'learnkit' ) );