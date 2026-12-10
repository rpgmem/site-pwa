<?php
/**
 * Sends one push message to one subscription.
 *
 * @package SitePwa
 */

declare(strict_types=1);

namespace SitePwa\Push;

/**
 * Posts an encrypted message to a subscription's push service.
 *
 * The endpoint comes from a browser, so it is accepted only on HTTPS and on a
 * known push service host (HOSTS, filterable through `site_pwa_push_hosts`),
 * and the request goes through wp_safe_remote_post(), which also refuses a
 * private address. A 404 or 410 answer means the subscription is gone (the
 * app was removed, or the person revoked the permission), and the caller
 * deletes it.
 *
 * @phpstan-type Subscription array{endpoint: string, p256dh: string, auth: string}
 * @phpstan-type Result array{status: int, gone: bool}
 */
final class Sender {

	/**
	 * The push services' hosts, matched exactly or as a parent domain:
	 * Chrome and Edge on Android (FCM), Firefox, Safari and Windows.
	 */
	public const HOSTS = array( 'fcm.googleapis.com', 'android.googleapis.com', 'push.services.mozilla.com', 'push.apple.com', 'notify.windows.com' );

	/**
	 * How long a push service keeps an undelivered message: one day.
	 */
	public const TTL = DAY_IN_SECONDS;

	/**
	 * Whether an endpoint is a push service this site will post to.
	 *
	 * @param string $endpoint The subscription's endpoint.
	 */
	public static function allowed( string $endpoint ): bool {
		$parts = wp_parse_url( $endpoint );
		if ( ! is_array( $parts ) || 'https' !== ( $parts['scheme'] ?? '' ) || empty( $parts['host'] ) || isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
			return false;
		}
		$host  = strtolower( (string) $parts['host'] );
		$hosts = (array) apply_filters( 'site_pwa_push_hosts', self::HOSTS );
		foreach ( $hosts as $allowed ) {
			$allowed = strtolower( (string) $allowed );
			if ( '' !== $allowed && ( $host === $allowed || str_ends_with( $host, '.' . $allowed ) ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Send one message.
	 *
	 * @param array<string, string> $subscription `endpoint`, `p256dh` and `auth`, the keys base64url.
	 * @param string                $payload      The message (JSON).
	 * @param string                $urgency      `very-low`, `low`, `normal` or `high`.
	 * @param int                   $ttl          How long the push service keeps it for a device that is away, in seconds (#296).
	 * @phpstan-param Subscription $subscription
	 * @return array{status: int, gone: bool} The push service's status (0 when nothing was sent), and whether the subscription is gone.
	 */
	public static function send( array $subscription, string $payload, string $urgency = 'normal', int $ttl = self::TTL ): array {
		$endpoint = $subscription['endpoint'];
		$user_key = Ec::unb64url( $subscription['p256dh'] );
		$auth     = Ec::unb64url( $subscription['auth'] );
		if ( ! self::allowed( $endpoint ) || 65 !== strlen( $user_key ) || 16 !== strlen( $auth ) ) {
			return array(
				'status' => 0,
				'gone'   => true,
			);
		}
		try {
			$keys  = Keys::get();
			$body  = Encryption::encrypt( $payload, $user_key, $auth );
			$vapid = Vapid::header( $endpoint, $keys['public'], $keys['private'], Keys::subject() );
		} catch ( \Throwable $e ) {
			return array(
				'status' => 0,
				'gone'   => false,
			);
		}
		$response = wp_safe_remote_post(
			$endpoint,
			array(
				'timeout'     => 10,
				'redirection' => 0,
				'headers'     => array(
					'Authorization'    => $vapid,
					'Content-Encoding' => 'aes128gcm',
					'Content-Type'     => 'application/octet-stream',
					'TTL'              => (string) max( 0, $ttl ),
					'Urgency'          => in_array( $urgency, array( 'very-low', 'low', 'normal', 'high' ), true ) ? $urgency : 'normal',
				),
				'body'        => $body,
			)
		);
		$status   = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
		return array(
			'status' => $status,
			'gone'   => in_array( $status, array( 404, 410 ), true ),
		);
	}
}
