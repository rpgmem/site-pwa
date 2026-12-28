<?php
/**
 * Push to a subscription a consumer keeps, without an account.
 *
 * @package SitePwa
 */

declare(strict_types=1);

namespace SitePwa\Push;

use SitePwa\App\Access;
use SitePwa\App\Routes;
use SitePwa\Plugin;

/**
 * The direct channel (#375): one message to one subscription the consumer
 * holds, for a visitor with no account, such as a person following a ticket.
 *
 * The page asks for the subscribing script with `do_action( 'site_pwa_push_subscriber' )`,
 * where it enqueues its own scripts (its own document included, as with
 * `site_pwa_device`); the script is enqueued only while the channel is open,
 * so `wp_script_is( 'site-pwa-push-to' )` tells the page whether to offer
 * push. On a tap:
 *     const subscription = await window.SitePwa.push.subscribe();
 * on a tap, resolving to `{endpoint, p256dh, auth}`, or to null where push is
 * unsupported, refused or off. The consumer stores it where its own data
 * lives, and later sends:
 *     do_action( 'site_pwa_push_to', $subscription, array(
 *         'title'  => __( 'Your ticket is called', 'my-plugin' ),
 *         'url'    => home_url( '/follow/' ),
 *         'urgent' => true,
 *     ) );
 * A subscription the push service says is gone is reported through
 * `site_pwa_push_gone` with its endpoint, so the consumer deletes it.
 *
 * Site PWA stores nothing for this channel: no account, no inbox, no
 * preference and no figure, and the message is sent at the end of the
 * request rather than queued, so no copy of the subscription waits anywhere.
 * Quiet hours and the per-kind choices are an account's, so they do not
 * apply; the person asked for this message minutes ago. The channel is open
 * when push is on and the app is open to everyone: a site still testing the
 * app with some accounts sends nothing to the public.
 *
 * @phpstan-import-type Subscription from Subscriptions
 * @phpstan-import-type Message from Dispatch
 * @phpstan-type Given array{endpoint: string, p256dh: string, auth: string}
 */
final class Direct {

	/**
	 * The action a consumer sends with.
	 */
	public const ACTION = 'site_pwa_push_to';

	/**
	 * The action that reports a gone subscription, with its endpoint.
	 */
	public const GONE = 'site_pwa_push_gone';

	/**
	 * The script that subscribes a page.
	 */
	public const HANDLE = 'site-pwa-push-to';

	/**
	 * The action a page calls to load it.
	 */
	public const SUBSCRIBER = 'site_pwa_push_subscriber';

	/**
	 * The most messages one request sends through this channel; more are
	 * dropped, so no request waits on many push services.
	 */
	public const PER_REQUEST = 20;

	/**
	 * This request's messages, sent on `shutdown`.
	 *
	 * @var list<array{0: Given, 1: Message}>
	 */
	private static array $pending = array();

	/**
	 * Wire the two actions.
	 */
	public static function register(): void {
		add_action( self::ACTION, array( self::class, 'send' ), 10, 2 );
		add_action( self::SUBSCRIBER, array( self::class, 'script' ) );
	}

	/**
	 * Whether the channel is open: push on, and the app for everyone.
	 */
	public static function available(): bool {
		return Dispatch::enabled() && Access::EVERYONE === Access::mode();
	}

	/**
	 * Enqueue the subscribing script while the channel is open, so a page
	 * tells whether it may offer push by whether the handle is enqueued.
	 */
	public static function script(): void {
		if ( ! self::available() ) {
			return;
		}
		$file = Plugin::asset( 'assets/js/push-to.js' );
		$src  = Plugin::url() . $file;
		if ( '' === $src ) {
			return;
		}
		wp_enqueue_script( self::HANDLE, $src, array(), Plugin::assetVersion( $file ), array( 'in_footer' => true ) );
		$config = array(
			'key'   => Keys::publicKey(),
			'sw'    => Routes::url( 'sw' ),
			'scope' => Routes::scope(),
		);
		wp_add_inline_script( self::HANDLE, 'window.SitePwaPushTo = ' . (string) wp_json_encode( $config ) . ';', 'before' );
	}

	/**
	 * A subscription as a page posted it, checked: an allowed push service
	 * over HTTPS and keys of the right length; null otherwise.
	 *
	 * @param mixed $given The consumer's subscription.
	 * @return Given|null
	 */
	public static function subscription( mixed $given ): ?array {
		if ( ! is_array( $given ) ) {
			return null;
		}
		$endpoint = $given['endpoint'] ?? null;
		$p256dh   = $given['p256dh'] ?? null;
		$auth     = $given['auth'] ?? null;
		if ( ! is_string( $endpoint ) || ! is_string( $p256dh ) || ! is_string( $auth ) || ! Sender::allowed( $endpoint ) ) {
			return null;
		}
		if ( 65 !== strlen( Ec::unb64url( $p256dh ) ) || 16 !== strlen( Ec::unb64url( $auth ) ) ) {
			return null;
		}
		return array(
			'endpoint' => $endpoint,
			'p256dh'   => $p256dh,
			'auth'     => $auth,
		);
	}

	/**
	 * The action's callback: keep a message for the end of this request.
	 * Nothing happens when the channel is closed, the subscription or the
	 * message is not valid, or this request already holds PER_REQUEST.
	 *
	 * @param mixed $subscription `endpoint`, `p256dh` and `auth`, as the page's subscribe() resolved.
	 * @param mixed $message      A message as `site_pwa_push` takes it; `badge` is an account's and is left out.
	 */
	public static function send( mixed $subscription = null, mixed $message = array() ): void {
		$given = self::subscription( $subscription );
		$sent  = Dispatch::message( $message );
		if ( ! self::available() || null === $given || null === $sent || count( self::$pending ) >= self::PER_REQUEST ) {
			return;
		}
		unset( $sent['badge'] );
		if ( array() === self::$pending ) {
			add_action( 'shutdown', array( self::class, 'flush' ), PHP_INT_MAX );
		}
		self::$pending[] = array( $given, $sent );
	}

	/**
	 * Send this request's messages (the `shutdown` callback), after the
	 * response where the server can end it first, as Dispatch::flush() does.
	 */
	public static function flush(): void {
		$pending       = self::$pending;
		self::$pending = array();
		remove_action( 'shutdown', array( self::class, 'flush' ), PHP_INT_MAX );
		if ( array() === $pending ) {
			return;
		}
		ignore_user_abort( true );
		if ( function_exists( 'fastcgi_finish_request' ) ) {
			fastcgi_finish_request();
		} elseif ( function_exists( 'litespeed_finish_request' ) ) {
			litespeed_finish_request();
		}
		foreach ( $pending as $message ) {
			list( $subscription, $sent ) = $message;
			$result                      = Sender::send( $subscription + array( 'created' => 0 ), Dispatch::payload( $sent ), isset( $sent['urgent'] ) ? 'high' : 'normal', $sent['ttl'] ?? Sender::TTL );
			if ( $result['gone'] ) {
				/**
				 * A subscription the push service no longer knows (404 or
				 * 410): the consumer deletes it.
				 *
				 * @param string $endpoint The subscription's endpoint.
				 */
				do_action( 'site_pwa_push_gone', $subscription['endpoint'] );
			}
		}
	}

	/**
	 * How many messages wait for the end of this request.
	 */
	public static function pending(): int {
		return count( self::$pending );
	}
}
