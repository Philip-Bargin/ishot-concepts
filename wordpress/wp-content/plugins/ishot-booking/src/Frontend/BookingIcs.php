<?php
namespace IShot\Booking\Frontend;

use DateTimeImmutable;
use DateTimeZone;
use IShot\Booking\Calendar\Ics;
use IShot\Booking\Calendar\IcsEvent;
use IShot\Booking\Domain\BookingStatus;
use IShot\Booking\Notifications\Outbox;
use IShot\Booking\Notifications\Renderer;
use IShot\Booking\Settings;

/**
 * The client's "Add to calendar" file. It has the UID of the invitation that comes with the confirmation email, so
 * calendar apps update the entry instead of adding a second one. Like the manage link's answer it has no contact details.
 */
final class BookingIcs {

	/** Below `ishot/v1`. The token travels in ManageUrl::HEADER, as for /manage. */
	public const ROUTE = '/manage/calendar.ics';

	/**
	 * @param array<string, mixed> $row A booking as it stands now (ClientBookings::find()).
	 * @return string|null Null when it no longer holds a time.
	 */
	public static function file( array $row, DateTimeImmutable $now ): ?string {
		$status = BookingStatus::from( $row['status'] );
		if ( ! $status->holdsSlot() ) {
			return null;
		}
		$utc    = new DateTimeZone( 'UTC' );
		$booked = Outbox::snapshot( $row );
		$title  = '' === $booked['service_title'] ? __( 'Photo session', 'ishot-booking' ) : $booked['service_title'];
		$event  = new IcsEvent(
			uid: Renderer::uid( $booked['id'] ),
			sequence: $booked['version'],
			start: new DateTimeImmutable( $booked['start_utc'], $utc ),
			end: new DateTimeImmutable( $booked['end_utc'], $utc ),
			summary: $title . ' · ' . Settings::studioName(),
			location: $booked['location'],
			/* translators: 1: studio name, 2: booking reference such as #123 */
			description: sprintf( __( 'Booked with %1$s. Reference %2$s. Use the link in your email to change or cancel.', 'ishot-booking' ), Settings::studioName(), Renderer::reference( $booked['id'] ) ),
			organizer_email: Settings::studioAddress(),
			organizer_name: Settings::studioName(),
			attendee_email: null,
			attendee_name: '',
			status: BookingStatus::Confirmed === $status ? IcsEvent::CONFIRMED : IcsEvent::TENTATIVE
		);
		return Ics::calendar( Ics::PUBLISH, array( $event ), $now );
	}
}
