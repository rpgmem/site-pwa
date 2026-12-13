<?php

declare(strict_types=1);

namespace SitePwa\Tests\Functional;

use Jose\Component\Core\JWK;
use Minishlink\WebPush\ContentEncoding;
use Minishlink\WebPush\Encryption as Reference;
use SitePwa\Push\Dispatch;
use SitePwa\Push\Ec;
use SitePwa\Push\Encryption;
use SitePwa\Push\Keys;
use SitePwa\Push\Sender;
use SitePwa\Push\Vapid;
use WP_UnitTestCase;

/**
 * Web Push's cryptography, written on PHP's OpenSSL with no shipped
 * dependency (#117), held to minishlink/web-push (a development dependency
 * only) byte for byte, and decrypted back the way a browser does.
 *
 * @covers \SitePwa\Push\Ec
 * @covers \SitePwa\Push\Encryption
 * @covers \SitePwa\Push\Vapid
 * @covers \SitePwa\Push\Keys
 * @covers \SitePwa\Push\Sender
 */
final class PushCryptoTest extends WP_UnitTestCase {

	private const ENDPOINT = 'https://fcm.googleapis.com/fcm/send/fake-endpoint-token';

	protected function tearDown(): void {
		delete_option( Keys::OPTION );
		remove_all_filters( 'pre_http_request' );
		remove_all_filters( 'site_pwa_push_hosts' );
		parent::tearDown();
	}

	/**
	 * What the browser does with a body: RFC 8291 and RFC 8188, receiver side.
	 *
	 * @return string The plaintext, delimiter included.
	 */
	private static function decrypt( string $body, string $user_pem, string $auth ): string {
		$salt   = substr( $body, 0, 16 );
		$rs     = unpack( 'N', substr( $body, 16, 4 ) )[1];
		$idlen  = ord( $body[20] );
		$sender = substr( $body, 21, $idlen );
		$cipher = substr( $body, 21 + $idlen );
		self::assertSame( Encryption::RECORD_SIZE, $rs );
		self::assertSame( 65, $idlen );

		$user_key = Ec::publicPoint( $user_pem );
		$shared   = Ec::sharedSecret( $user_pem, $sender );
		$ikm      = hash_hmac( 'sha256', "WebPush: info\0" . $user_key . $sender . "\x01", hash_hmac( 'sha256', $shared, $auth, true ), true );
		$prk      = hash_hmac( 'sha256', $ikm, $salt, true );
		$cek      = substr( hash_hmac( 'sha256', "Content-Encoding: aes128gcm\0\x01", $prk, true ), 0, 16 );
		$nonce    = substr( hash_hmac( 'sha256', "Content-Encoding: nonce\0\x01", $prk, true ), 0, 12 );
		$plain    = openssl_decrypt( substr( $cipher, 0, -16 ), 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, substr( $cipher, -16 ) );
		self::assertIsString( $plain, 'the tag verifies' );
		return $plain;
	}

	/**
	 * A raw ES256 signature back to DER, for openssl_verify().
	 */
	private static function rawToDer( string $raw ): string {
		$int = static function ( string $bytes ): string {
			$bytes = ltrim( $bytes, "\0" );
			if ( '' === $bytes || ord( $bytes[0] ) > 0x7f ) {
				$bytes = "\0" . $bytes;
			}
			return "\x02" . chr( strlen( $bytes ) ) . $bytes;
		};
		$seq = $int( substr( $raw, 0, 32 ) ) . $int( substr( $raw, 32 ) );
		return "\x30" . chr( strlen( $seq ) ) . $seq;
	}

