<?php
/**
 * P-256 keys, as Web Push carries them.
 *
 * @package SitePwa
 */

declare(strict_types=1);

namespace SitePwa\Push;

/**
 * The P-256 operations Web Push needs, on PHP's own OpenSSL: a key pair, the
 * uncompressed public point (65 bytes, 0x04 || X || Y) both RFCs exchange,
 * ECDH between two keys, and an ES256 signature in JOSE's raw form.
 *
 * There is no third-party library here on purpose (#117): the plugin ships no
 * dependency, and the tests hold this code to minishlink/web-push, which is a
 * development dependency only.
 */
final class Ec {

	/**
	 * DER prefix of a SubjectPublicKeyInfo for an uncompressed P-256 point:
	 * SEQUENCE { SEQUENCE { id-ecPublicKey, prime256v1 }, BIT STRING }.
	 */
	private const SPKI_PREFIX = '3059301306072a8648ce3d020106082a8648ce3d030107034200';

	/**
	 * A new key pair.
	 *
	 * @return array{private: string, public: string} PEM private key, raw public point.
	 * @throws \RuntimeException When OpenSSL cannot make one.
	 */
	public static function generate(): array {
		$key = openssl_pkey_new(
			array(
				'curve_name'       => 'prime256v1',
				'private_key_type' => OPENSSL_KEYTYPE_EC,
			)
		);
		if ( false === $key || ! openssl_pkey_export( $key, $pem ) ) {
			throw new \RuntimeException( 'OpenSSL could not create a P-256 key.' );
		}
		return array(
			'private' => (string) $pem,
			'public'  => self::publicPoint( (string) $pem ),
		);
	}

	/**
	 * The raw public point of a PEM private key.
	 *
	 * @param string $pem The private key.
	 * @throws \RuntimeException When the key is not a P-256 key.
	 */
	public static function publicPoint( string $pem ): string {
		$details = self::details( $pem );
		return "\x04" . str_pad( $details['x'], 32, "\0", STR_PAD_LEFT ) . str_pad( $details['y'], 32, "\0", STR_PAD_LEFT );
	}

	/**
	 * The private scalar of a PEM private key (32 bytes).
	 *
	 * @param string $pem The private key.
	 * @throws \RuntimeException When the key is not a P-256 key.
	 */
	public static function privateScalar( string $pem ): string {
		$details = self::details( $pem );
		return str_pad( $details['d'], 32, "\0", STR_PAD_LEFT );
	}

	/**
	 * A raw public point as a PEM public key.
	 *
	 * @param string $point 65 bytes, 0x04 || X || Y.
	 * @throws \InvalidArgumentException When it is not an uncompressed point.
	 */
	public static function publicPem( string $point ): string {
		if ( 65 !== strlen( $point ) || "\x04" !== $point[0] ) {
			throw new \InvalidArgumentException( 'Not an uncompressed P-256 point.' );
		}
		$der = (string) hex2bin( self::SPKI_PREFIX ) . $point;
		return "-----BEGIN PUBLIC KEY-----\n" . chunk_split( base64_encode( $der ), 64, "\n" ) . "-----END PUBLIC KEY-----\n"; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- PEM armour of a public key.
	}

	/**
	 * The ECDH shared secret (32 bytes) between a private key and a raw public
	 * point.
	 *
	 * @param string $private_pem The private key.
	 * @param string $point       The other side's public point.
	 * @throws \RuntimeException When OpenSSL cannot derive it (an invalid point).
	 */
	public static function sharedSecret( string $private_pem, string $point ): string {
		$public  = openssl_pkey_get_public( self::publicPem( $point ) );
		$private = openssl_pkey_get_private( $private_pem );
		if ( false === $public || false === $private ) {
			throw new \RuntimeException( 'Not a usable P-256 key.' );
		}
		$secret = openssl_pkey_derive( $public, $private, 32 );
		if ( false === $secret ) {
			throw new \RuntimeException( 'OpenSSL could not derive the shared secret.' );
		}
		return str_pad( $secret, 32, "\0", STR_PAD_LEFT );
	}

	/**
	 * An ES256 signature in JOSE's form: r || s, 32 bytes each.
	 *
	 * @param string $data        What to sign.
	 * @param string $private_pem The private key.
	 * @throws \RuntimeException When OpenSSL cannot sign.
	 */
	public static function sign( string $data, string $private_pem ): string {
		if ( ! openssl_sign( $data, $der, $private_pem, OPENSSL_ALGO_SHA256 ) ) {
			throw new \RuntimeException( 'OpenSSL could not sign.' );
		}
		return self::derToRaw( (string) $der );
	}

	/**
	 * A DER ECDSA signature (SEQUENCE { INTEGER r, INTEGER s }) as r || s.
	 *
	 * @param string $der The DER signature.
	 * @throws \RuntimeException When it is not one.
	 */
	public static function derToRaw( string $der ): string {
		$length = strlen( $der );
		if ( $length < 8 || "\x30" !== $der[0] ) {
			throw new \RuntimeException( 'Not a DER signature.' );
		}
		$offset = ( ord( $der[1] ) & 0x80 ) ? 2 + ( ord( $der[1] ) & 0x7f ) : 2;
		$parts  = array();
		for ( $i = 0; $i < 2; $i++ ) {
			if ( $offset + 2 > $length || "\x02" !== $der[ $offset ] ) {
				throw new \RuntimeException( 'Not a DER signature.' );
			}
			$size    = ord( $der[ $offset + 1 ] );
			$offset += 2;
			if ( $offset + $size > $length ) {
				throw new \RuntimeException( 'Not a DER signature.' );
			}
			$value   = ltrim( substr( $der, $offset, $size ), "\0" );
			$offset += $size;
			if ( strlen( $value ) > 32 ) {
				throw new \RuntimeException( 'Not a P-256 signature.' );
			}
			$parts[] = str_pad( $value, 32, "\0", STR_PAD_LEFT );
		}
		return $parts[0] . $parts[1];
	}

	/**
	 * Base64url without padding, as both RFCs write keys.
	 *
	 * @param string $bytes Raw bytes.
	 */
	public static function b64url( string $bytes ): string {
		return rtrim( strtr( base64_encode( $bytes ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- the encoding the Web Push RFCs prescribe.
	}

	/**
	 * Decode base64url, with or without padding; '' when it is not base64url.
	 *
	 * @param string $text The text.
	 */
	public static function unb64url( string $text ): string {
		if ( 1 !== preg_match( '/^[A-Za-z0-9_-]*={0,2}$/', $text ) ) {
			return '';
		}
		$bytes = base64_decode( strtr( rtrim( $text, '=' ), '-_', '+/' ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- the encoding the Web Push RFCs prescribe.
		return false === $bytes ? '' : $bytes;
	}

	/**
	 * The EC parts OpenSSL reports for a private key.
	 *
	 * @param string $pem The private key.
	 * @return array{x: string, y: string, d: string}
	 * @throws \RuntimeException When the key is not a P-256 key.
	 */
	private static function details( string $pem ): array {
		$key     = openssl_pkey_get_private( $pem );
		$details = false === $key ? false : openssl_pkey_get_details( $key );
		if ( ! is_array( $details ) || ! isset( $details['ec']['x'], $details['ec']['y'], $details['ec']['d'] ) || 'prime256v1' !== ( $details['ec']['curve_name'] ?? '' ) ) {
			throw new \RuntimeException( 'Not a P-256 private key.' );
		}
		return array(
			'x' => (string) $details['ec']['x'],
			'y' => (string) $details['ec']['y'],
			'd' => (string) $details['ec']['d'],
		);
	}
}
