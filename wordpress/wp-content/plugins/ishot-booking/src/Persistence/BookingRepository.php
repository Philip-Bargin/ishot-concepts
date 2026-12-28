<?php
namespace IShot\Booking\Persistence;

use IShot\Booking\Domain\BookingStatus;
use DateTimeImmutable;
use DateTimeZone;
use IShot\Booking\Domain\SlotUnits;
use IShot\Booking\Domain\TimeRange;
use IShot\Booking\Notifications\Outbox;
use InvalidArgumentException;
use RuntimeException;
use Throwable;
use wpdb;

/**
 * Bookings, slot locks and the audit log.
 *
 * Conflict prevention: creating a booking inserts its row and one lock row per slot unit in a
 * single transaction. The lock table's primary key (resource_id, unit_start_utc) makes MySQL
 * reject any unit that is already held, so two overlapping requests can never both commit,
 * however close together they arrive.
 */
final class BookingRepository {

	private const DATETIME = 'Y-m-d H:i:s';

	private readonly Outbox $outbox;

	/** Emails queued by the transaction in progress; delivery is kicked only after it commits. */
	private int $queued = 0;

	private readonly Transaction $txn;

	public function __construct(
		private readonly wpdb $db,
		private readonly int $granularity_minutes,
		bool $patient = true
	) {
		$this->outbox = new Outbox( $db );
		$this->txn    = $patient ? new Transaction( $db ) : new Transaction( $db, 1, 1 );
	}

	/**
	 * The same repository for clean-up work, which must give way to clients and staff: a change is
	 * tried once and waits at most 1 s for a row lock.
	 */
	public function impatient(): self {
		return new self( $this->db, $this->granularity_minutes, false );
	}

	/**
	 * @return int Booking id. A repeated idempotency key returns the original booking's id.
	 * @throws SlotConflict When any part of the buffered range is already held.
	 * @throws CalendarBusy  Every attempt lost a deadlock and the range is still free.
	 * @throws BookingUnconfirmed See store().
	 */
	public function create( NewBooking $booking ): int {
		return $this->store( $booking )->id;
	}

	/**
	 * Like create(), and also tells whether this call saved the booking or an earlier one did.
	 *
	 * @throws SlotConflict       When any part of the buffered range is already held.
	 * @throws CalendarBusy       Every attempt lost a deadlock and the range is still free.
	 * @throws BookingUnconfirmed An earlier request with this key saved, or may have saved, a booking that cannot be read now.
	 */
	public function store( NewBooking $booking ): StoredBooking {
		if ( null !== $booking->idempotency_key ) {
			$existing = $this->savedEarlier( $booking->idempotency_key );
			if ( null !== $existing ) {
				return $existing;
			}
		}

		$blocked = $booking->blockedRange();
		$units   = SlotUnits::cover( $blocked, $this->granularity_minutes );
		$now     = gmdate( self::DATETIME );

		return $this->inTransaction(
			function () use ( $booking, $blocked, $units, $now ): StoredBooking {
				$inserted = $this->txn->quietly(
					fn() => $this->db->insert(
						Schema::bookings(),
						array(
							'resource_id'       => $booking->resource_id,
							'kind'              => $booking->kind,
							'service_id'        => $booking->service_id,
							'status'            => $booking->status->value,
							'start_utc'         => $booking->session->start->format( self::DATETIME ),
							'end_utc'           => $booking->session->end->format( self::DATETIME ),
							'block_start_utc'   => $blocked->start->format( self::DATETIME ),
							'block_end_utc'     => $blocked->end->format( self::DATETIME ),
							'client_user_id'    => $booking->client_user_id,
							'client_name'       => $booking->client_name,
							'client_email'      => $booking->client_email,
							'client_phone'      => $booking->client_phone,
							'location'          => $booking->location,
							'notes'             => $booking->notes,
							'hold_expires_at'   => $booking->hold_expires_at?->format( self::DATETIME ),
							'public_token_hash' => $booking->public_token_hash,
							'idempotency_key'   => $booking->idempotency_key,
							'created_at'        => $now,
							'updated_at'        => $now,
						)
					)
				);
				if ( false === $inserted ) {
					// Same idempotency key committed by a concurrent request a moment ago.
					if ( null !== $booking->idempotency_key && $this->isDuplicateKeyError() ) {
						throw new IdempotentReplay();
					}
					$this->txn->throwIfTransient();
					throw new RuntimeException( 'Could not save the booking: ' . $this->db->last_error, DbError::errno( $this->db ) );
				}
				$id = (int) $this->db->insert_id;

				$this->lockUnits( $booking->resource_id, $units, $id );
				$this->log( $id, 'created', null, $booking->status->value );
				return new StoredBooking( $id, true );
			},
			function ( Throwable $e ) use ( $booking, $units ): StoredBooking {
				if ( $e instanceof IdempotentReplay ) {
					return $this->savedEarlier( (string) $booking->idempotency_key ) ?? throw new BookingUnconfirmed( 'The booking saved under this key could not be read.', 0, $e );
				}
				// A same-key twin may have committed while every attempt here lost: that request succeeded.
				if ( $e instanceof CalendarBusy && null !== $booking->idempotency_key ) {
					$twin = $this->savedEarlier( $booking->idempotency_key );
					if ( null !== $twin ) {
						return $twin;
					}
				}
				try {
					$this->throwIfHeldByOthers( $e, $booking->resource_id, $units );
				} catch ( SlotConflict $conflict ) {
					// The twin may have committed between the lookup above and the lock count.
					$twin = null === $booking->idempotency_key ? null : $this->savedEarlier( $booking->idempotency_key );
					if ( null !== $twin ) {
						return $twin;
					}
					throw $conflict;
				}
				throw $e;
			}
		);
	}

