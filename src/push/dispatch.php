<?php
/**
 * Push notifications: what consumers send, and how it reaches the devices.
 *
 * @package SitePwa
 */

declare(strict_types=1);

namespace SitePwa\Push;

use SitePwa\App\Access;
use SitePwa\App\Badge;
use SitePwa\App\Manifest;
use SitePwa\App\Routes;
use SitePwa\App\Screens;
use SitePwa\Settings;

/**
 * The consumer contract is an action rather than a function, as screens are.
 * A consumer sends like this, and needs no check that Site PWA is active:
 *     do_action( 'site_pwa_push', $user_ids, array(
 *         'title' => __( 'New recruitment call', 'my-plugin' ),
 *         'body'  => __( 'Open the app to answer it.', 'my-plugin' ),
 *         'url'   => home_url( '/app/s/my-screen/' ),
 *     ), 'my_type' );
 *
 * Without Site PWA, or with push off, the action does nothing. The message
 * shows on a locked screen, so it stays generic: no name, document or detail,
 * only where to look. Sending goes through WP-Cron, so the caller never waits
 * on push services; each account receives it only while the app is there for
 * it (Access::allows()) and while it wants that kind (Types::wants()).
 *
 * A message marked `urgent` for at most `URGENT_MAX` accounts skips the cron
 * queue (#263): it is sent at the end of the same request, after the response
 * has gone where the server allows it, and with the `high` urgency a phone
 * saving battery still delivers at once. It is for a moment that is over in
 * minutes, such as a person called to a desk; a larger audience is queued as
 * usual and loses the mark, so no consumer can hold a request on a broadcast.
 *
 * During quiet hours (#296, {@see Quiet}) a message waits for the end of the
 * window; only the first urgent message of the night for each account goes
 * at once. A message may carry `ttl`, the seconds it is worth sending: one
 * held past it is dropped, and the push service is told to drop it too.
 *
 * @phpstan-type Message array{title: string, body: string, url: string, tag: string, image?: string, badge?: int, actions?: list<array{title: string, url: string}>, urgent?: true, ttl?: int}
 */
final class Dispatch {

	/**
	 * The action consumers call.
	 */
	public const ACTION = 'site_pwa_push';

	/**
	 * The cron event that delivers.
	 */
	public const CRON = 'site_pwa_push_send';

	/**
	 * The longest title and body, in characters: what a lock screen shows.
	 */
	public const TITLE_MAX = 80;
	public const BODY_MAX  = 240;

	/**
	 * The most buttons a message carries, and the longest label of one, in
	 * characters (#245): what a notification shows beside its text.
	 */
	public const ACTIONS_MAX      = 2;
	public const ACTION_TITLE_MAX = 40;

	/**
	 * The most accounts an urgent message goes to without the cron queue
	 * (#263): a call reaches one person, or the few on one ticket.
	 */
	public const URGENT_MAX = 5;

	/**
	 * The longest `ttl` a message may carry, in seconds: about what push
	 * services keep a message for (#296).
	 */
	public const TTL_MAX = 28 * DAY_IN_SECONDS;

	/**
	 * The urgent messages of this request, sent on `shutdown`.
	 *
	 * @var list<array{0: list<int>, 1: Message, 2: string}>
	 */
	private static array $urgent = array();

	/**
	 * Wire the action and the delivery.
	 */
	public static function register(): void {
		add_action( self::ACTION, array( self::class, 'onAction' ), 10, 3 );
		add_action( self::CRON, array( self::class, 'run' ), 10, 3 );
	}

	/**
	 * Whether push is on: the setting, with the app running.
	 */
	public static function enabled(): bool {
		return Settings::enabled() && Settings::get()['push'];
	}

