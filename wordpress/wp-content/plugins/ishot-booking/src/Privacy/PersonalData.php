<?php
namespace IShot\Booking\Privacy;

use IShot\Booking\Admin\CsvExport;
use IShot\Booking\Admin\View;
use IShot\Booking\Catalog\Service;
use IShot\Booking\Contact\Enquiries;
use IShot\Booking\Domain\BookingStatus;
use IShot\Booking\Persistence\Schema;
use IShot\Booking\Persistence\Transaction;
use IShot\Booking\Settings;
use RuntimeException;
use WP_Error;
use wpdb;

/**
 * Hooks bookings into WordPress's Tools → Export / Erase Personal Data.
 *
 * Bookings match by the client email they were made with, or by the WordPress account that
 * owns them. Erasing keeps upcoming live bookings (the studio still has to run the session) and
 * reports them as retained; everything else is anonymised (see Anonymiser). The client's WordPress
 * account is never deleted: one that exists is reported as retained too.
 */
final class PersonalData {

	public const ID = 'ishot-booking';

	/** One request handles at most this many bookings; WordPress calls again for the next page. */
	private const PAGE = 100;

	/** One erasure request starts no more bookings after this long; WordPress calls again for the rest. */
	private const SECONDS = 15;

	private readonly wpdb $db;
	private readonly Transaction $txn;

	public function __construct( ?wpdb $db = null ) {
		global $wpdb;
		$this->db  = $db ?? $wpdb;
		$this->txn = new Transaction( $this->db );
	}

