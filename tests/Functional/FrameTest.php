<?php

declare(strict_types=1);

namespace SitePwa\Tests\Functional;

use SitePwa\App\AppLostPassword;
use SitePwa\App\Frame;
use SitePwa\App\Icons;
use SitePwa\App\Login;
use SitePwa\App\Navigation;
use SitePwa\App\Pages;
use SitePwa\App\Routes;
use SitePwa\App\ServiceWorker;
use SitePwa\Settings;
use WP_UnitTestCase;

/**
 * The app's frame: its document, its navigation, the theme kept out, and
 * the login dressed as the app.
 *
 * @covers \SitePwa\App\Frame
 * @covers \SitePwa\App\Navigation
 * @covers \SitePwa\App\Icons
 * @covers \SitePwa\App\Login
 * @covers \SitePwa\App\Pages
 */
final class FrameTest extends WP_UnitTestCase {

	protected function setUp(): void {
		parent::setUp();
		// Fresh registries: an earlier test's printed or queued assets would
		// otherwise hide what this one enqueues.
		$GLOBALS['wp_styles']  = null;
		$GLOBALS['wp_scripts'] = null;
		update_option( Settings::OPTION, array( 'enabled' => true, 'name' => 'Escola Viva' ) );
		wp_set_current_user( self::factory()->user->create( array( 'first_name' => 'Maria', 'display_name' => 'Maria Souza', 'user_email' => 'maria@example.test' ) ) );
	}

	protected function tearDown(): void {
		set_query_var( Routes::QUERY_VAR, '' );
		delete_option( Settings::OPTION );
		unset( $_REQUEST['redirect_to'] );
		parent::tearDown();
	}

	private function screen( string $route ): string {
		set_query_var( Routes::QUERY_VAR, $route );
		return Frame::render( $route );
	}

	public function test_the_frame_has_landmarks_a_skip_link_and_the_current_item_marked(): void {
		$html = $this->screen( 'account' );

		self::assertMatchesRegularExpression( '/<a class="site-pwa-skip" href="#site-pwa-main">/', $html );
		self::assertStringContainsString( '<header class="site-pwa-header">', $html );
		self::assertStringContainsString( '<main id="site-pwa-main" class="site-pwa-main" tabindex="-1">', $html );
		self::assertStringContainsString( '<nav class="site-pwa-nav" aria-label="App">', $html );
		self::assertSame( 1, substr_count( $html, 'aria-current="page"' ) );
		self::assertMatchesRegularExpression( '#href="' . preg_quote( Routes::url( 'more' ), '#' ) . '" aria-current="page"#', $html );
	}

	public function test_the_skip_link_comes_before_the_header_and_the_navigation_after_the_content(): void {
		$html = $this->screen( 'home' );
		$body = strpos( $html, '<body' );
		$skip = strpos( $html, 'site-pwa-skip' );
		$lock = strpos( $html, 'data-site-pwa-lock="overlay"' );
		$head = strpos( $html, '<header' );
		$main = strpos( $html, '<main' );
		$nav  = strpos( $html, '<nav' );

		self::assertTrue( $skip < $head && $head < $main && $main < $nav, 'Focus order: skip link, header, content, navigation.' );
		// The first link of the frame's own markup: a link before it (the hidden
		// lock's sign-out) keeps axe-core from reading it as a skip link (#353).
		self::assertNotFalse( $lock );
		self::assertTrue( $body < $skip && $skip < $lock, 'The skip link comes before the lock screen.' );
	}

	public function test_the_home_screen_opens_on_the_accent_band_with_a_greeting_and_the_name(): void {
		$html = $this->screen( 'home' );

		self::assertStringContainsString( '<header class="site-pwa-header site-pwa-header-home">', $html );
		self::assertMatchesRegularExpression( '#<p class="site-pwa-hello">\s*<span>Good (morning|afternoon|evening),</span>\s*<strong>Maria Souza</strong>#', $html );
		self::assertStringContainsString( '<a class="site-pwa-bell" href="#site-pwa-pending-heading">', $html, 'the bell leads to Pending even with nothing pending' );
		self::assertStringContainsString( 'Notifications: nothing pending', $html );
		self::assertStringNotContainsString( 'site-pwa-badge', $html, 'no badge without anything pending' );
		// Attribute order differs between WordPress releases (src first on 6.8).
		self::assertMatchesRegularExpression( '#<script(?=[^>]*\sid="site-pwa-home-js")(?=[^>]*\ssrc="[^"]*assets/js/home(\.min)?\.js)[^>]*>#', $html, 'the banner script loads on home' );
	}

	public function test_the_greeting_follows_the_hour(): void {
		self::assertSame( 'Good morning,', \SitePwa\App\Home::greeting( 5 ) );
		self::assertSame( 'Good morning,', \SitePwa\App\Home::greeting( 11 ) );
		self::assertSame( 'Good afternoon,', \SitePwa\App\Home::greeting( 12 ) );
		self::assertSame( 'Good afternoon,', \SitePwa\App\Home::greeting( 17 ) );
		self::assertSame( 'Good evening,', \SitePwa\App\Home::greeting( 18 ) );
		self::assertSame( 'Good evening,', \SitePwa\App\Home::greeting( 2 ) );
	}

	public function test_an_inner_screen_has_a_back_arrow_only_where_it_was_reached_from_another(): void {
		$_SERVER['HTTP_REFERER'] = Routes::url( 'more' );
		$account = $this->screen( 'account' );
		self::assertStringContainsString( '<a class="site-pwa-back" href="' . esc_url( Routes::url( 'more' ) ) . '">', $account );

		$more = $this->screen( 'more' );
		self::assertStringNotContainsString( 'site-pwa-back', $more, 'More is in the bar' );
		self::assertStringNotContainsString( '<header', $more );
		self::assertSame( '', Frame::back( 'more' ) );
		self::assertSame( '', Frame::back( 'home' ) );
		self::assertSame( '', Frame::back( 'screen' ) );
		unset( $_SERVER['HTTP_REFERER'] );
	}

