<?php

/**
 * Register custom user roles and capabilities.
 *
 * @package LearnKit\Core
 */
namespace LearnKit\Core;

if ( !defined( 'ABSPATH' ) ) {
    exit;
}
class Roles {
    /**
     * All LearnKit-specific capabilities.
     *
     * @var array
     */
    public static $caps = [
        'learnkit_manage_lms'          => 'Manage all LearnKit settings and data',
        'learnkit_edit_all_courses'    => 'Edit any course',
        'learnkit_delete_all_courses'  => 'Delete any course',
        'learnkit_manage_students'     => 'View and manage students',
        'learnkit_manage_enrollments'  => 'Enroll and unenroll students',
        'learnkit_manage_payments'     => 'View and refund orders',
        'learnkit_approve_instructors' => 'Approve or reject instructor applications',
        'learnkit_create_courses'      => 'Create new courses',
        'learnkit_edit_own_courses'    => 'Edit own courses',
        'learnkit_delete_own_courses'  => 'Delete own courses',
        'learnkit_publish_courses'     => 'Publish own courses',
        'learnkit_manage_own_quizzes'  => 'Create and edit quizzes for own courses',
        'learnkit_grade_assignments'   => 'Grade student assignment submissions',
        'learnkit_access_course'       => 'Access enrolled course content',
        'learnkit_take_quizzes'        => 'Take quizzes',
        'learnkit_submit_assignments'  => 'Submit assignments',
        'learnkit_post_reviews'        => 'Post course reviews',
        'learnkit_access_dashboard'    => 'Access the student dashboard',
    ];

    /**
     * Capabilities granted to the Administrator role: $caps plus, in the premium
     * edition, the capabilities of paid modules.
     *
     * @return array<string,string>
     */
    public static function caps() : array {
        $caps = self::$caps;
        return $caps;
    }

    /**
     * Register roles and assign capabilities. Called on plugin activation.
     */
    public static function register() {
        self::add_role_instructor();
        self::add_role_assistant_instructor();
        self::add_role_student();
        self::grant_admin_caps();
    }

    /**
     * Remove roles. Called on plugin uninstall.
     */
    public static function remove() {
        remove_role( 'learnkit_instructor' );
        remove_role( 'learnkit_assistant_instructor' );
        remove_role( 'learnkit_student' );
        remove_role( 'learnkit_affiliate' );
        // Physical Institute roles (premium, LearnKit\Modules\PhysicalRoles); no-op when they were never added.
        remove_role( 'learnkit_physical_teacher' );
        remove_role( 'learnkit_physical_admission_manager' );
        self::revoke_admin_caps();
    }

    // -----------------------------------------------------------------------
    // Role definitions
    // -----------------------------------------------------------------------
    private static function add_role_instructor() {
        remove_role( 'learnkit_instructor' );
        $caps = [
            'read'                        => true,
            'learnkit_create_courses'     => true,
            'learnkit_edit_own_courses'   => true,
            'learnkit_delete_own_courses' => true,
            'learnkit_publish_courses'    => true,
            'learnkit_manage_own_quizzes' => true,
            'learnkit_grade_assignments'  => true,
            'learnkit_manage_students'    => true,
            'learnkit_manage_enrollments' => true,
            'learnkit_access_dashboard'   => true,
        ];
        add_role( 'learnkit_instructor', __( 'Instructor', 'learnkit' ), $caps );
    }

    private static function add_role_assistant_instructor() {
        remove_role( 'learnkit_assistant_instructor' );
        $caps = [
            'read'                        => true,
            'learnkit_edit_own_courses'   => true,
            'learnkit_manage_own_quizzes' => true,
            'learnkit_grade_assignments'  => true,
            'learnkit_access_dashboard'   => true,
        ];
        add_role( 'learnkit_assistant_instructor', __( 'Assistant Instructor', 'learnkit' ), $caps );
    }

    private static function add_role_student() {
        remove_role( 'learnkit_student' );
        $caps = [
            'read'                        => true,
            'learnkit_access_course'      => true,
            'learnkit_take_quizzes'       => true,
            'learnkit_submit_assignments' => true,
            'learnkit_post_reviews'       => true,
            'learnkit_access_dashboard'   => true,
        ];
        add_role( 'learnkit_student', __( 'Student', 'learnkit' ), $caps );
    }

    /**
     * Grant all LearnKit capabilities to the WordPress Administrator role.
     */
    public static function grant_admin_caps() {
        $admin = get_role( 'administrator' );
        if ( !$admin ) {
            return;
        }
        foreach ( array_keys( self::caps() ) as $cap ) {
            $admin->add_cap( $cap );
        }
    }

    /**
     * Revoke LearnKit capabilities from Administrator on uninstall.
     */
    private static function revoke_admin_caps() {
        $admin = get_role( 'administrator' );
        if ( !$admin ) {
            return;
        }
        // Every learnkit_ capability, including any a previously installed edition added.
        foreach ( array_keys( (array) $admin->capabilities ) as $cap ) {
            if ( 0 === strpos( $cap, 'learnkit_' ) ) {
                $admin->remove_cap( $cap );
            }
        }
    }

}