	public function test_a_key_pair_and_base64url(): void {
		$pair = Ec::generate();
		self::assertSame( 65, strlen( $pair['public'] ) );
		self::assertSame( "\x04", $pair['public'][0] );
		self::assertSame( $pair['public'], Ec::publicPoint( $pair['private'] ) );
		self::assertSame( 32, strlen( Ec::privateScalar( $pair['private'] ) ) );

		self::assertSame( $pair['public'], Ec::unb64url( Ec::b64url( $pair['public'] ) ) );
		self::assertStringNotContainsString( '=', Ec::b64url( 'ab' ) );
		self::assertSame( 'ab', Ec::unb64url( 'YWI=' ), 'padding is accepted' );
		self::assertSame( '', Ec::unb64url( 'not base64!' ) );

		$this->expectException( \InvalidArgumentException::class );
		Ec::publicPem( substr( $pair['public'], 1 ) );
	}

	public function test_the_body_is_byte_identical_to_the_reference_library(): void {
		foreach ( array( '{"title":"Hi"}', Dispatch::payload( (array) Dispatch::message( array( 'title' => 'Hi', 'badge' => 2, 'actions' => array( array( 'title' => 'Go', 'url' => '/app/' ) ) ) ), 'https://x.test/o' ), str_repeat( 'é', 300 ), '', str_repeat( 'x', Encryption::MAX_PAYLOAD ) ) as $payload ) {
			$browser = Ec::generate();
			$auth    = random_bytes( 16 );
			$local   = Ec::generate()['private'];
			$salt    = random_bytes( 16 );

			$ours = Encryption::encrypt( $payload, $browser['public'], $auth, $local, $salt );

			$point = Ec::publicPoint( $local );
			$jwk   = new JWK(
				array(
					'kty' => 'EC',
					'crv' => 'P-256',
					'd'   => Ec::b64url( Ec::privateScalar( $local ) ),
					'x'   => Ec::b64url( substr( $point, 1, 32 ) ),
					'y'   => Ec::b64url( substr( $point, 33, 32 ) ),
				)
			);
			$theirs = Reference::deterministicEncrypt(
				Reference::padPayload( $payload, 0, ContentEncoding::aes128gcm ),
				Ec::b64url( $browser['public'] ),
				Ec::b64url( $auth ),
				ContentEncoding::aes128gcm,
				array( $jwk ),
				$salt
			);
			$reference = Reference::getContentCodingHeader( $salt, $theirs['localPublicKey'], ContentEncoding::aes128gcm ) . $theirs['cipherText'];

			self::assertSame( bin2hex( $reference ), bin2hex( $ours ), 'payload of ' . strlen( $payload ) . ' bytes' );
			self::assertSame( $payload . "\x02", self::decrypt( $ours, $browser['private'], $auth ) );
		}
		self::assertLessThanOrEqual( 4096, strlen( $ours ), 'the longest message still fits a push service\'s 4 KB' );
	}

	public function test_every_message_gets_its_own_key_and_salt(): void {
		$browser = Ec::generate();
		$auth    = random_bytes( 16 );
		$one     = Encryption::encrypt( 'same', $browser['public'], $auth );
		$two     = Encryption::encrypt( 'same', $browser['public'], $auth );

		self::assertNotSame( substr( $one, 0, 16 ), substr( $two, 0, 16 ), 'salt' );
		self::assertNotSame( substr( $one, 21, 65 ), substr( $two, 21, 65 ), 'ephemeral key' );
		self::assertSame( "same\x02", self::decrypt( $one, $browser['private'], $auth ) );
		self::assertSame( "same\x02", self::decrypt( $two, $browser['private'], $auth ) );
	}

	public function test_a_message_or_a_key_that_does_not_fit_is_refused(): void {
		$browser = Ec::generate()['public'];
		$cases   = array(
			'too long'  => static fn() => Encryption::encrypt( str_repeat( 'x', Encryption::MAX_PAYLOAD + 1 ), $browser, random_bytes( 16 ) ),
			'short auth' => static fn() => Encryption::encrypt( 'x', $browser, random_bytes( 15 ) ),
			'bad salt'  => static fn() => Encryption::encrypt( 'x', $browser, random_bytes( 16 ), null, 'short' ),
			'bad key'   => static fn() => Encryption::encrypt( 'x', substr( $browser, 0, 64 ), random_bytes( 16 ) ),
		);
		foreach ( $cases as $name => $case ) {
			try {
				$case();
				self::fail( $name . ' was accepted' );
			} catch ( \InvalidArgumentException $e ) {
				self::assertNotSame( '', $e->getMessage(), $name );
			}
		}
	}

