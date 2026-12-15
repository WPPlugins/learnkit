<?php
/**
 * SchemaStatus — tells administrators when LearnKit's database tables could not be set up, lets them retry,
 * and shows the state of every table on LearnKit → Tools.
 *
 * Activator::create_tables() records a failed setup in Activator::SETUP_ERROR_OPTION (missing tables, columns and
 * indexes with the database error) and leaves the schema version unchanged, so the setup runs again on the next
 * administration page load. This class only reports that state and offers the "Retry database setup" button.
 *
 * @package LearnKit\Core
 */

namespace LearnKit\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SchemaStatus {

	/** admin-post.php action and nonce action of the Retry button. */
	const RETRY_ACTION = 'learnkit_retry_db_setup';

	/**
	 * Parameter of LearnKit → Tools carrying the result of a retry ('ok' or 'failed'). It is read only through
	 * \LearnKit\Admin\Screens (schema of 'learnkit-tools'), so it counts only with that screen's _lknonce.
	 */
	const RESULT_ARG = 'learnkit_db_setup';

	/** Admin page the Retry button returns to. */
	const TOOLS_PAGE = 'learnkit-tools';

	/**
	 * Register hooks.
	 *
	 * @param Loader $loader Loader.
	 */
	public function register_hooks( Loader $loader ) {
		$loader->add_action( 'admin_notices', $this, 'render_notice' );
		$loader->add_action( 'admin_post_' . self::RETRY_ACTION, $this, 'handle_retry' );
	}

	/**
	 * Who sees the notice and may retry: site administrators.
	 */
	private static function can_retry(): bool {
		return current_user_can( 'manage_options' );
	}

	/**
	 * The stored failure, or null when the database setup is complete.
	 *
	 * @return array|null
	 */
	public static function failure(): ?array {
		$failed = get_option( Activator::SETUP_ERROR_OPTION );
		return is_array( $failed ) && ! empty( $failed['tables'] ) ? $failed : null;
	}

	/**
	 * The Retry button (a small form posting to admin-post.php).
	 *
	 * @param string $class Extra button class.
	 */
	public static function print_retry_button( string $class = 'button-primary' ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline-block;margin:0;">';
		echo '<input type="hidden" name="action" value="' . esc_attr( self::RETRY_ACTION ) . '">';
		wp_nonce_field( self::RETRY_ACTION );
		echo '<button type="submit" class="button ' . esc_attr( $class ) . '">' . esc_html__( 'Retry database setup', 'learnkit' ) . '</button>';
		echo '</form>';
	}

	/**
	 * One line describing a table's problem.
	 *
	 * @param array $state Table state from Activator::check_tables() (plus 'error').
	 */
	public static function describe( array $state ): string {
		$parts = [];
		if ( 'missing' === ( $state['status'] ?? '' ) ) {
			$parts[] = __( 'table missing', 'learnkit' );
		}
		if ( ! empty( $state['missing_columns'] ) ) {
			$parts[] = sprintf(
				/* translators: %s: comma-separated column names. */
				__( 'missing columns: %s', 'learnkit' ),
				implode( ', ', $state['missing_columns'] )
			);
		}
		if ( ! empty( $state['missing_indexes'] ) ) {
			$parts[] = sprintf(
				/* translators: %s: comma-separated index names. */
				__( 'missing indexes: %s', 'learnkit' ),
				implode( ', ', $state['missing_indexes'] )
			);
		}
		return implode( '; ', $parts );
	}

	/**
	 * Notice for administrators, on every administration screen, while the database setup is incomplete;
	 * and the result of a retry.
	 */
	public function render_notice() {
		if ( ! self::can_retry() ) {
			return;
		}
		// '' everywhere except on LearnKit → Tools opened by handle_retry()'s redirect with a valid nonce.
		$result  = (string) \LearnKit\Admin\Screens::arg( self::RESULT_ARG );
		$failure = self::failure();
		if ( ! $failure ) {
			if ( 'ok' === $result ) {
				echo '<div class="notice notice-success"><p>' . esc_html__( 'LearnKit: the database setup is complete. Every table is in place.', 'learnkit' ) . '</p></div>';
			}
			return;
		}
		echo '<div class="notice notice-error" id="learnkit-db-setup-notice"><p><strong>'
			. esc_html__( 'LearnKit could not create or update all of its database tables.', 'learnkit' )
			. '</strong> '
			. esc_html__( 'Courses, enrollments and progress that use these tables will not work until the setup succeeds.', 'learnkit' )
			. '</p>';
		if ( 'failed' === $result ) {
			echo '<p>' . esc_html__( 'The retry did not succeed.', 'learnkit' ) . '</p>';
		}
		echo '<ul style="list-style:disc;margin-left:20px;">';
		foreach ( (array) $failure['tables'] as $table => $state ) {
			echo '<li><code>' . esc_html( (string) $table ) . '</code>: ' . esc_html( self::describe( (array) $state ) );
			if ( '' !== (string) ( $state['error'] ?? '' ) ) {
				echo '<br>' . esc_html__( 'Database error:', 'learnkit' ) . ' <code>' . esc_html( (string) $state['error'] ) . '</code>';
			}
			echo '</li>';
		}
		echo '</ul><p>';
		if ( ! empty( $failure['server'] ) ) {
			echo esc_html(
				sprintf(
					/* translators: %s: database server version. */
					__( 'Database server: %s.', 'learnkit' ),
					(string) $failure['server']
				)
			) . ' ';
		}
		echo esc_html__( 'LearnKit tries again on every administration page load. If the error stays, send it to your hosting provider.', 'learnkit' ) . '</p><p>';
		self::print_retry_button();
		echo '</p></div>';
	}

