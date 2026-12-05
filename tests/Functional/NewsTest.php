<?php

declare(strict_types=1);

namespace SitePwa\Tests\Functional;

use SitePwa\Admin\SettingsPage;
use SitePwa\Admin\TransferList;
use SitePwa\App\AppPages;
use SitePwa\App\Content;
use SitePwa\App\Frame;
use SitePwa\App\Icons;
use SitePwa\App\Navigation;
use SitePwa\App\News;
use SitePwa\App\Routes;
use SitePwa\Settings;
use WP_UnitTestCase;

/**
 * The site's news and the chosen pages inside the app: the home screen's
 * cards, the news screen and its pages, More, and the two settings behind
 * them.
 *
 * @covers \SitePwa\App\News
 * @covers \SitePwa\App\AppPages
 * @covers \SitePwa\App\Frame
 * @covers \SitePwa\App\Routes
 * @covers \SitePwa\Settings
 * @covers \SitePwa\Admin\SettingsPage
 */
final class NewsTest extends WP_UnitTestCase {

	protected function setUp(): void {
		parent::setUp();
		$GLOBALS['wp_styles']  = null;
		$GLOBALS['wp_scripts'] = null;
		$this->settings( array() );
	}

	protected function tearDown(): void {
		unset( $_GET['pg'], $_GET['topic'] );
		set_query_var( Routes::QUERY_VAR, '' );
		delete_option( Settings::OPTION );
		parent::tearDown();
	}

	/**
	 * @param array<string, mixed> $extra Settings beside the defaults.
	 */
	private function settings( array $extra ): void {
		update_option( Settings::OPTION, $extra + array( 'enabled' => true, 'name' => 'Escola Viva' ) );
	}

	private function signIn(): void {
		wp_set_current_user( self::factory()->user->create() );
	}

	/**
	 * @param array<string, mixed> $args Post arguments.
	 */
	private function post( array $args = array() ): int {
		static $day = 0;
		++$day;
		return self::factory()->post->create(
			$args + array(
				'post_status' => 'publish',
				// An hour apart, so the order is the creation order however
				// many posts the suite creates (a day counter ran past the 31st).
				'post_date'   => gmdate( 'Y-m-d H:i:s', gmmktime( 0, 0, 0, 1, 1, 2026 ) + $day * HOUR_IN_SECONDS ),
			)
		);
	}

	public function test_the_excerpt_strips_shortcodes_and_markup(): void {
		$this->post(
			array(
				'post_title'   => 'Meeting',
				'post_content' => '[gallery ids="1,2"] <strong>The meeting</strong> is on Friday.',
				'post_excerpt' => '',
			)
		);

		$item = News::page( 1 )['items'][0];

		self::assertSame( 'Meeting', $item['title'] );
		self::assertSame( 'The meeting is on Friday.', $item['excerpt'] );
		self::assertSame( Content::url( $item['id'] ), $item['url'] );
		self::assertSame( '', $item['image'] );
	}

	public function test_only_published_posts_newest_first_and_from_the_chosen_categories(): void {
		$events = self::factory()->category->create( array( 'name' => 'Events' ) );
		$this->post( array( 'post_title' => 'Old' ) );
		$this->post( array( 'post_title' => 'Event', 'post_category' => array( $events ) ) );
		$this->post( array( 'post_title' => 'New' ) );
		$this->post( array( 'post_title' => 'Draft', 'post_status' => 'draft' ) );

		self::assertSame( array( 'New', 'Event', 'Old' ), array_column( News::page( 1 )['items'], 'title' ) );

		$this->settings( array( 'news_categories' => array( $events ) ) );
		self::assertSame( array( 'Event' ), array_column( News::page( 1 )['items'], 'title' ) );
	}

