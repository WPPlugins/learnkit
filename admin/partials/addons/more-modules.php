<?php
/**
 * Add-ons page: the modules of LearnKit Premium, listed for information.
 * They are not part of this plugin; included by addons.php.
 *
 * @package LearnKit
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$learnkit_more_modules = [
	[ __( 'Certificates', 'learnkit' ), __( 'Certificate templates, PDF certificates with QR codes, and a public page to verify them.', 'learnkit' ) ],
	[ __( 'Course Bundles', 'learnkit' ), __( 'Sell several courses together at one price.', 'learnkit' ) ],
	[ __( 'Content Drip', 'learnkit' ), __( 'Release lessons to students on a schedule.', 'learnkit' ) ],
	[ __( 'Course Prerequisites', 'learnkit' ), __( 'Require other courses to be completed before a student enrolls.', 'learnkit' ) ],
	[ __( 'Multimedia Attachments', 'learnkit' ), __( 'Attach a downloadable file to a lesson.', 'learnkit' ) ],
	[ __( 'Grade Book', 'learnkit' ), __( 'Quiz and assignment grades for every student of a course in one table.', 'learnkit' ) ],
	[ __( 'Wishlist', 'learnkit' ), __( 'Students save courses to come back to later.', 'learnkit' ) ],
	[ __( 'Batch Management', 'learnkit' ), __( 'Run a course as cohorts with their own schedules and student lists.', 'learnkit' ) ],
	[ __( 'Live Classes', 'learnkit' ), __( 'Schedule live sessions with Zoom, Google Meet or Jitsi and track attendance.', 'learnkit' ) ],
	[ __( 'SCORM', 'learnkit' ), __( 'Import SCORM packages and track completion and scores.', 'learnkit' ) ],
	[ __( 'Import / Export', 'learnkit' ), __( 'Import and export students and quiz questions as CSV files.', 'learnkit' ) ],
	[ __( 'Payment Gateways', 'learnkit' ), __( 'Online payments with Stripe, PayPal and Razorpay.', 'learnkit' ) ],
	[ __( 'WooCommerce and Easy Digital Downloads', 'learnkit' ), __( 'Sell courses through WooCommerce or Easy Digital Downloads.', 'learnkit' ) ],
	[ __( 'Coupons', 'learnkit' ), __( 'Percentage, fixed-amount and free-enrollment coupons with usage limits and expiry dates.', 'learnkit' ) ],
	[ __( 'Refund Manager', 'learnkit' ), __( 'Refund requests from students, admin approval and refund windows per course.', 'learnkit' ) ],
	[ __( 'Multi Currency', 'learnkit' ), __( 'Prices in several currencies, with exchange rates and a currency switcher.', 'learnkit' ) ],
	[ __( 'Multi Instructor', 'learnkit' ), __( 'Several instructors per course, with revenue sharing and payouts.', 'learnkit' ) ],
	[ __( 'Affiliates', 'learnkit' ), __( 'Referral links and commissions for affiliates.', 'learnkit' ) ],
	[ __( 'Advanced Analytics', 'learnkit' ), __( 'Revenue, enrollment and quiz reports.', 'learnkit' ) ],
	[ __( 'Student Portfolio', 'learnkit' ), __( 'A public page with a student\'s completed courses and certificates.', 'learnkit' ) ],
	[ __( 'Membership Plugins', 'learnkit' ), __( 'Course access through Restrict Content Pro, Paid Memberships Pro, SureMembers or MemberPress.', 'learnkit' ) ],
	[ __( 'White Label', 'learnkit' ), __( 'Replace the LearnKit branding with your own.', 'learnkit' ) ],
	[ __( 'Groundhogg and SendGrid', 'learnkit' ), __( 'Add students to Groundhogg CRM and send LearnKit emails through SendGrid.', 'learnkit' ) ],
	[ __( 'WhatsApp Notifications', 'learnkit' ), __( 'Course notifications through the WhatsApp Business API.', 'learnkit' ) ],
	[ __( 'Elementor', 'learnkit' ), __( 'Elementor widgets and dynamic tags for LearnKit pages.', 'learnkit' ) ],
	[ __( 'Community', 'learnkit' ), __( 'Course discussions, lesson Q&A and an activity feed, with BuddyPress, FluentCommunity and DashPress integrations.', 'learnkit' ) ],
	[ __( 'Gamification', 'learnkit' ), __( 'Points, badges, a leaderboard, streaks, levels and a rewards store.', 'learnkit' ) ],
	[ __( 'Success Stories', 'learnkit' ), __( 'Students submit success stories that you approve and publish.', 'learnkit' ) ],
	[ __( 'Content Protection', 'learnkit' ), __( 'Video watermarks, signed URLs and a session lock.', 'learnkit' ) ],
	[ __( 'AI Engine', 'learnkit' ), __( 'AI course and quiz generation, a course chatbot and assignment feedback.', 'learnkit' ) ],
	[ __( 'Webhooks', 'learnkit' ), __( 'Send LearnKit events to other services.', 'learnkit' ) ],
	[ __( 'Translation and RTL', 'learnkit' ), __( 'Loco Translate integration and a right-to-left stylesheet.', 'learnkit' ) ],
	[ __( 'Physical Institute', 'learnkit' ), __( 'Classroom courses with branches, seat limits and attendance.', 'learnkit' ) ],
	[ __( 'Custom Video Player', 'learnkit' ), __( 'One player for YouTube, Vimeo and self-hosted video, with resume, subtitles and chapters.', 'learnkit' ) ],
	[ __( 'Media Management', 'learnkit' ), __( 'Store lesson media on BunnyCDN, Amazon S3 or Cloudflare R2.', 'learnkit' ) ],
	[ __( 'Speed Cache', 'learnkit' ), __( 'Query caching and asset minification.', 'learnkit' ) ],
	[ __( 'Mobile App API', 'learnkit' ), __( 'A REST API for the LearnKit mobile app.', 'learnkit' ) ],
];
?>
		<div class="lk-addon-more">
			<h2 class="lk-addon-section__title"><?php esc_html_e( 'More modules in LearnKit Premium', 'learnkit' ); ?></h2>
			<p class="lk-addon-more__intro">
				<?php esc_html_e( 'These modules are part of LearnKit Premium, a separate paid plugin. They are not included in this plugin, and everything above works without them.', 'learnkit' ); ?>
				<a href="https://learnkit.tech/pricing" target="_blank" rel="noopener"><?php esc_html_e( 'LearnKit Premium plans', 'learnkit' ); ?></a>
			</p>
			<ul class="lk-addon-more__list">
				<?php foreach ( $learnkit_more_modules as $learnkit_more_module ) : ?>
				<li><strong><?php echo esc_html( $learnkit_more_module[0] ); ?></strong> &mdash; <?php echo esc_html( $learnkit_more_module[1] ); ?></li>
				<?php endforeach; ?>
			</ul>
		</div>
