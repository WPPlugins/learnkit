<?php
/**
 * Sql — ID lists for IN ( … ) clauses.
 *
 * Every query that matches a list of IDs builds one %d placeholder per ID inside the query string,
 * with the reviewer-recommended expression, and passes the IDs themselves to $wpdb->prepare():
 *
 *     $ids = \LearnKit\Core\Sql::ids( $raw );
 *     if ( ! $ids ) {
 *         return [];                       // never build "IN ()"
 *     }
 *     $rows = $wpdb->get_results( $wpdb->prepare(
 *         "SELECT … WHERE id IN (" . implode( ', ', array_fill( 0, count( $ids ), '%d' ) ) . ')',
 *         $ids
 *     ) );
 *
 * Lists that may grow past Sql::CHUNK IDs are queried chunk by chunk (Sql::chunks()).
 *
 * @package LearnKit\Core
 */

namespace LearnKit\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Sql {

	/** Largest number of IDs in one IN ( … ) list. */
	const CHUNK = 1000;

	/**
	 * A clean ID list: positive integers only (ints, or strings of digits), duplicates removed,
	 * first-seen order kept. Anything else (zero, negatives, floats, booleans, arrays, numeric
	 * strings with signs, spaces, decimals or exponents) is dropped.
	 *
	 * @param mixed $values Raw list (a single value is treated as a one-item list).
	 * @return int[]
	 */
	public static function ids( $values ): array {
		$out = [];
		foreach ( is_array( $values ) ? $values : [ $values ] as $value ) {
			if ( is_int( $value ) ) {
				$id = $value;
			} elseif ( is_string( $value ) && preg_match( '/^[0-9]{1,19}$/', $value ) && ( (string) (int) $value === ltrim( $value, '0' ) ) ) {
				$id = (int) $value;
			} else {
				continue;
			}
			if ( $id > 0 ) {
				$out[ $id ] = $id;
			}
		}
		return array_values( $out );
	}

	/**
	 * A clean ID list split into chunks of at most Sql::CHUNK IDs (an empty list gives no chunks).
	 *
	 * @param mixed $values Raw list.
	 * @param int   $size   Chunk size (1 … Sql::CHUNK).
	 * @return int[][]
	 */
	public static function chunks( $values, int $size = self::CHUNK ): array {
		$size = max( 1, min( self::CHUNK, $size ) );
		$ids  = self::ids( $values );
		return $ids ? array_chunk( $ids, $size ) : [];
	}

	/**
	 * The placeholder list for a clean ID list ("%d, %d, %d") and the list itself — for code that
	 * needs both apart. Queries put the same expression inline (see the class comment).
	 *
	 * @param mixed $values Raw list.
	 * @return array{0:string,1:int[]} [ placeholders, ids ]; [ '', [] ] for an empty list.
	 */
	public static function int_placeholders( $values ): array {
		$ids = self::ids( $values );
		return [ implode( ', ', array_fill( 0, count( $ids ), '%d' ) ), $ids ];
	}

	/** Lowest and highest DATETIME values MySQL accepts in strict mode (used when a date bound is empty). */
	const MIN_DATETIME = '1000-01-01 00:00:00';
	const MAX_DATETIME = '9999-12-31 23:59:59';

	/**
	 * A real calendar date in Y-m-d form, or '' for anything else (empty, other formats, 2026-02-31).
	 *
	 * Optional date filters are written as "( %d = 0 OR column >= %s )": the flag switches the filter
	 * off and the bound is always a valid literal, because MySQL 8 rejects an invalid DATETIME literal
	 * such as ' 00:00:00' even inside an OR branch that is never true.
	 *
	 * @param mixed $value Raw value.
	 */
	public static function ymd( $value ): string {
		if ( ! is_string( $value ) || ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m ) ) {
			return '';
		}
		return ( (int) $m[1] >= 1000 && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) ? $value : '';
	}

	/**
	 * Lower DATETIME bound for a Y-m-d filter: "Y-m-d 00:00:00", or MIN_DATETIME when the date is empty or invalid.
	 *
	 * @param mixed $ymd Raw date.
	 */
	public static function day_start( $ymd ): string {
		$d = self::ymd( $ymd );
		return '' !== $d ? $d . ' 00:00:00' : self::MIN_DATETIME;
	}

	/**
	 * Upper DATETIME bound for a Y-m-d filter: "Y-m-d 23:59:59", or MAX_DATETIME when the date is empty or invalid.
	 *
	 * @param mixed $ymd Raw date.
	 */
	public static function day_end( $ymd ): string {
		$d = self::ymd( $ymd );
		return '' !== $d ? $d . ' 23:59:59' : self::MAX_DATETIME;
	}

	/**
	 * A valid "Y-m-d H:i:s" DATETIME (a bare Y-m-d gets 00:00:00), or $fallback for anything else.
	 *
	 * @param mixed  $value    Raw value.
	 * @param string $fallback Returned for an empty or invalid value (normally MIN_DATETIME or MAX_DATETIME).
	 */
	public static function datetime( $value, string $fallback = self::MIN_DATETIME ): string {
		if ( ! is_string( $value ) || ! preg_match( '/^(\d{4}-\d{2}-\d{2})(?: (\d{2}):(\d{2}):(\d{2}))?$/', $value, $m ) || '' === self::ymd( $m[1] ) ) {
			return $fallback;
		}
		if ( ! isset( $m[2] ) ) {
			return $m[1] . ' 00:00:00';
		}
		return ( (int) $m[2] < 24 && (int) $m[3] < 60 && (int) $m[4] < 60 ) ? $value : $fallback;
	}

	/**
	 * A DATE bound for a Y-m-d filter on a DATE column: the date itself, or the lowest / highest DATE when empty.
	 *
	 * @param mixed  $ymd  Raw date.
	 * @param string $side 'from' or 'to'.
	 */
	public static function date_bound( $ymd, string $side ): string {
		$d = self::ymd( $ymd );
		if ( '' !== $d ) {
			return $d;
		}
		return 'to' === $side ? '9999-12-31' : '1000-01-01';
	}
}