	public function test_the_news_screen_pages_ten_at_a_time(): void {
		for ( $i = 1; $i <= 12; $i++ ) {
			$this->post( array( 'post_title' => 'Post ' . $i ) );
		}
		$this->signIn();
		set_query_var( Routes::QUERY_VAR, 'news' );

		$first = Frame::render( 'news' );
		self::assertSame( 10, substr_count( $first, 'class="site-pwa-panel site-pwa-story' ) );
		self::assertSame( 1, substr_count( $first, 'site-pwa-story-featured' ), 'the newest is the featured card' );
		self::assertStringContainsString( 'Page 1 of 2', $first );
		self::assertStringContainsString( 'rel="next" href="' . esc_url( News::url( 2 ) ) . '"', $first );
		self::assertStringNotContainsString( 'rel="prev"', $first );

		$_GET['pg'] = '2';
		$second     = Frame::render( 'news' );
		self::assertSame( 2, substr_count( $second, 'class="site-pwa-panel site-pwa-story' ) );
		self::assertStringNotContainsString( 'site-pwa-story-featured', $second, 'only page 1 features a story' );
		self::assertStringContainsString( 'Post 1', $second );
		self::assertStringContainsString( 'rel="prev" href="' . esc_url( Routes::url( 'news' ) ) . '"', $second );
		self::assertStringNotContainsString( 'rel="next"', $second );
		self::assertSame( Routes::url( 'news' ) . '?pg=2', News::url( 2 ) );
	}

	public function test_the_news_screen_is_a_signed_in_screen_under_more(): void {
		global $wp_rewrite;
		Routes::addRules();
		self::assertSame( 'index.php?site_pwa_route=news', $wp_rewrite->extra_rules_top['^app/news/?$'] );
		self::assertContains( 'news', Routes::SCREENS );
		self::assertSame( 'more', Navigation::key( 'news' ) );

		$response = Routes::response( 'news' );
		self::assertNotNull( $response );
		self::assertSame( 302, $response['status'] );

		$this->signIn();
		set_query_var( Routes::QUERY_VAR, 'news' );
		self::assertSame( 'News – Escola Viva', Frame::title( 'x' ) );
	}

	public function test_empty_states_without_news_or_pages(): void {
		$this->signIn();
		set_query_var( Routes::QUERY_VAR, 'home' );

		$home = Frame::render( 'home' );
		self::assertStringContainsString( 'No news yet.', $home );
		self::assertStringNotContainsString( 'See all news', $home );
		self::assertStringContainsString( 'No pages yet.', $home );

		set_query_var( Routes::QUERY_VAR, 'news' );
		$news = Frame::render( 'news' );
		self::assertStringContainsString( 'No news yet.', $news );
		self::assertStringNotContainsString( 'site-pwa-pager', $news );
	}

	public function test_home_shows_the_three_latest_and_the_chosen_pages(): void {
		for ( $i = 1; $i <= 4; $i++ ) {
			$this->post( array( 'post_title' => 'Post ' . $i ) );
		}
		$inside  = self::factory()->post->create( array( 'post_type' => 'page', 'post_title' => 'Rules', 'menu_order' => 2 ) );
		$outside = self::factory()->post->create( array( 'post_type' => 'page', 'post_title' => 'Shop', 'menu_order' => 1 ) );
		$draft   = self::factory()->post->create( array( 'post_type' => 'page', 'post_title' => 'Hidden', 'post_status' => 'draft' ) );
		$this->settings( array( 'app_pages' => array( $inside => false, $outside => true, $draft => false ) ) );
		$this->signIn();
		set_query_var( Routes::QUERY_VAR, 'home' );

		$home = Frame::render( 'home' );

		self::assertStringContainsString( 'Post 4', $home );
		self::assertStringContainsString( 'Post 2', $home );
		self::assertStringNotContainsString( 'Post 1<', $home );
		self::assertStringContainsString( 'href="' . esc_url( News::url() ) . '">See all</a>', $home );
		self::assertSame( array( 'Shop', 'Rules' ), array_column( AppPages::items(), 'label' ) );
		self::assertStringContainsString( 'href="' . esc_url( Content::url( $inside ) ) . '"', $home );
		self::assertStringContainsString( 'href="' . esc_url( (string) get_permalink( $outside ) ) . '"', $home );
		self::assertStringNotContainsString( 'Hidden', $home );
	}

