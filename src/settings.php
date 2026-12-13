<?php
/**
 * The plugin's settings, stored in one option.
 *
 * @package SitePwa
 */

declare(strict_types=1);

namespace SitePwa;

/**
 * Reads, defaults and sanitizes the `site_pwa_settings` option.
 *
 * The app is off until an administrator turns it on: a site that installs the
 * plugin gets no manifest and no service worker by surprise. "On" is either
 * for the testers only or for everyone (`access`, #105).
 *
 * @phpstan-type SettingsShape array{enabled: bool, access: string, testers: list<int>, invites: bool, replace_confirmed: bool, name: string, short_name: string, theme_color: string, background_color: string, identity_source: string, color_scheme: string, icon_source: string, icon_id: int, icon_maskable: bool, icon_ground: string, icon_scale: int, site_banner: bool, site_banner_guests: bool, banner_text: string, install_text: string, news_categories: list<int>, news_tags: list<int>, news_home_count: int, news_per_page: int, news_sticky_first: bool, news_show_date: bool, news_show_category: bool, muted_plugins: list<string>, lean: bool, app_plugins: list<string>, push: bool, app_pages: array<int, bool>, nav_center: string, keep_app_sessions: bool, push_news_categories: list<int>, notices_per_day: int, quiet_hours: bool, quiet_start: string, quiet_end: string, analytics: bool, analytics_id: string, analytics_default: bool, description: string, screenshots: list<int>}
 */
final class Settings {

	/**
	 * Option key. Deleted by uninstall.php.
	 */
	public const OPTION = 'site_pwa_settings';

	/**
	 * News on the home screen: the default and the range (#101). Zero hides
	 * the home screen's news section.
	 */
	public const NEWS_HOME_COUNT = 3;
	public const NEWS_HOME_MAX   = 10;

	/**
	 * News per page on the News screen: the default and the range (#101).
	 */
	public const NEWS_PER_PAGE     = 10;
	public const NEWS_PER_PAGE_MIN = 5;
	public const NEWS_PER_PAGE_MAX = 30;

	/**
	 * Notices sent by hand per day (#146): the default and the range.
	 */
	public const NOTICES_PER_DAY     = 3;
	public const NOTICES_PER_DAY_MIN = 1;
	public const NOTICES_PER_DAY_MAX = 20;

	/**
	 * The longest short name the manifest carries; home screens truncate
	 * beyond about twelve characters.
	 */
	public const SHORT_NAME_MAX = 12;

	/**
	 * The longest sentence the site banner carries beside the name.
	 */
	public const BANNER_TEXT_MAX = 40;

	/**
	 * The longest sentence under the name on the install page.
	 */
	public const INSTALL_TEXT_MAX = 120;

	/**
	 * The longest app description the install dialog shows (#308).
	 */
	public const DESCRIPTION_MAX = 300;

	/**
	 * The most screenshots the install dialog's carousel shows (#308).
	 */
	public const SCREENSHOTS_MAX = 8;

	/**
	 * The defaults, the site's name included.
	 *
	 * @return SettingsShape
	 */
	public static function defaults(): array {
		$name = wp_strip_all_tags( (string) get_bloginfo( 'name' ) );
		return array(
			'enabled'              => false,
			'access'               => App\Access::OFF,
			'testers'              => array(),
			'invites'              => false,
			'replace_confirmed'    => false,
			'name'                 => $name,
			'short_name'           => self::shorten( $name ),
			'theme_color'          => '#1d5e8c',
			'background_color'     => '#ffffff',
			'identity_source'      => App\Identity::OWN,
			'color_scheme'         => App\Scheme::FFC,
			'icon_source'          => App\AppIcon::SITE,
			'icon_id'              => 0,
			'icon_maskable'        => false,
			'icon_ground'          => '',
			'icon_scale'           => App\IconGround::SCALE_DEFAULT,
			'site_banner'          => true,
			'site_banner_guests'   => true,
			'banner_text'          => '',
			'install_text'         => '',
			'news_categories'      => array(),
			'news_tags'            => array(),
			'news_home_count'      => self::NEWS_HOME_COUNT,
			'news_per_page'        => self::NEWS_PER_PAGE,
			'news_sticky_first'    => true,
			'news_show_date'       => true,
			'news_show_category'   => true,
			'muted_plugins'        => array(),
			'lean'                 => true,
			'app_plugins'          => array(),
			'push'                 => false,
			'app_pages'            => array(),
			'nav_center'           => App\Screens::CENTER_AUTO,
			'keep_app_sessions'    => false,
			'push_news_categories' => array(),
			'notices_per_day'      => self::NOTICES_PER_DAY,
			'quiet_hours'          => true,
			'quiet_start'          => Push\Quiet::START,
			'quiet_end'            => Push\Quiet::END,
			'analytics'            => false,
			'analytics_id'         => '',
			'analytics_default'    => false,
			'description'          => '',
			'screenshots'          => array(),
		);
	}

