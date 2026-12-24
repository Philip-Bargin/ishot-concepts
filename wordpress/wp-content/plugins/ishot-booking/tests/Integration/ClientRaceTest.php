<?php
namespace IShot\Booking\Tests\Integration;

use IShot\Booking\Contact\Enquiries;
use IShot\Booking\Persistence\Schema;
use PHPUnit\Framework\TestCase;

/**
 * Signed-in clients changing bookings, and one contact form sent twice, at the same instant from
 * separate processes, all through the REST routes. Children: tests/Concurrency/client-race.php.
 */
final class ClientRaceTest extends TestCase {

	private int $user = 0;

	protected function setUp(): void {
		DeadlockingWpdb::settle(); // the children need this connection's locks and writes out of the way
	}

	/** The children commit, so everything they stored is removed here. */
	protected function tearDown(): void {
		global $wpdb;
		DeadlockingWpdb::settle();
		require_once ABSPATH . 'wp-admin/includes/user.php';
		wp_delete_user( $this->user );
		foreach ( Schema::tables() as $table ) {
			$wpdb->query( "TRUNCATE TABLE {$table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}
		wp_cache_flush(); // this process has not seen the children's options
		delete_transient( 'ishot_rl_contact_' . md5( '' ) ); // the children have no address
		delete_transient( 'ishot_rl_my_booking_' . md5( "user:{$this->user}" ) );
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( Enquiries::SEND_HOOK );
		}
	}

	private static function start( string ...$args ): array {
		$proc = proc_open( array_merge( array( PHP_BINARY, dirname( __DIR__ ) . '/Concurrency/client-race.php' ), $args ), array( 1 => array( 'pipe', 'w' ), 2 => array( 'pipe', 'w' ) ), $pipes );
		return array( $proc, $pipes );
	}

	private static function finish( array $child ): string {
		$out = trim( stream_get_contents( $child[1][1] ) . stream_get_contents( $child[1][2] ) );
		proc_close( $child[0] );
		return $out;
	}

	/**
	 * @param array<int, string[]> $racers Arguments after the start time, per child.
	 * @return array<string, int> answer => how many children got it
	 */
	private static function race( string $mode, array $racers ): array {
		$at       = sprintf( '%.3f', microtime( true ) + 6 ); // time for every child to boot WordPress
		$children = array_map( static fn( array $args ): array => self::start( $mode, $at, ...$args ), $racers );
		$results  = array_count_values( array_map( array( self::class, 'finish' ), $children ) );
		fwrite( STDERR, "\nClientRaceTest {$mode}: " . wp_json_encode( $results ) . "\n" );
		return $results;
	}

	/** @return array{user: int, ids: int[], monday: string} */
	private function seed( int $bookings ): array {
		$seeded = json_decode( $out = self::finish( self::start( 'seed', '0', (string) $bookings ) ), true );
		$this->assertIsArray( $seeded, $out );
		$this->user = $seeded['user'];
		return $seeded;
	}

	/** @return array<int, array{start: string, version: int, units: string[], moves: int}> by booking id */
	private function audit(): array {
		$found = json_decode( $out = self::finish( self::start( 'audit', '0' ) ), true );
		$this->assertIsArray( $found, $out );
		foreach ( $found as $id => $b ) {
			$start = strtotime( $b['start'] . ' UTC' );
			$this->assertSame( array( gmdate( 'Y-m-d H:i:s', $start ), gmdate( 'Y-m-d H:i:s', $start + 1800 ) ), $b['units'], "booking {$id} holds exactly its own time" );
			$this->assertSame( 1 + $b['moves'], $b['version'], "booking {$id}: one audit entry per change" );
		}
		return $found;
	}

	public function test_different_bookings_moved_into_one_time_at_once_give_it_to_exactly_one(): void {
		$seed    = $this->seed( 8 );
		$target  = "{$seed['monday']}T16:00";
		$before  = $this->audit();
		$results = self::race( 'move', array_map( static fn( int $id ): array => array( (string) $seed['user'], (string) $id, $target ), $seed['ids'] ) );

		$this->assertSame( 1, $results['200'] ?? 0 );
		$this->assertSame( array(), array_diff( array_keys( $results ), array( 200, '409 ishot_slot_taken', '503 ishot_busy' ) ), 'the others get a clean answer' );
		$this->assertSame( 8, array_sum( $results ) );

		$after = $this->audit();
		$moved = array_filter( $after, static fn( array $b ): bool => 1 === $b['moves'] );
		$this->assertCount( 1, $moved );
		$this->assertSame( str_replace( 'T', ' ', $target ) . ':00', reset( $moved )['start'] );
		$this->assertSame( array_diff_key( $before, $moved ), array_diff_key( $after, $moved ), 'the losers keep their booking and time' );
	}

	public function test_one_booking_moved_twice_at_once_ends_on_one_time_and_tells_the_other_it_is_stale(): void {
		$seed   = $this->seed( 1 );
		$racers = array();
		foreach ( array( '12:00', '13:00', '14:00', '15:00', '16:00', '17:00' ) as $time ) {
			$racers[] = array( (string) $seed['user'], (string) $seed['ids'][0], "{$seed['monday']}T{$time}" );
		}
		$results = self::race( 'move', $racers );

		$this->assertSame( array(), array_diff( array_keys( $results ), array( 200, '409 ishot_stale', '503 ishot_busy' ) ) );
		$this->assertGreaterThanOrEqual( 1, $results['409 ishot_stale'] ?? 0 );
		// Every child read version 1 before the start, so only one can win (a child that booted too late may follow it).
		$this->assertSame( $results['200'], $this->audit()[ $seed['ids'][0] ]['moves'], 'every success is a real move, and nothing else is' );
	}

	public function test_one_contact_message_sent_twice_at_once_is_stored_once(): void {
		$this->seed( 0 );
		$this->assertSame( array( 202 => 6 ), self::race( 'contact', array_fill( 0, 6, array() ) ) );
		$this->assertSame( '1', self::finish( self::start( 'enquiries', '0' ) ) );
	}

	public function test_two_messages_under_one_key_at_once_store_one_and_refuse_the_other(): void {
		$this->seed( 0 );
		$first  = array( 'The first of two different messages.' );
		$second = array( 'The second of two different messages.' );
		$this->assertEquals( array( 202 => 3, '409 ishot_key_reused' => 3 ), self::race( 'contact', array( $first, $second, $first, $second, $first, $second ) ) );
		$this->assertSame( '1', self::finish( self::start( 'enquiries', '0' ) ) );
	}
}