	public function test_more_lists_the_account_preferences_news_and_sign_out_but_not_the_pages(): void {
		$outside = self::factory()->post->create( array( 'post_type' => 'page', 'post_title' => 'Shop' ) );
		$this->settings( array( 'app_pages' => array( $outside => true ) ) );
		$this->signIn();
		set_query_var( Routes::QUERY_VAR, 'more' );

		$more = Frame::render( 'more' );

		$account     = strpos( $more, esc_url( Routes::url( 'account' ) ) );
		$preferences = strpos( $more, esc_url( Routes::url( 'preferences' ) ) );
		$news        = strpos( $more, esc_url( Routes::url( 'news' ) ) );
		$out         = strpos( $more, 'class="site-pwa-panel site-pwa-signout"' );
		self::assertNotFalse( $account );
		self::assertLessThan( $preferences, $account, 'the profile card comes first' );
		self::assertLessThan( $news, $preferences, 'Preferences sits after the screens, before News' );
		self::assertLessThan( $out, $news, 'sign out comes last' );
		self::assertStringContainsString( Icons::svg( 'sliders' ), $more );
		self::assertStringNotContainsString( esc_url( (string) get_permalink( $outside ) ), $more, 'the site pages are on Home, not here' );

		set_query_var( Routes::QUERY_VAR, 'home' );
		self::assertStringContainsString( esc_url( (string) get_permalink( $outside ) ), Frame::render( 'home' ) );
		set_query_var( Routes::QUERY_VAR, 'more' );
	}

	public function test_the_settings_keep_positive_ids_and_the_two_page_forms(): void {
		self::assertSame( array(), Settings::defaults()['news_categories'] );
		self::assertSame( array(), Settings::defaults()['app_pages'] );
		self::assertSame( array( 3, 7 ), Settings::sanitize( array( 'news_categories' => array( '3', 'x', '-2', '7', '3' ) ) )['news_categories'] );
		self::assertSame( array(), Settings::sanitize( array( 'news_categories' => 'all' ) )['news_categories'] );

		$posted = array(
			'4' => array( 'show' => '1' ),
			'5' => array( 'show' => '1', 'site' => '1' ),
			'6' => array( 'site' => '1' ),
			'x' => array( 'show' => '1' ),
			'-8' => array( 'show' => '1' ),
		);
		self::assertSame( array( 4 => false, 5 => true ), Settings::sanitize( array( 'app_pages' => $posted ) )['app_pages'] );
		self::assertSame( array( 4 => false, 5 => true ), Settings::sanitize( array( 'app_pages' => array( 4 => false, 5 => true ) ) )['app_pages'] );
	}

