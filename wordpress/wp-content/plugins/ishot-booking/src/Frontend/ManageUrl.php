<?php
namespace IShot\Booking\Frontend;

use IShot\Booking\Settings;

/**
 * The manage-booking link convention, for every email and the page itself:
 *
 *     https://<site>/manage-booking/#token=<64 hex>
 *
 * - The token lives only in the URL fragment. Browsers never send fragments to servers, so it
 *   does not appear in access logs, proxies, analytics or the Referer header.
 * - The page's script reads location.hash, calls GET/PATCH /wp-json/ishot/v1/manage with the
 *   token in the X-Ishot-Manage-Token header (never in a URL), then clears the hash with
 *   history.replaceState.
 * - The manage page is served with Referrer-Policy: no-referrer, no-store and noindex.
 * - No other shape works: a token in a path or a query would end up in access logs.
 */
final class ManageUrl {

	public const HEADER = 'X-Ishot-Manage-Token';

	/** @var array<string, string> */
	public const HEADERS = array(
		'Referrer-Policy' => 'no-referrer',
		'Cache-Control'   => 'no-store, private',
		'X-Robots-Tag'    => 'noindex, nofollow',
	);

	/**
	 * Content-Security-Policy for the manage page. The token sits in location.hash, which any
	 * script on the page can read, so only same-origin scripts may run and the page may only talk
	 * to its own origin: a third-party tag (analytics, chat widget, ad pixel) can neither load
	 * nor send the token away. 'unsafe-inline' is kept because WordPress core prints inline
	 * scripts; the theme self-hosts its fonts. Extend deliberately with ishot_booking_manage_csp.
	 */
	private const CSP = array(
		'default-src'     => "'self'",
		'script-src'      => "'self' 'unsafe-inline'",
		'style-src'       => "'self' 'unsafe-inline'",
		'img-src'         => "'self' data:",
		'font-src'        => "'self' data:",
		'connect-src'     => "'self'",
		'frame-src'       => "'none'",
		'object-src'      => "'none'",
		'frame-ancestors' => "'none'",
		'base-uri'        => "'self'",
		'form-action'     => "'self'",
	);

	/** @return array<string, string> Every header the manage page sends. */
	public static function headers(): array {
		$csp = (array) apply_filters( 'ishot_booking_manage_csp', self::CSP );
		return self::HEADERS + array(
			'Content-Security-Policy' => implode( '; ', array_map( static fn( string $k, string $v ) => "{$k} {$v}", array_keys( $csp ), $csp ) ),
		);
	}

	private const TOKEN = '[0-9a-f]{64}';

	public static function for( string $token ): string {
		return Settings::manageUrl() . '#token=' . rawurlencode( $token );
	}

	/**
	 * Whether clients may be sent to this address with their token: a page of this site, over https. The token opens the
	 * booking, so an address elsewhere would hand it to a stranger. Any page of the same host will do.
	 *
	 * @param bool $local A development site, which may use http.
	 */
	public static function accepts( string $url, string $home, bool $local ): bool {
		$parts = wp_parse_url( $url );
		$own   = wp_parse_url( $home );
		if ( ! is_array( $parts ) || ! is_array( $own ) || false === filter_var( $url, FILTER_VALIDATE_URL ) || str_contains( $url, '\\' ) || isset( $parts['user'] ) || str_contains( $url, '#' ) ) {
			return false;
		}
		$scheme = strtolower( $parts['scheme'] ?? '' );
		if ( 'https' !== $scheme && ! ( $local && 'http' === $scheme ) ) {
			return false;
		}
		// With the usual port left out, whichever way it is written.
		$port = static fn( array $p ): int => in_array( $p['port'] ?? 0, array( 80, 443 ), true ) ? 0 : (int) ( $p['port'] ?? 0 );
		return '' !== ( $own['host'] ?? '' ) && strtolower( $parts['host'] ?? '' ) === strtolower( $own['host'] ) && $port( $parts ) === $port( $own );
	}

	/** accepts(), for this site as it is set up. */
	public static function isOurs( string $url ): bool {
		return self::accepts( $url, home_url(), in_array( wp_get_environment_type(), array( 'local', 'development' ), true ) );
	}

	public static function isManagePath( string $path ): bool {
		$manage = (string) wp_parse_url( Settings::manageUrl(), PHP_URL_PATH );
		return '' !== $manage && rtrim( $path, '/' ) === rtrim( $manage, '/' );
	}

	/** send_headers: the manage page itself never leaks its URL onward and is never cached. */
	public static function protectManagePage(): void {
		$path = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_parse_url( esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ), PHP_URL_PATH ) : '';
		if ( self::isManagePath( $path ) ) {
			self::sendPrivacyHeaders();
		}
	}

	private static function sendPrivacyHeaders(): void {
		if ( headers_sent() ) {
			return;
		}
		foreach ( self::headers() as $name => $value ) {
			header( "{$name}: {$value}" );
		}
	}

	/** The token sent by the manage page, from the header only; '' when absent or malformed. */
	public static function tokenFromHeader( ?string $value ): string {
		$value = strtolower( trim( (string) $value ) );
		return 1 === preg_match( '#^' . self::TOKEN . '$#', $value ) ? $value : '';
	}
}
