<?php
/**
 * The kinds of notification consumers send, and who wants which.
 *
 * @package SitePwa
 */

declare(strict_types=1);

namespace SitePwa\Push;

/**
 * A plugin that sends notifications declares their kinds through the
 * `site_pwa_push_types` filter: `id => array( 'label' => …, 'description' =>
 * …, 'default' => bool )`. Each person switches each kind on or off on
 * More → Preferences, which is kept in one user meta value; a kind nobody
 * declared is always sent.
 */
final class Types {

	/**
	 * User meta key: `type => bool`. Deleted from every account by uninstall.php.
	 */
	public const META = 'site_pwa_push_types';

	/**
	 * The declared kinds.
	 *
	 * @return array<string, array{label: string, description: string, default: bool}>
	 */
	public static function all(): array {
		$types = array();
		foreach ( (array) apply_filters( 'site_pwa_push_types', array() ) as $id => $type ) {
			$id = sanitize_key( (string) $id );
			if ( '' === $id || ! is_array( $type ) || '' === trim( (string) ( $type['label'] ?? '' ) ) ) {
				continue;
			}
			$types[ $id ] = array(
				'label'       => sanitize_text_field( (string) $type['label'] ),
				'description' => sanitize_text_field( (string) ( $type['description'] ?? '' ) ),
				'default'     => ! array_key_exists( 'default', $type ) || (bool) $type['default'],
			);
		}
		return $types;
	}

	/**
	 * Whether an account wants a kind.
	 *
	 * @param int    $user The account.
	 * @param string $type The kind; '' for a message of no kind (a test).
	 */
	public static function wants( int $user, string $type ): bool {
		if ( '' === $type ) {
			return true;
		}
		$types = self::all();
		if ( ! isset( $types[ $type ] ) ) {
			return true;
		}
		$choices = get_user_meta( $user, self::META, true );
		return is_array( $choices ) && array_key_exists( $type, $choices ) ? (bool) $choices[ $type ] : $types[ $type ]['default'];
	}

	/**
	 * Keep an account's choice for a declared kind.
	 *
	 * @param int    $user The account.
	 * @param string $type The kind.
	 * @param bool   $on   Whether it is wanted.
	 * @return bool Whether the kind is declared and the choice kept.
	 */
	public static function set( int $user, string $type, bool $on ): bool {
		if ( $user <= 0 || ! isset( self::all()[ $type ] ) ) {
			return false;
		}
		$choices          = get_user_meta( $user, self::META, true );
		$choices          = is_array( $choices ) ? $choices : array();
		$choices[ $type ] = $on;
		update_user_meta( $user, self::META, $choices );
		return true;
	}
}