	public function test_the_back_arrow_returns_to_the_app_screen_the_person_came_from(): void {
		$from = add_query_arg( 'topic', 'eventos', \SitePwa\App\News::url() );
		$_SERVER['HTTP_REFERER'] = $from;
		self::assertSame( $from, Frame::back( 'post' ), 'News with its category' );

		$_SERVER['HTTP_REFERER'] = home_url( '/app/s/agenda/' );
		self::assertSame( home_url( '/app/s/agenda/' ), Frame::back( 'post' ), 'a screen another plugin registered' );
		unset( $_SERVER['HTTP_REFERER'] );
	}

	public function test_without_an_app_screen_behind_it_the_back_arrow_leads_home(): void {
		$home = Routes::url( 'home' );
		$page = self::factory()->post->create( array( 'post_type' => 'page' ) );
		foreach ( array(
			'none'          => null,
			'another site'  => 'https://other.test/app/',
			'a site page'   => (string) get_permalink( $page ),
			'the login'     => wp_login_url(),
			'not a URL'     => 'http://',
		) as $case => $referer ) {
			if ( null === $referer ) {
				unset( $_SERVER['HTTP_REFERER'] );
			} else {
				$_SERVER['HTTP_REFERER'] = $referer;
			}
			self::assertSame( $home, Frame::back( 'post' ), $case );
			self::assertSame( $home, Frame::back( 'account' ), $case );
		}

		// The page itself (a reload keeps its own address as the referrer).
		$this->go_to( add_query_arg( 'p', 7, Routes::url( 'home' ) ) );
		$_SERVER['HTTP_REFERER'] = add_query_arg( 'p', 7, Routes::url( 'home' ) );
		self::assertSame( $home, Frame::back( 'post' ), 'itself' );
		unset( $_SERVER['HTTP_REFERER'] );
	}

	/**
	 * Preferences is a screen of its own, reached from More: it has a back
	 * arrow, its own title, More lit in the bar, and its own address.
	 */
	public function test_preferences_is_a_screen_reached_from_more(): void {
		self::assertSame( home_url( '/app/preferences/' ), Routes::url( 'preferences' ) );
		self::assertSame( 'more', \SitePwa\App\Navigation::key( 'preferences' ) );
		self::assertNotSame( '', Frame::back( 'preferences' ) );
		self::assertContains( 'preferences', \SitePwa\App\Screens::RESERVED, 'no plugin screen can take its id' );

		$html = $this->screen( 'preferences' );
		self::assertStringContainsString( '<h1 class="site-pwa-title">Preferences</h1>', $html );
		self::assertStringContainsString( '<title>Preferences', $html );
		self::assertStringContainsString( 'data-site-pwa-theme', $html );
	}

	/**
	 * Another plugin can add a section to Preferences; one without a label,
	 * a callable or a slug id, or that draws nothing, is dropped.
	 */
	public function test_plugins_add_sections_to_preferences(): void {
		add_filter(
			'site_pwa_preference_sections',
			static function ( array $sections ): array {
				$sections['messages']  = array(
					'label'  => 'Messages',
					'render' => static function (): void {
						echo '<p class="probe">E-mail toggles</p>';
					},
				);
				$sections['returned']  = array(
					'label'  => 'Returned',
					'render' => static fn(): string => '<p>returned</p>',
				);
				$sections['no-label']  = array( 'render' => static fn(): string => 'x' );
				$sections['no-render'] = array( 'label' => 'Nothing' );
				$sections['empty']     = array(
					'label'  => 'Empty',
					'render' => static fn(): string => '  ',
				);
				$sections['Bad Id']    = array(
					'label'  => 'Bad',
					'render' => static fn(): string => 'x',
				);
				return $sections;
			}
		);

		$user     = wp_get_current_user();
		$sections = Frame::preferenceSections( $user );
		self::assertSame( array( 'messages', 'returned' ), array_column( $sections, 'id' ) );

		$html = $this->screen( 'preferences' );
		self::assertStringContainsString( '<h2 id="site-pwa-pref-messages">Messages</h2>', $html );
		self::assertStringContainsString( '<p class="probe">E-mail toggles</p>', $html );
		self::assertLessThan( strpos( $html, 'probe' ), strpos( $html, 'data-site-pwa-theme' ), 'the app\'s own preferences come first' );
		self::assertStringNotContainsString( 'probe', $this->screen( 'more' ), 'only Preferences draws them' );

		remove_all_filters( 'site_pwa_preference_sections' );
		add_filter( 'site_pwa_preference_sections', '__return_false' );
		self::assertSame( array(), Frame::preferenceSections( $user ) );
		remove_all_filters( 'site_pwa_preference_sections' );
	}