	public function test_the_news_screen_offers_its_categories_as_chips_and_filters_by_the_chosen_one(): void {
		$events = self::factory()->category->create( array( 'name' => 'Events', 'slug' => 'events' ) );
		$notice = self::factory()->category->create( array( 'name' => 'Notices', 'slug' => 'notices' ) );
		self::factory()->category->create( array( 'name' => 'Empty', 'slug' => 'empty' ) );
		$fair = $this->post( array( 'post_title' => 'Fair', 'post_category' => array( $events ) ) );
		$this->post( array( 'post_title' => 'Closed', 'post_category' => array( $notice ) ) );
		$this->signIn();
		set_query_var( Routes::QUERY_VAR, 'news' );

		self::assertSame( array( 'events', 'notices' ), array_column( News::categories(), 'slug' ), 'only categories with a post, by name' );
		$all = Frame::render( 'news' );
		self::assertStringContainsString( '<nav class="site-pwa-chips" aria-label="News categories">', $all );
		self::assertStringContainsString( 'href="' . esc_url( News::url() ) . '" aria-current="page">All</a>', $all );
		self::assertStringContainsString( '<span class="site-pwa-story-meta">' . get_the_date( '', $fair ) . ' · Events</span>', $all );

		$_GET['topic'] = 'events';
		self::assertSame( $events, News::requestedCategory()['id'] ?? null );
		$one = Frame::render( 'news' );
		self::assertStringContainsString( 'Fair', $one );
		self::assertStringNotContainsString( 'Closed', $one );
		self::assertStringContainsString( 'href="' . esc_url( News::url( 1, 'events' ) ) . '" aria-current="page">Events</a>', $one );
		self::assertSame( Routes::url( 'news' ) . '?topic=events&pg=2', News::url( 2, 'events' ), 'the pager keeps the category' );

		$_GET['topic'] = 'empty';
		self::assertNull( News::requestedCategory(), 'a category not offered is ignored' );
		unset( $_GET['topic'] );

		$this->settings( array( 'news_categories' => array( $events ) ) );
		self::assertSame( array(), News::categories(), 'one category leaves nothing to choose between' );
		self::assertStringNotContainsString( 'site-pwa-chips', Frame::render( 'news' ) );
	}

	public function test_the_date_and_the_category_under_each_title_can_be_hidden(): void {
		$events = self::factory()->category->create( array( 'name' => 'Events' ) );
		$fair   = $this->post( array( 'post_title' => 'Fair', 'post_category' => array( $events ) ) );
		$item   = static fn(): array => News::page( 1 )['items'][0] ?? array();

		self::assertTrue( Settings::defaults()['news_show_date'] );
		self::assertTrue( Settings::defaults()['news_show_category'] );
		self::assertSame( get_the_date( '', $fair ), $item()['date'] ?? null );
		self::assertSame( 'Events', $item()['category'] ?? null );

		$this->settings( array( 'news_show_date' => '0' ) );
		self::assertSame( '', $item()['date'] ?? null );
		self::assertSame( 'Events', $item()['category'] ?? null );

		$this->settings( array( 'news_show_date' => '0', 'news_show_category' => '0' ) );
		self::assertSame( '', $item()['category'] ?? null );

		$this->signIn();
		set_query_var( Routes::QUERY_VAR, 'news' );
		$screen = Frame::render( 'news' );
		self::assertStringContainsString( 'Fair', $screen );
		self::assertStringNotContainsString( 'site-pwa-story-meta', $screen, 'no empty line under the title' );
		set_query_var( Routes::QUERY_VAR, 'home' );
		self::assertStringNotContainsString( 'site-pwa-muted"></span>', Frame::render( 'home' ) );
	}

	public function test_the_news_settings_keep_their_defaults_and_ranges(): void {
		$defaults = Settings::defaults();
		self::assertSame( array(), $defaults['news_tags'] );
		self::assertSame( 3, $defaults['news_home_count'] );
		self::assertSame( 10, $defaults['news_per_page'] );
		self::assertTrue( $defaults['news_sticky_first'] );

		$clean = Settings::sanitize(
			array(
				'news_tags'         => array( '9', 'x', '9' ),
				'news_home_count'   => '0',
				'news_per_page'     => '50',
				'news_sticky_first' => '0',
			)
		);
		self::assertSame( array( 9 ), $clean['news_tags'] );
		self::assertSame( 0, $clean['news_home_count'], 'zero is a real choice: no news on Home' );
		self::assertSame( Settings::NEWS_PER_PAGE_MAX, $clean['news_per_page'] );
		self::assertFalse( $clean['news_sticky_first'] );

		$cleared = Settings::sanitize(
			array(
				'news_home_count' => '',
				'news_per_page'   => '2',
			)
		);
		self::assertSame( 3, $cleared['news_home_count'], 'a cleared field keeps the default, never 0' );
		self::assertSame( Settings::NEWS_PER_PAGE_MIN, $cleared['news_per_page'] );
		self::assertSame( 10, Settings::sanitize( array( 'news_home_count' => '99' ) )['news_home_count'] );
		self::assertSame( array( 7, 3 ), Settings::sanitize( array( 'news_categories' => array( '7', '3' ) ) )['news_categories'], 'the order is kept' );
	}