	public static function register(): void {
		add_filter( 'wp_privacy_personal_data_exporters', array( self::class, 'addExporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( self::class, 'addEraser' ) );
		add_action( 'admin_init', array( self::class, 'policyText' ) );
	}

	/** @param array<string, array<string, mixed>> $exporters */
	public static function addExporter( array $exporters ): array {
		$exporters[ self::ID ] = array(
			'exporter_friendly_name' => __( 'iShot studio bookings', 'ishot-booking' ),
			'callback'               => array( new self(), 'export' ),
		);
		return $exporters;
	}

	/** @param array<string, array<string, mixed>> $erasers */
	public static function addEraser( array $erasers ): array {
		$erasers[ self::ID ] = array(
			'eraser_friendly_name' => __( 'iShot studio bookings', 'ishot-booking' ),
			'callback'             => array( new self(), 'erase' ),
		);
		return $erasers;
	}

	/** Suggested wording for the site's privacy policy page (Settings → Privacy → Policy guide). */
	public static function policyText(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$months = Settings::int( 'retention_months' );
		$keep   = 0 === $months
			? __( 'We keep booking records until you ask us to erase them.', 'ishot-booking' )
			/* translators: %d: number of months */
			: sprintf( __( 'We anonymise your name, contact details and notes %d months after your session. We keep the date, service and payment amount for our accounts.', 'ishot-booking' ), $months );
		wp_add_privacy_policy_content(
			__( 'iShot Booking', 'ishot-booking' ),
			'<p>' . esc_html__( 'When you request a session we store your name, email address, phone number, the location and any notes you give us. We use them to arrange and run the shoot and to email you about it. Deposits are paid offline; we record the amount and, when you give one, a payment reference.', 'ishot-booking' ) . '</p><p>' . esc_html( $keep ) . '</p>'
		);
	}

	/**
	 * An error, never a shorter export, when something could not be read: the person would take it for all there is.
	 *
	 * @return array{data: array<int, array<string, mixed>>, done: bool}|WP_Error
	 */
	public function export( string $email, int $page = 1 ): array|WP_Error {
		try {
			return $this->collect( sanitize_email( $email ), max( 1, $page ) );
		} catch ( RuntimeException $e ) {
			do_action( 'ishot_booking_export_failed', $e );
			return new WP_Error( 'ishot_export_failed', __( 'The studio bookings could not be read because of a database problem, so the export is not complete. Please run it again.', 'ishot-booking' ) );
		}
	}

	/**
	 * @return array{data: array<int, array<string, mixed>>, done: bool}
	 * @throws RuntimeException
	 */
	private function collect( string $email, int $page ): array {
		$rows  = $this->bookingsFor( $email, $page );
		$items = array();
		foreach ( $rows as $row ) {
			$items[] = array(
				'group_id'    => self::ID,
				'group_label' => __( 'Studio bookings', 'ishot-booking' ),
				'item_id'     => self::ID . '-' . $row['id'],
				'data'        => $this->describe( $row ),
			);
		}
		if ( 1 === $page ) {
			foreach ( $this->checked( fn() => ( new Enquiries( $this->db ) )->forEmail( $email ), 'read the enquiries' ) as $e ) {
				$items[] = array(
					'group_id'    => 'ishot-enquiries',
					'group_label' => __( 'Studio enquiries', 'ishot-booking' ),
					'item_id'     => 'ishot-enquiry-' . $e['id'],
					'data'        => self::fields(
						array(
							__( 'Name', 'ishot-booking' )  => (string) $e['name'],
							__( 'Email', 'ishot-booking' ) => (string) $e['email'],
							__( 'Phone', 'ishot-booking' ) => (string) $e['phone'],
							__( 'Enquiry', 'ishot-booking' ) => (string) $e['enquiry_type'],
							__( 'Preferred date', 'ishot-booking' ) => Enquiries::preferredDate( $e ),
							__( 'Message', 'ishot-booking' ) => (string) $e['message'],
							__( 'Sent', 'ishot-booking' )  => View::when( $e['created_at'] ),
						)
					),
				);
			}
		}
		return array(
			'data' => $items,
			'done' => count( $rows ) < self::PAGE,
		);
	}

	/**
	 * Erases what may be erased and says exactly what happened to the rest.
	 *
	 * - Removed: past, cancelled and expired bookings are anonymised, enquiries are deleted. Each
	 *   booking is one all-or-nothing change.
	 * - Retained: live bookings whose session is still ahead, each with the reason, and the WordPress
	 *   account with this address. Without that, WordPress's screen says that everything was erased.
	 *   Likewise accounts with another address that made one of the bookings (a signed-in client may
	 *   type any address): anonymising removes the only link to them.
	 * - Failed: a WP_Error naming the bookings. WordPress marks the request completed as soon as the
	 *   last eraser says `done`, even with items_retained, so an error is the only answer that keeps
	 *   the request open. Whatever failed is unchanged, and erasing again picks up from there.
	 *
	 * Anonymising removes rows from the match, so every call takes the first page of what is left
	 * rather than paging by offset.
	 *
	 * @return array{items_removed: bool, items_retained: bool, messages: string[], done: bool}|WP_Error
	 */
	public function erase( string $email, int $page = 1 ): array|WP_Error { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- WordPress eraser callback signature; every call restarts from the first erasable booking.
		$email     = sanitize_email( $email );
		$removed   = 0;
		$enquiries = 0;
		$user_id   = 0;
		$linked    = array();
		$kept      = array();
		$failed    = array();
		$done      = true;

		if ( '' !== $email ) {
			$now   = gmdate( 'Y-m-d H:i:s' );
			$actor = get_current_user_id();
			try {
				CsvExport::forgetSearches();
				// Enquiries hold nothing the studio must keep: delete them outright.
				$enquiries = ( new Enquiries( $this->db ) )->deleteForEmail( $email );
				$user_id   = $this->userId( $email );
				$ids       = $this->erasable( $email, $user_id, $now );
				$linked    = $this->linkedAccounts( $email, $ids, $user_id );
			} catch ( RuntimeException $e ) {
				do_action( 'ishot_booking_erasure_failed', 0, $e );
				return self::failure( 0, $enquiries, array(), array(), true );
			}

			shuffle( $ids ); // bookings that stay locked must not use up the time of the same others on every run
			$anonymiser = new Anonymiser( $this->db );
			$give_up_at = microtime( true ) + (float) apply_filters( 'ishot_booking_erasure_seconds', self::SECONDS );
			$done       = count( $ids ) < self::PAGE;
			foreach ( $ids as $id ) {
				if ( microtime( true ) >= $give_up_at ) {
					$done = false; // a slow database: the rest goes to the next call
					break;
				}
				try {
					$removed += (int) $anonymiser->anonymise( $id, 'erasure_request', $actor > 0 ? $actor : null );
				} catch ( RuntimeException $e ) {
					$failed[] = $id;
					do_action( 'ishot_booking_erasure_failed', $id, $e );
				}
			}
			sort( $failed );

			try {
				if ( $done || array() !== $failed ) {
					$kept = $this->upcoming( $email, $user_id, $now );
				}
				// Asked again after reading what is kept: a session cancelled or expired meanwhile is in neither list.
				if ( $done && array() === $failed && array() !== $this->erasable( $email, $user_id, $now ) ) {
					$done = false;
					$kept = array(); // explained once, on the last call
				}
			} catch ( RuntimeException $e ) {
				do_action( 'ishot_booking_erasure_failed', 0, $e );
				return self::failure( $removed, $enquiries, array(), $failed, true );
			}
			if ( array() !== $failed ) {
				return self::failure( $removed, $enquiries, array_column( $kept, 'id' ), $failed, ! $done );
			}
		}

		$messages = array_map(
			static fn( array $row ): string => sprintf(
				/* translators: 1: booking number, 2: session date and time */
				__( 'Booking #%1$d on %2$s was kept because the session has not happened yet. Cancel it first, or erase again after the session.', 'ishot-booking' ),
				$row['id'],
				View::when( $row['start_utc'] )
			),
			$kept
		);
		if ( $done && $user_id > 0 ) {
			$messages[] = sprintf(
				/* translators: %d: WordPress user ID */
				__( 'The WordPress account with this email address (user ID %d) was not deleted and still holds personal data, such as the name and email address. Deleting an account is a separate step, under Users.', 'ishot-booking' ),
				$user_id
			);
		}
		if ( $done && array() !== $linked ) {
			$messages[] = sprintf(
				/* translators: %s: comma-separated WordPress user IDs */
				__( 'Erased bookings had been made from another WordPress account with a different email address (user ID %s). It was not deleted. Check whether it belongs to the same person: if so, it still holds personal data. Note the number: the link between them is erased.', 'ishot-booking' ),
				implode( ', ', $linked )
			);
		}

		return array(
			'items_removed'  => $removed + $enquiries > 0,
			'items_retained' => array() !== $messages,
			'messages'       => $messages,
			'done'           => $done,
		);
	}

	/**
	 * @param int[] $retained Upcoming bookings kept on purpose.
	 * @param int[] $failed   Bookings that could not be erased (empty: the failure came before or after them).
	 * @param bool  $unfinished Whether there may be more bookings that were not reached.
	 */
	private static function failure( int $removed, int $enquiries, array $retained, array $failed, bool $unfinished ): WP_Error {
		$message = array() === $failed
			? __( 'The studio bookings could not be erased completely because of a database problem.', 'ishot-booking' )
			: sprintf(
				/* translators: %s: comma-separated booking numbers, e.g. #12, #15 */
				__( 'These studio bookings could not be erased because of a database problem, and are unchanged: %s.', 'ishot-booking' ),
				implode( ', ', array_map( static fn( int $id ): string => "#{$id}", $failed ) )
			);
		return new WP_Error(
			'ishot_erasure_failed',
			$message . ' ' . __( 'The request stays open. Please run the erasure again.', 'ishot-booking' ),
			array(
				'removed'    => $removed,
				'enquiries'  => $enquiries,
				'retained'   => $retained,
				'failed'     => $failed,
				'unfinished' => $unfinished,
			)
		);
	}

	/** The account with this address, or 0. Checked, unlike get_user_by(), which reads a failed query as "no account". */
	private function userId( string $email ): int {
		return (int) $this->checked(
			fn() => $this->db->get_var( $this->db->prepare( "SELECT ID FROM {$this->db->users} WHERE user_email = %s LIMIT 1", $email ) ),
			'look up the account'
		);
	}

	/**
	 * Existing accounts, other than the client's own, that these bookings or those of earlier calls were made
	 * from. An erasure can take several calls, or fail and be run again, and its answer may not reach the
	 * administrator, so what was found is kept for a week: user IDs only, under a hash of the address.
	 *
	 * @param int[] $booking_ids
	 * @return int[]
	 */
	private function linkedAccounts( string $email, array $booking_ids, int $user_id ): array {
		$key   = self::linkedKey( $email );
		$known = array_map( 'intval', (array) get_transient( $key ) );
		$found = array();
		if ( array() !== $booking_ids ) {
			$query = 'SELECT DISTINCT client_user_id FROM ' . Schema::bookings() . ' WHERE client_user_id IS NOT NULL AND id IN (' . implode( ',', $booking_ids ) . ')';
			$found = array_map( 'intval', $this->checked( fn() => $this->db->get_col( $query ), 'find the linked accounts' ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- integers.
		}
		$ids = array_diff( array_unique( array_merge( $known, $found ) ), array( 0, $user_id ) );
		if ( array() === $ids ) {
			return array();
		}
		if ( array() !== array_diff( $ids, $known ) ) {
			set_transient( $key, array_values( $ids ), WEEK_IN_SECONDS );
		}
		$query = "SELECT ID FROM {$this->db->users} WHERE ID IN (" . implode( ',', $ids ) . ') ORDER BY ID';
		return array_map( 'intval', $this->checked( fn() => $this->db->get_col( $query ), 'look up the linked accounts' ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- integers.
	}

	private static function linkedKey( string $email ): string {
		return 'ishot_erasure_linked_' . wp_hash( strtolower( $email ) );
	}

	/** @return int[] The client's next page of bookings to anonymise. */
	private function erasable( string $email, int $user_id, string $now_utc ): array {
		$ids = $this->checked(
			fn() => $this->db->get_col( $this->clientQuery( 'id', 'NOT', $email, $user_id, $now_utc ) . $this->db->prepare( ' LIMIT %d', self::PAGE ) ), // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			'find the bookings'
		);
		return array_map( 'intval', $ids );
	}

	/** @return array<int, array{id: int, start_utc: string}> Live bookings still ahead: erasing one would leave the studio blind. */
	private function upcoming( string $email, int $user_id, string $now_utc ): array {
		$rows = $this->checked(
			fn() => $this->db->get_results( $this->clientQuery( 'id, start_utc', '', $email, $user_id, $now_utc ), ARRAY_A ), // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			'find the upcoming bookings'
		);
		return array_map(
			static fn( array $row ): array => array(
				'id'        => (int) $row['id'],
				'start_utc' => (string) $row['start_utc'],
			),
			$rows
		);
	}

	/** The client's identifiable bookings that are ('') or are not ('NOT') live with the session still ahead. */
	private function clientQuery( string $columns, string $not, string $email, int $user_id, string $now_utc ): string {
		$live = array();
		foreach ( BookingStatus::cases() as $status ) {
			if ( $status->holdsSlot() ) {
				$live[] = $status->value;
			}
		}
		$in = implode( ', ', array_fill( 0, count( $live ), '%s' ) );
		return $this->db->prepare(
			"SELECT {$columns} FROM " . Schema::bookings() . " WHERE kind = 'booking' AND anonymised_at IS NULL AND ( client_email = %s OR ( %d > 0 AND client_user_id = %d ) ) AND {$not} ( status IN ({$in}) AND end_utc > %s ) ORDER BY id", // phpcs:ignore WordPress.DB.PreparedSQL
			array_merge( array( $email, $user_id, $user_id ), $live, array( $now_utc ) )
		);
	}

	/**
	 * A read that throws when it failed. Its transaction's checked COMMIT also catches a dropped
	 * connection, which wpdb otherwise reports as an empty result without any error text.
	 *
	 * @throws RuntimeException
	 */
	private function checked( callable $query, string $what ): mixed {
		return $this->txn->run( fn() => $this->txn->read( $query, $what ) );
	}

	/** @return array<int, array<string, mixed>> */
	private function bookingsFor( string $email, int $page ): array {
		if ( '' === $email ) {
			return array();
		}
		$user_id = $this->userId( $email );
		$query   = $this->db->prepare(
			'SELECT * FROM ' . Schema::bookings() . " WHERE kind = 'booking' AND ( client_email = %s OR ( %d > 0 AND client_user_id = %d ) ) ORDER BY id LIMIT %d OFFSET %d", // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$email,
			$user_id,
			$user_id,
			self::PAGE,
			( $page - 1 ) * self::PAGE
		);
		return $this->checked( fn() => $this->db->get_results( $query, ARRAY_A ), 'read the bookings' ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	/**
	 * @param array<string, mixed> $row
	 * @return array<int, array{name: string, value: string}>
	 */
	private function describe( array $row ): array {
		$service = null === $row['service_id'] ? '' : html_entity_decode( get_the_title( (int) $row['service_id'] ), ENT_QUOTES, 'UTF-8' );
		$deposit = null === Service::enteredAmount( $row['deposit_amount'] ) ? '' : Settings::all()['currency'] . ' ' . number_format( (float) $row['deposit_amount'], 2 ) . ' (' . $row['deposit_status'] . ')';
		$fields  = array(
			__( 'Booking number', 'ishot-booking' )     => (string) $row['id'],
			__( 'Service', 'ishot-booking' )            => $service,
			__( 'Session', 'ishot-booking' )            => View::when( $row['start_utc'] ),
			__( 'Status', 'ishot-booking' )             => View::statusLabel( (string) $row['status'] ),
			__( 'Name', 'ishot-booking' )               => (string) $row['client_name'],
			__( 'Email', 'ishot-booking' )              => (string) $row['client_email'],
			__( 'Phone', 'ishot-booking' )              => (string) $row['client_phone'],
			__( 'Location', 'ishot-booking' )           => (string) $row['location'],
			__( 'Notes', 'ishot-booking' )              => (string) $row['notes'],
			__( 'Deposit', 'ishot-booking' )            => $deposit,
			__( 'Payment reference', 'ishot-booking' )  => (string) $row['deposit_reference'],
			__( 'Requested', 'ishot-booking' )          => View::when( $row['created_at'] ),
			__( 'Emails sent to you', 'ishot-booking' ) => $this->emailsSent( (int) $row['id'] ),
		);
		return self::fields( $fields );
	}

	/**
	 * @param array<string, string> $fields Label => value; empty values are left out.
	 * @return array<int, array{name: string, value: string}>
	 */
	private static function fields( array $fields ): array {
		$out = array();
		foreach ( $fields as $name => $value ) {
			if ( '' !== $value ) {
				$out[] = array(
					'name'  => $name,
					'value' => $value,
				);
			}
		}
		return $out;
	}

	private function emailsSent( int $booking_id ): string {
		$query = $this->db->prepare( 'SELECT template, sent_at FROM ' . Schema::notifications() . " WHERE booking_id = %d AND recipient = 'client' AND status = 'sent' ORDER BY id", $booking_id ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$rows  = $this->checked( fn() => $this->db->get_results( $query, ARRAY_A ), 'read the emails' ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		return implode( '; ', array_map( static fn( array $r ): string => $r['template'] . ' (' . View::when( $r['sent_at'] ) . ')', $rows ) );
	}
}
