<?php
namespace IShot\Booking\Contact;

use DateTimeImmutable;
use DateTimeZone;
use IShot\Booking\Notifications\Mailer;
use IShot\Booking\Notifications\Message;
use IShot\Booking\Notifications\Queue;
use IShot\Booking\Persistence\CheckedRead;
use IShot\Booking\Persistence\DbError;
use IShot\Booking\Persistence\IdempotentReplay;
use IShot\Booking\Persistence\ReadFailed;
use IShot\Booking\Persistence\Schema;
use IShot\Booking\Persistence\Transaction;
use IShot\Booking\Settings;
use RuntimeException;
use Throwable;
use wpdb;

/**
 * Contact-form enquiries. Each one is stored first and emailed to the studio afterwards, so a mail
 * outage delays an enquiry but never loses it: failed sends retry with back-off, and an enquiry
 * that still fails after MAX_ATTEMPTS stays in the database marked "failed" for staff to read.
 *
 * Nothing is ever emailed to the address typed into the form (that would make the form a spam
 * relay); the studio replies via the Reply-To header.
 */
final class Enquiries {

	public const SEND_HOOK    = 'ishot_booking_send_enquiries';
	public const MAX_ATTEMPTS = 5;

	/** Minutes to wait after the 1st, 2nd, 3rd and 4th failed attempt. */
	private const BACKOFF = array( 5, 15, 60, 240 );

	/** A send claimed longer ago than this was abandoned (process died) and is retried. */
	private const STALE_MINUTES = 10;

	private const DATETIME = 'Y-m-d H:i:s';

	/** What the person sent: the same key with any of these changed is another message. */
	private const CONTENT = array( 'name', 'email', 'phone', 'enquiry_type', 'message', 'preferred_date' );

	private readonly wpdb $db;

	public function __construct( ?wpdb $db = null, private readonly Mailer $mailer = new Mailer() ) {
		global $wpdb;
		$this->db = $db ?? $wpdb;
	}

	/**
	 * Stores an enquiry, once per idempotency key: the unique index decides, so of two identical
	 * requests at the same moment one is stored and both get its id. A key is free again once its
	 * enquiry has been erased.
	 *
	 * @param array{name: string, email: string, phone: string, enquiry_type: string, message: string, preferred_date?: string|null, idempotency_key?: string|null} $enquiry
	 * @return int The enquiry's id.
	 * @throws KeyReused        The key belongs to an enquiry with other content; nothing was stored.
	 * @throws RuntimeException The enquiry could not be saved (sending it again with the same key is safe).
	 */
	public function store( array $enquiry ): int {
		$now = gmdate( self::DATETIME );
		$key = $enquiry['idempotency_key'] ?? null;
		$row = $enquiry + array(
			'consent_at'      => $now,
			'status'          => 'pending',
			'next_attempt_at' => $now,
			'created_at'      => $now,
		);
		$txn = new Transaction( $this->db );
		$id  = $txn->run(
			function () use ( $txn, $row, $key ): int {
				if ( false === $txn->quietly( fn() => $this->db->insert( Schema::enquiries(), $row ) ) ) {
					if ( null !== $key && DbError::isDuplicateKey( $this->db ) ) {
						throw new IdempotentReplay();
					}
					$txn->throwIfTransient();
					throw new RuntimeException( 'Could not save the enquiry: ' . $this->db->last_error, DbError::errno( $this->db ) );
				}
				return (int) $this->db->insert_id;
			},
			function ( Throwable $e ) use ( $key, $enquiry ): int {
				$stored = $e instanceof IdempotentReplay ? $this->forKey( (string) $key ) : null;
				if ( null === $stored ) {
					throw $e;
				}
				foreach ( self::CONTENT as $field ) {
					if ( (string) ( $enquiry[ $field ] ?? '' ) !== (string) $stored[ $field ] ) {
						throw new KeyReused( 'This idempotency key belongs to an enquiry with other content.' );
					}
				}
				return (int) $stored['id'];
			}
		);
		self::kick();
		return $id;
	}

	/** Whether an enquiry with this key is stored. */
	public function has( ?string $key ): bool {
		return null !== $key && null !== $this->forKey( $key );
	}

