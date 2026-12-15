=== LearnKit ===
Contributors: digitlahub, freemius
Tags: lms, elearning, online courses, learning management, courses
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 1.4.11
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Build online courses with lessons, quizzes and assignments, accept offline payments and manage students from your WordPress dashboard.

== Description ==

LearnKit is a learning management system (LMS) for WordPress. Create courses, organise them into sections and lessons, test students with quizzes and assignments, take payments offline, and follow every student's progress, all from your WordPress dashboard.

The free plugin is complete on its own: there is no limit on courses, lessons or students, and nothing in it expires.

= Courses and lessons =

* Unlimited courses, sections and lessons, arranged with a drag-and-drop curriculum builder
* Lesson types: text, video (YouTube, Vimeo, Bunny Stream or self-hosted), audio, PDF, embedded content, quiz and assignment
* Free preview lessons for visitors who are not enrolled
* Course reviews and ratings
* Lesson Q&A between students and instructors, and optional personal lesson notes
* Progress tracking per lesson and per course
* A waitlist for full courses that moves students in automatically when a seat opens

= Quizzes =

* Six question types: multiple choice, multiple select, true/false, fill in the blank, image choice and hotspot
* Question banks to reuse questions across quizzes
* Time limits, pass mark, retake limits, question shuffling and answer review
* Automatic grading, plus manual grading of attempts from the admin

= Assignments =

* File-upload submissions with due dates and late-submission flags
* Manual grading with written feedback

= Enrollment and payments =

* Free courses with one-click enrollment
* Paid courses through a built-in cart and checkout using offline payment (for example bank transfer)
* Payment verification: students upload proof of payment, an admin approves it, and enrollment is granted
* Manual enrollment of students by an administrator

= Students and instructors =

* Front-end student dashboard with enrolled courses, progress and profile
* Student management in the admin: list, profiles and enrollments
* Instructor applications with admin approval, and an instructor dashboard
* Front-end login, registration and password reset pages, plus an optional login icon in the menu
* Setup wizard for the first configuration

= Notifications =

* Email notifications for enrollment, lesson, quiz, assignment and order events
* On-site notification bell for logged-in users

= Design and site building =

* LearnKit section in the WordPress Customizer: colours, typography, layout and dark mode
* Gutenberg blocks: course grid, enrollment button, instructor card, progress bar, course reviews and countdown
* Shortcodes for course lists, the student dashboard, cart, checkout, payment verification, login, registration and password reset

= Optional tracking =

* Google Analytics 4 and Meta (Facebook) Pixel integration, active only when you enter your own ID

= Upgrade options =

Paid plans available from learnkit.tech add further modules to LearnKit. They are optional: everything listed above works in this free plugin without a licence or an account.

= External services =

LearnKit itself does not send data anywhere by default. The services below are contacted only in the situations described.

**Google Fonts** (fonts.googleapis.com, fonts.gstatic.com)
Used to load LearnKit's heading and body fonts (chosen in Appearance → Customize → LearnKit → Typography). On the front end the fonts are loaded only when you turn on "Load LearnKit Font" in LearnKit → Settings → General (off by default); in the Customizer preview the selected font is loaded while you preview it. When a page loads the fonts, the visitor's browser requests the font files from Google, which receives the visitor's IP address and browser details. Terms: https://policies.google.com/terms — Privacy: https://policies.google.com/privacy

**Google Analytics (gtag.js)** (www.googletagmanager.com)
Used for site analytics, only when the site owner enters a Google Analytics 4 Measurement ID in the LearnKit settings. Every front-end page then loads gtag.js from Google and sends page views together with LearnKit events: enrollment (course ID, course title, enrollment method) and course completion (course ID and title). Google also receives the visitor's IP address, browser details and its own cookies. Terms: https://marketingplatform.google.com/about/analytics/terms/us/ — Privacy: https://policies.google.com/privacy

**Meta (Facebook) Pixel** (connect.facebook.net, www.facebook.com)
Used for ad conversion tracking, only when the site owner enters a Meta Pixel ID in the LearnKit settings. Every front-end page then loads the Pixel script from Meta and sends a page view, plus course views and enrollments (course ID, course title, price and currency). Meta also receives the visitor's IP address, browser details and its own cookies. Terms: https://www.facebook.com/legal/terms — Privacy: https://www.facebook.com/privacy/policy/