	/**
	 * The Retry button: run the database setup again, then open LearnKit → Tools (the table status) with the result.
	 */
	public function handle_retry() {
		if ( ! self::can_retry() ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'learnkit' ), '', [ 'response' => 403 ] );
		}
		check_admin_referer( self::RETRY_ACTION );
		// Activator::maybe_upgrade() may already have retried on this administration request (plugins_loaded).
		$ok = Activator::setup_result_this_request();
		if ( null === $ok ) {
			$ok = Activator::create_tables();
		}
		if ( current_user_can( 'learnkit_manage_lms' ) ) {
			// The link carries the Tools screen's nonce (\LearnKit\Core\ViewRequest), which render_notice() verifies.
			wp_safe_redirect( \LearnKit\Admin\Screens::url( self::TOOLS_PAGE, [ self::RESULT_ARG => $ok ? 'ok' : 'failed' ] ) );
			exit;
		}
		// Without access to Tools: back to the screen the button was on (the notice there shows the state).
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url() );
		exit;
	}

	/**
	 * The "Database tables" section of LearnKit → Tools: the live state of every table this edition needs.
	 */
	public static function render_tools_section() {
		$states  = Activator::check_tables();
		$failure = self::failure();
		$errors  = $failure ? (array) $failure['tables'] : [];
		$bad     = count( array_filter( $states, static fn( $s ) => 'ok' !== $s['status'] ) );
		$labels  = [
			'ok'         => __( 'OK', 'learnkit' ),
			'missing'    => __( 'Missing', 'learnkit' ),
			'incomplete' => __( 'Incomplete', 'learnkit' ),
		];
		\LearnKit\Admin\Screens::args( self::TOOLS_PAGE );
		echo '<div class="lk-tools-section" id="learnkit-db-status">';
		// A retry result link that is no longer valid (expired, other user, tampered): say so instead of a result.
		echo wp_kses_post( \LearnKit\Admin\Screens::notice( self::TOOLS_PAGE ) );
		echo '<h2 class="lk-tools-section-title" style="border-left-color:#0ea5e9">' . esc_html__( 'Database tables', 'learnkit' ) . '</h2>';
		echo '<p>';
		if ( $bad ) {
			echo esc_html(
				sprintf(
					/* translators: 1: number of tables with a problem, 2: number of tables. */
					__( '%1$d of %2$d tables need attention.', 'learnkit' ),
					$bad,
					count( $states )
				)
			);
		} else {
			echo esc_html(
				sprintf(
					/* translators: %d: number of tables. */
					__( 'All %d tables are in place with their columns and indexes.', 'learnkit' ),
					count( $states )
				)
			);
		}
		echo ' ' . esc_html(
			sprintf(
				/* translators: 1: recorded schema version, 2: running plugin version. */
				__( 'Recorded schema version: %1$s (plugin %2$s).', 'learnkit' ),
				(string) get_option( 'learnkit_db_version', '—' ),
				LEARNKIT_VERSION
			)
		);
		echo '</p>';
		if ( ( $bad || $failure ) && self::can_retry() ) {
			echo '<p>';
			self::print_retry_button();
			echo '</p>';
		}
		echo '<table class="widefat striped" style="max-width:960px;"><thead><tr><th>' . esc_html__( 'Table', 'learnkit' ) . '</th><th>'
			. esc_html__( 'State', 'learnkit' ) . '</th><th>' . esc_html__( 'Details', 'learnkit' ) . '</th></tr></thead><tbody>';
		foreach ( $states as $table => $state ) {
			$detail = 'ok' === $state['status'] ? '' : self::describe( $state );
			$error  = (string) ( $errors[ $table ]['error'] ?? '' );
			echo '<tr><td><code>' . esc_html( $table ) . '</code></td><td>' . esc_html( $labels[ $state['status'] ] ?? $state['status'] ) . '</td><td>'
				. esc_html( $detail );
			if ( '' !== $error ) {
				echo '<br>' . esc_html__( 'Database error:', 'learnkit' ) . ' <code>' . esc_html( $error ) . '</code>';
			}
			echo '</td></tr>';
		}
		echo '</tbody></table></div>';
	}
}