	/** @return array<string, mixed>|null */
	private function forKey( string $key ): ?array {
		return $this->db->get_row( $this->db->prepare( 'SELECT * FROM ' . Schema::enquiries() . ' WHERE idempotency_key = %s', $key ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	/**
	 * The day the person would like, in the site's date format; '' when they gave none.
	 *
	 * @param array<string, mixed> $row
	 */
	public static function preferredDate( array $row ): string {
		$date = null === $row['preferred_date'] ? false : date_create_immutable( (string) $row['preferred_date'], wp_timezone() );
		return false === $date ? '' : (string) wp_date( (string) get_option( 'date_format' ), $date->getTimestamp() );
	}

	/** Asks Action Scheduler to deliver soon; Queue's five-minute tick is the safety net. */
	public static function kick(): void {
		if ( function_exists( 'as_enqueue_async_action' ) ) {
			as_enqueue_async_action( self::SEND_HOOK, array(), Queue::GROUP, true );
		}
	}

	public static function run(): void {
		( new self() )->sendDue( new DateTimeImmutable( 'now', new DateTimeZone( 'UTC' ) ) );
	}

	/** @return int How many enquiries were delivered. */
	public function sendDue( DateTimeImmutable $now, int $limit = 20 ): int {
		$table   = Schema::enquiries();
		$now_sql = $now->setTimezone( new DateTimeZone( 'UTC' ) )->format( self::DATETIME );
		$stale   = $now->setTimezone( new DateTimeZone( 'UTC' ) )->modify( '-' . self::STALE_MINUTES . ' minutes' )->format( self::DATETIME );
		$this->db->query( $this->db->prepare( "UPDATE {$table} SET status = 'pending' WHERE status = 'sending' AND claimed_at < %s", $stale ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		$ids  = $this->db->get_col( $this->db->prepare( "SELECT id FROM {$table} WHERE status = 'pending' AND next_attempt_at <= %s ORDER BY id LIMIT %d", $now_sql, $limit ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$sent = 0;
		foreach ( $ids as $id ) {
			// Claim first: two workers can never send the same enquiry.
			$claimed = $this->db->query( $this->db->prepare( "UPDATE {$table} SET status = 'sending', claimed_at = %s WHERE id = %d AND status = 'pending'", $now_sql, (int) $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			if ( 1 !== $claimed ) {
				continue;
			}
			$row = $this->db->get_row( $this->db->prepare( "SELECT * FROM {$table} WHERE id = %d", (int) $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			if ( null === $row ) {
				continue; // erased, or not readable now: a claim left behind is taken up again after STALE_MINUTES
			}
			$error = $this->mailer->send( self::message( $row ) );
			if ( null === $error ) {
				$this->db->update(
					$table,
					array(
						'status'     => 'sent',
						'sent_at'    => $now_sql,
						'last_error' => '',
					),
					array( 'id' => (int) $id )
				);
				++$sent;
				continue;
			}
			$attempts = (int) $row['attempts'] + 1;
			$this->db->update(
				$table,
				array(
					'status'          => $attempts >= self::MAX_ATTEMPTS ? 'failed' : 'pending',
					'attempts'        => $attempts,
					'last_error'      => mb_substr( $error, 0, 255 ),
					'next_attempt_at' => $now->setTimezone( new DateTimeZone( 'UTC' ) )->modify( '+' . self::BACKOFF[ min( $attempts, count( self::BACKOFF ) ) - 1 ] . ' minutes' )->format( self::DATETIME ),
				),
				array( 'id' => (int) $id )
			);
		}
		return $sent;
	}

	/** @param array<string, mixed> $row */
	private static function message( array $row ): Message {
		$type = '' !== (string) $row['enquiry_type'] ? (string) $row['enquiry_type'] : __( 'General question', 'ishot-booking' );
		/* translators: %s: enquiry type */
		$subject = Mailer::headerText( sprintf( __( 'New enquiry: %s', 'ishot-booking' ), $type ) );
		$fields  = array(
			__( 'Name', 'ishot-booking' )           => (string) $row['name'],
			__( 'Email', 'ishot-booking' )          => (string) $row['email'],
			__( 'Phone', 'ishot-booking' )          => (string) $row['phone'],
			__( 'Enquiry', 'ishot-booking' )        => $type,
			__( 'Preferred date', 'ishot-booking' ) => self::preferredDate( $row ),
			__( 'Received', 'ishot-booking' )       => (string) $row['created_at'] . ' UTC',
		);
		$text    = '';
		$html    = '';
		foreach ( $fields as $label => $value ) {
			if ( '' !== $value ) {
				$text .= "{$label}: {$value}\n";
				$html .= '<p><strong>' . esc_html( $label ) . ':</strong> ' . esc_html( $value ) . '</p>';
			}
		}
		$text .= "\n" . $row['message'] . "\n\n" . __( 'Reply to this email to answer the client directly.', 'ishot-booking' );
		$html .= '<p>' . nl2br( esc_html( (string) $row['message'] ) ) . '</p><p>' . esc_html__( 'Reply to this email to answer the client directly.', 'ishot-booking' ) . '</p>';

		return new Message( Settings::studioAddress(), $subject, $html, $text, array(), null, sanitize_email( (string) $row['email'] ) );
	}

	/** @throws ReadFailed */
	public function countFailed(): int {
		return (int) CheckedRead::rows( $this->db, 'SELECT COUNT(*) AS n FROM ' . Schema::enquiries() . " WHERE status = 'failed'" )[0]['n']; // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	/** @return array<int, array<string, mixed>> */
	public function forEmail( string $email ): array {
		return $this->db->get_results( $this->db->prepare( 'SELECT * FROM ' . Schema::enquiries() . ' WHERE email = %s ORDER BY id', $email ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	/**
	 * @return array<int, array<string, mixed>> Newest first, for the admin list.
	 * @throws ReadFailed
	 */
	public function recent( int $limit = 100 ): array {
		return CheckedRead::rows( $this->db, $this->db->prepare( 'SELECT * FROM ' . Schema::enquiries() . ' ORDER BY id DESC LIMIT %d', $limit ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	/** @throws RuntimeException When the database could not delete them (none were deleted). */
	public function deleteForEmail( string $email ): int {
		return $this->deleteWhere( $this->db->prepare( 'email = %s', $email ) );
	}

	/** @throws RuntimeException When the database could not delete them (none were deleted). */
	public function deleteOlderThan( string $cutoff_utc ): int {
		return $this->deleteWhere( $this->db->prepare( 'created_at < %s', $cutoff_utc ) );
	}

	/** wpdb answers false for a failed DELETE: that must never read as "0 enquiries". */
	private function deleteWhere( string $prepared_condition ): int {
		$txn = new Transaction( $this->db );
		return $txn->run(
			function () use ( $txn, $prepared_condition ): int {
				$txn->write( fn() => $this->db->query( 'DELETE FROM ' . Schema::enquiries() . " WHERE {$prepared_condition}" ), 'delete the enquiries' ); // phpcs:ignore WordPress.DB.PreparedSQL
				return (int) $this->db->rows_affected;
			}
		);
	}
}
