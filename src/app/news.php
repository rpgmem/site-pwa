<?php
/**
 * The site's news inside the app.
 *
 * @package SitePwa
 */

declare(strict_types=1);

namespace SitePwa\App;

use SitePwa\Settings;
use WP_Query;

/**
 * Lists the site's posts from the categories and tags the administrator
 * chose (every category when none is chosen, no tag filter when no tag is),
 * sticky posts first when the setting asks for it, then newest first. Built
 * on the server like the rest of the app; a post opens inside the app at
 * `/app/?p=ID` (see Content).
 *
 * @phpstan-type Item array{id: int, title: string, excerpt: string, date: string, category: string, image: string, url: string}
 * @phpstan-type Category array{id: int, name: string, slug: string}
 */
final class News {

	/**
	 * Posts per page on the news screen (#101).
	 */
	public static function perPage(): int {
		return Settings::get()['news_per_page'];
	}

	/**
	 * Posts on the home screen; 0 hides its news section (#101).
	 */
	public static function homeCount(): int {
		return Settings::get()['news_home_count'];
	}

	/**
	 * A page of news.
	 *
	 * With "sticky posts first" on, the list is the matching sticky posts,
	 * newest first, followed by every other matching post, newest first, and
	 * a page is a window on that one list, so pagination neither repeats nor
	 * skips a post (#101). WordPress's own sticky handling is not used: it
	 * applies to the blog's home query only.
	 *
	 * @param int      $page     Page number, from 1.
	 * @param int|null $count    Posts per page; null for the setting.
	 * @param int      $category Only this category, or 0 for every news category.
	 * @return array{items: list<Item>, pages: int}
	 */
	public static function page( int $page, ?int $count = null, int $category = 0 ): array {
		$count    = max( 1, $count ?? self::perPage() );
		$offset   = ( max( 1, $page ) - 1 ) * $count;
		$settings = Settings::get();
		$filter   = array(
			'post_type'           => 'post',
			'post_status'         => 'publish',
			'ignore_sticky_posts' => true,
		);
		if ( $category > 0 ) {
			$filter['cat'] = $category;
		} elseif ( array() !== $settings['news_categories'] ) {
			$filter['category__in'] = $settings['news_categories'];
		}
		if ( array() !== $settings['news_tags'] ) {
			$filter['tag__in'] = $settings['news_tags'];
		}

		$sticky = array();
		$stored = $settings['news_sticky_first'] ? array_values( array_filter( array_map( 'intval', (array) get_option( 'sticky_posts', array() ) ) ) ) : array();
		if ( array() !== $stored ) {
			$sticky = self::ids(
				new WP_Query(
					$filter + array(
						'post__in'       => $stored,
						'posts_per_page' => -1,
						'fields'         => 'ids',
						'no_found_rows'  => true,
					)
				)
			);
		}

		$ids  = array_slice( $sticky, $offset, $count );
		$rest = new WP_Query(
			$filter + array(
				'post__not_in'   => $sticky,
				// One row is enough to learn the total when the stickies fill the page.
				'posts_per_page' => max( 1, $count - count( $ids ) ),
				'offset'         => max( 0, $offset - count( $sticky ) ),
				'fields'         => 'ids',
			)
		);
		if ( count( $ids ) < $count ) {
			$ids = array_merge( $ids, self::ids( $rest ) );
		}
		$total = count( $sticky ) + (int) $rest->found_posts;

		// The date and the category under each title are settings (#114).
		$settings = Settings::get();
		$items    = array();
		foreach ( $ids as $id ) {
			$post = get_post( $id );
			if ( ! $post instanceof \WP_Post ) {
				continue;
			}
			$image   = get_the_post_thumbnail_url( $post, 'medium_large' );
			$items[] = array(
				'id'       => $post->ID,
				'title'    => wp_strip_all_tags( get_the_title( $post ) ),
				// get_the_excerpt() runs wp_trim_excerpt(), which strips
				// shortcodes and blocks before trimming the text.
				'excerpt'  => wp_strip_all_tags( get_the_excerpt( $post ) ),
				'date'     => $settings['news_show_date'] ? (string) get_the_date( '', $post ) : '',
				'category' => $settings['news_show_category'] ? self::categoryName( $post->ID ) : '',
				'image'    => false === $image ? '' : (string) $image,
				'url'      => Content::url( $post->ID ),
			);
		}

		return array(
			'items' => $items,
			'pages' => (int) ceil( $total / $count ),
		);
	}

	/**
	 * The post ids a query found.
	 *
	 * @param WP_Query $query A query run with `'fields' => 'ids'`.
	 * @return list<int>
	 */
	private static function ids( WP_Query $query ): array {
		$ids = array();
		foreach ( $query->posts ?? array() as $post ) {
			$ids[] = $post instanceof \WP_Post ? $post->ID : (int) $post;
		}
		return $ids;
	}

	/**
	 * The categories the news screen offers as chips: the ones chosen in
	 * the settings, in the order the settings give them (#101), or every
	 * category with a published post, by name, when none was chosen. Fewer
	 * than two leave nothing to choose between, so none.
	 *
	 * @return list<Category>
	 */
	public static function categories(): array {
		$chosen = Settings::get()['news_categories'];
		$terms  = get_categories(
			array(
				'hide_empty' => true,
				'include'    => $chosen,
				'orderby'    => array() === $chosen ? 'name' : 'include',
			)
		);
		$list   = array();
		foreach ( $terms as $term ) {
			if ( $term instanceof \WP_Term ) {
				$list[] = array(
					'id'   => (int) $term->term_id,
					'name' => wp_strip_all_tags( $term->name ),
					'slug' => (string) $term->slug,
				);
			}
		}
		return count( $list ) > 1 ? $list : array();
	}

	/**
	 * The category the request asked for, among the offered ones, or null.
	 *
	 * @return Category|null
	 */
	public static function requestedCategory(): ?array {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a category slug for a read-only list.
		$slug = isset( $_GET['topic'] ) ? sanitize_title( wp_unslash( (string) $_GET['topic'] ) ) : '';
		if ( '' === $slug ) {
			return null;
		}
		foreach ( self::categories() as $category ) {
			if ( $category['slug'] === $slug ) {
				return $category;
			}
		}
		return null;
	}

	/**
	 * The name of a post's first category, for the line under its title.
	 *
	 * @param int $post_id Post.
	 */
	private static function categoryName( int $post_id ): string {
		$terms = get_the_category( $post_id );
		return isset( $terms[0] ) ? wp_strip_all_tags( $terms[0]->name ) : '';
	}

	/**
	 * The URL of a page of the news screen, in a category or all of them.
	 *
	 * @param int    $page     Page number, from 1.
	 * @param string $category A category slug, or '' for all.
	 */
	public static function url( int $page = 1, string $category = '' ): string {
		$url = Routes::url( 'news' );
		if ( '' !== $category ) {
			$url = add_query_arg( 'topic', $category, $url );
		}
		return $page > 1 ? add_query_arg( 'pg', $page, $url ) : $url;
	}

	/**
	 * The page number the request asked for.
	 */
	public static function requested(): int {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a page number for a read-only list.
		return isset( $_GET['pg'] ) ? max( 1, absint( wp_unslash( $_GET['pg'] ) ) ) : 1;
	}
}