	/**
	 * The stored settings over the defaults, every value in its type.
	 *
	 * @return SettingsShape
	 */
	public static function get(): array {
		$stored = get_option( self::OPTION, array() );
		return self::sanitize( is_array( $stored ) ? $stored : array() );
	}

	/**
	 * Whether the app is on: turned on, and either no known plugin competes
	 * for the root service worker or the administrator confirmed replacing it.
	 */
	public static function enabled(): bool {
		$settings = self::get();
		return $settings['enabled'] && ( $settings['replace_confirmed'] || array() === App\Conflicts::active() );
	}

	/**
	 * Clean a submitted or stored value; anything missing or invalid takes
	 * its default, so a cleared field never stores an empty name or colour.
	 *
	 * @param mixed $input Raw value.
	 * @return SettingsShape
	 */
	public static function sanitize( $input ): array {
		$input    = is_array( $input ) ? $input : array();
		$defaults = self::defaults();

		$name       = sanitize_text_field( (string) ( $input['name'] ?? '' ) );
		$name       = '' === $name ? $defaults['name'] : $name;
		$short_name = sanitize_text_field( (string) ( $input['short_name'] ?? '' ) );
		$short_name = '' === $short_name ? self::shorten( $name ) : self::shorten( $short_name );

		$access = self::access( $input );

		return array(
			// Derived from `access`, kept for every reader that asks whether
			// the app runs at all (#105).
			'enabled'              => App\Access::OFF !== $access,
			'access'               => $access,
			'testers'              => self::ids( $input['testers'] ?? array() ),
			'invites'              => array_key_exists( 'invites', $input ) ? ! empty( $input['invites'] ) : $defaults['invites'],
			'replace_confirmed'    => ! empty( $input['replace_confirmed'] ),
			'name'                 => $name,
			'short_name'           => $short_name,
			'theme_color'          => self::color( $input['theme_color'] ?? '', $defaults['theme_color'] ),
			'background_color'     => self::color( $input['background_color'] ?? '', $defaults['background_color'] ),
			'identity_source'      => self::source( $input['identity_source'] ?? '' ),
			'color_scheme'         => self::scheme( $input['color_scheme'] ?? '' ),
			'icon_source'          => in_array( $input['icon_source'] ?? null, App\AppIcon::SOURCES, true ) ? (string) $input['icon_source'] : $defaults['icon_source'],
			'icon_id'              => is_numeric( $input['icon_id'] ?? null ) ? max( 0, (int) $input['icon_id'] ) : 0,
			'icon_maskable'        => array_key_exists( 'icon_maskable', $input ) ? ! empty( $input['icon_maskable'] ) : $defaults['icon_maskable'],
			'icon_ground'          => self::ground( $input ),
			'icon_scale'           => self::scale( $input['icon_scale'] ?? null ),
			// Absent means "never saved", so the default holds; the form posts
			// a hidden 0 before the checkbox, so unticking it is a real false.
			'site_banner'          => array_key_exists( 'site_banner', $input ) ? ! empty( $input['site_banner'] ) : $defaults['site_banner'],
			'site_banner_guests'   => array_key_exists( 'site_banner_guests', $input ) ? ! empty( $input['site_banner_guests'] ) : $defaults['site_banner_guests'],
			// Empty keeps the translated default, read through bannerText()
			// and installText(), so a site in another language gets its own.
			'banner_text'          => self::sentence( $input['banner_text'] ?? '', self::BANNER_TEXT_MAX ),
			'install_text'         => self::sentence( $input['install_text'] ?? '', self::INSTALL_TEXT_MAX ),
			// The order of the ids is the order of the News screen's chips (#101).
			'news_categories'      => self::ids( $input['news_categories'] ?? array() ),
			'news_tags'            => self::ids( $input['news_tags'] ?? array() ),
			// A cleared number field posts '', which keeps the default rather
			// than becoming 0 (#101).
			'news_home_count'      => self::count( $input['news_home_count'] ?? null, self::NEWS_HOME_COUNT, 0, self::NEWS_HOME_MAX ),
			'news_per_page'        => self::count( $input['news_per_page'] ?? null, self::NEWS_PER_PAGE, self::NEWS_PER_PAGE_MIN, self::NEWS_PER_PAGE_MAX ),
			'news_sticky_first'    => array_key_exists( 'news_sticky_first', $input ) ? ! empty( $input['news_sticky_first'] ) : $defaults['news_sticky_first'],
			'news_show_date'       => array_key_exists( 'news_show_date', $input ) ? ! empty( $input['news_show_date'] ) : $defaults['news_show_date'],
			'news_show_category'   => array_key_exists( 'news_show_category', $input ) ? ! empty( $input['news_show_category'] ) : $defaults['news_show_category'],
			// Plugin directories, kept only while the plugin is active and
			// may be muted (#114); the check is App\Mute::sanitize().
			'muted_plugins'        => App\Mute::sanitize( $input['muted_plugins'] ?? array() ),
			// On unless turned off (#192): app screens load only the plugins
			// the app needs. The form posts a hidden 0 before the switch.
			'lean'                 => array_key_exists( 'lean', $input ) ? ! empty( $input['lean'] ) : $defaults['lean'],
			// Plugins an administrator loads in the app on top of the ones
			// that integrate with it (#192); the same shape as muted_plugins.
			'app_plugins'          => App\Mute::sanitize( $input['app_plugins'] ?? array() ),
			// Off until an administrator turns it on (#117).
			'push'                 => array_key_exists( 'push', $input ) ? ! empty( $input['push'] ) : $defaults['push'],
			'app_pages'            => self::pages( $input['app_pages'] ?? array() ),
			// A screen that is gone is kept: Screens::split() falls back at
			// draw time, so a plugin switched off and on keeps its place (#135).
			'nav_center'           => self::center( $input['nav_center'] ?? null ),
			// Off until an administrator turns it on (#138): it skips another
			// plugin's security rule for app sessions.
			'keep_app_sessions'    => array_key_exists( 'keep_app_sessions', $input ) ? ! empty( $input['keep_app_sessions'] ) : $defaults['keep_app_sessions'],
			// Empty sends nothing (#140).
			'push_news_categories' => self::ids( $input['push_news_categories'] ?? array() ),
			'notices_per_day'      => self::count( $input['notices_per_day'] ?? null, $defaults['notices_per_day'], self::NOTICES_PER_DAY_MIN, self::NOTICES_PER_DAY_MAX ),
			'quiet_hours'          => array_key_exists( 'quiet_hours', $input ) ? ! empty( $input['quiet_hours'] ) : $defaults['quiet_hours'],
			'quiet_start'          => self::time( $input['quiet_start'] ?? null, $defaults['quiet_start'] ),
			'quiet_end'            => self::time( $input['quiet_end'] ?? null, $defaults['quiet_end'] ),
			// Off until an administrator turns it on (#216); the ID is kept
			// only in GA4's shape, so it can be printed into an attribute.
			'analytics'            => array_key_exists( 'analytics', $input ) ? ! empty( $input['analytics'] ) : $defaults['analytics'],
			'analytics_id'         => App\Analytics::id( $input['analytics_id'] ?? '' ),
			// What a device that never chose does (#216): off unless the
			// administrator decides otherwise.
			'analytics_default'    => array_key_exists( 'analytics_default', $input ) ? ! empty( $input['analytics_default'] ) : $defaults['analytics_default'],
			// Empty falls back to the site's tagline, read through
			// App\Manifest::description() (#308).
			'description'          => self::sentence( $input['description'] ?? '', self::DESCRIPTION_MAX ),
			// Media Library images in the order the carousel shows them; one
			// that is gone or unfit is left out when the manifest is built.
			'screenshots'          => array_slice( self::ids( $input['screenshots'] ?? array() ), 0, self::SCREENSHOTS_MAX ),
		);
	}

