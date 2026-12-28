<?php
namespace IShot\Booking\Persistence;

use RuntimeException;
use Throwable;
use wpdb;

/**
 * One checked, all-or-nothing database change, retried when InnoDB asks for it.
 *
 * Every statement goes through write(), read() or quietly() with its result checked: after a
 * deadlock InnoDB has already rolled the whole transaction back, so a statement that ran on
 * regardless would commit on its own. COMMIT is checked too, and lock waits are bounded
 * (LOCK_WAIT_SECONDS per statement).
 *
 * wpdb's silent reconnect is switched off for the duration: when the server drops the
 * connection mid-change, re-running the failed statement on a fresh session (autocommit, no
 * transaction) could commit half a change, e.g. a booking row without its slot locks. With no
 * retries the request fails instead and the server has already rolled the whole change back. (On
 * front-end pages the statement returns false and run() throws; elsewhere WordPress ends the
 * request with its "Error establishing a database connection" page.)
 *
 * Do not nest: a second START TRANSACTION on the same connection commits the first one.
 */
final class Transaction {

	/** Attempts per transaction when InnoDB picks it as a deadlock victim. */
	private const MAX_ATTEMPTS = 3;

	/** Seconds a statement may wait for a row lock inside a change (filter: ishot_booking_lock_wait_timeout). */
	private const LOCK_WAIT_SECONDS = 5;

	/**
	 * The connection handle the open transaction started on. wpdb silently reconnects (and re-runs
	 * the statement) when the server goes away; the new session has no transaction, so anything
	 * after that must not be reported as saved.
	 *
	 * @var \WeakReference<object>|null
	 */
	private ?\WeakReference $handle = null;

	/**
	 * @param int      $max_attempts  Tries before a deadlock or lock wait is given up as CalendarBusy.
	 * @param int|null $max_lock_wait Upper limit in seconds on the lock wait, whatever the filter says.
	 */
	public function __construct(
		private readonly wpdb $db,
		private readonly int $max_attempts = self::MAX_ATTEMPTS,
		private readonly ?int $max_lock_wait = null
	) {}

	/**
	 * Runs $work inside START TRANSACTION … COMMIT, rolling back on any exception.
	 * $on_error may turn a rolled-back exception into a return value.
	 *
	 * Concurrent inserts into the unique slot-lock index can deadlock; InnoDB then rolls one
	 * transaction back and asks for it to be restarted. $work is re-run from the top (it must read
	 * everything it needs inside the transaction), so the retry sees the winner's committed
	 * locks and ends in a clean SlotConflict instead of a 500. If every attempt loses, $on_error
	 * gets a CalendarBusy.
	 *
	 * @throws CalendarBusy     Every attempt lost a deadlock or lock wait; nothing changed.
	 * @throws RuntimeException Any other database failure (the change was rolled back).
	 */
	public function run( callable $work, ?callable $on_error = null ): mixed {
		$restore_lock_wait = $this->boundLockWait();
		$reconnect_retries = $this->db->reconnect_retries; // @phpstan-ignore property.protected (wpdb exposes it through __get/__set)
		try {
			for ( $attempt = 1; ; $attempt++ ) {
				try {
					$this->begin();
					$result = $work();
					$this->commit();
					return $result;
				} catch ( TransientLockError $e ) {
					$this->rollback();
					if ( $attempt < $this->max_attempts ) {
						usleep( wp_rand( 5000, 25000 ) * $attempt ); // jitter so the victims don't collide again
						continue;
					}
					$e = new CalendarBusy( 'The change could not be saved because the calendar is busy. Please try again.', $e->getCode(), $e );
				} catch ( Throwable $e ) {
					$this->rollback();
				}
				if ( null === $on_error ) {
					throw $e;
				}
				return $on_error( $e );
			}
		} finally {
			$this->db->reconnect_retries = $reconnect_retries; // @phpstan-ignore property.protected
			$restore_lock_wait();
		}
	}

	private function begin(): void {
		$this->handle = null;
		$started      = $this->quietly( fn() => $this->db->query( 'START TRANSACTION' ) );
		if ( false === $started ) {
			$this->throwIfTransient();
			throw new RuntimeException( 'Could not start a database transaction: ' . $this->db->last_error, DbError::errno( $this->db ) );
		}
		// Only now: START TRANSACTION itself may still reconnect a connection that timed out while idle.
		$this->db->reconnect_retries = 0; // @phpstan-ignore property.protected (restored by run())
		$handle                      = $this->db->dbh; // @phpstan-ignore property.protected (wpdb exposes it through __get)
		$this->handle                = $this->guardsConnection() && is_object( $handle ) ? \WeakReference::create( $handle ) : null;
	}

