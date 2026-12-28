<?php
namespace IShot\Booking\Application;

use DateTimeImmutable;
use InvalidArgumentException;
use IShot\Booking\Domain\BookingStatus;
use IShot\Booking\Domain\TimeRange;
use IShot\Booking\Payments\Payments;
use IShot\Booking\Persistence\BookingRepository;
use IShot\Booking\Persistence\CalendarBusy;
use IShot\Booking\Persistence\NewBooking;
use IShot\Booking\Persistence\ReadFailed;
use IShot\Booking\Persistence\SlotConflict;
use IShot\Booking\Persistence\StaleBooking;
use IShot\Booking\Settings;

/**
 * What studio staff can do to a booking, and the capability each action needs.
 * Staff are not bound by client policy (lead time, opening hours), only by slot exclusivity.
 */
final class StaffActions {

	/** Action => required capability. */
	public const ACTIONS = array(
		'confirm'          => 'edit_ishot_bookings',
		'complete'         => 'edit_ishot_bookings',
		'no_show'          => 'edit_ishot_bookings',
		'request_deposit'  => 'manage_ishot_bookings',
		'deposit_received' => 'manage_ishot_bookings',
		'cancel'           => 'manage_ishot_bookings',
		'reschedule'       => 'manage_ishot_bookings',
		'renew_link'       => 'manage_ishot_bookings',
	);

	public function __construct( private readonly BookingRepository $repo ) {}

	/**
	 * @param array{start?: DateTimeImmutable, deposit_amount?: float|null, reference?: string, note?: string, reason?: string, bulk?: bool} $args
	 * @throws InvalidArgumentException A transition the lifecycle forbids, or a missing argument.
	 * @throws StaleBooking             Someone else changed the booking first.
	 * @throws SlotConflict             Reschedule target is taken.
	 * @throws ReadFailed               The booking could not be read; nothing changed.
	 */
	public function perform( int $id, string $action, int $version, int $actor, array $args = array() ): void {
		// Staff time blocks are managed only through block/unblock; booking actions such as
		// complete or cancel would otherwise release their time.
		$row = $this->repo->find( $id );
		if ( null === $row || 'booking' !== $row['kind'] ) {
			throw new InvalidArgumentException( 'Booking actions apply to client bookings only.' );
		}

		// Its history was cleaned for good: nothing typed may be added, and there is nobody to tell. (Anonymising
		// raises the version, so one that happens after this check makes the change stale.)
		if ( null !== $row['anonymised_at'] ) {
			throw new InvalidArgumentException( 'This booking has been anonymised and can no longer be changed.' );
		}

		// Bulk changes are marked in the audit log so they can be told apart from single clicks.
		$tag     = empty( $args['bulk'] ) ? array() : array( 'bulk' => true );
		$note    = array_filter( array( 'note' => $args['note'] ?? '' ) ) + $tag;
		$reason  = array_filter( array( 'reason' => $args['reason'] ?? '' ) ) + $tag;
		$confirm = array( 'hold_expires_at' => null );
		$hold    = self::restartedHold( $row );

		match ( $action ) {
			'confirm'          => $this->repo->transition( $id, BookingStatus::Confirmed, $version, $actor, $confirm, $note ),
			'complete'         => $this->repo->transition( $id, BookingStatus::Completed, $version, $actor, array(), $note ),
			'no_show'          => $this->repo->transition( $id, BookingStatus::NoShow, $version, $actor, array(), $note ),
			'request_deposit'  => $this->repo->transition(
				$id,
				BookingStatus::PendingDeposit,
				$version,
				$actor,
				array_filter(
					array(
						'deposit_status' => 'awaiting',
						'deposit_amount' => isset( $args['deposit_amount'] ) ? sprintf( '%.2f', $args['deposit_amount'] ) : null,
					)
				) + ( null === $hold ? array() : array( 'hold_expires_at' => BookingRepository::utc( $hold ) ) ),
				$note
			),
			'deposit_received' => $this->repo->transition( $id, BookingStatus::Confirmed, $version, $actor, $confirm + self::depositReceived( (string) ( $args['reference'] ?? '' ) ), $note ),
			'cancel'           => $this->repo->transition( $id, BookingStatus::Cancelled, $version, $actor, array(), array( 'by' => 'studio' ) + $reason ),
			'reschedule'       => $this->move( $row, $args['start'] ?? throw new InvalidArgumentException( 'A new start time is required.' ), $version, $actor, $hold ),
			'renew_link'       => null === $hold ? $this->repo->renewLinks( $id, $version, $actor ) : throw new InvalidArgumentException( 'The hold on this booking has lapsed: its links show an expired request.' ),
			default            => throw new InvalidArgumentException( "Unknown action {$action}." ),
		};
	}

	/**
	 * A lapsed hold starts again when staff ask for a deposit or move the booking: otherwise the email would promise a time
	 * until a moment already past, and the next clean-up would expire the booking.
	 *
	 * @param array<string, mixed> $row
	 * @return DateTimeImmutable|null Its new end; null when the hold still runs or there is none.
	 */
	private static function restartedHold( array $row ): ?DateTimeImmutable {
		$now = new DateTimeImmutable( 'now' );
		return HoldExpiry::hasLapsed( $row, $now ) ? $now->modify( '+' . Settings::int( 'hold_hours' ) . ' hours' ) : null;
	}

	/** @param array<string, mixed> $row */
	private function move( array $row, DateTimeImmutable $start, int $version, int $actor, ?DateTimeImmutable $hold ): void {
		( new HoldExpiry( $this->repo ) )->releaseOn( BookingRepository::movedTo( $row, $start )['blocked'], new DateTimeImmutable( 'now' ), (int) $row['id'] );
		$this->repo->reschedule( (int) $row['id'], $start, $version, $actor, $hold );
	}

	/**
	 * Closes a time range to bookings.
	 *
	 * @return int The block's id.
	 * @throws SlotConflict Something already holds part of it.
	 * @throws CalendarBusy Nothing was saved; try again.
	 */
	public function block( DateTimeImmutable $start, DateTimeImmutable $end, string $reason, int $actor ): int {
		$block = new NewBooking(
			session: new TimeRange( $start, $end ),
			buffer_before_min: 0,
			buffer_after_min: 0,
			status: BookingStatus::Confirmed,
			kind: 'block',
			notes: $reason,
			client_user_id: $actor
		);
		( new HoldExpiry( $this->repo ) )->releaseOn( $block->blockedRange(), new DateTimeImmutable( 'now' ) );
		return $this->repo->create( $block );
	}

	/** @return array<string, string> Columns recording who took the deposit and its payment reference. */
	private static function depositReceived( string $reference ): array {
		$gateway = Payments::active();
		return array(
			'deposit_status'    => 'received',
			'deposit_gateway'   => $gateway->id(),
			'deposit_reference' => $gateway->normaliseReference( $reference ),
		);
	}
}
