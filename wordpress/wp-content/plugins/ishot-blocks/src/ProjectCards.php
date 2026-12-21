<?php
namespace IShot\Blocks;

/**
 * The `ishot/project-cards` block (Task 3.3b, R-3-8), from the published projects (Projects::published()):
 *
 * - `overlay`: the Creative page's featured concepts (src/pages/Creative.jsx:54-62, OverlayCard in
 *   src/components/ui.jsx:131-142 at eafae59): `div.fo-grid` > one `a.fo-card` per project, the cover in a portrait
 *   frame holding the overlay (category bar keyed by slug, title). `ids` chooses the projects in order; empty means
 *   the first two. No cover: the portrait placeholder frame, still with the overlay.
 * - `adjacent`: the project page's previous and next (src/pages/Project.jsx:29-30, 82-97): the whole
 *   `nav.fo-section.fo-mist` with its heading (`eyebrow`, `title`) and two CategoryCards (ui.jsx:119-128), wrapping
 *   around by menu_order. '' with fewer than two published projects or no current project (block context `postId`).
 *
 * `data-cat` is the slug, empty for a project with no category (the transparent bar, Q-1/D32).
 */
final class ProjectCards {

	/** The cards' `sizes` (OverlayCard and CategoryCard default, ui.jsx:119, 131). */
	public const SIZES = '(min-width: 768px) 50vw, 100vw';

	/** Overlay cards shown when no ids are chosen (Creative.jsx:57-60: two). */
	public const DEFAULT_COUNT = 2;

	/**
	 * The `ids` attribute: positive integers, distinct, in order ([] when missing or malformed).
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 * @return list<int>
	 */
	public static function ids( array $attributes ): array {
		$raw = $attributes['ids'] ?? array();
		if ( ! is_array( $raw ) ) {
			return array();
		}
		$ids = array();
		foreach ( $raw as $id ) {
			if ( ( is_int( $id ) || ( is_string( $id ) && ctype_digit( $id ) ) ) && (int) $id > 0 ) {
				$ids[] = (int) $id;
			}
		}
		return array_values( array_unique( $ids ) );
	}

	/**
	 * The block's markup for its variant.
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 * @param int                  $post_id    The current post (block context `postId`), 0 when none.
	 */
	public static function render( array $attributes, int $post_id = 0 ): string {
		return 'adjacent' === ( $attributes['variant'] ?? 'overlay' ) ? self::adjacent( $attributes, $post_id ) : self::overlay( $attributes );
	}

	/**
	 * The overlay grid; '' when there is no project. Named projects (`ids`) in their order; when none of them can be
	 * shown (drafts, deleted, or placeholders on a live site, D31: the Creative direction page names the imported
	 * placeholder projects), the first two published projects instead, so the section never stands empty while the
	 * owner has published work (review 3.3b r0, I-1).
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 */
	public static function overlay( array $attributes ): string {
		$ids      = self::ids( $attributes );
		$projects = array() === $ids ? array() : Projects::published( $ids );
		if ( array() === $projects ) {
			$projects = Projects::published( array(), self::DEFAULT_COUNT );
		}
		if ( array() === $projects ) {
			return '';
		}
		$cards = '';
		foreach ( $projects as $project ) {
			$overlay = '<span class="fo-card__overlay ish-stack">'
				. '<span class="fo-catbar" data-cat="' . esc_attr( $project['cat'] ) . '" aria-hidden="true"></span>'
				. '<span class="fo-card__title">' . esc_html( $project['title'] ) . '</span>'
				. '</span>';
			$cards  .= '<a class="fo-card" href="' . esc_url( $project['url'] ) . '">' . Media::photo( $project['cover'], 'portrait', self::SIZES, false, null, $overlay ) . '</a>';
		}
		return '<div class="fo-grid">' . $cards . '</div>';
	}

	/**
	 * The previous/next navigation; '' with fewer than two published projects or no current project.
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 * @param int                  $post_id    The current project.
	 */
	public static function adjacent( array $attributes, int $post_id ): string {
		$adjacent = $post_id > 0 ? Projects::adjacent( $post_id ) : null;
		if ( null === $adjacent ) {
			return '';
		}
		$eyebrow = is_string( $attributes['eyebrow'] ?? null ) ? $attributes['eyebrow'] : 'More work';
		$title   = is_string( $attributes['title'] ?? null ) ? $attributes['title'] : 'Previous & next';
		return '<nav class="fo-section fo-mist" aria-labelledby="more-projects"><div class="fo-container">'
			. '<div class="fo-heading"><p class="fo-eyebrow">' . esc_html( $eyebrow ) . '</p><h2 id="more-projects" class="fo-h2">' . esc_html( $title ) . '</h2></div>'
			. '<div class="fo-grid">' . self::card( $adjacent['prev'], 'Previous project' ) . self::card( $adjacent['next'], 'Next project' ) . '</div>'
			. '</div></nav>';
	}

	/**
	 * One CategoryCard (ui.jsx:119-128) for a project.
	 *
	 * @param array{id: int, slug: string, title: string, cat: string, cover: int, url: string} $project From Projects.
	 * @param string                                                                            $text    The card's line.
	 */
	private static function card( array $project, string $text ): string {
		return '<a class="fo-card" href="' . esc_url( $project['url'] ) . '">'
			. ( $project['cover'] > 0 ? Media::photo( $project['cover'], 'landscape', self::SIZES ) : Media::placeholder( 'landscape' ) )
			. '<span class="fo-catbar" data-cat="' . esc_attr( $project['cat'] ) . '" aria-hidden="true"></span>'
			. '<h3 class="fo-card__title">' . esc_html( $project['title'] ) . '</h3>'
			. '<p class="fo-card__text">' . esc_html( $text ) . '</p>'
			. '</a>';
	}
}
