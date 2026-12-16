<?php
namespace IShot\Blocks\Tests\Integration;

use IShot\Blocks\Icons;
use IShot\Blocks\Services;
use IShot\Blocks\ServiceTiles;
use IShot\Blocks\Tests\Support\MarkupNormaliser;
use IShot\Blocks\Tests\Support\PrototypeContent;
use WP_Block_Type_Registry;
use WP_UnitTestCase;

/**
 * Task 2.4a: Services::published() and the `ishot/service-tiles` block, the prototype's ServiceTiles
 * (src/components/ui.jsx:103-117 at eafae59) as Home (Home.jsx:81-95) and Services (Services.jsx:15-19) print it with
 * `services.slice(0, 4)`. The data are the published `ishot_service` posts; no price is printed (R-2-15).
 *
 * Accepted differences from the prototype's markup: a tile links to `/services/#{slug}` (the WordPress service's slug,
 * which is also the Services list's article id) where the prototype links `/services#s1` (its data ids).
 */
final class ServiceTilesBlockTest extends WP_UnitTestCase {

	use PrototypeContent;

	public function set_up(): void {
		parent::set_up();
		// The seeded services are imported placeholders (content_status = placeholder): shown only where placeholders may
		// be published, a local preview site here (the hook is restored after each test). The D31 tests turn it off.
		add_filter( 'ishot_booking_allow_placeholder_publish', '__return_true' );
		foreach ( get_posts( array( 'post_type' => 'ishot_service', 'post_status' => 'any', 'posts_per_page' => -1, 'fields' => 'ids' ) ) as $id ) {
			wp_delete_post( (int) $id, true );
		}
		$this->seedCategories();
		$this->seedPhotos();
	}

	/** ServiceTiles as React serialises it (Icon at size 24), for these service keys. */
	private static function prototypeTiles( array $keys ): string {
		$out = '';
		foreach ( $keys as $i => $key ) {
			list( , , $short, , $cat, $icon ) = self::$services[ $key ];
			$out .= '<a class="fo-tile" data-cat="' . $cat . '" href="/services#' . $key . '"><span class="fo-numeral">' . self::pad2( $i + 1 ) . '</span>'
				. '<span class="fo-tile__icon">' . Icons::svg( $icon, '', 24 ) . '</span><span class="fo-tile__label">' . esc_html( $short ) . '</span></a>';
		}
		return '<div class="fo-tiles">' . $out . '</div>';
	}

	private static function block( array $attributes = array() ): string {
		return trim( do_blocks( '<!-- wp:ishot/service-tiles ' . ( array() === $attributes ? '' : wp_json_encode( $attributes ) . ' ' ) . '/-->' ) );
	}

	public function test_block_is_registered_as_a_section_part_not_offered_in_the_inserter(): void {
		$type = WP_Block_Type_Registry::get_instance()->get_registered( 'ishot/service-tiles' );
		$this->assertNotNull( $type );
		$this->assertSame( 3, $type->api_version );
		$this->assertFalse( $type->supports['inserter'] );
		$this->assertStringContainsString( 'not offered in the inserter', (string) $type->description );
		$this->assertSame( 4, $type->attributes['limit']['default'] );
		$this->assertSame( array(), $type->attributes['ids']['default'] );
		$this->assertNotEmpty( $type->editor_script_handles );
		$this->assertEmpty( $type->view_script_module_ids, 'server-rendered only' );
	}

	public function test_the_camera_icon_at_size_24_is_lucide_react_markup(): void {
		$this->assertSame(
			'<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="square" stroke-linejoin="round" class="lucide lucide-camera" aria-hidden="true" focusable="false"><path d="M14.5 4h-5L7 7H4a2 2 0 0 0-2 2v9a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V9a2 2 0 0 0-2-2h-3l-2.5-3z"></path><circle cx="12" cy="13" r="3"></circle></svg>',
			Icons::svg( 'camera', '', 24 )
		);
	}