**Gravatar** (secure.gravatar.com)
Gravatar is the avatar service by Automattic that WordPress uses for profile pictures. LearnKit shows WordPress avatars of instructors and students on course pages and course cards, instructor profiles, student and instructor dashboards, reviews, Q&A, and LearnKit's admin screens (student, enrollment, order and instructor lists). Whenever a page shows a user's avatar, the visitor's browser loads the picture from Gravatar and sends a hash of that user's email address (MD5, or SHA-256 from WordPress 6.8), the picture size, and the visitor's IP address and browser details. LearnKit takes avatars from WordPress, so a plugin that replaces Gravatar with local pictures applies to LearnKit too. Terms: https://automattic.com/tos/ — Privacy: https://automattic.com/privacy/

**YouTube** (www.youtube-nocookie.com)
Used to play lesson videos and course intro videos whose source is YouTube. When a student opens such a lesson, or anyone (including visitors who are not logged in) opens a course page whose intro video is on YouTube, the video is embedded from YouTube's privacy-enhanced domain and the browser sends the video ID, IP address and browser details to YouTube. Terms: https://www.youtube.com/t/terms — Privacy: https://policies.google.com/privacy

**Vimeo** (player.vimeo.com)
Used to play lesson videos and course intro videos whose source is Vimeo. When a student opens such a lesson, or anyone opens a course page whose intro video is on Vimeo, the Vimeo player is embedded and the browser sends the video ID, IP address and browser details to Vimeo. Terms: https://vimeo.com/terms — Privacy: https://vimeo.com/privacy

**Bunny Stream** (iframe.mediadelivery.net)
Used to play lesson and course videos whose source is Bunny Stream (BunnyCDN). When a student opens such a lesson, the Bunny Stream player is embedded and the student's browser sends the video library ID, the video ID, its IP address and browser details to Bunny. Terms: https://bunny.net/tos/ — Privacy: https://bunny.net/privacy/

**Freemius** (api.freemius.com, wp.freemius.com, checkout.freemius.com)
LearnKit uses the Freemius SDK for licensing, optional usage data and upgrades. After activation an opt-in screen is shown; usage data is sent only if a site administrator opts in. One exception: if an administrator fills in the optional feedback form shown when LearnKit is deactivated, the chosen reason, any text entered and an anonymous site identifier are sent to Freemius even without opt-in. After opt-in, Freemius receives the site URL and title, the WordPress and PHP versions, the site language, the LearnKit and SDK versions and whether LearnKit is active, deactivated or uninstalled, the administrator's name and email address and, if the administrator allows it, the list of plugins and themes. Freemius is also contacted when an administrator activates a licence key (the key and the site details above) or opens the plugin's pricing or checkout page, which is loaded from Freemius. Terms: https://freemius.com/terms/ — Privacy: https://freemius.com/privacy/

Video and audio lessons, and course intro videos, can also play a direct media file (for example .mp4, .webm or .mp3) from an address a course author enters; the browser of whoever opens the lesson or course page requests the file from that address. PDF and HTML lessons are served from your own site's uploads.

Course descriptions and lesson content are shown through WordPress's content filters, so a link that an author places on its own line, or an embed block, is turned into an embed by WordPress itself (oEmbed): your server asks the provider (for example YouTube or X) for the embed code, and the visitor's browser then loads the provider's player. Only content that authors add this way is embedded.

= Third-party libraries =

LearnKit includes the following libraries:

* SortableJS 1.15.7 — MIT License — https://github.com/SortableJS/Sortable (admin/js/sortable.min.js, curriculum and list reordering; licence in admin/js/sortable.LICENSE.txt)
* Chart.js 4.6.1 — MIT License — https://www.chartjs.org/ (admin/js/vendor/chart.umd.min.js, admin dashboard charts)
* Feather Icons — MIT License, (c) Cole Bemis — https://feathericons.com/ (inline SVG icons in the admin and on the login and quiz screens)
* Freemius WordPress SDK 2.13.5 — GPLv3 — https://github.com/Freemius/wordpress-sdk (vendor/freemius). Its pricing page script bundles React 17.0.2 (MIT), Font Awesome Free 5.15.4 (icons CC BY 4.0, fonts SIL OFL 1.1, code MIT), object-assign (MIT) and is-buffer (MIT), as listed in vendor/freemius/assets/js/pricing/freemius-pricing.js.LICENSE.txt.