	/**
	 * One Notifications section (#131): a block names the section it belongs
	 * in with `parent`, the app's own or another plugin's, ordered by
	 * `position`; a parent that is not there leaves it a section, and the
	 * old `notifications` id with no parent joins the app's section.
	 */
	public function test_a_block_joins_the_section_it_names(): void {
		$block = static fn( string $text ): callable => static fn(): string => '<p>' . $text . '</p>';
		add_filter(
			'site_pwa_preference_sections',
			static function ( array $sections ) use ( $block ): array {
				$sections['by-email']     = array(
					'label'    => 'By e-mail',
					'parent'   => 'notifications',
					'position' => 20,
					'render'   => $block( 'email-block' ),
				);
				$sections['by-sms']       = array(
					'label'    => 'By SMS',
					'parent'   => 'notifications',
					'position' => 5,
					'render'   => $block( 'sms-block' ),
				);
				$sections['device-check'] = array(
					'label'  => 'Device test',
					'render' => $block( 'device-section' ),
				);
				$sections['camera']       = array(
					'label'  => 'Camera',
					'parent' => 'device-check',
					'render' => $block( 'camera-block' ),
				);
				$sections['orphan']       = array(
					'label'  => 'Orphan',
					'parent' => 'nowhere',
					'render' => $block( 'orphan-section' ),
				);
				return $sections;
			}
		);

		$tree = Frame::preferenceTree( Frame::preferenceSections( wp_get_current_user() ) );
		self::assertSame( array( 'by-sms', 'by-email' ), array_column( $tree['notifications'], 'id' ), 'ordered by position' );
		self::assertSame( array( 'device-check', 'orphan' ), array_map( static fn( array $entry ): string => $entry['section']['id'], $tree['sections'] ), 'an unknown parent keeps its own section' );
		self::assertSame( array( 'camera' ), array_column( $tree['sections'][0]['children'], 'id' ) );

		$html = $this->screen( 'preferences' );
		self::assertSame( 1, substr_count( $html, '<h2 id="site-pwa-pref-notifications">Notifications</h2>' ), 'one Notifications section' );
		self::assertStringContainsString( '<h3 class="site-pwa-pref-block" id="site-pwa-pref-by-email">By e-mail</h3>', $html );
		self::assertLessThan( strpos( $html, 'email-block' ), strpos( $html, 'sms-block' ) );
		self::assertLessThan( strpos( $html, 'device-section' ), strpos( $html, 'email-block' ), 'the blocks sit inside Notifications, before the next section' );
		self::assertLessThan( strpos( $html, 'camera-block' ), strpos( $html, 'device-section' ) );
		self::assertStringNotContainsString( '<h2 id="site-pwa-pref-by-email"', $html );
		remove_all_filters( 'site_pwa_preference_sections' );

		// A consumer written before `parent`: its `notifications` section joins as a block.
		add_filter(
			'site_pwa_preference_sections',
			static function ( array $sections ) use ( $block ): array {
				$sections['notifications'] = array(
					'label'  => 'Notifications',
					'render' => $block( 'legacy-block' ),
				);
				return $sections;
			}
		);
		$html = $this->screen( 'preferences' );
		self::assertSame( 1, substr_count( $html, '<h2 id="site-pwa-pref-notifications">' ) );
		self::assertStringContainsString( 'legacy-block', $html );
		self::assertStringContainsString( '<h3 class="site-pwa-pref-block" id="site-pwa-pref-notifications">Notifications</h3>', $html );
		remove_all_filters( 'site_pwa_preference_sections' );
	}

	public function test_the_account_screen_shows_the_users_own_details_and_the_way_out(): void {
		$html = $this->screen( 'account' );

		self::assertStringContainsString( 'Maria Souza', $html );
		self::assertStringContainsString( 'maria@example.test', $html );
		self::assertStringContainsString( esc_url( get_edit_profile_url( get_current_user_id() ) ), $html );
		self::assertStringContainsString( 'action=logout', $html );
	}

	public function test_the_frame_names_whose_data_the_store_keeps_before_the_device_contract(): void {
		$html  = $this->screen( 'home' );
		$owner = Frame::storeOwner( wp_get_current_user() );

		self::assertMatchesRegularExpression( '#^[0-9a-f]{16}$#', $owner );
		self::assertNotSame( (string) get_current_user_id(), $owner, 'a hash, never the id' );
		$meta = strpos( $html, '<meta name="site-pwa-owner" content="' . $owner . '">' );
		self::assertNotFalse( $meta );
		self::assertLessThan( strpos( $html, 'site-pwa-device-js' ), $meta, 'printed before device.js reads it' );

		$other = self::factory()->user->create();
		self::assertNotSame( $owner, Frame::storeOwner( get_user_by( 'id', $other ) ), 'one owner per account' );
		self::assertSame( '', Frame::storeOwner( new \WP_User( 0 ) ), 'a visitor owns nothing' );
	}

	public function test_every_sign_out_link_clears_what_the_screens_stored(): void {
		foreach ( array( 'more', 'account' ) as $route ) {
			self::assertMatchesRegularExpression( '#href="[^"]*action=logout[^"]*" data-site-pwa-signout>#', $this->screen( $route ), $route );
		}
		self::assertStringContainsString( 'data-site-pwa-lock="signout" data-site-pwa-signout>', $this->screen( 'home' ), 'the lock' );
	}

	public function test_the_frame_prints_wp_head_with_the_manifest_and_wp_footer_with_the_worker_registration(): void {
		$html = $this->screen( 'home' );

		self::assertStringContainsString( '<link rel="manifest" href="' . esc_url( Routes::url( 'manifest' ) ) . '">', $html );
		self::assertStringContainsString( '<meta name="theme-color" content="#1d5e8c" media="(prefers-color-scheme: light)">', $html );
		self::assertStringContainsString( "noindex", $html );
		self::assertMatchesRegularExpression( '#<script data-sw="' . preg_quote( esc_url( Routes::url( 'sw' ) ), '#' ) . '" data-scope="/" data-release="' . preg_quote( ServiceWorker::config()['cache'], '#' ) . '"[^>]*register#', $html );
		self::assertStringContainsString( 'site-pwa-app-css', $html );
	}

	public function test_the_frame_prints_the_loading_bar_and_the_offline_notice_hidden_with_their_script(): void {
		$html = $this->screen( 'news' );

		self::assertStringContainsString( '<div class="site-pwa-progress" data-app-path="/app/" aria-hidden="true" hidden></div>', $html, 'the bar knows the app\'s path (#149)' );
		self::assertStringContainsString( '<p class="site-pwa-offline" role="status" hidden>', $html, 'the notice waits for the browser to say it is offline (#150)' );
		self::assertStringContainsString( '<div class="site-pwa-pull" aria-hidden="true" hidden><svg', $html, 'the pull-to-refresh sign waits for a pull (#144)' );
		self::assertStringContainsString( 'You are offline.', $html );
		self::assertStringContainsString( Icons::svg( 'wifi-off' ), $html, 'Wi-Fi struck through, not the connected one' );
		self::assertStringContainsString( 'assets/js/shell', $html );
		self::assertLessThan( strpos( $html, '<main' ), strpos( $html, 'site-pwa-offline' ), 'the notice sits above the screen, never over the navigation' );
	}

	public function test_the_frame_prints_its_own_title_once_whatever_the_theme_declares(): void {
		remove_theme_support( 'title-tag' );
		$html = $this->screen( 'account' );
		self::assertSame( 1, substr_count( $html, '<title>' ) );
		self::assertStringContainsString( '<title>Account – Escola Viva</title>', $html );

		// Set directly: add_theme_support() refuses `title-tag` after wp_loaded.
		$GLOBALS['_wp_theme_features']['title-tag'] = true;
		self::assertSame( 1, substr_count( $this->screen( 'account' ), '<title>' ) );
		unset( $GLOBALS['_wp_theme_features']['title-tag'] );
	}

