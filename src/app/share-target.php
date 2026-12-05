<?php
/**
 * The screen that receives what other apps share.
 *
 * @package SitePwa
 */

declare(strict_types=1);

namespace SitePwa\App;

/**
 * The installed app appears in the phone's share sheet (#247) when a plugin
 * names the screen that receives what is shared:
 *
 *     add_filter( 'site_pwa_share_target', static fn(): string => 'my-screen' );
 *
 * The manifest then carries a `share_target` that opens that screen at
 * `/app/s/<id>/` with `title`, `text` and `url` in the query string, by GET:
 * text and links only, never files, so nothing shared waits in the worker.
 * The screen is gated like any other: a person who may not open it gets the
 * app's "not available" page, and a signed-out one goes through the sign-in
 * with what was shared kept on the way back.
 *
 * One screen receives: the manifest names one action, so a second plugin
 * that answers the filter replaces the first, the last one at the later
 * priority winning, as with any filter.
 */
final class ShareTarget {

	/**
	 * The filter that names the receiving screen's id.
	 */
	public const FILTER = 'site_pwa_share_target';

	/**
	 * What the phone sends, by the names the screen reads.
	 */
	public const PARAMS = array( 'title', 'text', 'url' );

	/**
	 * The longest value of each, in characters, kept through the sign-in.
	 */
	public const MAX = 2000;

	/**
	 * The receiving screen's id: what the filter names, when it is a screen
	 * registered with a page in the app; '' otherwise. The manifest is
	 * fetched without cookies, so who may open it is not asked here: the
	 * screen's own gate answers when it opens.
	 */
	public static function screen(): string {
		/**
		 * Name the screen that receives what other apps share.
		 *
		 * @param string $id  A registered screen's id, or '' for none.
		 * @param int    $api The screen contract's version.
		 */
		$id = apply_filters( self::FILTER, '', Screens::API_VERSION );
		if ( ! is_string( $id ) || '' === $id ) {
			return '';
		}
		$screen = Screens::all()[ $id ] ?? null;
		return null !== $screen && null !== $screen['render'] ? $id : '';
	}

	/**
	 * The manifest's `share_target`, or null when no screen receives.
	 *
	 * @return array{action: string, method: string, enctype: string, params: array<string, string>}|null
	 */
	public static function manifest(): ?array {
		$id = self::screen();
		if ( '' === $id ) {
			return null;
		}
		return array(
			'action'  => self::url( $id ),
			'method'  => 'GET',
			'enctype' => 'application/x-www-form-urlencoded',
			'params'  => array_combine( self::PARAMS, self::PARAMS ),
		);
	}

	/**
	 * The receiving screen's address.
	 *
	 * @param string $id Screen id.
	 */
	public static function url( string $id ): string {
		return home_url( '/' . Routes::prefix() . '/s/' . $id . '/' );
	}

	/**
	 * What was shared in this request, for the way back through the sign-in:
	 * the three values, plain text, each cut to `MAX`. A value the phone did
	 * not send is left out.
	 *
	 * @return array<string, string>
	 */
	public static function shared(): array {
		$kept = array();
		foreach ( self::PARAMS as $param ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- what another app shared, carried through the sign-in to the screen that reads and checks it.
			$value = isset( $_GET[ $param ] ) && is_string( $_GET[ $param ] ) ? sanitize_textarea_field( wp_unslash( $_GET[ $param ] ) ) : '';
			if ( '' !== $value ) {
				$kept[ $param ] = mb_substr( $value, 0, self::MAX );
			}
		}
		return $kept;
	}
}
