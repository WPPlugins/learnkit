<?php
/**
 * Model — abstract base for table-row objects.
 *
 * Subclasses (e.g., EnrollmentModel) declare typed properties matching
 * their table columns, implement three static accessors (table_name,
 * primary_key, db_class), and optionally override clean_caches() to
 * invalidate the cache groups they wrote into.
 *
 * Lifecycle:
 *
 *   $model = EnrollmentModel::find_by_id( 42 );        // two-tier cache
 *   $model->status = 'completed';
 *   $model->completed_at = current_time('mysql', true);
 *   $model->save();                                    // UPDATE + clean_caches()
 *
 *   $new = new EnrollmentModel([
 *       'user_id'   => 5,
 *       'course_id' => 10,
 *   ]);
 *   $id = $new->save();                                // INSERT, returns id
 *
 * @package LearnKit\Data
 */

namespace LearnKit\Data;

use Exception;
use ReflectionClass;
use ReflectionNamedType;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

abstract class Model {

	/** Primary key — every Model has one. Subclasses may override the column name via primary_key(). */
	public int $id = 0;

	// ─── Subclass contract ──────────────────────────────────────────────

	/** Fully-qualified table name including $wpdb->prefix. */
	abstract public static function table_name(): string;

	/**
	 * The raw row with this primary key (a literal, prepared SELECT on the model's own table).
	 *
	 * @param int $id Primary key.
	 * @return object|null
	 */
	abstract protected static function select_by_id( int $id );

	/** Column name of the primary key. Usually "id". */
	abstract public static function primary_key(): string;

	/**
	 * FQCN of the Database subclass that owns this table.
	 * Used by find_by_id() to access table_name + executors.
	 *
	 * @return class-string<Database>
	 */
	abstract public static function db_class(): string;

	/**
	 * Cache group for this model. Defaults to the table name (with
	 * $wpdb->prefix). Override to share invalidation across related
	 * models or to namespace tighter.
	 */
	public static function cache_group(): string {
		return static::table_name();
	}

	// ─── Construction + hydration ───────────────────────────────────────

	/**
	 * @param array|object|null $data Row from the database, or input array for a new row.
	 */
	public function __construct( $data = null ) {
		if ( $data ) {
			$this->map_to_object( $data );
		}
	}

	/**
	 * Reflect public properties off $data into $this with type coercion
	 * matching the declared property type.
	 *
	 * @param array|object $data
	 *
	 * @return static
	 */
	public function map_to_object( $data ): static {
		if ( is_object( $data ) ) {
			$data = get_object_vars( $data );
		}
		if ( ! is_array( $data ) ) {
			return $this;
		}

		$reflect = new ReflectionClass( static::class );
		foreach ( $data as $key => $value ) {
			if ( ! property_exists( $this, $key ) ) {
				continue;
			}

			try {
				$prop = $reflect->getProperty( $key );
			} catch ( \ReflectionException $e ) {
				continue;
			}

			$type = $prop->getType();

			// Untyped / mixed / not a single named type — assign as-is.
			if ( ! $type instanceof ReflectionNamedType ) {
				$this->{$key} = $value;
				continue;
			}

			// Allow null on nullable properties.
			if ( null === $value && $type->allowsNull() ) {
				$this->{$key} = null;
				continue;
			}

			// Type-coerce scalar types so DB string values land cleanly.
			switch ( $type->getName() ) {
				case 'int':
					$this->{$key} = (int) $value;
					break;
				case 'float':
					$this->{$key} = (float) $value;
					break;
				case 'string':
					$this->{$key} = null === $value ? '' : (string) $value;
					break;
				case 'bool':
					$this->{$key} = (bool) $value;
					break;
				default:
					$this->{$key} = $value;
			}
		}

		return $this;
	}

	// ─── Factories (with two-tier cache) ────────────────────────────────