	public function test_default_tiles_match_the_prototype_first_four_services(): void {
		$this->seedServices();
		$html = self::block();
		$this->assertSame( MarkupNormaliser::normalise( self::prototypeTiles( array( 's1', 's2', 's3', 's4' ) ) ), MarkupNormaliser::normalise( $html ) );
		$xpath = self::xpath( $html );
		$hrefs = array();
		$cats  = array();
		foreach ( $xpath->query( '//a[@class="fo-tile"]' ) as $a ) {
			$hrefs[] = $a->getAttribute( 'href' );
			$cats[]  = $a->getAttribute( 'data-cat' );
		}
		$this->assertSame( array( home_url( '/services/#birthday-portrait' ), home_url( '/services/#weddings-engagements' ), home_url( '/services/#corporate-executive' ), home_url( '/services/#creative-direction' ) ), $hrefs );
		$this->assertSame( array( 'portraits', 'weddings', 'corporate', 'creative' ), $cats );
	}

	public function test_explicit_ids_keep_their_order_and_limit_applies(): void {
		$this->seedServices();
		$ids  = array( $this->service_ids['s6'], $this->service_ids['s2'], $this->service_ids['s4'] );
		$html = self::block( array( 'ids' => $ids ) );
		$this->assertSame( array( 'Studio & outdoor', 'Weddings & engagements', 'Creative direction' ), self::texts( self::xpath( $html ), '//span[@class="fo-tile__label"]' ) );
		$this->assertSame( array( '01', '02', '03' ), self::texts( self::xpath( $html ), '//span[@class="fo-numeral"]' ), 'numbered by position' );
		$html = self::block( array( 'ids' => $ids, 'limit' => 2 ) );
		$this->assertCount( 2, self::xpath( $html )->query( '//a' ) );
		$html = self::block( array( 'limit' => 0 ) );
		$this->assertCount( 6, self::xpath( $html )->query( '//a' ), '0 = every published service' );
	}

	public function test_services_are_ordered_by_menu_order_and_drafts_are_excluded(): void {
		$this->seedServices();
		wp_update_post( array( 'ID' => $this->service_ids['s2'], 'post_status' => 'draft' ) );
		$this->assertSame( array( 'birthday-portrait', 'corporate-executive', 'creative-direction', 'video-reels', 'studio-outdoor' ), array_column( Services::published(), 'slug' ) );
		$this->assertSame( array( 'birthday-portrait' ), array_column( Services::published( array( $this->service_ids['s2'], $this->service_ids['s1'] ) ), 'slug' ), 'a draft named by id is still excluded' );
		$this->assertSame( array( 'birthday-portrait', 'corporate-executive' ), array_column( Services::published( array(), 2 ), 'slug' ) );
		$this->assertSame( 'Birthday & portrait', ServiceTiles::label( Services::published()[0] ) );
	}

	/** A password-protected service is left out: its text is meant to stay hidden (review 2.4a r0, quality M2). */
	public function test_a_password_protected_service_is_left_out(): void {
		$this->seedService( 'open', 'Open', 1 );
		$locked = $this->seedService( 'locked', 'Locked', 2, '', '', '', '', 0, 'Secret description' );
		wp_update_post( array( 'ID' => $locked, 'post_password' => 'pass' ) );
		$this->assertSame( array( 'open' ), array_column( Services::published(), 'slug' ) );
		$this->assertSame( array(), Services::published( array( $locked ) ), 'also when named by id' );
		$this->assertStringNotContainsString( 'Secret description', trim( do_blocks( '<!-- wp:ishot/service-list /-->' ) ) );
	}

	/** `cat` is the service's first category by term_id (the brief: "the first ishot_category slug"). */
	public function test_cat_is_the_category_with_the_lowest_term_id(): void {
		$id = $this->seedService( 'two-cats', 'Two categories', 1 );
		wp_set_object_terms( $id, array( 'outdoor', 'weddings' ), 'ishot_category' ); // weddings was created first
		$this->assertSame( 'weddings', Services::published()[0]['cat'] );
	}

	public function test_published_returns_the_prototype_fields_as_plain_text(): void {
		$this->seedServices();
		$first = Services::published( array( $this->service_ids['s1'] ) )[0];
		$this->assertSame(
			array(
				'id'    => $this->service_ids['s1'],
				'slug'  => 'birthday-portrait',
				'title' => 'Birthday & portrait photography',
				'short' => 'Birthday & portrait',
				'tag'   => 'Portraits',
				'cat'   => 'portraits',
				'icon'  => 'camera',
				'thumb' => $this->photo_ids['denimSmile'],
				'long'  => self::$services['s1'][7],
			),
			$first
		);
		$this->assertSame( 0, Services::published( array( $this->service_ids['s2'] ) )[0]['thumb'] );
	}