	/** Columns a status change may also update. Times and identity change only through reschedule(). */
	private const TRANSITION_COLUMNS = array( 'deposit_status', 'deposit_amount', 'deposit_gateway', 'deposit_reference', 'hold_expires_at' );

	/**
	 * Moves a booking to a new status. Releasing statuses (cancelled, expired, completed, no-show)
	 * free its slot units in the same transaction.
	 *
	 * @throws StaleBooking             The booking changed since $expected_version was read.
	 * @throws InvalidArgumentException Unknown booking, a transition the lifecycle forbids, or a disallowed column.
	 * @throws CalendarBusy             Every attempt lost a deadlock or lock wait; nothing changed.
	 * @throws RuntimeException         Any other database failure (the change was rolled back).
	 *
	 * @param array<string, scalar|null> $changes Extra columns to set (TRANSITION_COLUMNS only).
	 * @param array<string, mixed>       $payload Context for the audit log (e.g. a reason or payment reference).
	 */
	public function transition( int $id, BookingStatus $to, int $expected_version, ?int $actor_user_id = null, array $changes = array(), array $payload = array() ): void {
		$unknown = array_diff( array_keys( $changes ), self::TRANSITION_COLUMNS );
		if ( array() !== $unknown ) {
			throw new InvalidArgumentException( 'A status change cannot set: ' . implode( ', ', $unknown ) );
		}

		$this->inTransaction(
			function () use ( $id, $to, $expected_version, $actor_user_id, $changes, $payload ): void {
				$row  = $this->lockForUpdate( $id, $expected_version );
				$from = BookingStatus::from( $row['status'] );
				if ( ! $from->canTransitionTo( $to ) ) {
					throw new InvalidArgumentException( "A {$from->value} booking cannot become {$to->value}." );
				}

				$this->txn->write(
					fn() => $this->db->update(
						Schema::bookings(),
						array_merge(
							$changes,
							array(
								'status'     => $to->value,
								'version'    => $expected_version + 1,
								'updated_at' => gmdate( self::DATETIME ),
							)
						),
						array( 'id' => $id )
					),
					'update the booking'
				);
				if ( ! $to->holdsSlot() ) {
					$this->txn->write( fn() => $this->db->delete( Schema::locks(), array( 'booking_id' => $id ) ), 'release the time slot' );
				}
				$this->log( $id, 'status_changed', $from->value, $to->value, $actor_user_id, $payload );
			}
		);
	}

	/**
	 * Where a booking would sit after a move: same length, same buffers.
	 *
	 * @param array<string, mixed> $row
	 * @return array{session: TimeRange, blocked: TimeRange}
	 */
	public static function movedTo( array $row, DateTimeImmutable $new_start ): array {
		$ts    = static fn( string $column ): int => ( new DateTimeImmutable( $row[ $column ], new DateTimeZone( 'UTC' ) ) )->getTimestamp();
		$start = $new_start->setTimezone( new DateTimeZone( 'UTC' ) );
		$end   = $start->modify( sprintf( '+%d seconds', $ts( 'end_utc' ) - $ts( 'start_utc' ) ) );
		return array(
			'session' => new TimeRange( $start, $end ),
			'blocked' => new TimeRange(
				$start->modify( sprintf( '-%d seconds', $ts( 'start_utc' ) - $ts( 'block_start_utc' ) ) ),
				$end->modify( sprintf( '+%d seconds', $ts( 'block_end_utc' ) - $ts( 'end_utc' ) ) )
			),
		);
	}