	/**
	 * A message as it is sent: plain title and body cut to length, a same-site
	 * URL (the app's home otherwise), a tag, and the count for the app's icon
	 * when the consumer gives one (`badge`, a whole number, #141), up to
	 * `ACTIONS_MAX` buttons (`actions`, each a plain title and a same-site
	 * URL, #245), the `urgent` mark when it is exactly true (#263), and the
	 * `ttl` in seconds when it is a positive whole number, up to `TTL_MAX`
	 * (#296); null without a title.
	 *
	 * @param mixed $message The consumer's message.
	 * @return array{title: string, body: string, url: string, tag: string, image?: string, badge?: int, actions?: list<array{title: string, url: string}>, urgent?: true, ttl?: int}|null
	 */
	public static function message( $message ): ?array {
		if ( ! is_array( $message ) ) {
			return null;
		}
		$title = mb_substr( sanitize_text_field( (string) ( $message['title'] ?? '' ) ), 0, self::TITLE_MAX );
		if ( '' === $title ) {
			return null;
		}
		$url   = Screens::sameSite( $message['url'] ?? '' );
		$sent  = array(
			'title' => $title,
			'body'  => mb_substr( sanitize_text_field( (string) ( $message['body'] ?? '' ) ), 0, self::BODY_MAX ),
			'url'   => '' === $url ? Routes::url( 'home' ) : $url,
			'tag'   => sanitize_key( (string) ( $message['tag'] ?? '' ) ),
		);
		$image = Screens::sameSite( $message['image'] ?? '' );
		if ( '' !== $image ) {
			$sent['image'] = $image;
		}
		if ( is_int( $message['badge'] ?? null ) && $message['badge'] >= 0 ) {
			$sent['badge'] = min( $message['badge'], Badge::MAX );
		}
		$actions = self::actions( $message['actions'] ?? null );
		if ( array() !== $actions ) {
			$sent['actions'] = $actions;
		}
		if ( true === ( $message['urgent'] ?? null ) ) {
			$sent['urgent'] = true;
		}
		if ( is_int( $message['ttl'] ?? null ) && $message['ttl'] > 0 ) {
			$sent['ttl'] = min( $message['ttl'], self::TTL_MAX );
		}
		return $sent;
	}

	/**
	 * A message's buttons (#245): each a plain title and a URL on this site,
	 * the first `ACTIONS_MAX` that are both. Anything else is dropped, never
	 * the message.
	 *
	 * @param mixed $given The consumer's `actions`.
	 * @return list<array{title: string, url: string}>
	 */
	public static function actions( $given ): array {
		$kept = array();
		foreach ( is_array( $given ) ? $given : array() as $action ) {
			if ( count( $kept ) >= self::ACTIONS_MAX ) {
				break;
			}
			if ( ! is_array( $action ) ) {
				continue;
			}
			$title = mb_substr( sanitize_text_field( (string) ( is_scalar( $action['title'] ?? null ) ? $action['title'] : '' ) ), 0, self::ACTION_TITLE_MAX );
			$url   = Screens::sameSite( $action['url'] ?? '' );
			if ( '' !== $title && '' !== $url ) {
				$kept[] = array(
					'title' => $title,
					'url'   => $url,
				);
			}
		}
		return $kept;
	}

	/**
	 * The action's callback: queue, and return nothing, as an action does.
	 *
	 * @param mixed  $users   An account id or a list of them.
	 * @param mixed  $message The message.
	 * @param string $type    Its kind, or ''.
	 */
	public static function onAction( $users, $message = array(), $type = '' ): void {
		self::queue( $users, $message, $type );
	}

