<?php
/**
 * Web Push payload encryption (RFC 8291, aes128gcm).
 *
 * @package SitePwa
 */

declare(strict_types=1);

namespace SitePwa\Push;

/**
 * Encrypts a message for one subscription, as RFC 8291 describes: an
 * ephemeral P-256 key and a random salt per message, ECDH with the browser's
 * key, HKDF with its auth secret, then one AES-128-GCM record (RFC 8188) with
 * the `aes128gcm` header in front.
 *
 * The tests hold the body to minishlink/web-push byte for byte, with the same
 * ephemeral key and salt, and decrypt it back the way a browser does.
 */
final class Encryption {

	/**
	 * The record size written in the header. One record holds the whole
	 * message, which MAX_PAYLOAD keeps below it.
	 */
	public const RECORD_SIZE = 4096;

	/**
	 * The longest message, in bytes, before encryption: what one record of
	 * RECORD_SIZE holds after the 16-byte tag and the delimiter, rounded down.
	 */
	public const MAX_PAYLOAD = 3993;

	/**
	 * Encrypt a message.
	 *
	 * @param string      $payload   The message (JSON), at most MAX_PAYLOAD bytes.
	 * @param string      $user_key  The subscription's `p256dh` (65 bytes).
	 * @param string      $auth      The subscription's `auth` secret (16 bytes).
	 * @param string|null $local_pem An ephemeral private key; a new one when null (tests pass one).
	 * @param string|null $salt      16 random bytes; new ones when null (tests pass them).
	 * @return string The request body.
	 * @throws \InvalidArgumentException When a key or the payload does not fit.
	 * @throws \RuntimeException When OpenSSL cannot encrypt.
	 */
	public static function encrypt( string $payload, string $user_key, string $auth, ?string $local_pem = null, ?string $salt = null ): string {
		if ( strlen( $payload ) > self::MAX_PAYLOAD ) {
			throw new \InvalidArgumentException( 'The push message is too long.' );
		}
		if ( 16 !== strlen( $auth ) ) {
			throw new \InvalidArgumentException( 'The auth secret must be 16 bytes.' );
		}
		$local_pem = $local_pem ?? Ec::generate()['private'];
		$salt      = $salt ?? random_bytes( 16 );
		if ( 16 !== strlen( $salt ) ) {
			throw new \InvalidArgumentException( 'The salt must be 16 bytes.' );
		}
		$local_key = Ec::publicPoint( $local_pem );
		$shared    = Ec::sharedSecret( $local_pem, $user_key );

		// RFC 8291 section 3.4: the input keying material.
		$prk_key = hash_hmac( 'sha256', $shared, $auth, true );
		$ikm     = hash_hmac( 'sha256', "WebPush: info\0" . $user_key . $local_key . "\x01", $prk_key, true );

		// RFC 8188 section 2.2 and 2.3: the content key and the nonce.
		$prk   = hash_hmac( 'sha256', $ikm, $salt, true );
		$cek   = substr( hash_hmac( 'sha256', "Content-Encoding: aes128gcm\0\x01", $prk, true ), 0, 16 );
		$nonce = substr( hash_hmac( 'sha256', "Content-Encoding: nonce\0\x01", $prk, true ), 0, 12 );

		// One record, the last one: the 0x02 delimiter and no padding.
		$tag    = '';
		$cipher = openssl_encrypt( $payload . "\x02", 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, $tag );
		if ( false === $cipher ) {
			throw new \RuntimeException( 'OpenSSL could not encrypt the push message.' );
		}

		return $salt . pack( 'N', self::RECORD_SIZE ) . chr( strlen( $local_key ) ) . $local_key . $cipher . $tag;
	}
}