	/**
	 * Moves a live booking to a new start, keeping its duration and buffers. The old units are
	 * released and the new ones claimed in one transaction: if any new unit is taken, the
	 * rollback restores the original locks and times exactly. (Releasing first lets a booking
	 * move by less than its own length.)
	 *
	 * @param DateTimeImmutable|null $hold_until A new end for the booking's hold; null leaves it as it is.
	 * @throws SlotConflict             Part of the new time is held by another booking.
	 * @throws StaleBooking             The booking changed since $expected_version was read.
	 * @throws InvalidArgumentException Unknown booking, or one that no longer holds a slot.
	 * @throws CalendarBusy             Every attempt lost a deadlock and the new time is still free.
	 */
	public function reschedule( int $id, DateTimeImmutable $new_start, int $expected_version, ?int $actor_user_id = null, ?DateTimeImmutable $hold_until = null ): void {
		$claim = null; // [resource id, units] the last attempt tried to lock
		$this->inTransaction(
			function () use ( $id, $new_start, $expected_version, $actor_user_id, $hold_until, &$claim ): void {
				$row    = $this->lockForUpdate( $id, $expected_version );
				$status = BookingStatus::from( $row['status'] );
				if ( ! $status->holdsSlot() ) {
					throw new InvalidArgumentException( "A {$status->value} booking cannot be rescheduled." );
				}

				$moved   = self::movedTo( $row, $new_start );
				$blocked = $moved['blocked'];

				$claim = array( (int) $row['resource_id'], SlotUnits::cover( $blocked, $this->granularity_minutes ) );
				$this->txn->write( fn() => $this->db->delete( Schema::locks(), array( 'booking_id' => $id ) ), 'release the old time' );
				$this->lockUnits( $claim[0], $claim[1], $id );

				$this->txn->write(
					fn() => $this->db->update(
						Schema::bookings(),
						array(
							'start_utc'       => $moved['session']->start->format( self::DATETIME ),
							'end_utc'         => $moved['session']->end->format( self::DATETIME ),
							'block_start_utc' => $blocked->start->format( self::DATETIME ),
							'block_end_utc'   => $blocked->end->format( self::DATETIME ),
							'version'         => $expected_version + 1,
							'updated_at'      => gmdate( self::DATETIME ),
						) + ( null === $hold_until ? array() : array( 'hold_expires_at' => self::utc( $hold_until ) ) ),
						array( 'id' => $id )
					),
					'move the booking'
				);
				$this->log(
					$id,
					'rescheduled',
					$status->value,
					$status->value,
					$actor_user_id,
					array(
						'from' => $row['start_utc'],
						'to'   => $moved['session']->start->format( self::DATETIME ),
					)
				);
			},
			function ( Throwable $e ) use ( $id, &$claim ) {
				if ( null !== $claim ) { // @phpstan-ignore notIdentical.alwaysFalse ($claim is set by reference inside $work)
					$this->throwIfHeldByOthers( $e, $claim[0], $claim[1], $id );
				}
				throw $e;
			}
		);
	}

	/** A moment as the tables store it. */
	public static function utc( DateTimeImmutable $moment ): string {
		return gmdate( self::DATETIME, $moment->getTimestamp() );
	}

	/**
	 * Withdraws every manage link of a live booking, the one returned at creation included, and queues an email with a new one.
	 *
	 * @throws StaleBooking             The booking changed since $expected_version was read.
	 * @throws InvalidArgumentException Unknown booking, or one that can no longer happen.
	 * @throws CalendarBusy             Every attempt lost a deadlock or lock wait; nothing changed.
	 * @throws RuntimeException         Any other database failure (nothing changed: the old links still work).
	 */
	public function renewLinks( int $id, int $expected_version, ?int $actor_user_id = null ): void {
		$this->inTransaction(
			function () use ( $id, $expected_version, $actor_user_id ): void {
				$row = $this->lockForUpdate( $id, $expected_version );
				if ( ! BookingStatus::from( $row['status'] )->holdsSlot() ) {
					throw new InvalidArgumentException( "A {$row['status']} booking needs no new link." );
				}
				$this->txn->write( fn() => $this->db->delete( Schema::links(), array( 'booking_id' => $id ) ), 'withdraw the links' );
				$this->txn->write(
					fn() => $this->db->update(
						Schema::bookings(),
						array(
							'public_token_hash' => null,
							'version'           => $expected_version + 1,
							'updated_at'        => gmdate( self::DATETIME ),
						),
						array( 'id' => $id )
					),
					'withdraw the first link'
				);
				$this->log( $id, 'links_renewed', null, null, $actor_user_id );
			}
		);
	}