	public function test_tags_narrow_the_chosen_categories(): void {
		$events  = self::factory()->category->create( array( 'name' => 'Events' ) );
		$app     = self::factory()->tag->create( array( 'name' => 'app' ) );
		$press   = self::factory()->tag->create( array( 'name' => 'press' ) );
		$tagged  = $this->post( array( 'post_title' => 'Tagged event', 'post_category' => array( $events ) ) );
		$other   = $this->post( array( 'post_title' => 'Press event', 'post_category' => array( $events ) ) );
		$outside = $this->post( array( 'post_title' => 'Tagged elsewhere' ) );
		wp_set_post_tags( $tagged, array( $app ) );
		wp_set_post_tags( $other, array( $press ) );
		wp_set_post_tags( $outside, array( $app ) );

		$this->settings( array( 'news_tags' => array( $app ) ) );
		self::assertSame( array( 'Tagged elsewhere', 'Tagged event' ), array_column( News::page( 1 )['items'], 'title' ), 'any category, one of the tags' );

		$this->settings(
			array(
				'news_categories' => array( $events ),
				'news_tags'       => array( $app ),
			)
		);
		self::assertSame( array( 'Tagged event' ), array_column( News::page( 1 )['items'], 'title' ), 'a chosen category and a chosen tag' );
	}

	public function test_sticky_posts_come_first_across_pages_when_the_setting_is_on(): void {
		$ids = array();
		for ( $i = 1; $i <= 7; $i++ ) {
			$ids[ $i ] = $this->post( array( 'post_title' => 'Post ' . $i ) );
		}
		stick_post( $ids[2] );
		stick_post( $ids[5] );
		$draft = $this->post( array( 'post_title' => 'Sticky draft', 'post_status' => 'draft' ) );
		stick_post( $draft );

		$all = array_merge(
			array_column( News::page( 1, 3 )['items'], 'title' ),
			array_column( News::page( 2, 3 )['items'], 'title' ),
			array_column( News::page( 3, 3 )['items'], 'title' )
		);
		self::assertSame( array( 'Post 5', 'Post 2', 'Post 7', 'Post 6', 'Post 4', 'Post 3', 'Post 1' ), $all, 'no post repeated or skipped' );
		self::assertSame( 3, News::page( 1, 3 )['pages'] );
		self::assertSame( array( 'Post 5', 'Post 2' ), array_column( News::page( 1, 2 )['items'], 'title' ), 'the stickies can fill a page' );
		self::assertSame( array( 'Post 7', 'Post 6' ), array_column( News::page( 2, 2 )['items'], 'title' ) );

		$this->settings( array( 'news_sticky_first' => false ) );
		self::assertSame( array( 'Post 7', 'Post 6', 'Post 5' ), array_column( News::page( 1, 3 )['items'], 'title' ), 'off: newest first, as before' );

		$events = self::factory()->category->create( array( 'name' => 'Events' ) );
		wp_set_post_categories( $ids[3], array( $events ) );
		$this->settings( array( 'news_categories' => array( $events ) ) );
		self::assertSame( array( 'Post 3' ), array_column( News::page( 1 )['items'], 'title' ), 'a sticky outside the filter stays out' );
		unstick_post( $ids[2] );
		unstick_post( $ids[5] );
		unstick_post( $draft );
	}

