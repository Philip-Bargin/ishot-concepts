<?php
namespace IShot\Booking\Tests\Integration;

use IShot\Booking\Installer;
use IShot\Booking\Persistence\Schema;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class InstallerTest extends TestCase {

	protected function tearDown(): void {
		remove_all_filters( 'ishot_booking_innodb_available' );
		Schema::install();
	}

	public function test_innodb_is_detected_on_the_test_database(): void {
		$this->assertTrue( Installer::innodbAvailable() );
	}

	public function test_activation_refuses_when_innodb_is_unavailable(): void {
		add_filter( 'ishot_booking_innodb_available', '__return_false' );

		$this->expectException( RuntimeException::class );
		Installer::activate();
	}

	public function test_upgrade_installs_tables_when_the_stored_schema_version_differs(): void {
		global $wpdb;
		$wpdb->query( 'DROP TABLE IF EXISTS ' . Schema::events() ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		update_option( Schema::VERSION_KEY, '0' );

		Installer::maybeUpgrade();

		$this->assertSame( Schema::events(), $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', Schema::events() ) ) );
		$this->assertSame( Schema::VERSION, get_option( Schema::VERSION_KEY ) );
	}

	/** A site that already has enquiries (schema 5, exactly as it was created) keeps them and gains the new columns. */
	public function test_a_version_5_enquiries_table_is_upgraded_in_place(): void {
		global $wpdb;
		$table = Schema::enquiries();
		// phpcs:disable WordPress.DB.PreparedSQL
		$wpdb->query( "DROP TABLE IF EXISTS {$table}" );
		$wpdb->query(
			"CREATE TABLE {$table} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  name varchar(100) NOT NULL,
  email varchar(254) NOT NULL,
  phone varchar(30) NOT NULL DEFAULT '',
  enquiry_type varchar(100) NOT NULL DEFAULT '',
  message text NOT NULL,
  consent_at datetime NOT NULL,
  status varchar(12) NOT NULL DEFAULT 'pending',
  attempts tinyint(3) unsigned NOT NULL DEFAULT 0,
  next_attempt_at datetime NOT NULL,
  claimed_at datetime NULL,
  sent_at datetime NULL,
  last_error varchar(255) NOT NULL DEFAULT '',
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY due (status,next_attempt_at),
  KEY email (email(100)),
  KEY created_at (created_at)
) ENGINE=InnoDB {$wpdb->get_charset_collate()}"
		);
		$old = "INSERT INTO {$table} (name, email, message, consent_at, next_attempt_at, created_at) VALUES ('Ama', 'ama@example.com', 'An older enquiry', NOW(), NOW(), NOW())";
		$wpdb->query( $old );
		$wpdb->query( $old ); // two rows without a key must not clash under the new unique index
		update_option( Schema::VERSION_KEY, '5' );

		Installer::maybeUpgrade();

		$rows = $wpdb->get_results( "SELECT * FROM {$table}", ARRAY_A );
		$this->assertCount( 2, $rows );
		$this->assertSame( array( 'An older enquiry', null, null ), array( $rows[0]['message'], $rows[0]['preferred_date'], $rows[0]['idempotency_key'] ) );
		$this->assertSame( '0', $wpdb->get_row( "SHOW INDEX FROM {$table} WHERE Key_name = 'idempotency_key'", ARRAY_A )['Non_unique'] );
		$this->assertSame( Schema::VERSION, get_option( Schema::VERSION_KEY ) );
		$wpdb->query( "TRUNCATE TABLE {$table}" );
		// phpcs:enable
	}
}