	/**
	 * The bar's centre (#135): one of the fixed choices, or `screen:` and a
	 * well-formed screen id; anything else is Automatic.
	 *
	 * @param mixed $value Raw value.
	 */
	private static function center( $value ): string {
		if ( ! is_string( $value ) ) {
			return App\Screens::CENTER_AUTO;
		}
		if ( in_array( $value, array( App\Screens::CENTER_AUTO, App\Screens::CENTER_NONE, App\Screens::CENTER_HOME ), true ) ) {
			return $value;
		}
		$id = substr( $value, strlen( App\Screens::CENTER_SCREEN ) );
		return str_starts_with( $value, App\Screens::CENTER_SCREEN ) && 1 === preg_match( App\Screens::ID_PATTERN, $id ) ? $value : App\Screens::CENTER_AUTO;
	}

	/**
	 * Who may use the app (#105). A setting saved before `access` existed
	 * carries `enabled` alone, which reads as off or everyone, so no install
	 * changes on update.
	 *
	 * @param array<mixed> $input Raw settings.
	 */
	private static function access( array $input ): string {
		$access = $input['access'] ?? null;
		if ( is_string( $access ) && in_array( $access, App\Access::MODES, true ) ) {
			return $access;
		}
		return empty( $input['enabled'] ) ? App\Access::OFF : App\Access::EVERYONE;
	}

