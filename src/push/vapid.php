<?php
/**
 * VAPID (RFC 8292).
 *
 * @package SitePwa
 */

declare(strict_types=1);

namespace SitePwa\Push;

/**
 * The `Authorization` header that identifies this site to a push service:
 * `vapid t=<JWT>, k=<public key>`, the JWT signed with ES256.
 */
final class Vapid {

	/**
	 * How long a token is valid. RFC 8292 caps it at 24 hours; 12 leaves room
	 * for a clock that drifts.
	 */
	public const LIFETIME = 12 * HOUR_IN_SECONDS;

	/**
	 * The header for one push service.
	 *
	 * @param string   $endpoint   The subscription's endpoint.
	 * @param string   $public_key The site's VAPID public point (65 bytes).
	 * @param string   $private_pem The site's VAPID private key (PEM).
	 * @param string   $subject    A `mailto:` or `https:` URL naming the sender.
	 * @param int|null $now        The time, for tests.
	 * @throws \InvalidArgumentException When the endpoint has no origin.
	 */
	public static function header( string $endpoint, string $public_key, string $private_pem, string $subject, ?int $now = null ): string {
		$parts = wp_parse_url( $endpoint );
		if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
			throw new \InvalidArgumentException( 'The endpoint has no origin.' );
		}
		$audience = $parts['scheme'] . '://' . $parts['host'] . ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' );
		$header   = Ec::b64url(
			(string) wp_json_encode(
				array(
					'typ' => 'JWT',
					'alg' => 'ES256',
				)
			)
		);
		$claims   = Ec::b64url(
			(string) wp_json_encode(
				array(
					'aud' => $audience,
					'exp' => ( $now ?? time() ) + self::LIFETIME,
					'sub' => $subject,
				),
				JSON_UNESCAPED_SLASHES
			)
		);
		$token    = $header . '.' . $claims;
		$token   .= '.' . Ec::b64url( Ec::sign( $token, $private_pem ) );
		return 'vapid t=' . $token . ', k=' . Ec::b64url( $public_key );
	}
}