	public function test_the_themes_assets_are_taken_out_and_other_plugins_stay(): void {
		set_query_var( Routes::QUERY_VAR, 'home' );
		wp_enqueue_style( 'theme-style', get_stylesheet_directory_uri() . '/style.css', array(), '1' );
		wp_enqueue_script( 'theme-script', get_template_directory_uri() . '/app.js', array(), '1', true );
		wp_enqueue_style( 'other-plugin', plugins_url( 'other/x.css' ), array(), '1' );
		wp_enqueue_style( 'global-styles', false, array(), '1' );

		Frame::isolate();

		self::assertFalse( wp_style_is( 'theme-style', 'enqueued' ) );
		self::assertFalse( wp_script_is( 'theme-script', 'enqueued' ) );
		self::assertFalse( wp_style_is( 'global-styles', 'enqueued' ) );
		self::assertTrue( wp_style_is( 'other-plugin', 'enqueued' ) );
	}

	public function test_outside_the_app_nothing_is_touched(): void {
		wp_enqueue_style( 'theme-style', get_stylesheet_directory_uri() . '/style.css', array(), '1' );

		Frame::isolate();
		Frame::enqueue();
		ob_start();
		Frame::head();

		self::assertSame( '', ob_get_clean() );
		self::assertTrue( wp_style_is( 'theme-style', 'enqueued' ) );
		self::assertFalse( wp_style_is( Frame::HANDLE, 'enqueued' ) );
		self::assertFalse( wp_script_is( Frame::DEVICE_HANDLE, 'enqueued' ) );
		self::assertTrue( Frame::adminBar( true ) );
		self::assertSame( 'Title', Frame::title( 'Title' ) );
		self::assertSame( array(), Frame::robots( array() ) );
		self::assertSame( '<script src="x">', Frame::scriptTag( '<script src="x">', 'other' ) );
	}

	public function test_inside_the_app_there_is_no_admin_bar_and_the_title_names_the_screen(): void {
		set_query_var( Routes::QUERY_VAR, 'account' );

		self::assertFalse( Frame::adminBar( true ) );
		self::assertSame( 'Account – Escola Viva', Frame::title( '' ) );
	}

	public function test_without_screens_the_navigation_is_home_then_more_with_one_current(): void {
		$items = Navigation::items( 'home' );

		self::assertSame( array( 'home', 'more' ), array_column( $items, 'id' ) );
		self::assertSame( array( true, false ), array_column( $items, 'current' ) );
		self::assertSame( 'more', Navigation::key( 'account' ) );
		self::assertSame( '', Navigation::key( 'post' ) );
	}

	public function test_icons_are_a_closed_set_hidden_from_assistive_technology(): void {
		self::assertStringContainsString( 'aria-hidden="true"', Icons::svg( 'home' ) );
		self::assertSame( '', Icons::svg( '<script>' ) );
	}

	public function test_the_login_styles_load_only_while_the_app_is_on(): void {
		Login::enqueue();
		self::assertTrue( wp_style_is( Login::HANDLE, 'enqueued' ) );
		self::assertStringContainsString( '--site-pwa-logo:url(', implode( '', wp_styles()->get_data( Login::HANDLE, 'after' ) ) );

		wp_dequeue_style( Login::HANDLE );
		update_option( Settings::OPTION, array( 'enabled' => false ) );
		Login::enqueue();
		self::assertFalse( wp_style_is( Login::HANDLE, 'enqueued' ) );
	}

	public function test_the_login_body_carries_the_plugins_class_only_while_the_app_is_on(): void {
		self::assertSame( array( 'login', Login::BODY_CLASS ), Login::bodyClass( array( 'login' ) ) );

		update_option( Settings::OPTION, array( 'enabled' => false ) );
		self::assertSame( array( 'login' ), Login::bodyClass( array( 'login' ) ) );
	}

	public function test_the_login_logo_points_back_to_the_app_only_when_reached_from_it(): void {
		self::assertSame( 'https://wordpress.org/', Login::headerUrl( 'https://wordpress.org/' ) );
		self::assertSame( 'Powered by WordPress', Login::headerText( 'Powered by WordPress' ) );

		$_REQUEST['redirect_to'] = Routes::url( 'account' );

		self::assertSame( Routes::url( 'home' ), Login::headerUrl( 'https://wordpress.org/' ) );
		self::assertSame( 'Escola Viva', Login::headerText( 'Powered by WordPress' ) );
	}

	public function test_every_login_rule_applies_only_inside_the_installed_app(): void {
		$css = (string) file_get_contents( dirname( __DIR__, 2 ) . '/assets/css/login.css' );
		$css = (string) preg_replace( '#/\*.*?\*/#s', '', $css );

		self::assertSame( 1, preg_match( '/^\s*@media \(display-mode: standalone\) \{(.*)\}\s*$/s', $css ), 'login.css holds one standalone media block and nothing outside it.' );
	}

