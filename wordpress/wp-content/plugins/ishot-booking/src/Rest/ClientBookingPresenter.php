<?php
namespace IShot\Booking\Rest;

use DateTimeImmutable;
use IShot\Booking\Application\ClientBookings;
use IShot\Booking\Catalog\Service;
use IShot\Booking\Catalog\ServiceCatalog;
use IShot\Booking\Domain\BookingStatus;
use IShot\Booking\Notifications\Outbox;
use IShot\Booking\Notifications\Renderer;
use IShot\Booking\Payments\PaymentGateway;
use IShot\Booking\Payments\Payments;
use IShot\Booking\Settings;

/**
 * What a client sees of a booking, through the emailed link and in My bookings alike. No email or
 * phone (a forwarded link should not leak contact details), notes, token hashes, keys or versions.
 */
final class ClientBookingPresenter {

	/**
	 * @param array<string, mixed> $row A booking as it stands now: ClientBookings::find(), findOwned() or listOwned().
	 * @return array<string, mixed>
	 */
	public static function present( array $row, ClientBookings $bookings, DateTimeImmutable $now ): array {
		$service    = null === $row['service_id'] ? null : get_post( (int) $row['service_id'] );
		$changeable = $bookings->canChange( $row, $now );
		return array(
			'reference'       => Renderer::reference( (int) $row['id'] ),
			'status'          => $row['status'],
			'name'            => $row['client_name'],
			'service'         => array(
				'id'    => null === $service ? null : $service->ID,
				'title' => null === $service || ServiceCatalog::POST_TYPE !== $service->post_type ? '' : get_the_title( $service ),
			),
			'start'           => Format::iso( $row['start_utc'] ),
			'end'             => Format::iso( $row['end_utc'] ),
			'location'        => $row['location'],
			'deposit'         => array(
				'amount'       => Service::enteredAmount( $row['deposit_amount'] ),
				'currency'     => (string) Settings::all()['currency'],
				'status'       => $row['deposit_status'],
				'instructions' => self::instructions( $row ),
			),
			'hold_expires_at' => Format::iso( $row['hold_expires_at'] ),
			'change_deadline' => Format::iso( $bookings->changeDeadline( $row ) ),
			'can_cancel'      => $changeable,
			'can_reschedule'  => $changeable && $bookings->mayMoveAgain( $row ),
		);
	}

	/**
	 * How to pay, only while the deposit is due.
	 *
	 * @param array<string, mixed> $row
	 */
	private static function instructions( array $row ): ?string {
		return BookingStatus::PendingDeposit->value === $row['status']
			? Payments::active()->instructions( Outbox::snapshot( $row ) + array( 'channel' => PaymentGateway::WEB ) )
			: null;
	}
}