	/**
	 * Queue a message for accounts: on WP-Cron, or, when it is urgent and for
	 * at most `URGENT_MAX` accounts, for the end of this request.
	 *
	 * @param mixed  $users   An account id or a list of them.
	 * @param mixed  $message The message (see message()).
	 * @param string $type    A kind declared through `site_pwa_push_types`, or ''.
	 * @return bool Whether it was queued.
	 */
	public static function queue( $users, $message = array(), $type = '' ): bool {
		$ids  = array_values( array_unique( array_filter( array_map( 'intval', (array) $users ), static fn( int $id ): bool => $id > 0 ) ) );
		$sent = self::message( $message );
		if ( ! self::enabled() || array() === $ids || null === $sent ) {
			return false;
		}
		$type  = sanitize_key( (string) $type );
		$now   = time();
		$quiet = Quiet::active( $now );
		if ( isset( $sent['ttl'] ) ) {
			// Kept as a moment: run() drops the message once it has passed.
			$sent['expires'] = $now + $sent['ttl'];
		}
		if ( isset( $sent['urgent'] ) ) {
			if ( count( $ids ) <= self::URGENT_MAX ) {
				// During quiet hours each account has one urgent message a
				// night (#296); the others wait with everything else.
				$now_ids = $quiet ? array_values( array_filter( $ids, static fn( int $id ): bool => Quiet::takeUrgent( $id, $now ) ) ) : $ids;
				if ( array() !== $now_ids ) {
					if ( array() === self::$urgent ) {
						// `shutdown` runs after WordPress has flushed its output
						// buffers (priority 1); last, so every other callback that
						// writes to the response has written.
						add_action( 'shutdown', array( self::class, 'flush' ), PHP_INT_MAX );
					}
					self::$urgent[] = array( $now_ids, $sent, $type );
				}
				$ids = array_values( array_diff( $ids, $now_ids ) );
				if ( array() === $ids ) {
					return true;
				}
			}
			unset( $sent['urgent'] );
		}
		// The unique id keeps WordPress from dropping a second identical
		// message within ten minutes as a duplicate event.
		$sent['id'] = wp_generate_uuid4();
		return true === wp_schedule_single_event( $quiet ? Quiet::endsAt( $now ) : $now, self::CRON, array( $ids, $sent, $type ) );
	}

