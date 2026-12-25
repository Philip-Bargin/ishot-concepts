<?php
namespace IShot\Booking\Catalog;

use IShot\Booking\Content\ContentTypes;
use IShot\Booking\Content\Fields;
use WP_Post;

/**
 * The ishot_service post type (its meta is defined in Content\Fields). Owned by the plugin, not the theme, so
 * services and their bookings survive a theme change.
 */
final class ServiceCatalog {

	public const POST_TYPE = 'ishot_service';

	public static function register(): void {
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'       => array(
					'name'          => __( 'Services', 'ishot-booking' ),
					'singular_name' => __( 'Service', 'ishot-booking' ),
				),
				'public'       => true,
				'show_in_rest' => true,
				'rest_base'    => 'ishot-services',
				'has_archive'  => false,
				'rewrite'      => array(
					'slug'       => 'services',
					'with_front' => false,
				),
				'menu_icon'    => 'dashicons-camera',
				'supports'     => array( 'title', 'editor', 'excerpt', 'thumbnail', 'page-attributes', 'custom-fields' ),
				// Services and prices belong to managers, not to anyone with edit_posts (authors).
				'map_meta_cap' => true,
				'capabilities' => self::capabilities(),
			)
		);
		// Meta (booking settings and display fields) is registered from Content\Fields by Content\ContentTypes.
	}

	/** Every primitive post capability for the type collapses to edit_ishot_services. */
	private static function capabilities(): array {
		$primitives = array(
			'edit_posts',
			'edit_others_posts',
			'edit_private_posts',
			'edit_published_posts',
			'publish_posts',
			'read_private_posts',
			'delete_posts',
			'delete_others_posts',
			'delete_private_posts',
			'delete_published_posts',
			'create_posts',
		);
		return array_fill_keys( $primitives, 'edit_ishot_services' );
	}

	/** A published, bookable service, or null. */
	public static function bookable( int $id ): ?Service {
		$post = get_post( $id );
		if ( ! $post instanceof WP_Post || self::POST_TYPE !== $post->post_type || 'publish' !== $post->post_status ) {
			return null;
		}
		$service = self::fromPost( $post );
		return $service->bookable ? $service : null;
	}

	/**
	 * The names of the services the site shows, bookable online or not, as ishot-blocks' Services::published() lists them:
	 * without untitled and password-protected ones, and without placeholder copy where the site may not show it.
	 *
	 * @return list<string> Plain texts.
	 */
	public static function publishedTitles(): array {
		$posts  = get_posts(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'has_password'   => false,
				'no_found_rows'  => true,
				'orderby'        => array(
					'menu_order' => 'ASC',
					'ID'         => 'ASC',
				),
			)
		);
		$titles = array();
		foreach ( $posts as $post ) {
			$title = trim( (string) preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( $post->post_title ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) );
			if ( '' !== $title && ( Fields::PLACEHOLDER !== get_post_meta( $post->ID, 'content_status', true ) || ContentTypes::placeholdersAllowed() ) ) {
				$titles[] = $title;
			}
		}
		return $titles;
	}

	/** @return Service[] Published bookable services in menu order. */
	public static function allBookable(): array {
		$posts = get_posts(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'orderby'        => array(
					'menu_order' => 'ASC',
					'title'      => 'ASC',
				),
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- a handful of services.
					array(
						'key'   => 'bookable',
						'value' => '1',
					),
				),
			)
		);
		return array_map( array( self::class, 'fromPost' ), $posts );
	}

	private static function fromPost( WP_Post $post ): Service {
		$meta = static fn( string $key ) => get_post_meta( $post->ID, $key, true );
		return new Service(
			$post->ID,
			get_the_title( $post ),
			max( 1, (int) $meta( 'duration_min' ) ),
			max( 0, (int) $meta( 'buffer_before_min' ) ),
			max( 0, (int) $meta( 'buffer_after_min' ) ),
			(float) $meta( 'price_from' ),
			(float) $meta( 'deposit_amount' ),
			(bool) $meta( 'bookable' )
		);
	}
}