== Installation ==

1. Upload the plugin files to `/wp-content/plugins/learnkit/`
2. Activate the plugin through the Plugins menu in WordPress
3. Go to LearnKit → Setup Wizard to configure your LMS

== Frequently Asked Questions ==

= Is LearnKit free? =
Yes. This plugin is free, with no limit on courses, lessons or students, and nothing in it expires.

= Do I need an account or a licence key? =
No. Everything described on this page works without an account or a licence key. The opt-in screen shown after activation is optional and can be skipped.

= How do students pay for a course? =
Students place an order at checkout using offline payment (for example bank transfer) and upload a proof of payment. An administrator reviews it under LearnKit → Payment Confirmations; once it is approved the student is enrolled.

= Do my existing shortcodes still work? =
Yes. LearnKit shortcodes now start with learnkit_ (for example [learnkit_login] and [learnkit_cart]). The older tags still work, and pages that use them are updated automatically.

== Screenshots ==

1. Course management dashboard
2. Drag-and-drop curriculum builder
3. Student learning interface
4. Quiz builder
5. Payment confirmations: review uploaded payment proofs and approve enrollments

== Changelog ==

= 1.4.11 =
* Fixed: database setup queries and the database status screen follow WordPress coding standards

= 1.4.10 =
* Fixed: the readme now lists Gravatar (profile pictures) and course intro videos under External services
* Fixed: the instructors, reviews and rating of a password-protected, private or unpublished course are no longer shown through the REST API, the course catalog, the Course Reviews block or the course template tags to visitors who have not entered the password or cannot edit the course
* Fixed: lessons and quizzes can no longer be listed through a post type archive or feed address, and the course page and player no longer show the titles of unpublished curriculum items to students
* Fixed: database tables are created on older MySQL and MariaDB servers; if a table cannot be created, administrators see which one and why, with a button to retry

= 1.4.9 =
* Fixed: a quiz, an assignment and a lesson with the same ID number can now be in one course, and each one is linked, opened, tracked and counted on its own
* Fixed: the right-to-left stylesheet now loads on LearnKit pages of right-to-left sites, and only there
* Fixed: the dismiss button of the registration notice can be clicked on every LearnKit screen
* Fixed: the premium Physical Teacher and Physical Admission Manager roles are removed when the plugin is uninstalled

= 1.4.8 =
* Fixed: quiz and assignment links work with plain permalinks
* Fixed: quiz list in the REST API returns published quizzes to learners
* Fixed: premium checkout links that expired now go to the courses page instead of a blank page
* Fixed: the premium Stripe webhook answers only on its own endpoint and no longer stops other requests
* Fixed: REST requests on sites with plain permalinks (course reviews and the quiz builder question picker)
* Fixed: instructor curriculum, quiz and assignment editors and the dashboard notes tab on block themes
* Fixed: scheduled events are now removed when the plugin is deactivated or uninstalled
* Added: a notice for administrators when user registration is turned off
* Fixed: the premium anti-piracy module no longer marks every WordPress page as noindex when no pages are protected
* Fixed: a blog category archive whose ID matches the dashboard page is no longer treated as the LearnKit dashboard
* Fixed: wishlist, refund and lazy-load assets now load only on pages that use them
* Fixed: icons on the instructor profile for guests and a JavaScript error on the instructor Payouts tab

= 1.4.7 =
* Fixed: admin lists work on MySQL 8 strict mode
* Fixed: Add Curriculum works on a new course
* Fixed: offline payment proof can be uploaded after checkout and every offline order is listed for admins
* Fixed: quiz emails use the quiz title
* Fixed: admin menu items are visible
* Improved: faster activation

= 1.4.6 =
* Security: assignment lists are limited to the instructor's own courses
* Security: quiz question responses no longer include hotspot answer data for students
* Security: database queries now use placeholders for ID lists and filters

= 1.4.5 =
* Fixed: premium certificate PDF export no longer shows a grey shade or lock icons
* Fixed: certificate links no longer return a 404 page after enabling the Certificates add-on, with custom certificate ID formats and with plain permalinks
* New: Repair certificate links tool on the Certificates screen