	public function test_the_vapid_token_verifies_and_carries_its_claims(): void {
		$pair   = Ec::generate();
		$now    = 1798761600;
		$header = Vapid::header( 'https://updates.push.services.mozilla.com:443/wpush/v2/fake', $pair['public'], $pair['private'], 'https://example.org/', $now );

		self::assertSame( 1, preg_match( '/^vapid t=([\w-]+)\.([\w-]+)\.([\w-]+), k=([\w-]+)$/', $header, $m ) );
		self::assertSame( $pair['public'], Ec::unb64url( $m[4] ) );
		self::assertSame( array( 'typ' => 'JWT', 'alg' => 'ES256' ), json_decode( Ec::unb64url( $m[1] ), true ) );
		self::assertSame(
			array(
				'aud' => 'https://updates.push.services.mozilla.com:443',
				'exp' => $now + 12 * HOUR_IN_SECONDS,
				'sub' => 'https://example.org/',
			),
			json_decode( Ec::unb64url( $m[2] ), true )
		);
		$signature = Ec::unb64url( $m[3] );
		self::assertSame( 64, strlen( $signature ) );
		self::assertSame( 1, openssl_verify( $m[1] . '.' . $m[2], self::rawToDer( $signature ), Ec::publicPem( $pair['public'] ), OPENSSL_ALGO_SHA256 ) );

		$this->expectException( \InvalidArgumentException::class );
		Vapid::header( 'not a url', $pair['public'], $pair['private'], 'https://example.org/' );
	}

	public function test_signatures_convert_from_der_whatever_their_integers_look_like(): void {
		$pair = Ec::generate();
		for ( $i = 0; $i < 40; $i++ ) {
			$raw = Ec::sign( 'message ' . $i, $pair['private'] );
			self::assertSame( 64, strlen( $raw ) );
			self::assertSame( 1, openssl_verify( 'message ' . $i, self::rawToDer( $raw ), Ec::publicPem( $pair['public'] ), OPENSSL_ALGO_SHA256 ) );
		}
		foreach ( array( '', "\x31\x00", "\x30\x06\x03\x01\x01\x02\x01\x01", "\x30\x26\x02\x21" . str_repeat( "\x01", 33 ) . "\x02\x01\x01" ) as $bad ) {
			try {
				Ec::derToRaw( $bad );
				self::fail( 'accepted ' . bin2hex( $bad ) );
			} catch ( \RuntimeException $e ) {
				self::assertNotSame( '', $e->getMessage() );
			}
		}
	}

