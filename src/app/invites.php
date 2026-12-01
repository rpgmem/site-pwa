<?php
/**
 * Invite links to the testers-only app.
 *
 * @package SitePwa
 */

declare(strict_types=1);

namespace SitePwa\App;

use SitePwa\Settings;
use WP_User;

/**
 * Invite links to the app in testers-only mode (#106):
 * `/app/install/?invite=<token>`.
 *
 * An invite never grants access by itself: the person signs in with their own
 * account, and the invite records that account. A recorded account is a
 * tester for as long as the invite is not revoked; expiry and the use limit
 * stop new people joining, not those who already joined.
 *
 * The accounts are kept on the invite, not copied into the `testers` setting,
 * so saving the settings screen never drops someone who joined while it was
 * open, and revoking an invite ends the access it gave.
 *
 * @phpstan-type InviteLink array{token: string, label: string, created: int, expires: int, max: int, users: array<int, int>, revoked: bool}
 */
final class Invites {

	/**
	 * Option key, not autoloaded. Deleted by uninstall.php.
	 */
	public const OPTION = 'site_pwa_invites';

	/**
	 * The query argument that carries the token.
	 */
	public const QUERY = 'invite';

	/**
	 * The lifetimes an invite may have, in days.
	 */
	public const DAYS = array( 1, 7, 30 );

	/**
	 * The most uses one invite may allow.
	 */
	public const MAX_USES = 500;

	/**
	 * The longest label.
	 */
	public const LABEL_MAX = 60;

	/**
	 * States, as the settings screen shows them.
	 */
	public const ACTIVE  = 'active';
	public const USED    = 'used';
	public const EXPIRED = 'expired';
	public const REVOKED = 'revoked';

	/**
	 * Whether invite links work now: the app runs for testers only and the
	 * administrator allows them.
	 */
	public static function enabled(): bool {
		return Access::testing() && Settings::get()['invites'];
	}

	/**
	 * Every invite, newest first, each value in its type.
	 *
	 * @return list<InviteLink>
	 */
	public static function all(): array {
		$stored  = get_option( self::OPTION, array() );
		$invites = array();
		// Reversed first, so invites made in the same second keep the newest
		// first after the (stable) sort.
		foreach ( array_reverse( is_array( $stored ) ? $stored : array() ) as $raw ) {
			$invite = self::clean( $raw );
			if ( null !== $invite ) {
				$invites[] = $invite;
			}
		}
		usort(
			$invites,
			static function ( array $a, array $b ): int {
				return $b['created'] <=> $a['created'];
			}
		);
		return $invites;
	}

	/**
	 * Create an invite.
	 *
	 * @param string $label A name for the group it is for.
	 * @param int    $days  Its lifetime: one of DAYS, otherwise 7.
	 * @param int    $max   How many accounts may join through it.
	 * @return InviteLink
	 */
	public static function create( string $label, int $days, int $max ): array {
		$label     = sanitize_text_field( $label );
		$invite    = array(
			'token'   => bin2hex( random_bytes( 16 ) ),
			'label'   => '' === $label ? __( 'Invite', 'site-pwa' ) : mb_substr( $label, 0, self::LABEL_MAX ),
			'created' => time(),
			'expires' => time() + ( in_array( $days, self::DAYS, true ) ? $days : 7 ) * DAY_IN_SECONDS,
			'max'     => max( 1, min( self::MAX_USES, $max ) ),
			'users'   => array(),
			'revoked' => false,
		);
		$invites   = self::all();
		$invites[] = $invite;
		self::store( $invites );
		return $invite;
	}

	/**
	 * Revoke an invite, ending the access of everyone who joined through it.
	 *
	 * @param string $token The invite's token.
	 * @return bool Whether an invite was revoked.
	 */
	public static function revoke( string $token ): bool {
		$invites = self::all();
		foreach ( $invites as $i => $invite ) {
			if ( hash_equals( $invite['token'], $token ) && ! $invite['revoked'] ) {
				$invites[ $i ]['revoked'] = true;
				self::store( $invites );
				return true;
			}
		}
		return false;
	}

	/**
	 * The invite with this token, or null.
	 *
	 * @param string $token A token.
	 * @return InviteLink|null
	 */
	public static function find( string $token ): ?array {
		if ( '' === $token ) {
			return null;
		}
		foreach ( self::all() as $invite ) {
			if ( hash_equals( $invite['token'], $token ) ) {
				return $invite;
			}
		}
		return null;
	}

	/**
	 * Where an invite stands.
	 *
	 * @param array<string, mixed> $invite The invite.
	 * @phpstan-param InviteLink $invite
	 */
	public static function state( array $invite ): string {
		if ( $invite['revoked'] ) {
			return self::REVOKED;
		}
		if ( $invite['expires'] <= time() ) {
			return self::EXPIRED;
		}
		return count( $invite['users'] ) >= $invite['max'] ? self::USED : self::ACTIVE;
	}