= 1.4.4 =
* Security: REST routes read the IDs in their URL from the URL only, and refuse a different value for the same parameter in the query string or body
* Security: IDs sent in a request body or query string are validated strictly and read the same way by the permission check and by the request handler
* Changed: on block themes, the header and footer of LearnKit pages are rendered with WordPress functions available since 6.0
* Changed: admin styles and scripts load only on LearnKit's own screens
* Fixed: upload validation warnings; LearnKit now explains when a PHP extension it needs is missing

= 1.4.3 =
* Security: REST and AJAX requests check that the user may access the specific course, lesson, quiz, order or submission
* Security: admin screens and the student and instructor dashboards verify nonces and user capabilities before they read or change data
* Security: links that change data (delete, duplicate, status changes) and CSV exports need a nonce made for that action and item
* Security: lesson media accepts only the supported video providers and direct media files
* Security: file uploads accept only the allowed file types
* Changed: public URL parameters use the learnkit_ prefix; old links keep working
* Changed: shortcodes use the learnkit_ prefix; old shortcode tags keep working
* Changed: filtered and detail links on admin screens expire after a while; open them again from the list
* Fixed: a script error on the cart page
* Fixed: approving and rejecting instructor applications
* Fixed: the proof of payment uploaded at checkout is now attached to the order
* Fixed: editing an enrollment no longer clears details that are not on the edit form
* Fixed: a notice about loading translations too early
* Fixed: a notice in the header area on block themes

= 1.4.2 =
* Security: REST endpoints now check permissions and object ownership
* Security: quiz answers, private lessons and instructor email addresses are no longer exposed through the REST API
* Security: public registration and checkout always create a student account; instructor applications need an administrator's approval
* Security: instructors can only manage their own courses, enrollments and students, and can no longer suspend other accounts
* Security: database queries on list and report screens use prepared statements
* Security: request input is sanitized and validated, and output is escaped when it is printed
* Security: LearnKit's email settings (From name, From address, HTML format) only affect the emails LearnKit sends
* Security: closed an open redirect in affiliate links
* Changed: the WordPress.org edition contains only the free modules; the other modules are shown in an informational list on the Add-ons page
* Changed: removed settings that had no effect: the Customizer custom CSS option, reCAPTCHA, Custom Fields, the email Content Type, the per-event Push and Onsite columns, and the newsletter opt-in in the setup wizard
* Changed: the "Powered by LearnKit" credit in emails is now off by default and can be turned on in the email settings
* Changed: all scripts and styles load through the WordPress enqueue API
* Changed: updated Chart.js to 4.6.1, SortableJS to 1.15.7 and the Freemius SDK to 2.13.5
* Changed: shortcodes use the learnkit_ prefix ([learnkit_login], [learnkit_register], [learnkit_forgot_password], [learnkit_cart], [learnkit_checkout], [learnkit_payment_verification]); the old tags keep working
* Changed: lesson pages now apply the content protection setting, including noindex when it is turned on
* Fixed: starting a quiz and saving live class links failed because of missing database columns
* Fixed: revenue, earnings and student counts on the Reports page and the instructor dashboard
* Fixed: the question bank page opens from the quiz builder, and the quiz list and question bank pages no longer show a script error
* Fixed: offline payment proof uploads accept JPG, PNG and PDF files and refuse other types
* Fixed: the Google Analytics 4 and Meta Pixel IDs on Settings > Advanced > Analytics now save
* Fixed: the currency position setting is used for all prices
* Fixed: the pending assignments count on the instructor dashboard
* Fixed: manual payments accept the selected course
* Fixed: course dropdowns on the orders and live classes screens list your courses

= 1.4.1 =
* Maintenance: code-style corrections for the WordPress.org free edition