	public function test_the_counts_reach_home_and_the_news_screen(): void {
		for ( $i = 1; $i <= 8; $i++ ) {
			$this->post( array( 'post_title' => 'Post ' . $i ) );
		}
		$this->signIn();

		$this->settings( array( 'news_home_count' => 5, 'news_per_page' => 6 ) );
		set_query_var( Routes::QUERY_VAR, 'home' );
		$home = Frame::render( 'home' );
		self::assertStringContainsString( 'Post 4', $home );
		self::assertStringNotContainsString( 'Post 3<', $home );
		set_query_var( Routes::QUERY_VAR, 'news' );
		$news = Frame::render( 'news' );
		self::assertSame( 6, substr_count( $news, 'class="site-pwa-panel site-pwa-story' ) );
		self::assertStringContainsString( 'Page 1 of 2', $news );

		$this->settings( array( 'news_home_count' => 0 ) );
		set_query_var( Routes::QUERY_VAR, 'home' );
		self::assertStringNotContainsString( 'site-pwa-news-heading', Frame::render( 'home' ), 'at 0 the section is gone' );
	}

	public function test_the_chips_and_the_settings_list_follow_the_chosen_order(): void {
		$a = self::factory()->category->create( array( 'name' => 'Alpha', 'slug' => 'alpha' ) );
		$b = self::factory()->category->create( array( 'name' => 'Beta', 'slug' => 'beta' ) );
		$c = self::factory()->category->create( array( 'name' => 'Gamma', 'slug' => 'gamma' ) );
		foreach ( array( $a, $b, $c ) as $category ) {
			$this->post( array( 'post_category' => array( $category ) ) );
		}

		self::assertSame( array( 'alpha', 'beta', 'gamma' ), array_column( News::categories(), 'slug' ), 'none chosen: by name' );

		$this->settings( array( 'news_categories' => array( $c, $a, $b ) ) );
		self::assertSame( array( 'gamma', 'alpha', 'beta' ), array_column( News::categories(), 'slug' ) );

		$this->settings( array( 'news_categories' => array( $c, $a ) ) );
		$names = array_map( static fn( \WP_Term $term ): string => $term->name, SettingsPage::orderedCategories( Settings::get()['news_categories'] ) );
		self::assertSame( array( 'Gamma', 'Alpha' ), array_slice( $names, 0, 2 ), 'the chosen first, in their order' );
		self::assertSame( array( 'Beta', 'Uncategorized' ), array_slice( $names, 2 ), 'the rest by name' );
	}

	public function test_the_news_tab_draws_categories_and_tags_as_transfer_lists(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$alpha = self::factory()->category->create( array( 'name' => 'Alpha' ) );
		$gamma = self::factory()->category->create( array( 'name' => 'Gamma' ) );
		$tag   = self::factory()->tag->create( array( 'name' => 'Featured' ) );
		$this->settings(
			array(
				'news_categories' => array( $gamma, $alpha ),
				'news_tags'       => array( $tag ),
			)
		);

		ob_start();
		SettingsPage::render();
		$html = (string) ob_get_clean();

		// The categories keep their order and carry the ordered picker (#176).
		self::assertMatchesRegularExpression( '/<fieldset class="site-pwa-transfer-field" data-site-pwa-transfer data-site-pwa-transfer-ordered>/', $html );
		self::assertMatchesRegularExpression( '/value="' . $gamma . '" data-key="' . $gamma . '" data-name="Gamma"\s+checked.*value="' . $alpha . '" data-key="' . $alpha . '" data-name="Alpha"\s+checked/s', $html );
		self::assertMatchesRegularExpression( '/value="' . $tag . '" data-key="' . $tag . '" data-name="Featured"\s+checked/', $html );
		self::assertSame( 1, substr_count( $html, 'data-site-pwa-transfer-template' ), 'one template for the page' );
		self::assertStringContainsString( 'data-transfer-up', $html );
		self::assertStringNotContainsString( 'data-site-pwa-news-move', $html );

		SettingsPage::enqueue( 'settings_page_' . SettingsPage::SLUG );
		self::assertTrue( wp_script_is( TransferList::HANDLE, 'enqueued' ) );
		self::assertFalse( wp_script_is( 'site-pwa-admin-news', 'enqueued' ) );
	}
}