	public function test_the_login_from_the_app_names_the_app_moves_the_lost_link_and_says_what_remember_does(): void {
		update_option( 'blogdescription', 'Learn & grow' );
		self::assertSame( 'core', Login::message( 'core' ), 'a login not from the app is left alone' );
		ob_start();
		Login::lostPasswordLink();
		self::assertSame( '', ob_get_clean() );

		$_REQUEST['redirect_to'] = Routes::url( 'home' );

		$message = Login::message( '<p class="message">core</p>' );
		self::assertStringStartsWith( '<div class="site-pwa-login-heading" hidden><p class="site-pwa-login-name">Escola Viva</p><p class="site-pwa-login-tagline">Learn &amp; grow</p></div>', $message );
		self::assertStringEndsWith( '<p class="message">core</p>', $message, 'what another plugin prints there is kept' );

		update_option( 'blogdescription', '' );
		self::assertStringNotContainsString( 'site-pwa-login-tagline', Login::message( '' ) );

		ob_start();
		Login::lostPasswordLink();
		$lost = (string) ob_get_clean();
		self::assertStringContainsString( '<p class="site-pwa-login-lost" hidden><a href="' . esc_url( AppLostPassword::url( Routes::url( 'home' ) ) ) . '">Forgot your password?</a></p>', $lost, 'the app\'s own request for a reset link (#99)' );

		self::assertFalse( has_filter( 'gettext', array( Login::class, 'rememberLabel' ) ), 'outside the login screen nothing is relabelled' );
		Login::relabel();
		self::assertSame( 10, has_filter( 'gettext', array( Login::class, 'rememberLabel' ) ) );
		self::assertSame( 'Keep me signed in on this device', Login::rememberLabel( 'Remember Me', 'Remember Me', 'default' ) );
		self::assertSame( 'Remember Me', Login::rememberLabel( 'Remember Me', 'Remember Me', 'other-plugin' ) );
		self::assertSame( 'Log In', Login::rememberLabel( 'Log In', 'Log In', 'default' ) );

		unset( $_REQUEST['redirect_to'] );
		self::assertSame( 'Remember Me', Login::rememberLabel( 'Remember Me', 'Remember Me', 'default' ) );
	}

	// The login from the app keeps the person signed in for SESSION_DAYS when
	// the box is ticked, ticks it by default, and drops the site visitor's
	// language switcher and privacy link (#72).
	public function test_the_login_from_the_app_keeps_the_person_signed_in_and_drops_the_site_tools(): void {
		$day = DAY_IN_SECONDS;
		self::assertSame( 14 * $day, Login::sessionLength( 14 * $day, 1, true ), 'a login from the site keeps WordPress\'s length' );
		self::assertTrue( Login::languageDropdown( true ) );
		self::assertSame( '<a>Privacy</a>', Login::privacyLink( '<a>Privacy</a>' ) );
		ob_start();
		Login::rememberByDefault();
		self::assertSame( '', ob_get_clean() );

		$_REQUEST['redirect_to'] = Routes::url( 'home' );

		self::assertSame( Login::SESSION_DAYS * $day, Login::sessionLength( 14 * $day, 1, true ) );
		self::assertSame( 2 * $day, Login::sessionLength( 2 * $day, 1, false ), 'without the tick the session ends with the browser\'s' );
		add_filter( 'site_pwa_session_days', static fn(): int => 30 );
		self::assertSame( 30 * $day, Login::sessionLength( 14 * $day, 1, true ) );
		remove_all_filters( 'site_pwa_session_days' );
		self::assertFalse( Login::languageDropdown( true ) );
		self::assertSame( '<a>Privacy</a>', Login::privacyLink( '<a>Privacy</a>' ), 'the site\'s pages keep the link' );
		// The login screen, counted as WordPress counts it, without running
		// its handlers (one sends headers).
		$GLOBALS['wp_actions']['login_init'] = 1;
		self::assertSame( '', Login::privacyLink( '<a>Privacy</a>' ) );
		unset( $GLOBALS['wp_actions']['login_init'] );

		ob_start();
		Login::rememberByDefault();
		self::assertStringContainsString( 'getElementById("rememberme")', (string) ob_get_clean() );
		$_POST['log'] = 'maria';
		ob_start();
		Login::rememberByDefault();
		self::assertSame( '', ob_get_clean(), 'a failed attempt keeps the person\'s own choice' );
		unset( $_POST['log'], $_REQUEST['redirect_to'] );

		foreach ( array( 'login_footer' => 'rememberByDefault', 'login_display_language_dropdown' => 'languageDropdown', 'the_privacy_policy_link' => 'privacyLink', 'auth_cookie_expiration' => 'sessionLength' ) as $hook => $method ) {
			self::assertSame( 10, has_filter( $hook, array( Login::class, $method ) ), $hook );
		}
	}

	public function test_the_dark_theme_this_device_chose_is_applied_in_the_head_before_the_first_paint(): void {
		$html = $this->screen( 'home' );
		$head = substr( $html, 0, (int) strpos( $html, '</head>' ) );
		self::assertStringContainsString( Frame::darkScript(), $head );
		self::assertStringContainsString( "'" . Frame::DARK_KEY . "'", Frame::darkScript(), 'the head script reads the key More writes' );
		self::assertStringContainsString( "'" . Frame::DARK_KEY . "'", (string) file_get_contents( dirname( __DIR__, 2 ) . '/assets/js/more.js' ) );
		self::assertFalse( wp_script_is( Frame::MORE_HANDLE, 'enqueued' ), 'only Preferences loads the choice' );

		$more = $this->screen( 'preferences' );
		self::assertTrue( wp_script_is( Frame::MORE_HANDLE, 'enqueued' ) );
		self::assertStringContainsString( '<fieldset class="site-pwa-theme" data-site-pwa-theme data-site-pwa-theme-default="' . \SitePwa\App\Scheme::current() . '">', $more );
		foreach ( array( 'auto', 'dark', 'light' ) as $choice ) {
			self::assertStringContainsString( '<input type="radio" name="site-pwa-theme" value="' . $choice . '">', $more );
		}
		self::assertStringContainsString( "'" . Frame::SCHEME_KEY . "'", Frame::darkScript(), 'the head script reads the key More writes' );
		self::assertStringContainsString( "'" . Frame::SCHEME_KEY . "'", (string) file_get_contents( dirname( __DIR__, 2 ) . '/assets/js/more.js' ) );
		self::assertStringContainsString( "'" . Frame::DARK_BAR . "'", Frame::darkScript(), 'the head script turns the phone bars dark too' );
	}

	public function test_the_dark_root_classes_come_from_the_filter_and_only_plain_class_names_pass(): void {
		self::assertSame( array(), Frame::darkRootClasses(), 'no plugin is named by default' );
		self::assertStringContainsString( '[].forEach', Frame::darkScript() );

		add_filter(
			'site_pwa_dark_root_classes',
			static fn( array $classes ): array => array_merge( $classes, array( 'ffc-dark-mode', 'ffc-dark-mode', 'x"};alert(1);//', 42, '' ) )
		);
		self::assertSame( array( 'ffc-dark-mode' ), Frame::darkRootClasses() );
		self::assertStringContainsString( '["ffc-dark-mode"].forEach', Frame::darkScript() );

		remove_all_filters( 'site_pwa_dark_root_classes' );
		add_filter( 'site_pwa_dark_root_classes', '__return_false' );
		self::assertSame( array(), Frame::darkRootClasses() );
		remove_all_filters( 'site_pwa_dark_root_classes' );
	}

