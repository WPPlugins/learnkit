<?php
/**
 * Cache — two-tier cache (request-scoped memoize + WP object cache).
 *
 * Tier 1: per-request static array. Survives nothing past this PHP
 *         request, but eliminates duplicate work inside a single
 *         pageload (the most common Model::find_by_id() pattern).
 * Tier 2: wp_cache_* wrapper. Persistent when an object cache backend
 *         is installed (Redis / Memcached / etc.); equivalent to tier 1
 *         when not.
 *
 * Group invalidation is via a manifest: every set() inside a group
 * records the key in a per-group "manifest" stored alongside the data.
 * flush_group() reads the manifest and deletes each tracked key. This
 * works on every WP object cache backend without depending on
 * wp_cache_flush_group() (which is WP 6.1+ and backend-dependent).
 *
 * @package LearnKit\Data
 */

namespace LearnKit\Data;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Cache {

	/** Default object-cache group when caller doesn't supply one. */
	const GROUP = 'learnkit';

	/** Manifest key suffix — one manifest per group. */
	const MANIFEST_PREFIX = '__manifest__';

	// ─── Tier 1: per-request memoize ────────────────────────────────────

	/** @var array<string,mixed> */
	private static array $memo = [];

	public static function memo_get( string $key, $default = false ) {
		return array_key_exists( $key, self::$memo ) ? self::$memo[ $key ] : $default;
	}

	public static function memo_set( string $key, $value ): void {
		self::$memo[ $key ] = $value;
	}

	public static function memo_has( string $key ): bool {
		return array_key_exists( $key, self::$memo );
	}

	public static function memo_clear( string $key ): void {
		unset( self::$memo[ $key ] );
	}

	/** Reset the entire request-scope cache. For tests / dev. */
	public static function memo_flush(): void {
		self::$memo = [];
	}

	// ─── Tier 2: persistent (wp_cache_* wrapper) ────────────────────────

	public static function get( string $key, ?string $group = null ) {
		$found = false;
		$value = wp_cache_get( $key, $group ?? self::GROUP, false, $found );
		return $found ? $value : false;
	}

	public static function set( string $key, $value, int $expire = 0, ?string $group = null ): bool {
		$group = $group ?? self::GROUP;
		self::track_key( $group, $key );
		return wp_cache_set( $key, $value, $group, $expire );
	}

	public static function delete( string $key, ?string $group = null ): bool {
		$group = $group ?? self::GROUP;
		self::untrack_key( $group, $key );
		// Also clear from tier 1 — keep both tiers consistent.
		self::memo_clear( $group . ':' . $key );
		return wp_cache_delete( $key, $group );
	}

	/**
	 * Delete every key recorded against this group.
	 *
	 * Reads the per-group manifest, deletes each tracked key, then
	 * deletes the manifest itself. Idempotent — calling on an empty
	 * group is a no-op.
	 */
	public static function flush_group( string $group ): bool {
		$manifest_key = self::MANIFEST_PREFIX . $group;
		$keys         = wp_cache_get( $manifest_key, $group );
		if ( is_array( $keys ) ) {
			foreach ( $keys as $key ) {
				wp_cache_delete( $key, $group );
				self::memo_clear( $group . ':' . $key );
			}
		}
		wp_cache_delete( $manifest_key, $group );
		return true;
	}

	// ─── Two-tier read pattern (used by Model::find_by_id) ──────────────

	/**
	 * Read with both tiers + populate on miss via $loader.
	 *
	 * Lookup order:
	 *   1. tier 1 (static memo) — same-request hits
	 *   2. tier 2 (wp_cache)   — cross-request hits when persistent backend present
	 *   3. $loader()           — DB fallback; result is cached in both tiers
	 *
	 * Returned values are stored as-is. If $loader returns null/false,
	 * the result IS cached (so repeated misses don't keep hitting the DB);
	 * caller must call delete() to force a refresh.
	 *
	 * @param string   $key    Object-cache key.
	 * @param callable $loader Called only on cache miss. Must return the value to cache.
	 * @param int      $expire Persistent TTL in seconds. 0 = no expiry.
	 * @param string|null $group Object-cache group. Defaults to GROUP.
	 *
	 * @return mixed
	 */
	public static function remember( string $key, callable $loader, int $expire = 0, ?string $group = null ) {
		$group   = $group ?? self::GROUP;
		$memokey = $group . ':' . $key;

		// Tier 1.
		if ( self::memo_has( $memokey ) ) {
			return self::memo_get( $memokey );
		}

		// Tier 2.
		$found = false;
		$value = wp_cache_get( $key, $group, false, $found );
		if ( $found ) {
			self::memo_set( $memokey, $value );
			return $value;
		}

		// Miss — invoke loader, populate both tiers.
		$value = $loader();
		self::memo_set( $memokey, $value );
		self::track_key( $group, $key );
		wp_cache_set( $key, $value, $group, $expire );

		return $value;
	}

	// ─── Internal: group manifest ───────────────────────────────────────

	private static function track_key( string $group, string $key ): void {
		$manifest_key = self::MANIFEST_PREFIX . $group;
		$keys         = wp_cache_get( $manifest_key, $group );
		if ( ! is_array( $keys ) ) {
			$keys = [];
		}
		if ( ! in_array( $key, $keys, true ) ) {
			$keys[] = $key;
			// Manifest itself has no TTL — lives until flush_group() clears it.
			wp_cache_set( $manifest_key, $keys, $group, 0 );
		}
	}

	private static function untrack_key( string $group, string $key ): void {
		$manifest_key = self::MANIFEST_PREFIX . $group;
		$keys         = wp_cache_get( $manifest_key, $group );
		if ( ! is_array( $keys ) ) {
			return;
		}
		$idx = array_search( $key, $keys, true );
		if ( false !== $idx ) {
			unset( $keys[ $idx ] );
			wp_cache_set( $manifest_key, array_values( $keys ), $group, 0 );
		}
	}
}
