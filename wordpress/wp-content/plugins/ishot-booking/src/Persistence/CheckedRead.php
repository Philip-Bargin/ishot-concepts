<?php
namespace IShot\Booking\Persistence;

use wpdb;

/**
 * One SELECT whose failure must not pass for "nothing found", as wpdb's own getters let it. The result of query()
 * decides, not last_error: a lost connection leaves no text. (BookingRepository::rows() is the same inside a Transaction.)
 */
final class CheckedRead {

	/**
	 * @return array<int, array<string, mixed>>
	 * @throws ReadFailed
	 */
	public static function rows( wpdb $db, string $prepared ): array {
		$previous = $db->suppress_errors( true );
		try {
			$result = $db->query( $prepared ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- the caller prepares it.
		} finally {
			$db->suppress_errors( $previous );
		}
		if ( false === $result ) {
			$failure = new ReadFailed( 'Could not read the database: ' . $db->last_error, DbError::errno( $db ) );
			DbError::log( 'a read failed', $failure );
			throw $failure;
		}
		return array_map( 'get_object_vars', $db->last_result ?? array() );
	}
}