	/**
	 * Whether quietly() may treat a change of connection handle inside a transaction as a lost
	 * connection. Not for drop-ins that route each query to one of several servers (HyperDB,
	 * LudicrousDB: they keep their handles in $dbhs and swap $dbh per query); on those sites every
	 * booking query must go to the primary (see README). Filter: ishot_booking_connection_guard.
	 */
	private function guardsConnection(): bool {
		return (bool) apply_filters( 'ishot_booking_connection_guard', ! property_exists( $this->db, 'dbhs' ), $this->db );
	}

	private function commit(): void {
		$committed    = $this->quietly( fn() => $this->db->query( 'COMMIT' ) ); // also checks the connection
		$this->handle = null;
		if ( false === $committed ) {
			$this->throwIfTransient(); // e.g. a cluster certification failure surfaces at COMMIT
			throw new RuntimeException( 'Could not save the change: ' . $this->db->last_error, DbError::errno( $this->db ) );
		}
	}

	private function rollback(): void {
		$this->handle = null;
		$this->quietly( fn() => $this->db->query( 'ROLLBACK' ) );
	}

	/**
	 * Lowers this session's InnoDB lock wait for the duration of one booking change. The server
	 * default (50 s) across MAX_ATTEMPTS would outlast PHP and proxy timeouts and turn the 503
	 * "busy" answer into a 500/504. Returns the callback that puts the previous value back.
	 *
	 * @return callable(): void
	 */
	private function boundLockWait(): callable {
		$noop  = static function (): void {};
		$limit = (int) apply_filters( 'ishot_booking_lock_wait_timeout', self::LOCK_WAIT_SECONDS );
		if ( null !== $this->max_lock_wait ) {
			$limit = $limit < 1 ? $this->max_lock_wait : min( $limit, $this->max_lock_wait );
		}
		if ( $limit < 1 ) {
			return $noop;
		}
		$previous = $this->quietly( fn() => $this->db->get_var( 'SELECT @@SESSION.innodb_lock_wait_timeout' ) );
		if ( ! is_numeric( $previous ) || (int) $previous <= $limit ) {
			return $noop; // not InnoDB, or already short enough
		}
		$this->quietly( fn() => $this->db->query( $this->db->prepare( 'SET SESSION innodb_lock_wait_timeout = %d', $limit ) ) );
		return function () use ( $previous ): void {
			$this->quietly( fn() => $this->db->query( $this->db->prepare( 'SET SESSION innodb_lock_wait_timeout = %d', (int) $previous ) ) );
		};
	}

	/**
	 * Runs one write of a transaction and fails the whole transaction if it did not apply
	 * (wpdb returns false on error; an unchecked failure would let the rest commit without it).
	 *
	 * @param callable(): (int|bool|null) $statement
	 * @throws TransientLockError On a deadlock or lock wait timeout (the transaction is retried).
	 * @throws RuntimeException   On any other failure.
	 */
	public function write( callable $statement, string $what ): void {
		if ( false === $this->quietly( $statement ) ) {
			$this->throwIfTransient();
			throw new RuntimeException( "Could not {$what}: " . $this->db->last_error, DbError::errno( $this->db ) );
		}
	}

	/**
	 * Runs one read of a transaction. wpdb answers a failed SELECT exactly like an empty one, so the
	 * error text decides. (A dropped connection leaves no text; the checked COMMIT then fails.)
	 *
	 * @template T
	 * @param callable(): T $query
	 * @return T
	 * @throws TransientLockError On a deadlock or lock wait timeout (the transaction is retried).
	 * @throws RuntimeException   On any other failure.
	 */
	public function read( callable $query, string $what ): mixed {
		$result = $this->quietly( $query );
		if ( '' !== $this->db->last_error ) {
			$this->throwIfTransient();
			throw new RuntimeException( "Could not {$what}: " . $this->db->last_error, DbError::errno( $this->db ) );
		}
		return $result;
	}

	/** @throws TransientLockError When the last query was a deadlock victim or timed out waiting for a lock. */
	public function throwIfTransient(): void {
		if ( DbError::isTransient( $this->db ) ) {
			throw new TransientLockError( $this->db->last_error, DbError::errno( $this->db ) );
		}
	}

	/**
	 * Runs a query with wpdb error output suppressed; failures are handled by the caller.
	 * Inside a transaction it also refuses a result that came from a different connection than the
	 * one the transaction began on: wpdb reconnected, and the server has rolled the transaction back.
	 */
	public function quietly( callable $query ): mixed {
		$previous = $this->db->suppress_errors( true );
		try {
			$result = $query();
		} finally {
			$this->db->suppress_errors( $previous );
		}
		if ( null !== $this->handle && $this->handle->get() !== $this->db->dbh ) { // @phpstan-ignore property.protected
			$this->handle = null;
			throw new RuntimeException( 'The database connection was lost in the middle of a change; it was not saved.' );
		}
		return $result;
	}
}