	public function test_more_opens_with_the_person_their_initials_and_a_line_other_plugins_supply(): void {
		$more = $this->screen( 'more' );
		self::assertStringContainsString( '<span class="site-pwa-avatar" aria-hidden="true">MS</span>', $more );
		self::assertStringContainsString( '<strong>Maria Souza</strong>', $more );
		self::assertStringNotContainsString( 'site-pwa-profile-text"><strong>Maria Souza</strong>' . "\n\t\t\t\t<span>", $more );

		add_filter( 'site_pwa_profile_line', static fn( string $line, \WP_User $user ): string => '<i>RF</i> ***.**1-0 · ' . $user->first_name, 10, 2 );
		self::assertStringContainsString( '<span>RF ***.**1-0 · Maria</span>', $this->screen( 'more' ) );

		self::assertSame( 'MS', Frame::initials( 'maria da silva souza' ) );
		self::assertSame( 'Á', Frame::initials( '  ágata ' ) );
		self::assertSame( 'ÉO', Frame::initials( 'élio otávio' ) );
		self::assertSame( '', Frame::initials( '   ' ) );

		$login = self::factory()->user->create( array( 'user_login' => 'jlima', 'display_name' => '' ) );
		self::assertSame( 'jlima', Frame::profile( new \WP_User( $login ) )['name'], 'a user with no display name shows their login' );
	}

	public function test_the_text_size_this_device_chose_is_applied_in_the_head_before_the_first_paint(): void {
		$html = $this->screen( 'home' );
		$head = substr( $html, 0, (int) strpos( $html, '</head>' ) );
		self::assertStringContainsString( Frame::textScript(), $head );
		self::assertStringContainsString( "'" . Frame::TEXT_KEY . "'", Frame::textScript(), 'the head script reads the key Preferences writes' );
		self::assertStringContainsString( '["115","130","150"]', Frame::textScript(), 'only the offered sizes, 100 being no class at all' );
		$more = (string) file_get_contents( dirname( __DIR__, 2 ) . '/assets/js/more.js' );
		self::assertStringContainsString( "'" . Frame::TEXT_KEY . "'", $more );
		self::assertStringContainsString( "'" . Frame::READ_ALOUD_KEY . "'", $more );
		self::assertStringContainsString( "'" . Frame::READ_ALOUD_KEY . "'", (string) file_get_contents( dirname( __DIR__, 2 ) . '/assets/js/read-aloud.js' ) );

		$css = (string) file_get_contents( dirname( __DIR__, 2 ) . '/assets/css/app.css' );
		foreach ( array_diff( Frame::TEXT_SIZES, array( '100' ) ) as $size ) {
			self::assertStringContainsString( ":root.site-pwa-text-{$size} {\n\tfont-size: {$size}%;", $css );
		}
		self::assertSame( 0, preg_match_all( '/font-size:\s*\d+px;/', preg_replace( '/\.site-pwa-segmented \.site-pwa-text-step-\d+ \{[^}]*\}/', '', $css ) ), 'every other size is max(px, rem), so it grows with the root' );
	}

	public function test_preferences_offers_the_text_size_and_the_read_aloud_switch_off(): void {
		$html = $this->screen( 'preferences' );
		self::assertStringContainsString( '<h2 id="site-pwa-pref-reading">Reading</h2>', $html );
		self::assertStringContainsString( 'data-site-pwa-text-size', $html );
		foreach ( Frame::TEXT_SIZES as $size ) {
			self::assertStringContainsString( '<input type="radio" name="site-pwa-text-size" value="' . $size . '"', $html );
		}
		self::assertStringContainsString( '<input type="checkbox" role="switch" data-site-pwa-read-aloud-switch>', $html, 'unchecked in the markup: more.js ticks it only from this device' );
		self::assertLessThan( strpos( $html, 'site-pwa-pref-reading' ), strpos( $html, 'data-site-pwa-theme' ), 'Reading comes after Appearance' );
		self::assertTrue( wp_script_is( Frame::MORE_HANDLE, 'enqueued' ) );
	}

	public function test_the_frame_prints_the_camera_dialog_hidden_with_its_decoder(): void {
		$html = $this->screen( 'home' );
		// SitePwa.scan() opens it (#231). The page names no script: device.js
		// builds the decoder's address from its own, so no text in the
		// document can choose what it loads.
		self::assertStringContainsString( '<div class="site-pwa-scanner" role="dialog" aria-modal="true" aria-labelledby="site-pwa-scanner-title" data-site-pwa-scanner data-hint="', $html );
		self::assertStringNotContainsString( 'data-decoder', $html );
		self::assertStringContainsString( "var JSQR = 'libs/js/jsqr-" . Frame::JSQR_VERSION . ".min.js';", (string) file_get_contents( dirname( __DIR__, 2 ) . '/assets/js/device.js' ), 'device.js loads the file the constant names' );
		self::assertMatchesRegularExpression( '/<div class="site-pwa-scanner" role="dialog" aria-modal="true" aria-labelledby="site-pwa-scanner-title" [^>]*\bhidden>/', $html );
		self::assertStringContainsString( '<video class="site-pwa-scanner-video" playsinline muted></video>', $html );
		self::assertStringEndsWith( '/libs/js/jsqr-' . Frame::JSQR_VERSION . '.min.js', Frame::decoderUrl() );
	}

