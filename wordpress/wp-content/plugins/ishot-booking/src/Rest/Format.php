<?php
namespace IShot\Booking\Rest;

use DateTimeImmutable;
use DateTimeZone;

/** Date handling shared by the REST controllers. Storage is UTC; the API speaks studio time. */
final class Format {

	/**
	 * Ends every schema pattern. PCRE's $ alone also matches before a final newline, and WordPress
	 * adds no D modifier; \z would not be valid in the JSON schema the API publishes.
	 */
	public const END = '$(?!\n)';

	public const DATE_PATTERN     = '^\d{4}-\d{2}-\d{2}' . self::END;
	public const MONTH_PATTERN    = '^\d{4}-(0[1-9]|1[0-2])' . self::END;
	public const DATETIME_PATTERN = '^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}' . self::END;

	/** A client-made key that makes sending the same form twice safe. */
	public const IDEMPOTENCY_KEY = '/^[A-Za-z0-9_-]{8,64}$/D';

	/** UTC 'Y-m-d H:i:s' from the database → ISO 8601 in studio time. */
	public static function iso( DateTimeImmutable|string|null $time ): ?string {
		if ( null === $time ) {
			return null;
		}
		if ( is_string( $time ) ) {
			$time = new DateTimeImmutable( $time, new DateTimeZone( 'UTC' ) );
		}
		return $time->setTimezone( wp_timezone() )->format( DATE_ATOM );
	}

	/** Strict studio-local 'Y-m-d\TH:i'; null for malformed or impossible values such as 2026-02-30. */
	public static function localDateTime( string $value ): ?DateTimeImmutable {
		$parsed = DateTimeImmutable::createFromFormat( '!Y-m-d\TH:i', $value, wp_timezone() );
		return ( false !== $parsed && $parsed->format( 'Y-m-d\TH:i' ) === $value ) ? $parsed : null;
	}

	/** Studio-local midnight of a 'Y-m-d' date, or null when invalid. */
	public static function localDate( string $value ): ?DateTimeImmutable {
		return self::localDateTime( "{$value}T00:00" );
	}

	public static function utc( DateTimeImmutable $time ): string {
		return $time->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
	}
}