	/**
	 * Send this request's urgent messages (the `shutdown` callback). Where
	 * the server can end the response first (PHP-FPM, LiteSpeed), the caller
	 * has its answer before any push service is asked; elsewhere it waits on
	 * them, as many as `URGENT_MAX` accounts' devices.
	 */
	public static function flush(): void {
		$pending      = self::$urgent;
		self::$urgent = array();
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
			self::run( $message[0], $message[1], $message[2] );
		}
	}

	/**
	 * How many urgent messages wait for the end of this request.
	 */
	public static function pending(): int {
		return count( self::$urgent );
	}

	/**
	 * Deliver a queued message (the cron event).
	 *
	 * @param mixed  $users   The account ids.
	 * @param mixed  $message The message.
	 * @param string $type    Its kind.
	 */
	public static function run( $users, $message = array(), $type = '' ): void {
		$expires = is_array( $message ) && is_int( $message['expires'] ?? null ) ? $message['expires'] : 0;
		$sent    = self::message( $message );
		if ( null === $sent || ! self::enabled() ) {
			return;
		}
		if ( $expires > 0 ) {
			// A message held past its worth is never sent (#296); one still
			// worth sending tells the push service how long it has left.
			$left = $expires - time();
			if ( $left <= 0 ) {
				return;
			}
			$sent['ttl'] = min( $left, self::TTL_MAX );
		}
		foreach ( (array) $users as $user ) {
			// Kept for the account's list first (#145), so a notice reaches
			// it even where no device has notifications on.
			if ( self::recipient( (int) $user, (string) $type ) ) {
				Inbox::add( (int) $user, $sent, (string) $type );
			}
			self::deliver( (int) $user, $sent, (string) $type, true );
		}
	}

	/**
	 * Whether an account receives a message of this kind: the app is there
	 * for it and it wants the kind.
	 *
	 * @param int    $user The account.
	 * @param string $type The kind, or ''.
	 */
	private static function recipient( int $user, string $type ): bool {
		$account = get_userdata( $user );
		return $account instanceof \WP_User && Access::allows( $account ) && Types::wants( $user, $type );
	}

	/**
	 * Send a message to every device of an account now.
	 *
	 * @param int                       $user    The account.
	 * @param array<string, int|string> $message A message from message().
	 * @param string                    $type    Its kind, or ''.
	 * @param bool                      $count   Whether it counts toward the App usage figures (#142); the test message does not.
	 * @phpstan-param Message $message
	 * @return int How many devices accepted it.
	 */
	public static function deliver( int $user, array $message, string $type = '', bool $count = false ): int {
		if ( ! self::recipient( $user, $type ) ) {
			return 0;
		}
		$payload  = self::payload( $message, $count ? Stats::openUrl( $type ) : '' );
		$accepted = 0;
		$urgency  = isset( $message['urgent'] ) ? 'high' : 'normal';
		foreach ( Subscriptions::all( $user ) as $subscription ) {
			$result = Sender::send( $subscription, $payload, $urgency, $message['ttl'] ?? Sender::TTL );
			if ( $result['gone'] ) {
				Subscriptions::remove( $user, $subscription['endpoint'] );
			} elseif ( $result['status'] >= 200 && $result['status'] < 300 ) {
				++$accepted;
			}
		}
		if ( $count && $accepted > 0 ) {
			Stats::sent( $type );
		}
		return $accepted;
	}

	/**
	 * What a device receives: the message as JSON, with the app's icon and,
	 * for a counted message, the address a tap reports to (#142).
	 *
	 * The same message also travels as a declarative push message (#309):
	 * `web_push` 8030 and a `notification` the browser shows by itself when
	 * no service worker wakes, which is Safari's case on iOS. `mutable` keeps
	 * the worker in charge wherever it runs, so the buttons, the count and
	 * the tap report behave as before. Browsers without declarative push
	 * ignore those keys and read the rest. A message whose two shapes do not
	 * fit in one push keeps the worker's shape alone.
	 *
	 * @param array<string, int|string> $message A message from message().
	 * @param string                    $open    Stats::openUrl(), or ''.
	 * @phpstan-param Message $message
	 */
	public static function payload( array $message, string $open = '' ): string {
		$data = array(
			'title' => $message['title'],
			'body'  => $message['body'],
			'url'   => $message['url'],
			'tag'   => $message['tag'],
			'icon'  => Manifest::touchIcon(),
		);
		if ( isset( $message['image'] ) ) {
			$data['image'] = $message['image'];
		}
		if ( isset( $message['badge'] ) ) {
			$data['badge'] = $message['badge'];
		}
		if ( isset( $message['actions'] ) ) {
			$data['actions'] = $message['actions'];
		}
		if ( '' !== $open ) {
			$data['open'] = $open;
		}
		$both = self::json( $data + self::declarative( $data ) );
		return strlen( $both ) <= Encryption::MAX_PAYLOAD ? $both : self::json( $data );
	}

	/**
	 * The declarative keys of a message (#309), in the shape WebKit reads:
	 * `navigate` is where a tap opens, each button opens its own `navigate`,
	 * the icon's count is `app_badge` and what only the worker uses (the tap
	 * report and the count as a number) rides in `data`.
	 *
	 * @param array<string, mixed> $data The worker's shape, from payload().
	 * @return array{web_push: int, mutable: true, notification: array<string, mixed>}
	 */
	private static function declarative( array $data ): array {
		$notification = array(
			'title'    => $data['title'],
			'body'     => $data['body'],
			'navigate' => $data['url'],
			'icon'     => $data['icon'],
		);
		if ( '' !== $data['tag'] ) {
			$notification['tag'] = $data['tag'];
		}
		if ( isset( $data['image'] ) ) {
			$notification['image'] = $data['image'];
		}
		if ( isset( $data['badge'] ) ) {
			$notification['app_badge'] = (string) $data['badge'];
		}
		if ( isset( $data['actions'] ) && is_array( $data['actions'] ) ) {
			$notification['actions'] = array();
			foreach ( array_values( $data['actions'] ) as $i => $action ) {
				$notification['actions'][] = array(
					'action'   => 'a' . $i,
					'title'    => $action['title'],
					'navigate' => $action['url'],
				);
			}
		}
		$worker = array_intersect_key( $data, array_flip( array( 'open', 'badge' ) ) );
		if ( array() !== $worker ) {
			$notification['data'] = $worker;
		}
		return array(
			'web_push'     => 8030,
			'mutable'      => true,
			'notification' => $notification,
		);
	}

	/**
	 * A payload as JSON, unescaped so it stays short.
	 *
	 * @param array<string, mixed> $data The payload.
	 */
	private static function json( array $data ): string {
		return (string) wp_json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
	}

	/**
	 * The test message an account sends itself.
	 *
	 * @return array{title: string, body: string, url: string, tag: string}
	 */
	public static function test(): array {
		return array(
			'title' => Settings::get()['short_name'],
			'body'  => __( 'Notifications work on this device.', 'site-pwa' ),
			'url'   => Routes::url( 'preferences' ),
			'tag'   => 'site-pwa-test',
		);
	}
}