= 1.4.0 =
* Security: closed an open redirect in affiliate links
* Security: the public community feed no longer lists activity that is not public
* Security: email addresses and email service response bodies are no longer written to the PHP error log, and LearnKit writes to the log only when WP_DEBUG is on
* Security: the email From name, From address and HTML format set in LearnKit now apply only to emails sent by LearnKit, not to WordPress or other plugins' emails
* Changed: modules whose code is not part of the installed edition can no longer be switched on from the Add-ons page
* Changed: the Google Analytics 4 and Meta Pixel IDs on Settings > Advanced > Analytics now save, with format checks, an "Exclude administrators" option and a learnkit_tracking_allowed filter for consent plugins
* Changed: removed settings that had no effect: reCAPTCHA, Custom Fields, email Content Type, the per-event Push and Onsite columns, and the newsletter opt-in in the setup wizard
* Fixed: revenue, earnings and student counts on the Reports page and the instructor dashboard
* Fixed: the question bank page opens again from the quiz builder and the Tools page
* Fixed: the currency position chosen in the setup wizard is now used for prices
* Fixed: the pending assignments count on the instructor dashboard

= 1.3.9 =
* Security: SCORM package uploads now reject executable files (php, phtml, phar and similar). The SCORM upload itself now works, it previously failed on every server
* Fixed: certificate PDF footer now shows the verify URL and issue date
* Fixed: certificate PDF QR codes no longer come out blank when the QR service cannot be reached
* Fixed: review counts now use correct singular and plural forms
* Compliance: translators comments, ordered placeholders, WordPress file and string APIs, and enqueued scripts and styles for WordPress.org

= 1.3.8 =
* Fixed WhatsApp webhook verification: the challenge is now returned as raw plain text instead of a JSON-quoted string, which was causing Meta's verification handshake to fail
* Database migrations now run automatically after a plugin update, not only on activation (previously an updated site could miss new columns until it was deactivated and reactivated)
* Added Meta-required Deauthorize and Data Deletion callbacks for the WhatsApp add-on, with a public deletion-status confirmation page
* WhatsApp connections now record the Facebook user id where available, so deauthorize and deletion requests can be matched to the right connection

= 1.3.7 =
* Fixed a fatal error in notification and email sending (affiliate, instructor, payout, offline payment, and success-story flows) caused by positional placeholders inside double-quoted strings
* Bundled all JavaScript libraries locally (SortableJS, QR code, Chart.js, interact.js, html2canvas, jsPDF) instead of loading them from a CDN (WordPress.org compliance)
* Made Google Fonts opt-in for both certificates and the theme font; no external font requests are made by default
* Replaced date() with gmdate() for timezone-safe, WordPress.org-compliant date handling
* Removed trailing closing PHP tags from template files
* Added an External Services disclosure and a Screenshots section to the readme; tested up to WordPress 6.8
* Hardened database queries and output escaping to pass the WordPress Plugin Check (prepared-SQL and output-escaping)

= 1.3.6 =
* Fixed account detection in the Freemius SDK integration
* When two copies of LearnKit are installed, activating one now deactivates the other
* Escaped DB table names with esc_sql() (WordPress.org compliance)
* Ordered placeholders + translators comments in translatable strings
* Direct-access (ABSPATH) protection on Gutenberg block-pattern files

= 1.3.5 =
* Integrated the Freemius SDK
* Complete settings audit: all dead toggles wired or removed
* Prelaunch timer feature (Mode 1 + Mode 2 early enrollment)
* Course archive layout controls (grid, sidebar, order)
* Learn page behavior controls (autoplay, auto-next, etc.)
* Admin header z-index fix

= 1.3.4 =
* Page pickers repointed to canonical _page_id keys
* Brand colors bridged to frontend CSS (settings page = source of truth)
* Auto enroll feature with course picker companion
* Duplicate toggles collapsed and wired

= 1.3.3 =
* General settings cleanup: removed misleading dead settings
* Load font and custom login toggles properly wired
* Enrollment mode and auto enroll wired

== Upgrade Notice ==

= 1.4.4 =
Security fixes for how REST requests read IDs. Recommended for all sites.

= 1.4.3 =
Security fixes for permission and nonce checks. Pages that use the older shortcode tags are updated automatically.

= 1.4.2 =
Includes security fixes and a one-time database update. Back up your site before updating.

= 1.4.0 =
Security fixes, working GA4 and Meta Pixel settings, and removal of settings that had no effect. LearnKit's email settings no longer change other plugins' emails.

= 1.3.5 =
Major update: integrates the Freemius SDK and adds the prelaunch timer, course archive layout controls and learn page controls.
