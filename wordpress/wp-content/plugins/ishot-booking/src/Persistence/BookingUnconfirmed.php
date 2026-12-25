<?php
namespace IShot\Booking\Persistence;

use RuntimeException;

/**
 * This request saved nothing, but an earlier one with the same idempotency key has, or may have,
 * and it cannot be read right now. Not CalendarBusy, which promises that nothing changed.
 * Sending the request again with the same key is safe. Maps to HTTP 503 `ishot_unconfirmed`.
 */
final class BookingUnconfirmed extends RuntimeException {}