	public function test_preferences_prints_the_vibration_switch_hidden_and_on(): void {
		$html = $this->screen( 'preferences' );
		// more.js shows the section only where the phone can vibrate (#229).
		self::assertStringContainsString( '<section class="site-pwa-section" aria-labelledby="site-pwa-pref-device" data-site-pwa-device-prefs hidden>', $html );
		self::assertStringContainsString( '<input type="checkbox" role="switch" data-site-pwa-vibrate-switch checked>', $html, 'on in the markup: vibration is on until this device turns it off' );
		self::assertLessThan( strpos( $html, 'site-pwa-pref-device' ), strpos( $html, 'site-pwa-pref-reading' ), 'Permissions comes after Reading' );
		$device = (string) file_get_contents( dirname( __DIR__, 2 ) . '/assets/js/device.js' );
		$more   = (string) file_get_contents( dirname( __DIR__, 2 ) . '/assets/js/more.js' );
		self::assertStringContainsString( "VIBRATE_KEY = 'site-pwa-vibrate'", $device );
		self::assertStringContainsString( "VIBRATE_KEY = 'site-pwa-vibrate'", $more, 'the switch and the helper read the same key' );
	}

	public function test_preferences_name_this_device_once_and_keep_the_screens_switch_in_notifications(): void {
		$html = $this->screen( 'preferences' );
		// #299: the section is Permissions, and no heading is named after this device.
		self::assertStringContainsString( '<h2 id="site-pwa-pref-device">Permissions</h2>', $html );
		self::assertStringContainsString( '<p class="site-pwa-section-note">On this device only. While a switch is off, the screens that ask are told no.</p>', $html );
		self::assertStringNotContainsString( '>This device<', $html );
		self::assertStringNotContainsString( '>On this device<', $html );
		self::assertSame( 1, substr_count( $html, 'On this device only. Lets' ), 'only the screens switch repeats the note, being outside Permissions' );

		// The screens switch sits in Notifications, in a group more.js shows.
		$section = (int) strpos( $html, 'id="site-pwa-pref-notifications"' );
		$group   = (int) strpos( $html, '<div data-site-pwa-device-prefs hidden>' );
		$notify  = (int) strpos( $html, 'data-site-pwa-notify-switch' );
		self::assertGreaterThan( 0, $section );
		self::assertGreaterThan( $section, $group );
		self::assertGreaterThan( $group, $notify );
		self::assertLessThan( $section, (int) strpos( $html, 'data-site-pwa-locate-switch' ), 'the permissions come before Notifications' );
		// With no push and no plugin block, the section holds only the switch, so it waits for more.js too.
		self::assertMatchesRegularExpression( '/<section class="site-pwa-section" aria-labelledby="site-pwa-pref-notifications" data-site-pwa-device-prefs hidden>/', $html );
	}

	public function test_preferences_prints_the_location_switch_hidden_and_on(): void {
		$html = $this->screen( 'preferences' );
		// more.js shows each switch only where the phone can do it (#233).
		self::assertMatchesRegularExpression( '/<label class="site-pwa-switch" hidden>\s*<span>\s*<strong>Location<\/strong>/', $html );
		self::assertStringContainsString( '<input type="checkbox" role="switch" data-site-pwa-locate-switch checked>', $html, 'on in the markup: location is allowed until this device turns it off' );
		$device = (string) file_get_contents( dirname( __DIR__, 2 ) . '/assets/js/device.js' );
		$more   = (string) file_get_contents( dirname( __DIR__, 2 ) . '/assets/js/more.js' );
		self::assertStringContainsString( "LOCATE_KEY = 'site-pwa-locate'", $device );
		self::assertStringContainsString( "LOCATE_KEY = 'site-pwa-locate'", $more, 'the switch and the helper read the same key' );
	}

	public function test_preferences_prints_the_motion_sensors_switch_hidden_and_on(): void {
		$html = $this->screen( 'preferences' );
		// more.js shows it only where the browser has motion events (#235).
		self::assertMatchesRegularExpression( '/<label class="site-pwa-switch" hidden>\s*<span>\s*<strong>Motion sensors<\/strong>/', $html );
		self::assertStringContainsString( '<input type="checkbox" role="switch" data-site-pwa-motion-switch checked>', $html, 'on in the markup: the sensors are allowed until this device turns them off' );
		$device = (string) file_get_contents( dirname( __DIR__, 2 ) . '/assets/js/device.js' );
		$more   = (string) file_get_contents( dirname( __DIR__, 2 ) . '/assets/js/more.js' );
		self::assertStringContainsString( "MOTION_KEY = 'site-pwa-motion'", $device );
		self::assertStringContainsString( "MOTION_KEY = 'site-pwa-motion'", $more, 'the switch and the helper read the same key' );
	}

	public function test_preferences_prints_the_microphone_level_switch_hidden_and_on(): void {
		$html = $this->screen( 'preferences' );
		// more.js shows it only where the phone has a microphone and Web Audio (#237).
		self::assertMatchesRegularExpression( '/<label class="site-pwa-switch" hidden>\s*<span>\s*<strong>Microphone level<\/strong>/', $html );
		self::assertStringContainsString( '<input type="checkbox" role="switch" data-site-pwa-microphone-switch checked>', $html, 'on in the markup: the level is allowed until this device turns it off' );
		$device = (string) file_get_contents( dirname( __DIR__, 2 ) . '/assets/js/device.js' );
		$more   = (string) file_get_contents( dirname( __DIR__, 2 ) . '/assets/js/more.js' );
		self::assertStringContainsString( "AUDIO_KEY = 'site-pwa-microphone'", $device );
		self::assertStringContainsString( "AUDIO_KEY = 'site-pwa-microphone'", $more, 'the switch and the helper read the same key' );
	}

	public function test_the_frame_prints_the_location_explanation_hidden_and_its_notices(): void {
		$html = $this->screen( 'home' );
		// SitePwa.locate() shows it before the browser asks (#233).
		self::assertMatchesRegularExpression( '/<div class="site-pwa-ask" role="dialog" aria-modal="true" [^>]*data-site-pwa-locate data-reason="[^"]+" hidden>/', $html );
		self::assertStringContainsString( '<p id="site-pwa-locate-reason" data-locate-reason></p>', $html, 'the reason is filled as text by device.js' );
		self::assertStringContainsString( 'data-locate-continue', $html );
		self::assertStringContainsString( 'data-locate-cancel', $html );
		foreach ( array( 'data-locate-denied', 'data-locate-off', 'data-locate-failed', 'data-file-kind' ) as $notice ) {
			self::assertMatchesRegularExpression( '/data-site-pwa-toast [^>]*' . $notice . '="[^"]+"/', $html, $notice );
		}
		// SitePwa.pickFile() puts the limit in place of %s (#239).
		self::assertMatchesRegularExpression( '/data-site-pwa-toast [^>]*data-file-size="[^"]*%s[^"]*"/', $html );
	}

