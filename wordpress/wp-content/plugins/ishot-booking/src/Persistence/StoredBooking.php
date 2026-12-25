<?php
namespace IShot\Booking\Persistence;

/** What BookingRepository::store() ended in: the row it has just saved, or the one an earlier request saved under the same key. */
final class StoredBooking {

	public function __construct(
		public readonly int $id,
		public readonly bool $is_new
	) {}
}
