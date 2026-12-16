<?php
namespace IShot\Blocks\Tests\Support;

/**
 * Seeds the prototype's categories, portfolio photos and services (src/data.js and src/assets.js at eafae59) the way
 * the iShot Booking importer writes them (wordpress/seed/prototype-content.json): categories in `categories` order,
 * photos as category-tagged attachments with menu_order = place in `portfolio` + 1, services as `ishot_service` posts
 * with menu_order = place + 1, the content wrapped in a paragraph block, `short_title`, `tag` and `icon` meta, one
 * category term and the photo as featured image. Used by the Task 2.4a block tests (a trait on WP_UnitTestCase).
 */
trait PrototypeContent {

	/** The prototype's `categories`: slug => [label, blurb]. */
	protected static array $categories = array(
		'portraits' => array( 'Portraits', 'Personality-rich portraits, beautifully lit.' ),
		'weddings'  => array( 'Weddings', 'Engagements, weddings and vow renewals.' ),
		'corporate' => array( 'Corporate', 'Headshots and brand imagery that build trust.' ),
		'creative'  => array( 'Creative concepts', 'Art-directed shoots built around one strong idea.' ),
		'studio'    => array( 'Studio', 'Controlled light, clean backdrops, full attention.' ),
		'outdoor'   => array( 'Outdoor', 'Natural light and real places around Monrovia.' ),
		'reels'     => array( 'Reels & films', 'Short films, reels and highlight edits.' ),
	);

	/** The prototype's `photos`: key => [alt, cat, focus]. */
	protected static array $photos = array(
		'phoneBirthday'  => array( 'Birthday concept: a gloved hand holds up a phone showing a woman with red hair tasting the frosting on a candlelit cake slice', 'creative', '50% 45%' ),
		'burgundyLounge' => array( 'Woman in a burgundy cap and sweatshirt holding a coupe glass in a dimly lit lounge', 'portraits', '45% 22%' ),
		'graduate'       => array( 'Graduate in a black blazer dress and orange stole smiling at a phone that reads Graduated', 'studio', '60% 22%' ),
		'denimSmile'     => array( 'Woman in a red cap, printed headscarf and denim jacket smiling over her shoulder outdoors', 'outdoor', '50% 38%' ),
		'redFurSofa'     => array( 'Woman with long red hair in a red faux-fur coat and lace tights seated on a velvet sofa', 'portraits', '45% 30%' ),
		'gownStair'      => array( 'Woman with copper curls in a black strapless gown posing beside a plant under a sculptural ceiling light', 'creative', '55% 45%' ),
	);

	/** The prototype's `portfolio` order. */
	protected static array $portfolio = array( 'burgundyLounge', 'phoneBirthday', 'denimSmile', 'graduate', 'gownStair', 'redFurSofa' );

	/** The prototype's `services` (seed slugs): key => [slug, title, short, tag, cat, icon, photo|null, long]. */
	protected static array $services = array(
		's1' => array( 'birthday-portrait', 'Birthday & portrait photography', 'Birthday & portrait', 'Portraits', 'portraits', 'camera', 'denimSmile', 'From milestone birthdays to signature portraits, we craft frames that capture personality, emotion and light: the kind of images you print, gift and treasure.' ),
		's2' => array( 'weddings-engagements', 'Weddings, renewals & engagements', 'Weddings & engagements', 'Celebrations', 'weddings', 'heart', null, 'Engagements, weddings and vow renewals covered with a cinematic, editorial eye. Every glance, tear and celebration is preserved with intention.' ),
		's3' => array( 'corporate-executive', 'Corporate & executive shoots', 'Corporate & executive', 'Brand & business', 'corporate', 'briefcase', null, 'Executive headshots, team portraits and brand imagery that make your business look as credible and premium as it truly is.' ),
		's4' => array( 'creative-direction', 'Creative direction & concepts', 'Creative direction', 'Art direction', 'creative', 'sparkles', 'gownStair', 'A fully art-directed experience covering mood, styling, set and story, designed to turn a single idea into an unforgettable visual campaign.' ),
		's5' => array( 'video-reels', 'Videography & short reels', 'Video & reels', 'Motion', 'reels', 'video', null, 'Short films, reels and highlight edits that bring movement and sound to your story, made for the way people watch today.' ),
		's6' => array( 'studio-outdoor', 'Studio & outdoor sessions', 'Studio & outdoor', 'Sessions', 'studio', 'sun', 'graduate', 'Studio precision or outdoor atmosphere: we shape the environment around your vision for a look that feels entirely yours.' ),
	);

