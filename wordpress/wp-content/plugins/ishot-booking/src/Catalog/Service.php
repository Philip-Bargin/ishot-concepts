<?php
namespace IShot\Booking\Catalog;

/** A bookable studio service, read from the ishot_service post type. */
final class Service {

	public function __construct(
		public readonly int $id,
		public readonly string $title,
		public readonly int $duration_min, // The shortest session: the client chooses the length.
		public readonly int $buffer_before_min,
		public readonly int $buffer_after_min,
		public readonly float $price_from,
		public readonly float $deposit_amount,
		public readonly bool $bookable
	) {}

	/**
	 * The same service for a session of the length the client chose. The studio's own length is the shortest there is, and
	 * a longer one adds whole steps of the calendar, up to the longest session.
	 *
	 * @return self|null Null for a length that is not offered. Whether it fits the day is the policy's concern.
	 */
	public function lasting( int $minutes, int $step, int $longest ): ?self {
		if ( $minutes < $this->duration_min || $minutes > max( $this->duration_min, $longest ) || 0 !== ( $minutes - $this->duration_min ) % $step ) {
			return null;
		}
		return new self( $this->id, $this->title, $minutes, $this->buffer_before_min, $this->buffer_after_min, $this->price_from, $this->deposit_amount, $this->bookable );
	}

	/**
	 * An amount of money as clients see it: empty or zero means the studio has not entered one,
	 * so it is null ("ask the studio"), never 0 ("free").
	 */
	public static function enteredAmount( float|string|null $amount ): ?float {
		return (float) $amount > 0 ? (float) $amount : null;
	}

	/** @return array<string, mixed> Public fields for the booking flow. */
	public function toPublic(): array {
		return array(
			'id'             => $this->id,
			'title'          => $this->title,
			'duration_min'   => $this->duration_min,
			'price_from'     => self::enteredAmount( $this->price_from ),
			'deposit_amount' => self::enteredAmount( $this->deposit_amount ),
		);
	}
}
