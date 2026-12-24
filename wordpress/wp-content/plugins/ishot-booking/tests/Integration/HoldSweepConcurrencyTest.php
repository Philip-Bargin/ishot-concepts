<?php
namespace IShot\Booking\Tests\Integration;

use IShot\Booking\Application\RequestOutcome;
use PHPUnit\Framework\TestCase;

/**
 * C2 with separate processes: clean-up, bookings and availability reads at the same instant, and a
 * sweep that is killed half-way. Children: tests/Concurrency/lapsed-holds.php.
 */
final class HoldSweepConcurrencyTest extends TestCase {

	/** @return array{0: resource, 1: array<int, resource>} */
	private static function start( string $mode, float $at, int $n = 0 ): array {
		$cmd  = array( PHP_BINARY, dirname( __DIR__ ) . '/Concurrency/lapsed-holds.php', $mode, sprintf( '%.3f', $at ), (string) $n );
		$proc = proc_open( $cmd, array( 1 => array( 'pipe', 'w' ), 2 => array( 'pipe', 'w' ) ), $pipes );
		return array( $proc, $pipes );
	}

	/** @param array{0: resource, 1: array<int, resource>} $child */
	private static function finish( array $child ): string {
		$out = trim( stream_get_contents( $child[1][1] ) . stream_get_contents( $child[1][2] ) );
		proc_close( $child[0] );
		return $out;
	}

	private static function child( string $mode, int $n = 0 ): string {
		return self::finish( self::start( $mode, 0, $n ) );
	}

	/** @return array<string, int> */
	private function audit(): array {
		$found = json_decode( self::child( 'audit' ), true );
		$this->assertIsArray( $found );
		$this->assertSame( 0, $found['stale_locks'], 'an expired hold has released its time' );
		$this->assertSame( 0, $found['lost_locks'], 'a live booking still has its time' );
		$this->assertSame( $found['expired'], $found['expiry_events'], 'expired once each' );
		$this->assertSame( 2 * $found['expired'], $found['expiry_emails'], 'client and studio told once each' );
		return $found;
	}

	public function test_bookings_reads_and_sweeps_at_once_yield_one_booking_and_clean_expiries(): void {
		$this->assertSame( 'ready', self::child( 'seed', 60 ) );

		$at       = microtime( true ) + 4; // time for every child to boot WordPress
		$children = array();
		foreach ( array_merge( array_fill( 0, 16, 'book' ), array_fill( 0, 4, 'sweep' ), array_fill( 0, 12, 'read' ) ) as $mode ) {
			$children[] = array( $mode, self::start( $mode, $at ) );
		}
		$results = array();
		foreach ( $children as [ $mode, $child ] ) {
			$results[ $mode ][] = self::finish( $child );
		}

		$booked = array_count_values( $results['book'] );
		fwrite( STDERR, "\nHoldSweepConcurrencyTest: " . wp_json_encode( $booked ) . ' ' . implode( ' ', $results['sweep'] ) . ' ' . implode( ' ', $results['read'] ) . "\n" );
		$this->assertSame( 1, $booked[ RequestOutcome::CREATED ] ?? 0, 'exactly one client gets the time' );
		$this->assertSame( array(), array_diff( array_keys( $booked ), array( RequestOutcome::CREATED, RequestOutcome::CONFLICT, 'busy' ) ), 'the others get a clean answer' );
		foreach ( $results['read'] as $read ) {
			$this->assertStringStartsWith( 'read:', $read );
			$this->assertLessThan( 5000, (int) substr( $read, 5 ), 'milliseconds, with 60 holds waiting and bookings and sweeps running' );
		}

		self::child( 'sweep' );
		$found = $this->audit();
		$this->assertSame( array( 1, 3, 1, 61 ), array( $found['live_on_slot'], $found['slot_units'], $found['new_bookings'], $found['expired'] ) );
	}

	public function test_a_killed_sweep_leaves_whole_bookings_and_the_next_one_finishes(): void {
		$this->assertSame( 'ready', self::child( 'seed', 400 ) );

		$child = self::start( 'sweep', 0 );
		$limit = microtime( true ) + 20;
		do {
			usleep( 50000 );
			$expired = $this->expiredNow();
		} while ( $expired < 5 && microtime( true ) < $limit );
		proc_terminate( $child[0], 9 );
		self::finish( $child );

		$half = $this->audit()['expired'];
		$this->assertGreaterThanOrEqual( 5, $half );
		$this->assertLessThan( 401, $half, 'it was killed before the end' );

		// The dead process no longer holds the single-run lock, so the next sweep starts at once.
		self::child( 'sweep' );
		$this->assertSame( 401, $this->audit()['expired'] );
	}

	private function expiredNow(): int {
		global $wpdb;
		$wpdb->query( 'COMMIT' ); // a fresh snapshot, should a WP_UnitTestCase have left autocommit off
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}ishot_bookings WHERE status = 'expired'" );
	}
}
