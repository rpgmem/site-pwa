<?php
/**
 * The site's VAPID key pair.
 *
 * @package SitePwa
 */

declare(strict_types=1);

namespace SitePwa\Push;

/**
 * The VAPID key pair, made once and kept in a non-autoloaded option.
 *
 * The private key signs every push this site sends; anyone who reads it can
 * send to this site's subscribers. It never leaves the server: only the
 * public key reaches the browser, as the `applicationServerKey`. Replacing
 * the pair invalidates every subscription, so nothing here rotates it.
 */
final class Keys {

	/**
	 * Option key, not autoloaded. Deleted by uninstall.php.
	 */
	public const OPTION = 'site_pwa_vapid';

	/**
	 * The pair, made on first use.
	 *
	 * @return array{public: string, private: string} Raw public point, PEM private key.
	 */
	public static function get(): array {
		$stored = get_option( self::OPTION, array() );
		if ( is_array( $stored ) && isset( $stored['public'], $stored['private'] ) && is_string( $stored['private'] ) ) {
			$public = Ec::unb64url( (string) $stored['public'] );
			if ( 65 === strlen( $public ) ) {
				return array(
					'public'  => $public,
					'private' => $stored['private'],
				);
			}
		}
		$pair = Ec::generate();
		update_option(
			self::OPTION,
			array(
				'public'  => Ec::b64url( $pair['public'] ),
				'private' => $pair['private'],
			),
			false
		);
		return array(
			'public'  => $pair['public'],
			'private' => $pair['private'],
		);
	}

	/**
	 * The public key, base64url, for the browser's `applicationServerKey`.
	 */
	public static function publicKey(): string {
		return Ec::b64url( self::get()['public'] );
	}

	/**
	 * The VAPID subject: this site's address, never an email address.
	 */
	public static function subject(): string {
		return home_url( '/' );
	}
}
