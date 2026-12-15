<?php
/**
 * Archive template for learnkit_course CPT.
 * Delegates to the active course-listing template via the registry.
 *
 * @package LearnKit
 */

if ( ! defined( 'ABSPATH' ) ) exit;

$lk_template_slug = learnkit_resolve_course_template();
$lk_templates     = learnkit_course_templates();
$lk_listing_file  = learnkit_locate_course_partial( $lk_templates[ $lk_template_slug ]['listing'] );

if ( ! $lk_listing_file ) {
	$lk_listing_file = learnkit_locate_course_partial( 'course-listing.php' );
}

learnkit_get_header();
?>
<main id="primary" class="lk-archive-main site-main lk-arch--<?php echo esc_attr( $lk_template_slug ); ?>">
	<?php if ( $lk_listing_file ) include $lk_listing_file; ?>
</main>
<?php
learnkit_get_footer();
