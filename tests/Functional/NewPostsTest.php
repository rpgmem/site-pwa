<?php

declare(strict_types=1);

namespace SitePwa\Tests\Functional;

use SitePwa\App\Content;
use SitePwa\Push\Dispatch;
use SitePwa\Push\Ec;
use SitePwa\Push\Keys;
use SitePwa\Push\NewPosts;
use SitePwa\Push\Subscriptions;
use SitePwa\Plugin;
use SitePwa\Push\Types;
use SitePwa\Settings;
use WP_UnitTestCase;

/**
 * A new post announces itself (#140): the first publish in a chosen
 * category queues a push to the accounts with notifications on, as the
 * News kind each person can turn off.
 *
 * @covers \SitePwa\Push\NewPosts
 * @covers \SitePwa\Push\Subscriptions
 * @covers \SitePwa\Settings
 */
final class NewPostsTest extends WP_UnitTestCase {

	private int $news;

	private int $other;

	protected function setUp(): void {
		parent::setUp();
		$this->news  = self::factory()->category->create( array( 'name' => 'Avisos' ) );
		$this->other = self::factory()->category->create( array( 'name' => 'Eventos' ) );
		$this->settings( array( $this->news ) );
	}

	protected function tearDown(): void {
		delete_option( Settings::OPTION );
		delete_option( Keys::OPTION );
		wp_unschedule_hook( Dispatch::CRON );
		parent::tearDown();
	}

	/**
	 * @param list<int> $categories The chosen categories.
	 */
	private function settings( array $categories, bool $push = true ): void {
		update_option(
			Settings::OPTION,
			array(
				'access'               => 'everyone',
				'push'                 => $push ? '1' : '0',
				'quiet_hours'          => '0', // The clock must not hold these messages (#296).
				'push_news_categories' => array_map( 'strval', $categories ),
			)
		);
	}

	private function subscriber(): int {
		$user = self::factory()->user->create();
		self::assertTrue( Subscriptions::add( $user, 'https://fcm.googleapis.com/fcm/send/fake-' . $user, Ec::b64url( Ec::generate()['public'] ), Ec::b64url( random_bytes( 16 ) ) ) );
		return $user;
	}

	/**
	 * The queued deliveries.
	 *
	 * @return list<array<int, mixed>>
	 */
	private function queued(): array {
		$found = array();
		foreach ( _get_cron_array() as $hooks ) {
			foreach ( $hooks[ Dispatch::CRON ] ?? array() as $job ) {
				$found[] = $job['args'];
			}
		}
		return $found;
	}

	/**
	 * @param array<string, mixed> $args Post fields.
	 */
	private function post( int $category, array $args = array() ): int {
		return self::factory()->post->create(
			array_merge(
				array(
					'post_title'    => 'Escola fechada na sexta',
					'post_excerpt'  => 'Reunião pedagógica.',
					'post_status'   => 'publish',
					'post_category' => array( $category ),
				),
				$args
			)
		);
	}

	public function test_the_first_publish_in_a_chosen_category_is_announced_to_the_subscribers(): void {
		$ana = $this->subscriber();
		self::factory()->user->create();

		$post   = $this->post( $this->news );
		$queued = $this->queued();
		self::assertCount( 1, $queued );
		self::assertSame( array( $ana ), $queued[0][0], 'only the accounts with notifications on' );
		self::assertSame( 'Escola fechada na sexta', $queued[0][1]['title'] );
		self::assertSame( 'Reunião pedagógica.', $queued[0][1]['body'] );
		self::assertSame( Content::url( $post ), $queued[0][1]['url'], 'it opens in the app' );
		self::assertSame( NewPosts::TYPE, $queued[0][2] );
		self::assertArrayNotHasKey( 'image', $queued[0][1], 'a post without a featured image sends none' );
	}

	public function test_the_featured_image_travels_with_the_notification(): void {
		$this->subscriber();
		$post = self::factory()->post->create( array( 'post_status' => 'draft', 'post_category' => array( $this->news ), 'post_title' => 'Feira' ) );
		$file = self::factory()->attachment->create_upload_object( Plugin::dir() . 'assets/img/brand/icon-512.png', $post );
		set_post_thumbnail( $post, $file );
		wp_publish_post( $post );

		$queued = $this->queued();
		self::assertCount( 1, $queued );
		self::assertSame( get_the_post_thumbnail_url( $post, 'medium_large' ), $queued[0][1]['image'] ?? null );
		self::assertStringStartsWith( home_url( '/' ), $queued[0][1]['image'] );
	}

	public function test_an_update_a_republish_or_another_category_sends_nothing(): void {
		$this->subscriber();
		$post = $this->post( $this->news );
		wp_unschedule_hook( Dispatch::CRON );

		wp_update_post( array( 'ID' => $post, 'post_title' => 'Escola fechada na segunda' ) );
		wp_update_post( array( 'ID' => $post, 'post_status' => 'draft' ) );
		wp_update_post( array( 'ID' => $post, 'post_status' => 'publish' ) );
		$this->post( $this->other );
		$this->post( $this->news, array( 'post_password' => 'fake-secret' ) );
		$this->post( $this->news, array( 'post_type' => 'page' ) );
		$this->post( $this->news, array( 'post_status' => 'draft' ) );

		self::assertSame( array(), $this->queued() );
	}

	public function test_a_scheduled_post_is_announced_when_it_goes_live(): void {
		$this->subscriber();
		$post = $this->post( $this->news, array( 'post_status' => 'future', 'post_date' => gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS ) ) );
		self::assertSame( array(), $this->queued() );
		wp_publish_post( $post );
		self::assertCount( 1, $this->queued() );
	}

	public function test_nothing_is_sent_with_no_category_with_push_off_or_with_no_subscriber(): void {
		$this->post( $this->news );
		self::assertSame( array(), $this->queued(), 'no subscriber' );

		$this->subscriber();
		$this->settings( array() );
		$this->post( $this->news );
		$this->settings( array( $this->news ), false );
		$this->post( $this->news );
		self::assertSame( array(), $this->queued() );
	}

	public function test_many_subscribers_are_queued_in_batches(): void {
		$users = array();
		for ( $i = 0; $i <= NewPosts::BATCH; $i++ ) {
			$users[] = $this->subscriber();
		}
		$post = get_post( $this->post( $this->other ) );
		self::assertInstanceOf( \WP_Post::class, $post );
		wp_set_post_categories( $post->ID, array( $this->news ) );
		self::assertSame( count( $users ), NewPosts::announce( $post ) );
		self::assertSame( array( NewPosts::BATCH, 1 ), array_map( static fn( array $job ): int => count( $job[0] ), $this->queued() ) );
		self::assertSame( 0, NewPosts::announce( $post ), 'announced once' );
	}

	public function test_the_news_kind_is_offered_only_while_a_category_is_chosen(): void {
		self::assertArrayHasKey( NewPosts::TYPE, Types::all() );
		$ana = $this->subscriber();
		Types::set( $ana, NewPosts::TYPE, false );
		self::assertFalse( Types::wants( $ana, NewPosts::TYPE ) );

		$this->settings( array() );
		self::assertArrayNotHasKey( NewPosts::TYPE, Types::all() );
		self::assertSame( array(), Settings::sanitize( array( 'push_news_categories' => array( '' ) ) )['push_news_categories'], 'unticking every box clears it' );
	}
}