	/**
	 * The prototype's six icons print as chosen; anything else shows the camera, as ServiceTiles does (ui.jsx:100,
	 * `SERVICE_ICONS[s.icon] ?? Camera`). This includes the booking field's other four (image, users, film, star):
	 * the coordinator's interim ruling on D29 (2026-12-16) while the owner decides.
	 */
	public function test_only_the_prototype_six_icons_print_and_anything_else_shows_the_camera(): void {
		$six = array( 'camera', 'heart', 'briefcase', 'sparkles', 'video', 'sun' );
		foreach ( $six as $i => $icon ) {
			$this->seedService( 'six-' . $icon, 'Six ' . $icon, $i + 1, '', '', '', $icon );
		}
		$html = self::block( array( 'limit' => 0 ) );
		foreach ( $six as $icon ) {
			$this->assertStringContainsString( 'lucide-' . $icon, $html, $icon );
		}
		$this->assertSame( $six, ServiceTiles::ICONS );

		foreach ( get_posts( array( 'post_type' => 'ishot_service', 'post_status' => 'any', 'posts_per_page' => -1, 'fields' => 'ids' ) ) as $id ) {
			wp_delete_post( (int) $id, true );
		}
		foreach ( array( 'image', 'users', 'film', 'star', 'no-such-icon', '' ) as $i => $icon ) {
			$this->seedService( 'other-' . $i, 'Other ' . $i, $i + 1, '', '', '', $icon );
		}
		$html = self::block( array( 'limit' => 0 ) );
		$this->assertSame( 6, substr_count( $html, 'lucide-camera' ) );
		foreach ( array( 'image', 'users', 'film', 'star' ) as $icon ) {
			$this->assertStringNotContainsString( 'lucide-' . $icon . '"', $html, $icon );
		}
		$this->assertStringContainsString( 'width="24"', $html );
	}

	public function test_the_label_falls_back_to_the_title_when_there_is_no_short_title(): void {
		$this->seedService( 'long-only', 'Only a title', 1 );
		$this->assertSame( array( 'Only a title' ), self::texts( self::xpath( self::block() ), '//span[@class="fo-tile__label"]' ) );
	}

	/**
	 * A published service with no title has nothing honest to show (no name for the tile, the details' heading or the
	 * article's label), so it is left out rather than given invented copy; the limit counts the services shown.
	 */
	public function test_a_service_without_a_title_is_left_out(): void {
		$this->seedService( 'untitled', '', 1, 'Short only' );
		$this->seedService( 'b', 'B', 2 );
		$this->seedService( 'c', 'C', 3 );
		$this->assertSame( array( 'b', 'c' ), array_column( Services::published(), 'slug' ) );
		$this->assertSame( array( 'b' ), array_column( Services::published( array(), 1 ), 'slug' ), 'the limit counts the services shown' );
		$this->assertSame( array( 'B', 'C' ), self::texts( self::xpath( self::block() ), '//span[@class="fo-tile__label"]' ) );
	}

	/**
	 * D31 (R-2-14 superseded 2026-12-16): placeholder services are shown only where iShot Booking allows placeholders to
	 * be published, local and development sites (ContentTypes::placeholderPublishAllowedOn), never on staging, production
	 * or a site whose environment type is unset (WordPress reports that as production).
	 */
	public function test_placeholders_are_allowed_only_on_local_and_development_sites(): void {
		$this->assertTrue( Services::placeholdersAllowedOn( 'local' ) );
		$this->assertTrue( Services::placeholdersAllowedOn( 'development' ) );
		$this->assertFalse( Services::placeholdersAllowedOn( 'staging' ) );
		$this->assertFalse( Services::placeholdersAllowedOn( 'production' ) );
		$this->assertFalse( Services::placeholdersAllowedOn( '' ), 'unset or unknown' );
		$this->assertFalse( Services::placeholdersAllowedOn( 'local', 'IShot\Booking\Content\NoSuchRules' ), 'without the booking rule: not allowed' );
		$this->assertFalse( Services::placeholdersShown( 'IShot\Booking\Content\NoSuchRules' ), 'and the filter cannot turn it on' );
		$this->assertTrue( Services::placeholdersAllowedOn( wp_get_environment_type() ), 'this test site is local: the unfiltered rule allows placeholders' );
		remove_all_filters( 'ishot_booking_allow_placeholder_publish' );
		$this->assertTrue( Services::placeholdersShown(), 'and so does the filtered one, without set_up\'s filter' );
	}

