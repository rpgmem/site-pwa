<?php
/**
 * A push notification when a post goes live in a chosen category.
 *
 * @package SitePwa
 */

declare(strict_types=1);

namespace SitePwa\Push;

use SitePwa\App\Content;
use SitePwa\Settings;
use WP_Post;

/**
 * The app owns the news, so it announces a new post itself (#140): the first
 * time a post in one of `push_news_categories` is published, the accounts
 * with notifications on receive its title and `/app/?p=ID`, through
 * `site_pwa_push` like any consumer's message. The kind is {@see TYPE}, which
 * each person can turn off under More → Preferences; it is declared only
 * while some category is chosen, so Preferences never offers a switch that
 * does nothing.
 */
final class NewPosts {

	/**
	 * The kind of notification.
	 */
	public const TYPE = 'site_pwa_news';

	/**
	 * Post meta marking a post already announced, so a post taken back to
	 * draft and published again is not announced twice. Deleted by
	 * uninstall.php.
	 */
	public const META = '_site_pwa_announced';

	/**
	 * Accounts per queued event, so one delivery never runs long.
	 */
	public const BATCH = 100;

	/**
	 * Wire the announcement and the kind.
	 */
	public static function register(): void {
		add_action( 'transition_post_status', array( self::class, 'onTransition' ), 10, 3 );
		add_filter( 'site_pwa_push_types', array( self::class, 'types' ) );
	}

	/**
	 * Declare the News kind while some category is chosen.
	 *
	 * @param mixed $types The kinds declared so far.
	 * @return array<mixed>
	 */
	public static function types( $types ): array {
		$types = is_array( $types ) ? $types : array();
		if ( array() !== Settings::get()['push_news_categories'] ) {
			$types[ self::TYPE ] = array(
				'label'       => __( 'News', 'site-pwa' ),
				'description' => __( 'A new post on the site.', 'site-pwa' ),
				'default'     => true,
			);
		}
		return $types;
	}

	/**
	 * A post's status changed: announce it when it goes live for the first time.
	 *
	 * @param mixed $new_status The new status.
	 * @param mixed $old_status The previous status.
	 * @param mixed $post       The post.
	 */
	public static function onTransition( $new_status, $old_status, $post ): void {
		if ( 'publish' !== $new_status || 'publish' === $old_status || ! $post instanceof WP_Post ) {
			return;
		}
		self::announce( $post );
	}

	/**
	 * Whether a post is announced: a public post, not protected by a
	 * password, in a chosen category, not announced before.
	 *
	 * @param WP_Post $post The post.
	 */
	public static function eligible( WP_Post $post ): bool {
		$chosen = Settings::get()['push_news_categories'];
		if ( array() === $chosen || 'post' !== $post->post_type || 'publish' !== $post->post_status || '' !== $post->post_password ) {
			return false;
		}
		if ( '' !== (string) get_post_meta( $post->ID, self::META, true ) ) {
			return false;
		}
		$categories = wp_get_post_categories( $post->ID );
		$categories = is_array( $categories ) ? array_map( 'intval', $categories ) : array();
		return array() !== array_intersect( $chosen, $categories );
	}

	/**
	 * Queue the announcement of a post.
	 *
	 * @param WP_Post $post The post.
	 * @return int How many accounts it was queued for.
	 */
	public static function announce( WP_Post $post ): int {
		if ( ! Dispatch::enabled() || ! self::eligible( $post ) ) {
			return 0;
		}
		update_post_meta( $post->ID, self::META, (string) time() );
		$accounts = Subscriptions::accountIds();
		$message  = array(
			'title' => wp_strip_all_tags( get_the_title( $post ) ),
			'body'  => wp_trim_words( wp_strip_all_tags( get_the_excerpt( $post ) ), 30 ),
			'url'   => Content::url( $post->ID ),
			'tag'   => 'site-pwa-news-' . $post->ID,
		);
		// Android widens a notification's picture to the screen, so the
		// 768 px size, not the 300 px one, keeps it sharp.
		$image = get_the_post_thumbnail_url( $post, 'medium_large' );
		if ( is_string( $image ) && '' !== $image ) {
			$message['image'] = $image;
		}
		$queued = 0;
		foreach ( array_chunk( $accounts, self::BATCH ) as $batch ) {
			if ( Dispatch::queue( $batch, $message, self::TYPE ) ) {
				$queued += count( $batch );
			}
		}
		return $queued;
	}
}