	public function test_the_key_pair_is_made_once_and_kept_out_of_autoload(): void {
		$first = Keys::get();
		self::assertSame( $first, Keys::get() );
		self::assertSame( Ec::b64url( $first['public'] ), Keys::publicKey() );
		self::assertSame( home_url( '/' ), Keys::subject() );

		global $wpdb;
		self::assertSame( 'off', $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", Keys::OPTION ) ) );

		update_option( Keys::OPTION, array( 'public' => 'short', 'private' => 'x' ), false );
		self::assertNotSame( $first['public'], Keys::get()['public'], 'a damaged pair is replaced' );
	}

	public function test_only_known_push_services_on_https_are_accepted(): void {
		self::assertTrue( Sender::allowed( self::ENDPOINT ) );
		self::assertTrue( Sender::allowed( 'https://web.push.apple.com/QGuQyavXutnMH' ) );
		self::assertTrue( Sender::allowed( 'https://wns2-by3p.notify.windows.com/w/?token=x' ) );
		self::assertTrue( Sender::allowed( 'https://updates.push.services.mozilla.com/wpush/v2/x' ) );
		self::assertFalse( Sender::allowed( 'http://fcm.googleapis.com/fcm/send/x' ), 'not https' );
		self::assertFalse( Sender::allowed( 'https://evilfcm.googleapis.com.example.org/x' ) );
		self::assertFalse( Sender::allowed( 'https://notfcm.googleapis.com/x' ) );
		self::assertFalse( Sender::allowed( 'https://user:pass@fcm.googleapis.com/x' ) );
		self::assertFalse( Sender::allowed( 'https://127.0.0.1/x' ) );
		self::assertFalse( Sender::allowed( 'nonsense' ) );

		add_filter( 'site_pwa_push_hosts', static fn( array $hosts ): array => array_merge( $hosts, array( 'push.example.org' ) ) );
		self::assertTrue( Sender::allowed( 'https://push.example.org/x' ) );
	}

	public function test_a_message_is_posted_encrypted_and_a_gone_subscription_is_reported(): void {
		$browser      = Ec::generate();
		$auth         = random_bytes( 16 );
		$subscription = array(
			'endpoint' => self::ENDPOINT,
			'p256dh'   => Ec::b64url( $browser['public'] ),
			'auth'     => Ec::b64url( $auth ),
		);
		$seen   = array();
		$status = 201;
		add_filter(
			'pre_http_request',
			static function ( $pre, array $args, string $url ) use ( &$seen, &$status ) {
				$seen = array( 'url' => $url ) + $args;
				return array(
					'headers'  => array(),
					'body'     => '',
					'response' => array( 'code' => $status, 'message' => '' ),
					'cookies'  => array(),
				);
			},
			10,
			3
		);

		self::assertSame( array( 'status' => 201, 'gone' => false ), Sender::send( $subscription, '{"title":"Hi"}', 'high' ) );
		self::assertSame( self::ENDPOINT, $seen['url'] );
		self::assertSame( 'aes128gcm', $seen['headers']['Content-Encoding'] );
		self::assertSame( 'high', $seen['headers']['Urgency'] );
		self::assertSame( (string) DAY_IN_SECONDS, $seen['headers']['TTL'] );
		self::assertStringStartsWith( 'vapid t=', $seen['headers']['Authorization'] );
		self::assertStringEndsWith( 'k=' . Keys::publicKey(), $seen['headers']['Authorization'] );
		self::assertSame( 0, $seen['redirection'] );
		self::assertSame( "{\"title\":\"Hi\"}\x02", self::decrypt( $seen['body'], $browser['private'], $auth ) );

		Sender::send( $subscription, 'x', 'loud' );
		self::assertSame( 'normal', $seen['headers']['Urgency'], 'an unknown urgency is normal' );

		$status = 410;
		self::assertSame( array( 'status' => 410, 'gone' => true ), Sender::send( $subscription, 'x' ) );
		$status = 404;
		self::assertTrue( Sender::send( $subscription, 'x' )['gone'] );
		$status = 500;
		self::assertFalse( Sender::send( $subscription, 'x' )['gone'], 'a server error keeps the subscription' );

		$seen = array();
		self::assertSame( array( 'status' => 0, 'gone' => true ), Sender::send( array( 'endpoint' => 'https://127.0.0.1/x' ) + $subscription, 'x' ) );
		self::assertSame( array( 'status' => 0, 'gone' => true ), Sender::send( array( 'auth' => 'short' ) + $subscription, 'x' ) );
		self::assertSame( array(), $seen, 'nothing was posted' );
		self::assertSame( array( 'status' => 0, 'gone' => false ), Sender::send( $subscription, str_repeat( 'x', Encryption::MAX_PAYLOAD + 1 ) ), 'a message too long is not sent and keeps the subscription' );

		remove_all_filters( 'pre_http_request' );
		add_filter( 'pre_http_request', static fn() => new \WP_Error( 'http_request_failed', 'down' ) );
		self::assertSame( array( 'status' => 0, 'gone' => false ), Sender::send( $subscription, 'x' ) );
	}
}