	/**
	 * The sentence beside the name on the site banner.
	 */
	public static function bannerText(): string {
		$text = self::get()['banner_text'];
		return '' === $text ? __( 'Faster in the app.', 'site-pwa' ) : $text;
	}

	/**
	 * The sentence under the name on the install page.
	 */
	public static function installText(): string {
		$text = self::get()['install_text'];
		return '' === $text ? __( 'Open it faster, straight from your home screen.', 'site-pwa' ) : $text;
	}

	/**
	 * One line of plain text, cut to a length in characters.
	 *
	 * @param mixed $value Raw value.
	 * @param int   $max   Longest length kept.
	 */
	private static function sentence( $value, int $max ): string {
		$text = sanitize_text_field( is_string( $value ) ? $value : '' );
		return mb_substr( $text, 0, $max );
	}

	/**
	 * The icon's ground (#164): '' when off. The form posts `icon_ground_on`
	 * (a hidden 0 before the checkbox) beside the colour; a write of the
	 * stored shape carries `icon_ground` alone, which is kept as it is.
	 *
	 * @param array<mixed> $input Raw settings.
	 */
	private static function ground( array $input ): string {
		if ( array_key_exists( 'icon_ground_on', $input ) && empty( $input['icon_ground_on'] ) ) {
			return '';
		}
		if ( ! empty( $input['icon_ground_on'] ) ) {
			return self::color( $input['icon_ground'] ?? '', '#ffffff' );
		}
		return self::color( $input['icon_ground'] ?? '', '' );
	}

	/**
	 * The drawing's share of the maskable icon, in percent (#200): clamped
	 * to the range the setting offers, the default when absent or not a
	 * number.
	 *
	 * @param mixed $value Raw value.
	 */
	private static function scale( $value ): int {
		if ( ! is_numeric( $value ) ) {
			return App\IconGround::SCALE_DEFAULT;
		}
		return max( App\IconGround::SCALE_MIN, min( App\IconGround::SCALE_MAX, (int) round( (float) $value ) ) );
	}