	/** @var array<string, int> photo key => attachment id */
	protected array $photo_ids = array();

	/** @var array<string, int> service key => post id */
	protected array $service_ids = array();

	/** @var array<string, int> category slug => term id */
	protected array $term_ids = array();

	/** Replaces every category with the prototype's, in order (term ids ascending). */
	protected function seedCategories(): void {
		foreach ( get_terms( array( 'taxonomy' => 'ishot_category', 'hide_empty' => false, 'fields' => 'ids' ) ) as $id ) {
			wp_delete_term( (int) $id, 'ishot_category' );
		}
		foreach ( self::$categories as $slug => list( $label, $blurb ) ) {
			$term                    = wp_insert_term( $label, 'ishot_category', array( 'slug' => $slug, 'description' => $blurb ) );
			$this->term_ids[ $slug ] = (int) $term['term_id'];
		}
	}

	/** An image attachment (no file needed) with alt, focus, order and terms. */
	protected function seedAttachment( string $alt, int $menu_order, array $slugs, string $focus = '' ): int {
		$id = self::factory()->attachment->create_object(
			array(
				'file'           => 'proto-' . wp_generate_password( 8, false ) . '.jpg',
				'post_mime_type' => 'image/jpeg',
				'post_title'     => $alt,
				'menu_order'     => $menu_order,
			)
		);
		update_post_meta( $id, '_wp_attachment_image_alt', $alt );
		if ( '' !== $focus ) {
			update_post_meta( $id, 'focus', $focus );
		}
		wp_set_object_terms( $id, $slugs, 'ishot_category' );
		return $id;
	}

	/** The portfolio photos, created in reverse so only menu_order gives the prototype order. */
	protected function seedPhotos(): void {
		foreach ( array_reverse( self::$portfolio, true ) as $i => $key ) {
			$this->photo_ids[ $key ] = $this->seedAttachment( self::$photos[ $key ][0], $i + 1, array( self::$photos[ $key ][1] ), self::$photos[ $key ][2] );
		}
	}

	/**
	 * The six services, created in reverse (ids run against the order) with the given status.
	 *
	 * @param string $status Post status for every service.
	 */
	protected function seedServices( string $status = 'publish' ): void {
		$keys = array_keys( self::$services );
		foreach ( array_reverse( $keys ) as $key ) {
			list( $slug, $title, $short, $tag, $cat, $icon, $photo, $long ) = self::$services[ $key ];
			$this->service_ids[ $key ] = $this->seedService( $slug, $title, (int) array_search( $key, $keys, true ) + 1, $short, $tag, $cat, $icon, null === $photo ? 0 : ( $this->photo_ids[ $photo ] ?? 0 ), $long, $status );
		}
	}

	protected function seedService( string $slug, string $title, int $menu_order, string $short = '', string $tag = '', string $cat = '', string $icon = '', int $thumb = 0, string $long = '', string $status = 'publish' ): int {
		$id = self::factory()->post->create(
			array(
				'post_type'    => 'ishot_service',
				'post_status'  => $status,
				'post_name'    => $slug,
				'post_title'   => $title,
				'post_content' => '' === $long ? '' : "<!-- wp:paragraph -->\n<p>" . $long . "</p>\n<!-- /wp:paragraph -->",
				'menu_order'   => $menu_order,
			)
		);
		update_post_meta( $id, 'short_title', $short );
		update_post_meta( $id, 'tag', $tag );
		update_post_meta( $id, 'icon', $icon );
		update_post_meta( $id, 'content_status', 'placeholder' );
		if ( '' !== $cat ) {
			wp_set_object_terms( $id, array( $cat ), 'ishot_category' );
		}
		if ( $thumb > 0 ) {
			set_post_thumbnail( $id, $thumb );
		}
		return $id;
	}

	/** Prototype pad2. */
	protected static function pad2( int $n ): string {
		return str_pad( (string) $n, 2, '0', STR_PAD_LEFT );
	}

	protected static function xpath( string $html ): \DOMXPath {
		$doc = new \DOMDocument();
		libxml_use_internal_errors( true );
		$doc->loadHTML( '<?xml encoding="utf-8"?><body>' . $html . '</body>' );
		libxml_clear_errors();
		return new \DOMXPath( $doc );
	}

	/** @return list<string> */
	protected static function texts( \DOMXPath $xpath, string $query ): array {
		$out = array();
		foreach ( $xpath->query( $query ) as $node ) {
			$out[] = trim( (string) preg_replace( '/\s+/', ' ', $node->textContent ) );
		}
		return $out;
	}
}
