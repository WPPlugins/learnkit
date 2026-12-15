<?php
/**
 * LearnKit PSR-4 Hand-Written Autoloader
 * No Composer required — works on any host.
 *
 * @package LearnKit\Core
 */

namespace LearnKit\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Autoloader {

	/**
	 * Namespace prefix → base directory map.
	 * IMPORTANT: More specific prefixes must come first.
	 */
	private static array $prefixes = [];

	/**
	 * Register autoloader with PHP SPL.
	 */
	public static function register(): void {

		self::$prefixes = [
			// Sub-namespaces first (more specific)
			'LearnKit\\Modules\\Gateways\\' =>
				LEARNKIT_PLUGIN_DIR . 'includes/modules/gateways/',
			'LearnKit\\Modules\\AI\\' =>
				LEARNKIT_PLUGIN_DIR . 'includes/modules/ai/',
			'LearnKit\\Data\\Filters\\' =>
				LEARNKIT_PLUGIN_DIR . 'includes/data/filters/',
			'LearnKit\\Data\\Databases\\' =>
				LEARNKIT_PLUGIN_DIR . 'includes/data/databases/',
			'LearnKit\\Data\\Models\\' =>
				LEARNKIT_PLUGIN_DIR . 'includes/data/models/',
			'LearnKit\\Data\\' =>
				LEARNKIT_PLUGIN_DIR . 'includes/data/',
			'LearnKit\\Background\\Jobs\\' =>
				LEARNKIT_PLUGIN_DIR . 'includes/background/jobs/',
			'LearnKit\\Background\\' =>
				LEARNKIT_PLUGIN_DIR . 'includes/background/',
			'LearnKit\\Addons\\' =>
				LEARNKIT_PLUGIN_DIR . 'includes/addons/',
			// Broader namespaces last
			'LearnKit\\Modules\\' =>
				LEARNKIT_PLUGIN_DIR . 'includes/modules/',
			'LearnKit\\Core\\' =>
				LEARNKIT_PLUGIN_DIR . 'includes/',
			'LearnKit\\Admin\\' =>
				LEARNKIT_PLUGIN_DIR . 'admin/',
			'LearnKit\\Frontend\\' =>
				LEARNKIT_PLUGIN_DIR . 'public/',
		];

		spl_autoload_register( [ __CLASS__, 'load' ], true, true );
	}

	/**
	 * Load a class file given its fully-qualified class name.
	 */
	public static function load( string $class ): void {

		foreach ( self::$prefixes as $prefix => $base_dir ) {

			$len = strlen( $prefix );

			if ( strncmp( $prefix, $class, $len ) !== 0 ) {
				continue;
			}

			$relative_class = substr( $class, $len );

			// Strategy 1: class- prefix + lowercased path (single-word leaves)
			$file = $base_dir . 'class-' .
				strtolower(
					str_replace(
						[ '\\', '_' ],
						[ '/', '-' ],
						$relative_class
					)
				) . '.php';

			if ( file_exists( $file ) ) {
				require_once $file;
				return;
			}

			// Strategy 2: plain lowercased path, no class- prefix
			$file_plain = $base_dir .
				strtolower( str_replace( '\\', '/', $relative_class ) ) .
				'.php';

			if ( file_exists( $file_plain ) ) {
				require_once $file_plain;
				return;
			}

			// Strategy 3: kebab-case from PascalCase
			// e.g. LearnKit\Core\RestAPI → class-rest-api.php
			$kebab = strtolower(
				preg_replace(
					[ '/([A-Z]+)([A-Z][a-z])/', '/([a-z\d])([A-Z])/' ],
					'$1-$2',
					$relative_class
				)
			);
			$file_kebab = $base_dir . 'class-' . $kebab . '.php';

			if ( file_exists( $file_kebab ) ) {
				require_once $file_kebab;
				return;
			}
		}
	}
}