	/**
	 * Row lock for a change: the booking must exist and still be at the version the caller saw.
	 *
	 * @return array<string, mixed>
	 * @throws ReadFailed The booking could not be read; the change is rolled back.
	 */
	private function lockForUpdate( int $id, int $expected_version ): array {
		$sql = $this->db->prepare( 'SELECT * FROM ' . Schema::bookings() . ' WHERE id = %d FOR UPDATE', $id ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		if ( false === $this->txn->quietly( fn() => $this->db->query( $sql ) ) ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$this->txn->throwIfTransient(); // a lost row lock is "busy", not a missing booking
			$failure = new ReadFailed( 'Could not lock the booking: ' . $this->db->last_error, DbError::errno( $this->db ) );
			DbError::log( 'a read failed', $failure );
			throw $failure;
		}
		$row = isset( $this->db->last_result[0] ) ? get_object_vars( $this->db->last_result[0] ) : null;
		if ( null === $row ) {
			throw new InvalidArgumentException( "Booking {$id} does not exist." );
		}
		if ( (int) $row['version'] !== $expected_version ) {
			throw new StaleBooking( "Booking {$id} was changed by someone else. Reload and try again." );
		}
		return $row;
	}

	/**
	 * Bookings and blocks whose buffered range overlaps [from, to), UTC, in start order.
	 *
	 * @return array<int, array<string, mixed>>
	 * @throws ReadFailed
	 */
	public function between( string $from_utc, string $to_utc ): array {
		return $this->rows(
			$this->db->prepare(
				'SELECT * FROM ' . Schema::bookings() . ' WHERE block_start_utc < %s AND block_end_utc > %s ORDER BY start_utc, id', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
				$to_utc,
				$from_utc
			)
		);
	}

	/**
	 * Runs one SELECT whose failure must not pass for "nothing found". The result of query() decides, not last_error:
	 * a lost connection leaves no text.
	 *
	 * @return array<int, array<string, mixed>>
	 * @throws ReadFailed
	 */
	private function rows( string $prepared ): array {
		if ( false === $this->txn->quietly( fn() => $this->db->query( $prepared ) ) ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$failure = new ReadFailed( 'Could not read the bookings: ' . $this->db->last_error, DbError::errno( $this->db ) );
			DbError::log( 'a read failed', $failure );
			throw $failure;
		}
		return array_map( 'get_object_vars', $this->db->last_result ?? array() );
	}

	/**
	 * @return array<string, mixed>|null
	 * @throws ReadFailed
	 */
	private function row( string $prepared ): ?array {
		return $this->rows( $prepared )[0] ?? null;
	}

	/**
	 * The number a `SELECT COUNT(*) AS n` gives.
	 *
	 * @throws ReadFailed
	 */
	private function number( string $prepared ): int {
		return (int) ( $this->row( $prepared )['n'] ?? 0 );
	}

	/**
	 * The booking for a manage-link token hash: the one returned at creation, or one issued in an email.
	 *
	 * @return array<string, mixed>|null
	 * @throws ReadFailed
	 */
	public function findByTokenHash( string $hash ): ?array {
		$row = $this->row( $this->db->prepare( 'SELECT * FROM ' . Schema::bookings() . ' WHERE public_token_hash = %s', $hash ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		if ( null !== $row ) {
			return $row;
		}
		$link = $this->row( $this->db->prepare( 'SELECT booking_id FROM ' . Schema::links() . ' WHERE token_hash = %s', $hash ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		return null === $link ? null : $this->find( (int) $link['booking_id'] );
	}

	/** Unpaid and past hold_expires_at: whether or not it has been released yet, such a booking no longer holds its time. */
	private const LAPSED = "b.status IN ('requested', 'pending_deposit') AND b.hold_expires_at IS NOT NULL AND b.hold_expires_at <= %s";

	/**
	 * Lapsed holds, longest lapsed first.
	 *
	 * @param array{hold_expires_at: string, id: string}|null $after Continue after this one (a row of the previous page).
	 * @return array<int, array{id: string, version: string, hold_expires_at: string}>
	 */
	public function lapsedHolds( string $now_utc, int $limit = 200, ?array $after = null ): array {
		$sql  = 'SELECT b.id, b.version, b.hold_expires_at FROM ' . Schema::bookings() . ' b WHERE ' . self::LAPSED;
		$args = array( $now_utc );
		if ( null !== $after ) {
			$sql .= ' AND ( b.hold_expires_at > %s OR ( b.hold_expires_at = %s AND b.id > %d ) )';
			array_push( $args, $after['hold_expires_at'], $after['hold_expires_at'], (int) $after['id'] );
		}
		$args[] = $limit;
		return $this->db->get_results( $this->db->prepare( $sql . ' ORDER BY b.hold_expires_at, b.id LIMIT %d', $args ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	/**
	 * Lapsed holds whose slot units touch a buffered range: at most one per unit.
	 *
	 * @return array<int, array<string, mixed>> Their id and version.
	 * @throws ReadFailed
	 */
	public function lapsedHoldsOn( TimeRange $blocked, string $now_utc, int $resource_id = 1 ): array {
		$units = SlotUnits::cover( $blocked, $this->granularity_minutes );
		$in    = implode( ', ', array_fill( 0, count( $units ), '%s' ) );
		return $this->rows(
			$this->db->prepare(
				'SELECT DISTINCT b.id, b.version FROM ' . Schema::locks() . ' l JOIN ' . Schema::bookings() . " b ON b.id = l.booking_id WHERE l.resource_id = %d AND l.unit_start_utc IN ({$in}) AND " . self::LAPSED . ' ORDER BY b.id', // phpcs:ignore WordPress.DB.PreparedSQL
				array_merge( array( $resource_id ), $units, array( $now_utc ) )
			)
		);
	}

	/**
	 * Requests from this address that hold a time and that the studio has not answered, and those of the last day that were
	 * cancelled: cancelling must not make room for the next one at once.
	 *
	 * @throws ReadFailed
	 */
	public function countOpenRequests( string $email, DateTimeImmutable $now ): int {
		$now = $now->setTimezone( new DateTimeZone( 'UTC' ) );
		return $this->number( $this->db->prepare( 'SELECT COUNT(*) AS n FROM ' . Schema::bookings() . ' WHERE client_email = %s AND ( ( status = %s AND hold_expires_at > %s ) OR ( status = %s AND created_at > %s ) )', $email, BookingStatus::Requested->value, $now->format( self::DATETIME ), BookingStatus::Cancelled->value, $now->modify( '-1 day' )->format( self::DATETIME ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	/** @return string[] Statuses that hold a slot. */
	private static function liveStatuses(): array {
		return array_values( array_map( static fn( BookingStatus $s ): string => $s->value, array_filter( BookingStatus::cases(), static fn( BookingStatus $s ): bool => $s->holdsSlot() ) ) );
	}

	/** One name per site: several sites can share a database server. */
	public static function sweepLockName(): string {
		return 'ishot_sweep_' . md5( DB_NAME . '.' . Schema::bookings() );
	}

	/**
	 * Lets one clean-up run at a time. The server frees the lock by itself if the process dies.
	 *
	 * @return bool|null True: ours. False: another run has it. Null: the server does not offer such locks.
	 */
	public function claimSweep( int $wait_seconds ): ?bool {
		$got = $this->txn->quietly( fn() => $this->db->get_var( $this->db->prepare( 'SELECT GET_LOCK(%s, %d)', self::sweepLockName(), $wait_seconds ) ) );
		return null === $got ? null : '1' === (string) $got;
	}

	public function endSweep(): void {
		$this->txn->quietly( fn() => $this->db->query( $this->db->prepare( 'SELECT RELEASE_LOCK(%s)', self::sweepLockName() ) ) );
	}

	/**
	 * Safety net: frees lock rows whose booking is gone or no longer holds a slot (cancelled,
	 * expired, completed, no-show). Normal changes never leave such rows; this repairs one left by
	 * a failure no transaction can undo (e.g. the server dropping the connection mid-change, after
	 * which wpdb re-runs the statement outside the transaction), so a time never stays unbookable.
	 *
	 * Candidates come from a consistent (non-locking) read, so changes still in flight are
	 * invisible to it; each DELETE re-checks its booking.
	 *
	 * @return int Lock rows released.
	 */
	public function releaseOrphanLocks(): int {
		$live         = self::liveStatuses();
		$placeholders = implode( ', ', array_fill( 0, count( $live ), '%s' ) );
		$ids          = $this->db->get_col(
			$this->db->prepare(
				'SELECT DISTINCT l.booking_id FROM ' . Schema::locks() . ' l LEFT JOIN ' . Schema::bookings() . " b ON b.id = l.booking_id WHERE b.id IS NULL OR b.status NOT IN ({$placeholders}) LIMIT 200", // phpcs:ignore WordPress.DB.PreparedSQL
				$live
			)
		);
		if ( array() === $ids ) {
			return 0;
		}
		// Its own checked transaction, so the release is committed whatever the session's autocommit mode.
		return $this->inTransaction(
			function () use ( $ids, $placeholders, $live ): int {
				$released = 0;
				foreach ( $ids as $booking_id ) {
					$sql     = $this->db->prepare(
						'DELETE FROM ' . Schema::locks() . ' WHERE booking_id = %d AND NOT EXISTS ( SELECT 1 FROM ' . Schema::bookings() . " WHERE id = %d AND status IN ({$placeholders}) )", // phpcs:ignore WordPress.DB.PreparedSQL
						array_merge( array( (int) $booking_id, (int) $booking_id ), $live )
					);
					$deleted = $this->txn->quietly( fn() => $this->db->query( $sql ) );
					if ( false === $deleted ) {
						$this->txn->throwIfTransient();
						throw new RuntimeException( 'Could not release a stale time slot: ' . $this->db->last_error, DbError::errno( $this->db ) );
					}
					$released += (int) $deleted;
				}
				return $released;
			}
		);
	}

	/**
	 * Client bookings (not staff blocks), for the admin list and for a client's own list.
	 *
	 * @param array{status?: string, when?: string, now?: string, q?: string, owner?: int, owner_email?: string|null} $filters
	 *        when: 'upcoming' (soonest first), 'past' (latest first), or all (latest first).
	 *        For staff they go by the start time alone. For an owner, upcoming means still going to
	 *        happen: not over yet, live, and not a lapsed hold; past is everything else.
	 *        status: with `now`, a lapsed hold counts as expired, as HoldExpiry::asOf() shows it.
	 * @return array{rows: array<int, array<string, mixed>>, total: int}
	 * @throws ReadFailed
	 */
	public function search( array $filters, int $per_page, int $page ): array {
		$where = array( "kind = 'booking'" );
		$args  = array();
		$order = 'start_utc DESC, id DESC';

		if ( ! empty( $filters['status'] ) ) {
			$where[] = 'status = %s';
			$args[]  = $filters['status'];
			if ( isset( $filters['now'] ) ) {
				$expired = BookingStatus::Expired->value === $filters['status'];
				$where[] = '(' . array_pop( $where ) . ( $expired ? ' OR (' : ' AND NOT (' ) . self::LAPSED . '))';
				$args[]  = $filters['now'];
			}
		}
		$when = $filters['when'] ?? 'all';
		if ( 'upcoming' === $when || 'past' === $when ) {
			$now   = $filters['now'] ?? gmdate( self::DATETIME );
			$order = 'upcoming' === $when ? 'start_utc ASC, id ASC' : $order;
			if ( isset( $filters['owner'] ) ) {
				$live    = self::liveStatuses();
				$ahead   = 'b.end_utc >= %s AND b.status IN (' . implode( ', ', array_fill( 0, count( $live ), '%s' ) ) . ') AND NOT (' . self::LAPSED . ')';
				$where[] = 'upcoming' === $when ? "({$ahead})" : "NOT ({$ahead})";
				array_push( $args, $now, ...$live );
				$args[] = $now;
			} else {
				$where[] = 'upcoming' === $when ? 'start_utc >= %s' : 'start_utc < %s';
				$args[]  = $now;
			}
		}
		if ( isset( $filters['owner'] ) ) {
			[ $owned, $owner ] = self::ownedBy( (int) $filters['owner'], $filters['owner_email'] ?? null );
			$where[]           = $owned;
			array_push( $args, ...$owner );
		}
		if ( isset( $filters['q'] ) && '' !== trim( $filters['q'] ) ) {
			$like    = '%' . $this->db->esc_like( trim( $filters['q'] ) ) . '%';
			$where[] = '(client_name LIKE %s OR client_email LIKE %s OR client_phone LIKE %s)';
			array_push( $args, $like, $like, $like );
		}

		$sql_where = implode( ' AND ', $where );
		$table     = Schema::bookings() . ' b';
		$total     = $this->number( $this->prepareMaybe( "SELECT COUNT(*) AS n FROM {$table} WHERE {$sql_where}", $args ) );
		$rows      = $this->rows( $this->db->prepare( "SELECT * FROM {$table} WHERE {$sql_where} ORDER BY {$order} LIMIT %d OFFSET %d", array_merge( $args, array( $per_page, max( 0, ( $page - 1 ) * $per_page ) ) ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		return array(
			'rows'  => $rows,
			'total' => $total,
		);
	}

	/**
	 * Which bookings are an account's own: those linked to it, and unclaimed guest bookings under
	 * an email address the account has verified. Anonymised rows are no longer anyone's. The only
	 * definition of ownership: the list and a single booking both use it.
	 *
	 * @return array{string, array<int, int|string>} SQL condition and its arguments.
	 */
	private static function ownedBy( int $user_id, ?string $verified_email ): array {
		return null === $verified_email
			? array( 'anonymised_at IS NULL AND client_user_id = %d', array( $user_id ) )
			: array( 'anonymised_at IS NULL AND (client_user_id = %d OR (client_user_id IS NULL AND client_email = %s))', array( $user_id, $verified_email ) );
	}

	/**
	 * @return array<string, mixed>|null The client booking (never a staff block) with this id, if it is the account's own.
	 * @throws ReadFailed
	 */
	public function findOwned( int $id, int $user_id, ?string $verified_email ): ?array {
		[ $owned, $owner ] = self::ownedBy( $user_id, $verified_email );
		return $this->row( $this->db->prepare( 'SELECT * FROM ' . Schema::bookings() . " WHERE id = %d AND kind = 'booking' AND {$owned}", array_merge( array( $id ), $owner ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL
	}

	/** Links an unclaimed booking to a client account; a booking already linked never moves. */
	public function linkToUser( int $booking_id, int $user_id ): bool {
		return 1 === $this->db->query(
			$this->db->prepare( 'UPDATE ' . Schema::bookings() . " SET client_user_id = %d WHERE id = %d AND kind = 'booking' AND client_user_id IS NULL", $user_id, $booking_id ) // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		);
	}

	/**
	 * Client bookings with a status, not counting holds that have lapsed.
	 *
	 * @throws ReadFailed
	 */
	public function countWithStatus( BookingStatus $status, string $now_utc ): int {
		return $this->number(
			$this->db->prepare( 'SELECT COUNT(*) AS n FROM ' . Schema::bookings() . " b WHERE kind = 'booking' AND status = %s AND NOT (" . self::LAPSED . ')', $status->value, $now_utc ) // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		);
	}

	/**
	 * Unpaid holds that lapse in (from, to], UTC.
	 *
	 * @throws ReadFailed
	 */
	public function countHoldsExpiringBetween( string $from_utc, string $to_utc ): int {
		return $this->number(
			$this->db->prepare(
				'SELECT COUNT(*) AS n FROM ' . Schema::bookings() . ' WHERE status IN (%s, %s) AND hold_expires_at > %s AND hold_expires_at <= %s', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
				BookingStatus::Requested->value,
				BookingStatus::PendingDeposit->value,
				$from_utc,
				$to_utc
			)
		);
	}

	/** @param array<int, mixed> $args */
	private function prepareMaybe( string $sql, array $args ): string {
		return array() === $args ? $sql : $this->db->prepare( $sql, $args ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	/**
	 * @return array<int, array<string, mixed>> Audit events for a booking, oldest first.
	 * @throws ReadFailed
	 */
	public function events( int $booking_id ): array {
		return $this->rows( $this->db->prepare( 'SELECT * FROM ' . Schema::events() . ' WHERE booking_id = %d ORDER BY id', $booking_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	/**
	 * @return array<string, mixed>|null
	 * @throws ReadFailed
	 */
	public function find( int $id ): ?array {
		return $this->row( $this->db->prepare( 'SELECT * FROM ' . Schema::bookings() . ' WHERE id = %d', $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	/**
	 * Locked unit starts for a resource in [from, to), UTC.
	 *
	 * @param string|null $now_utc When given, units still locked by a hold that has lapsed by then
	 *                             are left out: that time is free, released or not.
	 * @return string[]
	 * @throws ReadFailed Never "all free" because they could not be read.
	 */
	public function lockedUnits( int $resource_id, string $from_utc, string $to_utc, ?string $now_utc = null, ?int $except_booking = null ): array {
		$sql  = 'SELECT l.unit_start_utc FROM ' . Schema::locks() . ' l WHERE l.resource_id = %d AND l.unit_start_utc >= %s AND l.unit_start_utc < %s';
		$args = array( $resource_id, $from_utc, $to_utc );
		if ( null !== $now_utc ) {
			$sql   .= ' AND NOT EXISTS ( SELECT 1 FROM ' . Schema::bookings() . ' b WHERE b.id = l.booking_id AND ' . self::LAPSED . ' )';
			$args[] = $now_utc;
		}
		if ( null !== $except_booking ) {
			$sql   .= ' AND l.booking_id <> %d'; // a booking's own units never conflict with its move
			$args[] = $except_booking;
		}
		return array_column( $this->rows( $this->db->prepare( $sql . ' ORDER BY l.unit_start_utc', $args ) ), 'unit_start_utc' ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	/**
	 * After every attempt lost a deadlock, tells a genuine loser from a busy calendar: if another
	 * booking has since committed any of the units, the honest answer is SlotConflict, not "busy".
	 * Runs after the ROLLBACK, as a plain read of committed locks, so it writes and queues nothing.
	 *
	 * @param string[] $units
	 * @throws SlotConflict
	 */
	private function throwIfHeldByOthers( Throwable $e, int $resource_id, array $units, ?int $own_booking_id = null ): void {
		if ( ! $e instanceof CalendarBusy || array() === $units ) {
			return;
		}
		$sql  = 'SELECT COUNT(*) FROM ' . Schema::locks() . ' WHERE resource_id = %d AND unit_start_utc IN (' . implode( ', ', array_fill( 0, count( $units ), '%s' ) ) . ')';
		$args = array_merge( array( $resource_id ), $units );
		if ( null !== $own_booking_id ) {
			$sql   .= ' AND booking_id <> %d'; // a booking's own units never conflict with its move
			$args[] = $own_booking_id;
		}
		if ( (int) $this->db->get_var( $this->db->prepare( $sql, $args ) ) > 0 ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			throw new SlotConflict( 'That time has just been booked by someone else.', 0, $e );
		}
	}

	/**
	 * @param string[] $units
	 * @throws SlotConflict
	 */
	private function lockUnits( int $resource_id, array $units, int $booking_id ): void {
		$placeholders = implode( ', ', array_fill( 0, count( $units ), '(%d, %s, %d)' ) );
		$values       = array();
		foreach ( $units as $unit ) {
			array_push( $values, $resource_id, $unit, $booking_id );
		}
		$sql = $this->db->prepare( 'INSERT INTO ' . Schema::locks() . " (resource_id, unit_start_utc, booking_id) VALUES {$placeholders}", $values ); // phpcs:ignore WordPress.DB.PreparedSQL

		if ( false === $this->txn->quietly( fn() => $this->db->query( $sql ) ) ) {
			if ( $this->isDuplicateKeyError() ) {
				throw new SlotConflict( 'That time has just been booked by someone else.' );
			}
			$this->txn->throwIfTransient();
			throw new RuntimeException( 'Could not lock the time slot: ' . $this->db->last_error, DbError::errno( $this->db ) );
		}
	}

	/** Appends to the audit log and queues the emails the event calls for, in the caller's transaction. */
	private function log( int $booking_id, string $action, ?string $from, ?string $to, ?int $actor_user_id = null, array $payload = array() ): void {
		$this->txn->write(
			fn() => $this->db->insert(
				Schema::events(),
				array(
					'booking_id'    => $booking_id,
					'actor_user_id' => $actor_user_id,
					'action'        => $action,
					'from_status'   => $from,
					'to_status'     => $to,
					'payload'       => array() === $payload ? null : wp_json_encode( $payload ),
					'created_at'    => gmdate( self::DATETIME ),
				)
			),
			'record the change'
		);
		$this->queued += $this->outbox->recordEvent( $booking_id, (int) $this->db->insert_id, $action, $from, $to, $actor_user_id, $payload );
	}

	/**
	 * The booking another request saved under this key: an earlier one, or one that won while this one was rolled back.
	 *
	 * @throws BookingUnconfirmed When the lookup fails, so there may be one. (wpdb answers a failed read exactly like "none".)
	 */
	public function savedEarlier( string $key ): ?StoredBooking {
		try {
			$row = $this->row( $this->db->prepare( 'SELECT id FROM ' . Schema::bookings() . ' WHERE idempotency_key = %s', $key ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		} catch ( ReadFailed $e ) {
			throw new BookingUnconfirmed( 'Could not check for a booking saved under this key.', 0, $e );
		}
		return null === $row ? null : new StoredBooking( (int) $row['id'], false );
	}

	/**
	 * Runs $work as one checked transaction (see Transaction), then kicks the delivery of any
	 * emails it queued. If every attempt loses, $on_error gets a CalendarBusy (create() and
	 * reschedule() then re-check the units: see throwIfHeldByOthers()).
	 */
	private function inTransaction( callable $work, ?callable $on_error = null ): mixed {
		$this->queued = 0;
		$result       = $this->txn->run(
			function () use ( $work ): mixed {
				$this->queued = 0; // a retry starts over
				return $work();
			},
			function ( Throwable $e ) use ( $on_error ): mixed {
				$this->queued = 0; // rolled back: nothing to deliver
				if ( null === $on_error ) {
					throw $e;
				}
				return $on_error( $e );
			}
		);
		if ( $this->queued > 0 ) { // incremented inside $work via log()
			do_action( Outbox::QUEUED_HOOK ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- the constant is 'ishot_booking_notifications_queued'.
		}
		return $result;
	}

	private function isDuplicateKeyError(): bool {
		return DbError::isDuplicateKey( $this->db );
	}
}