	/** D31: on a site that refuses placeholders the blocks show approved services only. */
	public function test_placeholder_services_are_hidden_where_placeholders_are_not_allowed(): void {
		$this->seedServices();
		update_post_meta( $this->service_ids['s3'], 'content_status', 'approved' );
		$unset = $this->seedService( 'no-status', 'No status recorded', 7 );
		delete_post_meta( $unset, 'content_status' ); // the field's default is approved

		add_filter( 'ishot_booking_allow_placeholder_publish', '__return_false', 20 );
		$this->assertSame( array( 'corporate-executive', 'no-status' ), array_column( Services::published(), 'slug' ) );
		$this->assertSame( array( 'corporate-executive' ), array_column( Services::published( array( $this->service_ids['s1'], $this->service_ids['s3'] ) ), 'slug' ), 'an id named in the block does not bypass it' );
		$this->assertSame( array( 'Corporate & executive', 'No status recorded' ), self::texts( self::xpath( self::block() ), '//span[@class="fo-tile__label"]' ) );
		remove_filter( 'ishot_booking_allow_placeholder_publish', '__return_false', 20 );

		$this->assertCount( 7, Services::published(), 'a local preview site shows the placeholders' );
	}

	/** D31: with every service a placeholder on such a site, the blocks print nothing. */
	public function test_only_placeholders_on_a_production_site_print_nothing(): void {
		$this->seedServices();
		add_filter( 'ishot_booking_allow_placeholder_publish', '__return_false', 20 );
		$this->assertSame( '', self::block( array( 'limit' => 0 ) ) );
		$this->assertSame( '', trim( do_blocks( '<!-- wp:ishot/service-list /-->' ) ) );
	}

	public function test_no_price_or_inclusions_are_printed(): void {
		$this->seedServices();
		foreach ( $this->service_ids as $id ) {
			// The booking fields iShot Booking keeps on a service (Fields, ServiceCatalog::fromPost): none is printed.
			update_post_meta( $id, 'price_from', 424242424 );
			update_post_meta( $id, 'deposit_amount', 313131313 );
			update_post_meta( $id, 'duration_min', 1439 );
			update_post_meta( $id, 'inclusions', array( 'Forty edited photos' ) );
		}
		$html = self::block( array( 'limit' => 0 ) );
		foreach ( array( '424242424', '424,242,424', '313131313', 'Forty edited photos', 'price', 'deposit', '$', 'LRD' ) as $needle ) {
			$this->assertStringNotContainsString( $needle, $html );
		}
		$this->assertStringNotContainsString( '1439', wp_strip_all_tags( $html ), 'no session length (the text only: ids in links may hold any digits)' );
	}

	public function test_nothing_is_printed_without_published_services(): void {
		$this->assertSame( '', self::block() );
		$this->seedServices( 'draft' );
		$this->assertSame( '', self::block() );
	}

	public function test_without_the_service_post_type_there_is_nothing(): void {
		$this->seedServices();
		$this->assertSame( array(), Services::published( array(), 0, 'ishot_no_such_type' ) );
	}

	public function test_malformed_attributes_never_fail(): void {
		$this->seedServices();
		$this->assertSame( array(), ServiceTiles::ids( array( 'ids' => 'x' ) ) );
		$this->assertSame( array( 3, 5 ), ServiceTiles::ids( array( 'ids' => array( '3', 0, -2, 'x', 5, 3 ) ) ) );
		$this->assertSame( 4, ServiceTiles::limit( array() ) );
		$this->assertSame( 4, ServiceTiles::limit( array( 'limit' => 'lots' ) ) );
		$this->assertSame( 0, ServiceTiles::limit( array( 'limit' => -3 ) ) );
		$this->assertCount( 4, self::xpath( self::block( array( 'ids' => 'x', 'limit' => 'x' ) ) )->query( '//a' ) );
	}

	public function test_values_are_escaped(): void {
		$html = ServiceTiles::render(
			array(
				array(
					'id'    => 1,
					'slug'  => '"><script>',
					'title' => '<script>t</script>',
					'short' => '<b>short</b>',
					'tag'   => '',
					'cat'   => '"><script>',
					'icon'  => '"><script>',
					'thumb' => 0,
					'long'  => '',
				),
			)
		);
		$this->assertStringNotContainsString( '<script>', $html );
		$this->assertStringNotContainsString( '<b>', $html );
		$this->assertStringContainsString( 'lucide-camera', $html );
	}
}