	/**
	 * A `#rrggbb` colour, or the fallback.
	 *
	 * @param mixed  $value    Raw value.
	 * @param string $fallback Default colour.
	 */
	private static function color( $value, string $fallback ): string {
		$color = sanitize_hex_color( is_string( $value ) ? $value : '' );
		return is_string( $color ) && '' !== $color ? strtolower( $color ) : $fallback;
	}

	/**
	 * Positive integer ids, unique, in their order. An empty list of news
	 * categories means every category.
	 *
	 * @param mixed $value Raw value.
	 * @return list<int>
	 */
	private static function ids( $value ): array {
		if ( ! is_array( $value ) ) {
			return array();
		}
		$ids = array();
		foreach ( $value as $id ) {
			// A negative or non-numeric entry is dropped, not turned positive.
			if ( is_numeric( $id ) && (int) $id > 0 ) {
				$ids[] = (int) $id;
			}
		}
		return array_values( array_unique( $ids ) );
	}

	/**
	 * A whole number within a range; anything that is not a number, an empty
	 * field included, keeps the default.
	 *
	 * @param mixed $value    Raw value.
	 * @param int   $fallback When the value is not a number.
	 * @param int   $min      Lowest accepted.
	 * @param int   $max      Highest accepted.
	 */
	private static function count( $value, int $fallback, int $min, int $max ): int {
		if ( ! is_numeric( $value ) ) {
			return $fallback;
		}
		return max( $min, min( $max, (int) $value ) );
	}

	/**
	 * A time of day as `HH:MM`, or the fallback.
	 *
	 * @param mixed  $value    Raw value.
	 * @param string $fallback When the value is not a time.
	 */
	private static function time( $value, string $fallback ): string {
		return is_string( $value ) && 1 === preg_match( '/^(?:[01]\d|2[0-3]):[0-5]\d$/', $value ) ? $value : $fallback;
	}

	/**
	 * The pages chosen for the app: page id => whether it opens on the site.
	 *
	 * Stored as `id => bool`; the settings form posts `id => [show, site]`,
	 * where a page without `show` is left out.
	 *
	 * @param mixed $value Raw value.
	 * @return array<int, bool>
	 */
	private static function pages( $value ): array {
		if ( ! is_array( $value ) ) {
			return array();
		}
		$pages = array();
		foreach ( $value as $id => $choice ) {
			if ( ! is_numeric( $id ) || (int) $id <= 0 ) {
				continue;
			}
			$id = (int) $id;
			if ( is_array( $choice ) ) {
				if ( ! empty( $choice['show'] ) ) {
					$pages[ $id ] = ! empty( $choice['site'] );
				}
				continue;
			}
			$pages[ $id ] = (bool) $choice;
		}
		return $pages;
	}

	/**
	 * A source id. Kept even when that source is not available now (its
	 * plugin may be deactivated for a while): App\Identity falls back to the
	 * own settings until it is back.
	 *
	 * @param mixed $value Raw value.
	 */
	private static function source( $value ): string {
		$id = sanitize_key( is_string( $value ) ? $value : '' );
		return '' === $id ? App\Identity::OWN : $id;
	}

	/**
	 * The light and dark choice: one of App\Scheme's own values, or a source
	 * id, kept like an identity source while its plugin is away. Empty takes
	 * the default, Free Form Certificate's Dark Mode, which means "follow the
	 * device" on a site without FFC.
	 *
	 * @param mixed $value Raw value.
	 */
	private static function scheme( $value ): string {
		$id = sanitize_key( is_string( $value ) ? $value : '' );
		return '' === $id ? App\Scheme::FFC : $id;
	}

	/**
	 * Cut a name to the short-name length, on a character boundary.
	 *
	 * @param string $name Name to shorten.
	 */
	private static function shorten( string $name ): string {
		return trim( mb_substr( $name, 0, self::SHORT_NAME_MAX ) );
	}
}
