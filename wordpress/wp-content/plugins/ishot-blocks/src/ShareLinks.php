<?php
namespace IShot\Blocks;

/**
 * The `ishot/share-links` block (Task 2.5, R-2-20): the prototype's Share (src/pages/Article.jsx:26-56 at eafae59). The
 * "Share" eyebrow, then `div.ish-social` with a WhatsApp share link (new tab), an email share link and a Copy link
 * button, then the empty status line (`role="status"`).
 *
 * The share text is the post's own title and permalink (block context `postId`): WhatsApp gets
 * `https://wa.me/?text={title permalink}`, email `mailto:?subject={title}&body={permalink}`, each part rawurlencode()d.
 * Copy link is the block's Interactivity API module (view.js): it writes the permalink with the Clipboard API and puts
 * "Link copied." in the status line; when the browser refuses, the line stays empty (the prototype). No post: nothing.
 *
 * The Copy link button is printed `hidden` and revealed by the module when the Clipboard API exists (fix round 1, M-1;
 * the D33 precedent): without JavaScript or the Clipboard API it could do nothing.
 *
 * Which post (fix round 1, M-2): only on a singular view (a journal post or a page), the context postId, else the global
 * post; in the editor preview (the REST block renderer, which sets up the edited post) that post. Anywhere else nothing:
 * on an archive or the posts page the global post, which render_block() also passes as postId context, is a loop post.
 *
 * The block prints no id, so more than one on a page never collides. It needs no other plugin.
 */
final class ShareLinks {

	/**
	 * The id of the post to share, or 0 for none.
	 *
	 * @param array<string, mixed> $context   The block context.
	 * @param bool                 $singular  is_singular().
	 * @param bool                 $renderer  An editor preview request (wp_is_serving_rest_request()).
	 * @param int                  $global_id get_the_ID() (the global post; 0 when none).
	 */
	public static function postIdFor( array $context, bool $singular, bool $renderer, int $global_id ): int {
		if ( $renderer ) {
			return max( 0, $global_id );
		}
		if ( ! $singular ) {
			return 0;
		}
		return isset( $context['postId'] ) && is_numeric( $context['postId'] ) ? (int) $context['postId'] : max( 0, $global_id );
	}

	/**
	 * The post's share title (plain text) and permalink; null when there is no such post.
	 *
	 * @param int $post_id Block context postId.
	 * @return array{title: string, url: string}|null
	 */
	public static function data( int $post_id ): ?array {
		$post = $post_id > 0 ? get_post( $post_id ) : null;
		if ( ! $post instanceof \WP_Post ) {
			return null;
		}
		$url = get_permalink( $post );
		if ( ! is_string( $url ) || '' === $url ) {
			return null;
		}
		return array(
			'title' => Services::text( $post->post_title ),
			'url'   => $url,
		);
	}

	/**
	 * The share stack; '' without a post. Every value is escaped here.
	 *
	 * @param array{title: string, url: string}|null $data From data().
	 */
	public static function render( ?array $data ): string {
		if ( null === $data ) {
			return '';
		}
		$whatsapp = 'https://wa.me/?text=' . rawurlencode( $data['title'] . ' ' . $data['url'] );
		$mailto   = 'mailto:?subject=' . rawurlencode( $data['title'] ) . '&body=' . rawurlencode( $data['url'] );
		$context  = array(
			'url'     => $data['url'],
			'copied'  => __( 'Link copied.', 'ishot-blocks' ),
			'message' => '',
		);

		return '<div class="ish-stack" data-wp-interactive="ishot/share-links" ' . wp_interactivity_data_wp_context( $context ) . ' data-wp-init="callbacks.start">'
			. '<p class="fo-eyebrow">' . esc_html__( 'Share', 'ishot-blocks' ) . '</p><div class="ish-social">'
			. '<a class="fo-icon-btn" href="' . esc_url( $whatsapp, array( 'https' ) ) . '" target="_blank" rel="noopener noreferrer" aria-label="' . esc_attr__( 'Share on WhatsApp (opens in a new tab)', 'ishot-blocks' ) . '">' . Icons::svg( 'whatsapp' ) . '</a>'
			. '<a class="fo-icon-btn" href="' . esc_url( $mailto, array( 'mailto' ) ) . '" aria-label="' . esc_attr__( 'Share by email', 'ishot-blocks' ) . '">' . Icons::svg( 'mail' ) . '</a>'
			. '<button type="button" class="fo-icon-btn" aria-label="' . esc_attr__( 'Copy link', 'ishot-blocks' ) . '" hidden data-wp-on--click="actions.copy">' . Icons::svg( 'link-2' ) . '</button>'
			. '</div><p class="small fo-muted" role="status" data-wp-text="context.message"></p></div>';
	}
}