	/**
	 * Load a single row by primary key.
	 *
	 * Two-tier cached when $check_cache is true (the default):
	 *   1. tier 1 (per-request static memo) via Cache::remember
	 *   2. tier 2 (wp_cache) via Cache::remember
	 *   3. DB fallback — wpdb->get_row on the table
	 *
	 * Returns null if no row exists. Result is cached (including null)
	 * until clean_caches() / Cache::flush_group() invalidates it.
	 *
	 * @return static|null
	 */
	public static function find_by_id( int $id, bool $check_cache = true ): ?static {
		if ( $id <= 0 ) {
			return null;
		}

		$loader = static function () use ( $id ): ?Model {
			$db  = static::db_instance();
			$row = static::select_by_id( $id );
			$db->check_execute_has_error();
			if ( null === $row ) {
				return null;
			}
			return new static( $row );
		};

		if ( ! $check_cache ) {
			return $loader();
		}

		$key   = self::cache_key_id( $id );
		$group = static::cache_group();
		return Cache::remember( $key, $loader, 0, $group );
	}

	// ─── Persistence ────────────────────────────────────────────────────

	/**
	 * Insert (if id === 0) or update (if id > 0) this row.
	 * Calls clean_caches() on success.
	 *
	 * @return int  the row's id after save
	 * @throws Exception on DB error
	 */
	public function save(): int {
		$db    = static::db_instance();
		$table = static::table_name();
		$pk    = static::primary_key();
		$data  = $this->to_array();

		if ( 0 === $this->id ) {
			unset( $data[ $pk ] );
			$ok = $db->wpdb->insert( $table, $data );
			$db->check_execute_has_error();
			if ( false === $ok ) {
				throw new Exception( 'Model::save() insert failed for ' . static::class );
			}
			$this->id = (int) $db->wpdb->insert_id;
		} else {
			$ok = $db->wpdb->update(
				$table,
				$data,
				[ $pk => $this->id ]
			);
			$db->check_execute_has_error();
			if ( false === $ok ) {
				throw new Exception( 'Model::save() update failed for ' . static::class );
			}
		}

		$this->clean_caches();
		return $this->id;
	}

	/**
	 * Delete this row by primary key. Calls clean_caches() on success.
	 *
	 * @throws Exception
	 */
	public function delete(): bool {
		if ( 0 === $this->id ) {
			return false;
		}
		$db    = static::db_instance();
		$table = static::table_name();
		$pk    = static::primary_key();

		$result = $db->wpdb->delete( $table, [ $pk => $this->id ], [ '%d' ] );
		$db->check_execute_has_error();

		if ( false !== $result ) {
			$this->clean_caches();
			return true;
		}
		return false;
	}

	/**
	 * Invalidate cached entries for this row.
	 *
	 * Default behaviour: delete the by-id key + flush the cache group.
	 * Group flush is aggressive but correct — any cached query result
	 * for this row may be stale, so wipe the whole group on mutation.
	 *
	 * Subclasses can override to do narrower invalidation (e.g., flush
	 * only "by_user:{user_id}" and "by_course:{course_id}" sub-groups).
	 */
	public function clean_caches(): void {
		$group = static::cache_group();
		Cache::delete( self::cache_key_id( $this->id ), $group );
		Cache::flush_group( $group );
	}

	// ─── Inspection ─────────────────────────────────────────────────────

	public function get_id(): int {
		return $this->id;
	}

	/**
	 * Return public properties as a column-name => value map.
	 * Skips properties whose name starts with an underscore (treated
	 * as internal, not column-backed).
	 *
	 * @return array<string,mixed>
	 */
	public function to_array(): array {
		$out = [];
		foreach ( get_object_vars( $this ) as $k => $v ) {
			if ( str_starts_with( $k, '_' ) ) {
				continue;
			}
			$out[ $k ] = $v;
		}
		return $out;
	}

	// ─── Internals ──────────────────────────────────────────────────────

	/**
	 * @return Database the singleton for this Model's db_class.
	 */
	protected static function db_instance(): Database {
		$class = static::db_class();
		/** @var Database $class */
		return $class::instance();
	}

	/** Stable cache key for the by-id lookup. */
	protected static function cache_key_id( int $id ): string {
		return 'id:' . $id;
	}
}
