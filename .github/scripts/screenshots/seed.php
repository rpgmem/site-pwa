<?php
/**
 * Fills a throwaway WordPress with invented people and data for the
 * screenshots in docs/screenshots/. Never run it on a site that matters: it
 * renames user 1, deletes every post and writes the plugin's settings.
 *
 * Usage: php seed.php /path/to/wp-load.php
 *
 * Every name, address and text is invented, and every e-mail is on a domain
 * reserved for examples (RFC 2606), so no screenshot shows a real person.
 *
 * @package SitePwa
 */

// phpcs:ignoreFile -- Developer tooling that never ships (.distignore drops .github/); it writes to a throwaway site from the command line.

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}
if ( empty( $argv[1] ) || ! is_file( $argv[1] ) ) {
	fwrite( STDERR, "Usage: php seed.php /path/to/wp-load.php\n" );
	exit( 1 );
}

require $argv[1];
require_once ABSPATH . 'wp-admin/includes/image.php';
require_once ABSPATH . 'wp-admin/includes/file.php';
require_once ABSPATH . 'wp-admin/includes/media.php';
require_once ABSPATH . 'wp-admin/includes/taxonomy.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

use SitePwa\App\Invites;
use SitePwa\App\Usage;
use SitePwa\Push\Inbox;
use SitePwa\Push\Notices;
use SitePwa\Push\Stats;
use SitePwa\Settings;

mt_srand( 2026 );
add_filter( 'pre_wp_mail', '__return_false' );
$now = time();

// The site and the administrator the screenshots are taken as.
update_option( 'blogname', 'Riverside School' );
update_option( 'blogdescription', 'News and services for families and staff' );
wp_update_user(
	array(
		'ID'           => 1,
		'display_name' => 'Maria Souza',
		'first_name'   => 'Maria',
		'last_name'    => 'Souza',
		'user_email'   => 'maria.souza@example.org',
	)
);

// Invented accounts, each with the last day it opened the installed app.
$people = array(
	array( 'ana.lima', 'Ana Lima', 'android', 0 ),
	array( 'bruno.costa', 'Bruno Costa', 'ios', 1 ),
	array( 'carla.mendes', 'Carla Mendes', 'android', 2 ),
	array( 'diego.rocha', 'Diego Rocha', 'desktop', 3 ),
	array( 'elisa.prado', 'Elisa Prado', 'ios', 5 ),
	array( 'fabio.nunes', 'Fábio Nunes', 'android', 8 ),
	array( 'gabriela.reis', 'Gabriela Reis', 'android', 12 ),
	array( 'hugo.martins', 'Hugo Martins', 'ios', 20 ),
	array( 'isabel.freitas', 'Isabel Freitas', 'android', 41 ),
	array( 'joao.teixeira', 'João Teixeira', 'desktop', 75 ),
);
$ids = array();
foreach ( $people as $person ) {
	list( $login, $name, $platform, $days ) = $person;
	$user = get_user_by( 'login', $login );
	$id   = $user ? (int) $user->ID : (int) wp_insert_user(
		array(
			'user_login'   => $login,
			'user_pass'    => wp_generate_password( 24 ),
			'user_email'   => $login . '@example.org',
			'display_name' => $name,
			'first_name'   => strtok( $name, ' ' ),
			'last_name'    => substr( $name, strpos( $name, ' ' ) + 1 ),
			'role'         => 'subscriber',
		)
	);
	update_user_meta( $id, Usage::META_AT, $now - $days * DAY_IN_SECONDS - mt_rand( 0, 36000 ) );
	update_user_meta( $id, Usage::META_PLATFORM, $platform );
	$ids[] = $id;
}
update_user_meta( 1, Usage::META_AT, $now - 3600 );
update_user_meta( 1, Usage::META_PLATFORM, 'android' );

/**
 * A flat illustration drawn with GD, so the repository carries no photo.
 *
 * @param string   $file   Where to write the JPEG.
 * @param int[]    $ground The background colour.
 * @param int[][]  $shapes Circles: x, y, diameter, r, g, b.
 */
function site_pwa_seed_picture( string $file, array $ground, array $shapes ): void {
	$image = imagecreatetruecolor( 1200, 675 );
	imagefill( $image, 0, 0, imagecolorallocate( $image, ...$ground ) );
	foreach ( $shapes as $shape ) {
		imagefilledellipse( $image, $shape[0], $shape[1], $shape[2], $shape[2], imagecolorallocate( $image, $shape[3], $shape[4], $shape[5] ) );
	}
	imagejpeg( $image, $file, 85 );
	imagedestroy( $image );
}