	/**
	 * Record an account on an active invite and count one use.
	 *
	 * @param string $token The invite's token.
	 * @param int    $user  The signed-in account.
	 * @return bool Whether the account now joined through it.
	 */
	public static function redeem( string $token, int $user ): bool {
		if ( $user <= 0 ) {
			return false;
		}
		$invites = self::all();
		foreach ( $invites as $i => $invite ) {
			if ( ! hash_equals( $invite['token'], $token ) ) {
				continue;
			}
			if ( isset( $invite['users'][ $user ] ) ) {
				return ! $invite['revoked'];
			}
			if ( self::ACTIVE !== self::state( $invite ) ) {
				return false;
			}
			$invites[ $i ]['users'][ $user ] = time();
			self::store( $invites );
			return true;
		}
		return false;
	}

	/**
	 * Whether an account joined through an invite still in force.
	 *
	 * @param WP_User $user The account.
	 */
	public static function joined( WP_User $user ): bool {
		foreach ( self::all() as $invite ) {
			if ( ! $invite['revoked'] && isset( $invite['users'][ (int) $user->ID ] ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The invite's address.
	 *
	 * @param array<string, mixed> $invite The invite.
	 * @phpstan-param InviteLink $invite
	 */
	public static function url( array $invite ): string {
		return add_query_arg( self::QUERY, $invite['token'], Routes::url( 'install' ) );
	}

	/**
	 * The token this request carries, or ''.
	 */
	public static function requested(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the token is the credential, compared with hash_equals().
		$token = isset( $_GET[ self::QUERY ] ) ? strtolower( sanitize_text_field( wp_unslash( (string) $_GET[ self::QUERY ] ) ) ) : '';
		return 1 === preg_match( '/^[a-f0-9]{32}$/', $token ) ? $token : '';
	}

	/**
	 * What `/app/install/?invite=` answers to someone the app is not yet
	 * there for, or null: anything but an active invite is an unknown
	 * address, like every other app page.
	 *
	 * Signed out, the invitation and a link to WordPress's own sign-in,
	 * which comes back here. Signed in, the account joins and goes on to
	 * the install page. A GET that joins is safe here: the token is the
	 * credential, and joining only lets that account see the test app.
	 *
	 * @return array{status: int, headers: array<string, string>, body: string}|null
	 */
	public static function response(): ?array {
		$token  = self::requested();
		$invite = self::enabled() ? self::find( $token ) : null;
		if ( null === $invite || self::ACTIVE !== self::state( $invite ) ) {
			return null;
		}

		$headers = array(
			'Content-Type'  => 'text/html; charset=utf-8',
			'Cache-Control' => 'private, no-store',
		);

		if ( ! is_user_logged_in() ) {
			return array(
				'status'  => 200,
				'headers' => $headers,
				'body'    => Pages::render( 'invited', array( 'sign_in' => wp_login_url( self::url( $invite ) ) ) ),
			);
		}

		if ( ! self::redeem( $token, get_current_user_id() ) ) {
			return null;
		}
		return array(
			'status'  => 302,
			'headers' => $headers + array( 'Location' => Routes::url( 'install' ) ),
			'body'    => '',
		);
	}

	/**
	 * A stored invite in its type, or null when it is not one.
	 *
	 * @param mixed $raw A stored value.
	 * @return InviteLink|null
	 */
	private static function clean( $raw ): ?array {
		if ( ! is_array( $raw ) || ! isset( $raw['token'] ) || 1 !== preg_match( '/^[a-f0-9]{32}$/', (string) $raw['token'] ) ) {
			return null;
		}
		$users = array();
		foreach ( (array) ( $raw['users'] ?? array() ) as $id => $at ) {
			if ( (int) $id > 0 ) {
				$users[ (int) $id ] = (int) $at;
			}
		}
		return array(
			'token'   => (string) $raw['token'],
			'label'   => sanitize_text_field( (string) ( $raw['label'] ?? '' ) ),
			'created' => (int) ( $raw['created'] ?? 0 ),
			'expires' => (int) ( $raw['expires'] ?? 0 ),
			'max'     => max( 1, (int) ( $raw['max'] ?? 1 ) ),
			'users'   => $users,
			'revoked' => ! empty( $raw['revoked'] ),
		);
	}

	/**
	 * Save the list, not autoloaded: only the app's routes and the settings
	 * screen read it.
	 *
	 * @param array<int, array<string, mixed>> $invites The invites.
	 * @phpstan-param list<InviteLink> $invites
	 */
	private static function store( array $invites ): void {
		update_option( self::OPTION, $invites, false );
	}
}