	public function test_the_contrast_this_device_chose_is_applied_in_the_head_before_the_first_paint(): void {
		$html = $this->screen( 'home' );
		$head = substr( $html, 0, (int) strpos( $html, '</head>' ) );
		self::assertStringContainsString( Frame::contrastScript(), $head );
		self::assertStringContainsString( "'" . Frame::CONTRAST_KEY . "'", Frame::contrastScript(), 'the head script reads the key Preferences writes' );
		self::assertStringContainsString( '(prefers-contrast: more)', Frame::contrastScript(), 'Automatic follows the phone' );
		self::assertStringContainsString( "'" . Frame::CONTRAST_KEY . "'", (string) file_get_contents( dirname( __DIR__, 2 ) . '/assets/js/more.js' ) );
		self::assertStringContainsString( 'html.' . Frame::CONTRAST_CLASS . '[data-site-pwa-scheme="light"]', (string) file_get_contents( dirname( __DIR__, 2 ) . '/assets/css/app.css' ) );
	}

	/**
	 * The pages outside the frame follow the same device choices (#170): the
	 * offline and site-down pages are where a person lands when something
	 * already went wrong, so they must read as the app does.
	 */
	public function test_the_pages_outside_the_frame_apply_the_device_choices_and_take_the_palettes(): void {
		update_option( Settings::OPTION, array( 'access' => 'everyone' ) );
		$css = (string) file_get_contents( dirname( __DIR__, 2 ) . '/assets/css/app.css' );
		$extra = array( 'sign_in' => wp_login_url() );
		foreach ( array( 'offline', 'unavailable', 'install', 'invited' ) as $page ) {
			$html = Pages::render( $page, $extra );
			$head = substr( $html, 0, (int) strpos( $html, '</head>' ) );
			foreach ( array( Frame::darkScript(), Frame::textScript(), Frame::contrastScript() ) as $script ) {
				self::assertStringContainsString( $script, $head, "{$page} applies the device's choices before the first paint" );
			}
			self::assertLessThan( strpos( $head, Frame::darkScript() ), strpos( $head, 'name="theme-color"' ), "{$page}: the bar colour tags exist when the dark script rewrites them" );
		}
		// The sign-in pages are rendered by private methods with their own
		// values; they share the head above, and their body takes the palettes.
		foreach ( array( 'offline', 'unavailable', 'install', 'login', 'lost-password', 'invited' ) as $page ) {
			$html = (string) file_get_contents( dirname( __DIR__, 2 ) . "/templates/{$page}.php" );
			self::assertStringContainsString( "require __DIR__ . '/head.php';", $html, "{$page} shares the head" );
			self::assertSame( 1, preg_match( '/<body class="([a-z-]+) /', $html, $body ), "{$page} names its document class first" );
			foreach ( array( 'dark', 'light' ) as $scheme ) {
				$selector = 'html.' . Frame::CONTRAST_CLASS . '[data-site-pwa-scheme="' . $scheme . '"] .' . $body[1];
				self::assertMatchesRegularExpression( '/' . preg_quote( $selector, '/' ) . '[,{ ]/', $css, "{$page} takes the {$scheme} high-contrast palette" );
			}
			self::assertMatchesRegularExpression( '/' . preg_quote( '[data-site-pwa-scheme="dark"] .' . $body[1], '/' ) . '[,{ ]/', $css, "{$page} takes the dark theme this device chose" );
		}
	}

	public function test_the_contrast_root_classes_start_with_the_apps_own_and_take_plain_names_from_the_filter(): void {
		self::assertSame( array( Frame::CONTRAST_CLASS ), Frame::contrastRootClasses(), 'no plugin is named by default' );
		add_filter(
			'site_pwa_contrast_root_classes',
			static fn(): array => array( 'ffc-high-contrast', 'bad class', 42, 'ffc-high-contrast', Frame::CONTRAST_CLASS )
		);
		self::assertSame( array( Frame::CONTRAST_CLASS, 'ffc-high-contrast' ), Frame::contrastRootClasses() );
		self::assertStringContainsString( '["' . Frame::CONTRAST_CLASS . '","ffc-high-contrast"]', Frame::contrastScript() );
		remove_all_filters( 'site_pwa_contrast_root_classes' );
		add_filter( 'site_pwa_contrast_root_classes', '__return_false' );
		self::assertSame( array( Frame::CONTRAST_CLASS ), Frame::contrastRootClasses() );
		remove_all_filters( 'site_pwa_contrast_root_classes' );
	}

	public function test_preferences_offers_the_contrast_with_the_root_classes(): void {
		$html = $this->screen( 'preferences' );
		self::assertStringContainsString( 'data-site-pwa-contrast="' . esc_attr( (string) wp_json_encode( Frame::contrastRootClasses() ) ) . '"', $html );
		foreach ( array( 'auto', 'high', 'normal' ) as $value ) {
			self::assertStringContainsString( '<input type="radio" name="site-pwa-contrast" value="' . $value . '"', $html );
		}
		self::assertLessThan( strpos( $html, 'data-site-pwa-contrast' ), strpos( $html, 'data-site-pwa-text-size' ), 'Contrast comes after the text size' );
	}

	public function test_only_a_post_offers_read_aloud_among_the_apps_own_screens(): void {
		foreach ( array( 'home', 'more', 'preferences', 'news', 'notifications', 'account' ) as $route ) {
			self::assertFalse( Frame::readsAloud( $route, null ), $route );
			self::assertStringNotContainsString( 'data-site-pwa-listen', $this->screen( $route ), $route );
		}
		self::assertFalse( wp_script_is( Frame::READ_ALOUD_HANDLE, 'enqueued' ) );
		self::assertTrue( Frame::readsAloud( 'post', null ) );
	}
}