// News: three posts in one category, two with a picture.
foreach ( get_posts( array( 'post_type' => array( 'post', 'page' ), 'numberposts' => -1, 'post_status' => 'any' ) ) as $old ) {
	wp_delete_post( $old->ID, true );
}
$category = (int) wp_create_category( 'News' );
$posts    = array(
	array(
		'Science fair opens on Friday',
		'<!-- wp:paragraph --><p>Students show their projects in the gym from 9am. Families are welcome.</p><!-- /wp:paragraph -->',
		array( array( 30, 90, 140 ), array( array( 300, 340, 360, 242, 184, 63 ), array( 760, 260, 260, 96, 190, 170 ), array( 980, 480, 200, 235, 110, 90 ) ) ),
	),
	array(
		'New library hours',
		'<!-- wp:paragraph --><p>The library now stays open until 6pm on weekdays, starting next Monday.</p><!-- /wp:paragraph -->',
		array( array( 236, 226, 205 ), array( array( 260, 420, 300, 120, 80, 60 ), array( 620, 300, 380, 40, 110, 150 ), array( 980, 200, 180, 200, 70, 70 ) ) ),
	),
	array(
		"Parents' evening on Thursday",
		"<!-- wp:paragraph --><p>The term's parents' evening is on <strong>Thursday at 7pm</strong>, in the school hall.</p><!-- /wp:paragraph --><!-- wp:heading --><h2>Agenda</h2><!-- /wp:heading --><!-- wp:list --><ul><li>Term reports</li><li>Catch-up calendar</li><li>End-of-year party</li></ul><!-- /wp:list --><!-- wp:quote --><blockquote class=\"wp-block-quote\"><p>Bring the signed homework diary.</p></blockquote><!-- /wp:quote -->",
		null,
	),
);
$post_ids = array();
foreach ( $posts as $index => $post ) {
	$id = (int) wp_insert_post(
		array(
			'post_type'     => 'post',
			'post_status'   => 'publish',
			'post_title'    => $post[0],
			'post_content'  => $post[1],
			'post_excerpt'  => 2 === $index ? "Thursday at 7pm in the school hall: term reports and the catch-up calendar." : '',
			'post_category' => array( $category ),
			'post_date_gmt' => gmdate( 'Y-m-d H:i:s', $now - ( 3 - $index ) * DAY_IN_SECONDS ),
			'post_author'   => 1,
		)
	);
	update_post_meta( $id, '_site_pwa_announced', 1 );
	if ( null !== $post[2] ) {
		$file = wp_tempnam( 'seed.jpg' );
		site_pwa_seed_picture( $file, $post[2][0], $post[2][1] );
		$attachment = media_handle_sideload( array( 'name' => 'news-' . $index . '.jpg', 'tmp_name' => $file ), $id );
		if ( ! is_wp_error( $attachment ) ) {
			set_post_thumbnail( $id, $attachment );
		}
	}
	$post_ids[] = $id;
}

// Two pages offered on the app's home.
$pages = array();
foreach ( array( 'School calendar' => 'Term dates and holidays.', 'Contact' => 'The school office answers on weekdays from 8am to 5pm.' ) as $title => $text ) {
	$pages[] = (int) wp_insert_post(
		array(
			'post_type'    => 'page',
			'post_status'  => 'publish',
			'post_title'   => $title,
			'post_content' => '<!-- wp:paragraph --><p>' . $text . '</p><!-- /wp:paragraph -->',
		)
	);
}

// The app: on for testers, invites allowed, news and notifications on.
$settings = array_merge(
	Settings::get(),
	array(
		'enabled'              => true,
		'access'               => 'testers',
		'testers'              => array_slice( $ids, 0, 4 ),
		'invites'              => true,
		'name'                 => 'Riverside School',
		'short_name'           => 'Riverside',
		'news_categories'      => array( $category ),
		'news_home_count'      => 3,
		'push'                 => true,
		'push_news_categories' => array( $category ),
		'app_pages'            => array_fill_keys( $pages, false ),
	)
);
update_option( Settings::OPTION, $settings );

// Invite links: one in use, one fresh, one revoked.
delete_option( Invites::OPTION );
$families = Invites::create( 'Families of year 5', 30, 40 );
Invites::create( 'Teaching staff', 7, 25 );
$old = Invites::create( 'Open day visitors', 7, 10 );
Invites::revoke( $old['token'] );
foreach ( array_slice( $ids, 4, 3 ) as $id ) {
	Invites::redeem( $families['token'], $id );
}

