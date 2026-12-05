<?php
/**
 * The links and files the installed app opens.
 *
 * @package SitePwa
 */

declare(strict_types=1);

namespace SitePwa\App;

/**
 * The installed app can open a kind of link or a kind of file in one of a
 * plugin's screens (#249).
 *
 * Two filters answer with screen ids:
 *
 * - `site_pwa_protocol_handlers`, protocol => screen id: a link such as
 *   `web+ffc:abc` opens `/app/s/<id>/?link=<the whole link>`;
 * - `site_pwa_file_handlers`, screen id => accept (a MIME type => a list of
 *   extensions): opening such a file with the app opens `/app/s/<id>/`, and
 *   the screen reads the file in the browser through `SitePwa.openedFiles()`.
 *   Nothing is uploaded.
 *
 * A screen must be registered with a page in the app; anything else adds
 * nothing to the manifest. The manifest is fetched without cookies, so who
 * may open the screen is not asked here: the screen's own gate answers when
 * it opens, and a signed-out person comes back from the sign-in with the
 * link kept.
 */
final class Handlers {

	/**
	 * The filter naming a screen per protocol.
	 */
	public const PROTOCOLS = 'site_pwa_protocol_handlers';

	/**
	 * The filter naming the files each screen opens.
	 */
	public const FILES = 'site_pwa_file_handlers';

	/**
	 * The query argument that carries the opened link.
	 */
	public const LINK = 'link';

	/**
	 * The longest link kept through the sign-in, in characters.
	 */
	public const MAX = 2000;

	/**
	 * The schemes a site may handle without the `web+` prefix, as the HTML
	 * standard lists them.
	 */
	public const SAFELISTED = array( 'bitcoin', 'ftp', 'ftps', 'geo', 'im', 'irc', 'ircs', 'magnet', 'mailto', 'matrix', 'mms', 'news', 'nntp', 'openpgp4fpr', 'sftp', 'sip', 'sms', 'smsto', 'ssh', 'tel', 'urn', 'webcal', 'wtai', 'xmpp' );

	/**
	 * The manifest's `protocol_handlers`: one per valid protocol whose
	 * screen has a page, in the order the filter gave them.
	 *
	 * @return list<array{protocol: string, url: string}>
	 */
	public static function protocols(): array {
		$handlers = array();
		foreach ( self::protocolScreens() as $protocol => $id ) {
			$handlers[] = array(
				'protocol' => $protocol,
				'url'      => ShareTarget::url( $id ) . '?' . self::LINK . '=%s',
			);
		}
		return $handlers;
	}

	/**
	 * The manifest's `file_handlers`: one per screen with a page and at least
	 * one valid type.
	 *
	 * @return list<array{action: string, accept: array<string, list<string>>}>
	 */
	public static function files(): array {
		/**
		 * Name the files each screen opens.
		 *
		 * @param array<string, array<string, list<string>>> $files screen id => MIME type => extensions.
		 * @param int                                         $api   The screen contract's version.
		 */
		$answer   = apply_filters( 'site_pwa_file_handlers', array(), Screens::API_VERSION );
		$handlers = array();
		if ( ! is_array( $answer ) ) {
			return $handlers;
		}
		foreach ( $answer as $id => $types ) {
			$accept = is_string( $id ) && self::hasPage( $id ) && is_array( $types ) ? self::accept( $types ) : array();
			if ( array() !== $accept ) {
				$handlers[] = array(
					'action' => ShareTarget::url( $id ),
					'accept' => $accept,
				);
			}
		}
		return $handlers;
	}

	/**
	 * What to keep on the way back from the sign-in to this screen: the link
	 * it was opened with, plain and cut to `MAX`, when it handles a protocol.
	 *
	 * @param string $id Screen id.
	 * @return array<string, string>
	 */
	public static function carried( string $id ): array {
		if ( ! in_array( $id, self::protocolScreens(), true ) ) {
			return array();
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the link another app opened, carried through the sign-in to the screen that reads and checks it.
		$link = isset( $_GET[ self::LINK ] ) && is_string( $_GET[ self::LINK ] ) ? sanitize_text_field( wp_unslash( $_GET[ self::LINK ] ) ) : '';
		return '' === $link ? array() : array( self::LINK => mb_substr( $link, 0, self::MAX ) );
	}

	/**
	 * Whether a protocol may be handled: `web+` and lowercase letters, or a
	 * safelisted scheme.
	 *
	 * @param string $protocol The protocol, without the colon.
	 */
	public static function validProtocol( string $protocol ): bool {
		return 1 === preg_match( '/^web\+[a-z]+$/', $protocol ) || in_array( $protocol, self::SAFELISTED, true );
	}

	/**
	 * The valid protocols, each with the screen that opens it.
	 *
	 * @return array<string, string>
	 */
	private static function protocolScreens(): array {
		/**
		 * Name the screen that opens each kind of link.
		 *
		 * @param array<string, string> $protocols protocol => screen id.
		 * @param int                   $api       The screen contract's version.
		 */
		$answer = apply_filters( 'site_pwa_protocol_handlers', array(), Screens::API_VERSION );
		$kept   = array();
		if ( ! is_array( $answer ) ) {
			return $kept;
		}
		foreach ( $answer as $protocol => $id ) {
			if ( is_string( $protocol ) && self::validProtocol( strtolower( $protocol ) ) && is_string( $id ) && self::hasPage( $id ) ) {
				$kept[ strtolower( $protocol ) ] = $id;
			}
		}
		return $kept;
	}

	/**
	 * The valid part of an accept map: a `type/subtype` MIME type, each with
	 * its extensions (`.csv`), lowercase. A type left with no extension is
	 * dropped, because the system needs one to list the app.
	 *
	 * @param array<mixed> $types MIME type => extensions.
	 * @return array<string, list<string>>
	 */
	private static function accept( array $types ): array {
		$accept = array();
		foreach ( $types as $type => $extensions ) {
			if ( ! is_string( $type ) || 1 !== preg_match( '#^[a-z0-9][a-z0-9.+-]*/[a-z0-9*][a-z0-9.+*-]*$#', strtolower( $type ) ) ) {
				continue;
			}
			$kept = array();
			foreach ( is_array( $extensions ) ? $extensions : array( $extensions ) as $extension ) {
				if ( is_string( $extension ) && 1 === preg_match( '/^\.[a-z0-9]+$/', strtolower( $extension ) ) ) {
					$kept[] = strtolower( $extension );
				}
			}
			if ( array() !== $kept ) {
				$accept[ strtolower( $type ) ] = array_values( array_unique( $kept ) );
			}
		}
		return $accept;
	}

	/**
	 * Whether a screen is registered with a page in the app, whoever asks.
	 *
	 * @param string $id Screen id.
	 */
	private static function hasPage( string $id ): bool {
		$screen = Screens::all()[ $id ] ?? null;
		return null !== $screen && null !== $screen['render'];
	}
}
