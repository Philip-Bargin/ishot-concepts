<?php
namespace IShot\Booking\Tests\Integration;

use IShot\Booking\Catalog\ServiceCatalog;
use WP_UnitTestCase;

/**
 * R-3-4 (Stage 1 pack §9.3 item 1.4): the theme's site setup puts journal posts under /journal/%postname%/, so the
 * permalink front becomes /journal/. Service singles own their rewrite and stay at /services/{slug}/.
 */
final class ServiceCatalogRewriteTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		// The test harness drops custom types between tests.
		ServiceCatalog::register();
	}

	public function test_service_singles_ignore_the_journal_front(): void {
		$this->set_permalink_structure( '/journal/%postname%/' );
		ServiceCatalog::register();
		flush_rewrite_rules( false );

		$service = self::factory()->post->create(
			array(
				'post_type'   => ServiceCatalog::POST_TYPE,
				'post_name'   => 'portrait-session',
				'post_status' => 'publish',
			)
		);

		$this->assertFalse( get_post_type_object( ServiceCatalog::POST_TYPE )->rewrite['with_front'] );
		$this->assertSame( home_url( '/services/portrait-session/' ), get_permalink( $service ) );
		$this->assertSame( $service, url_to_postid( home_url( '/services/portrait-session/' ) ) );
		$this->go_to( '/services/portrait-session/' );
		$this->assertQueryTrue( 'is_single', 'is_singular' );
		$this->assertSame( $service, get_queried_object_id() );
	}
}