// Notices already sent and one scheduled, as the App notice screen lists them.
$records = array(
	array( 'Science fair this Friday', 'Doors open at 9am in the gym.', Notices::SCHEDULED, $now + 2 * DAY_IN_SECONDS, 0 ),
	array( 'School closed on Monday', 'Staff training day: there are no classes.', Notices::SENT, $now - DAY_IN_SECONDS, 214 ),
	array( 'Reports are ready', 'Term reports can be read in the app.', Notices::SENT, $now - 6 * DAY_IN_SECONDS, 198 ),
);
$list = array();
foreach ( $records as $record ) {
	$list[] = array(
		'id'             => wp_generate_uuid4(),
		'title'          => $record[0],
		'body'           => $record[1],
		'url'            => '',
		'audience'       => Notices::ALL,
		'segments'       => array(),
		'segment_labels' => array(),
		'at'             => $record[3],
		'by'             => 1,
		'status'         => $record[2],
		'count'          => $record[4],
	);
}
update_option( Notices::OPTION, $list, false );

// What the person in the screenshots received.
delete_user_meta( 1, Inbox::META );
delete_user_meta( 1, Inbox::SEEN );
foreach ( array( 'Reports are ready' => 'Term reports can be read in the app.', 'School closed on Monday' => 'Staff training day: there are no classes.', 'New library hours' => 'Open until 6pm on weekdays.' ) as $title => $body ) {
	Inbox::add( 1, array( 'title' => $title, 'body' => $body, 'url' => home_url( '/app/' ) ), 'site_pwa_notice' );
}

// Thirty days of sent and opened counts.
$days = array();
for ( $back = 29; $back >= 0; $back-- ) {
	$sent = mt_rand( 0, 3 ) ? 0 : mt_rand( 150, 230 );
	if ( $sent > 0 ) {
		$days[ gmdate( 'Y-m-d', $now - $back * DAY_IN_SECONDS ) ] = array(
			'site_pwa_notice' => array(
				'sent'   => $sent,
				'opened' => (int) round( $sent * mt_rand( 35, 70 ) / 100 ),
			),
		);
	}
}
update_option( Stats::OPTION, array( 'days' => $days, 'used' => array() ), false );

// A demo consumer, as another plugin would register its screens.
$mu = WP_CONTENT_DIR . '/mu-plugins';
wp_mkdir_p( $mu );
file_put_contents(
	$mu . '/site-pwa-demo-screens.php',
	<<<'PHP'
<?php
/**
 * Plugin Name: Site PWA demo screens
 * Description: Invented screens for the screenshots.
 */
add_action( 'site_pwa_register_screens', static function ( $screens ): void {
	$screens->add( 'timetable', array(
		'label'    => 'Timetable',
		'icon'     => 'calendar',
		'place'    => 'nav',
		'position' => 1,
		'render'   => static function (): string {
			$rows = array( array( '07:30', 'Mathematics', 'Room 12' ), array( '08:20', 'Portuguese', 'Room 12' ), array( '09:10', 'Science', 'Lab 2' ), array( '10:20', 'Physical education', 'Gym' ), array( '11:10', 'History', 'Room 7' ) );
			$out  = '<p>Year 5 B, today.</p><ul class="site-pwa-list">';
			foreach ( $rows as $row ) {
				$out .= '<li class="site-pwa-list-item"><strong>' . esc_html( $row[0] ) . '</strong> ' . esc_html( $row[1] ) . ' <span>· ' . esc_html( $row[2] ) . '</span></li>';
			}
			return $out . '</ul>';
		},
	) );
	$screens->add( 'messages', array(
		'label'    => 'Messages',
		'icon'     => 'email',
		'place'    => 'nav',
		'position' => 2,
		'badge'    => '2',
		'render'   => static fn(): string => '<p>Two new messages from the school office.</p>',
	) );
	$screens->add( 'lunch', array(
		'label'    => 'Lunch menu',
		'icon'     => 'list',
		'subtitle' => 'This week',
		'render'   => static fn(): string => '<p>Rice, beans and vegetables every day.</p>',
	) );
}, 10, 2 );
PHP
);

flush_rewrite_rules( false );
echo 'Seeded ', count( $ids ), ' people, ', count( $post_ids ), ' posts, ', count( $pages ), " pages.\n";
