<?php
/**
 * Fresh-install gate: activate into an empty database, seed, uninstall, and
 * prove nothing of the plugin's is left (#364).
 *
 * Free Form Certificate's and WaitCast's `fresh-install` jobs are the model
 * (rpgmem/ffcertificate#994, rpgmem/waitcast#625). The unit guard
 * `UninstallTest` compares lists with lists. It cannot see what a real
 * activation and a used site write (a scheduled event, a capability on a
 * role, a file under uploads or in mu-plugins), nor whether `uninstall.php`
 * actually removes it from a real database. This script runs against a
 * throwaway WordPress the workflow installed onto an empty database, so
 * everything of Site PWA's it finds was made by this plugin.
 *
 * What the plugin owns is named by its prefixes (`site_pwa_`, `_site_pwa_`,
 * the `site-pwa` uploads folder, the `site-pwa-lean.php` loader), and the
 * proof is the footprint, read the same way before and after the uninstall.
 *
 * Phases, in the order the workflow runs them:
 *
 *   activate  The plugin was just activated: it is loaded and the footprint
 *             is printed.
 *   seeded    The screenshot seed filled the site (invites, inbox, usage,
 *             settings). The footprint is printed and carries user meta.
 *   plant     The plugin is deactivated. One object per kind the code can
 *             write and the seed does not reach goes in: each event the
 *             plugin schedules, the capability administrators may grant,
 *             the updater's site transient, an announced post, a file in
 *             the uploads folder and the lean loader in mu-plugins. Then
 *             the positive control: the reader must see each kind.
 *   uninstall The plugin was deleted. No option, transient, site transient,
 *             user meta, post meta, capability, event, uploads folder or
 *             loader of the plugin's is left.
 *
 * Usage:
 *   php fresh-install-check.php <wp-root> <phase>
 *
 * The uninstall phase runs after WordPress deleted the plugin's folder, so
 * the workflow runs this file from the checkout, and copies the plugin into
 * the site rather than linking it: never delete the plugin from a symlinked
 * checkout, whose folder is the repository.
 *
 * Exit codes: 0 = pass, 1 = a check failed.
 *
 * @package SitePwa
 */

declare(strict_types=1);

// phpcs:ignoreFile -- CI tooling that never ships (.distignore drops .github/); it reads a throwaway site from the command line.

/**
 * Every event hook the plugin schedules. The plant phase schedules each,
 * because deactivation leaves events in place for uninstall.php to clear.
 */
const SITE_PWA_FRESH_EVENTS = array( 'site_pwa_icon_build', 'site_pwa_notice_send', 'site_pwa_push_send' );

/**
 * Files the screenshot seed writes, which are its own and not the plugin's.
 * The seed's demo screens stay after the uninstall on a throwaway site; a
 * file of the plugin's never belongs here.
 */
const SITE_PWA_FRESH_SEED_FILES = array( 'mu-plugins/site-pwa-demo-screens.php' );

/**
 * Print one result.
 *
 * @param bool   $ok     Whether the check passed.
 * @param string $label  Short name.
 * @param string $detail What was found.
 */
function site_pwa_fresh_check( bool $ok, string $label, string $detail = '' ): bool {
	printf( "  [%s] %-40s %s\n", $ok ? 'PASS' : 'FAIL', $label, $detail );
	return $ok;
}

/**
 * Whether a name belongs to the plugin.
 *
 * @param string $name An option, transient, meta key, hook or capability.
 */
function site_pwa_fresh_owned( string $name ): bool {
	return 0 === strpos( $name, 'site_pwa_' ) || 0 === strpos( $name, '_site_pwa_' );
}

/**
 * Every object of the plugin's in the database and on disk, by kind.
 *
 * @return array<string, list<string>>
 */
function site_pwa_fresh_footprint(): array {
	global $wpdb;
	$sorted = static function ( array $values ): array {
		$values = array_values( array_unique( array_map( 'strval', $values ) ) );
		sort( $values );
		return $values;
	};

	$tables = array();
	foreach ( (array) $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix . 'site_pwa' ) . '%' ) ) as $table ) {
		$tables[] = substr( (string) $table, strlen( $wpdb->prefix ) );
	}

	// `_` is a LIKE wildcard, so the query is wide and the PHP filter decides.
	$options         = array();
	$transients      = array();
	$site_transients = array();
	foreach ( (array) $wpdb->get_col( $wpdb->prepare( 'SELECT option_name FROM %i WHERE option_name LIKE %s', $wpdb->options, '%' . $wpdb->esc_like( 'site_pwa_' ) . '%' ) ) as $name ) {
		$name = (string) $name;
		if ( preg_match( '/^_site_transient_(?:timeout_)?(.+)$/', $name, $m ) ) {
			if ( site_pwa_fresh_owned( $m[1] ) ) {
				$site_transients[] = $m[1];
			}
		} elseif ( preg_match( '/^_transient_(?:timeout_)?(.+)$/', $name, $m ) ) {
			if ( site_pwa_fresh_owned( $m[1] ) ) {
				$transients[] = $m[1];
			}
		} elseif ( site_pwa_fresh_owned( $name ) ) {
			$options[] = $name;
		}
	}

	$meta = static function ( string $table ) use ( $wpdb ): array {
		return array_values( array_filter( array_map( 'strval', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT meta_key FROM %i WHERE meta_key LIKE %s', $table, '%' . $wpdb->esc_like( 'site_pwa_' ) . '%' ) ) ), 'site_pwa_fresh_owned' ) );
	};

	// Read from the stored option, never from has_cap(): a filter can grant
	// a capability without writing it.
	$caps = array();
	foreach ( (array) get_option( $wpdb->prefix . 'user_roles', array() ) as $slug => $role ) {
		foreach ( array_keys( (array) ( $role['capabilities'] ?? array() ) ) as $cap ) {
			if ( site_pwa_fresh_owned( (string) $cap ) ) {
				$caps[] = 'role ' . $slug . ': ' . $cap;
			}
		}
	}
	foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT user_id, meta_value FROM %i WHERE meta_key = %s', $wpdb->usermeta, $wpdb->prefix . 'capabilities' ) ) as $row ) {
		$granted = maybe_unserialize( (string) $row->meta_value );
		foreach ( array_keys( is_array( $granted ) ? $granted : array() ) as $cap ) {
			if ( site_pwa_fresh_owned( (string) $cap ) ) {
				$caps[] = 'user ' . (int) $row->user_id . ': ' . $cap;
			}
		}
	}

	$events = array();
	foreach ( (array) _get_cron_array() as $hooks ) {
		foreach ( array_keys( (array) $hooks ) as $hook ) {
			if ( site_pwa_fresh_owned( (string) $hook ) ) {
				$events[] = (string) $hook;
			}
		}
	}

	$files = array();
	$base  = (string) wp_upload_dir( null, false )['basedir'];
	foreach ( (array) scandir( $base ) as $entry ) {
		if ( is_string( $entry ) && 0 === strpos( $entry, 'site-pwa' ) ) {
			$files[] = 'uploads/' . $entry;
		}
	}
	if ( is_dir( WPMU_PLUGIN_DIR ) ) {
		foreach ( (array) scandir( WPMU_PLUGIN_DIR ) as $entry ) {
			if ( is_string( $entry ) && 0 === strpos( $entry, 'site-pwa' ) ) {
				$files[] = 'mu-plugins/' . $entry;
			}
		}
	}

	$files = array_values( array_diff( $files, SITE_PWA_FRESH_SEED_FILES ) );

	return array(
		'tables'          => $sorted( $tables ),
		'options'         => $sorted( $options ),
		'transients'      => $sorted( $transients ),
		'site transients' => $sorted( $site_transients ),
		'user meta'       => $sorted( $meta( $wpdb->usermeta ) ),
		'post meta'       => $sorted( $meta( $wpdb->postmeta ) ),
		'capabilities'    => $sorted( $caps ),
		'events'          => $sorted( $events ),
		'files'           => $sorted( $files ),
	);
}

/**
 * Print the footprint, one line per kind.
 *
 * @param array<string, list<string>> $found The footprint.
 */
function site_pwa_fresh_print( array $found ): void {
	foreach ( $found as $kind => $names ) {
		printf( "  [INFO] %-40s %s\n", $kind, count( $names ) . ( $names ? ': ' . implode( ', ', $names ) : '' ) );
	}
}

// ------------------------------------------------------------------ arguments

$site_pwa_root  = rtrim( (string) ( $argv[1] ?? '' ), '/' );
$site_pwa_phase = (string) ( $argv[2] ?? '' );
if ( '' === $site_pwa_root || ! in_array( $site_pwa_phase, array( 'activate', 'seeded', 'plant', 'uninstall' ), true ) ) {
	fwrite( STDERR, "usage: fresh-install-check.php <wp-root> activate|seeded|plant|uninstall\n" );
	exit( 1 );
}

echo "Site PWA fresh-install check ({$site_pwa_phase})\n";

$_SERVER['HTTP_HOST']   = $_SERVER['HTTP_HOST'] ?? 'localhost';
$_SERVER['REQUEST_URI'] = '/';
require_once $site_pwa_root . '/wp-load.php';

$ok    = true;
$found = site_pwa_fresh_footprint();

if ( 'activate' === $site_pwa_phase ) {
	$ok = site_pwa_fresh_check( in_array( 'site-pwa/site-pwa.php', (array) get_option( 'active_plugins', array() ), true ), 'plugin active' ) && $ok;
	$ok = site_pwa_fresh_check( class_exists( \SitePwa\Plugin::class ), 'plugin loaded' ) && $ok;
	site_pwa_fresh_print( $found );
	$ok = site_pwa_fresh_check( array() === $found['tables'], 'no table', 'the plugin keeps its data in options and meta' ) && $ok;
} elseif ( 'seeded' === $site_pwa_phase ) {
	site_pwa_fresh_print( $found );
	$ok = site_pwa_fresh_check( array() !== $found['options'], 'the seed wrote options' ) && $ok;
	$ok = site_pwa_fresh_check( array() !== $found['user meta'], 'the seed wrote user meta' ) && $ok;
} elseif ( 'plant' === $site_pwa_phase ) {
	$ok = site_pwa_fresh_check( ! in_array( 'site-pwa/site-pwa.php', (array) get_option( 'active_plugins', array() ), true ), 'plugin deactivated' ) && $ok;

	// Deactivation leaves scheduled events where they are, so each one the
	// plugin can schedule goes in, the way the plugin schedules it.
	foreach ( SITE_PWA_FRESH_EVENTS as $hook ) {
		wp_schedule_single_event( time() + HOUR_IN_SECONDS, $hook, array( 'fresh-install' ) );
	}
	get_role( 'editor' )->add_cap( 'site_pwa_send_notices' );
	set_site_transient( 'site_pwa_github_update', array( 'fresh' => 1 ), HOUR_IN_SECONDS );
	$post = wp_insert_post(
		array(
			'post_title'  => 'Site PWA fresh-install residue',
			'post_status' => 'draft',
		)
	);
	update_post_meta( (int) $post, '_site_pwa_announced', (string) time() );
	$dir = trailingslashit( (string) wp_upload_dir( null, false )['basedir'] ) . 'site-pwa';
	wp_mkdir_p( $dir );
	file_put_contents( $dir . '/fresh-install.png', 'residue' );
	wp_mkdir_p( WPMU_PLUGIN_DIR );
	file_put_contents( WPMU_PLUGIN_DIR . '/site-pwa-lean.php', "<?php\n/* site-pwa-lean-loader: 1 (fresh-install residue) */\n" );

	// The positive control: a reader that sees nothing would read the
	// uninstall phase's zeros as clean.
	$found = site_pwa_fresh_footprint();
	site_pwa_fresh_print( $found );
	foreach ( array( 'options', 'site transients', 'user meta', 'post meta', 'capabilities', 'events', 'files' ) as $kind ) {
		$ok = site_pwa_fresh_check( array() !== $found[ $kind ], 'the reader sees ' . $kind, count( $found[ $kind ] ) . ' found' ) && $ok;
	}
	$missing = array_values( array_diff( SITE_PWA_FRESH_EVENTS, $found['events'] ) );
	$ok      = site_pwa_fresh_check( array() === $missing, 'every planted event seen', array() === $missing ? 'all' : implode( ', ', $missing ) ) && $ok;
} else {
	foreach ( $found as $kind => $names ) {
		$ok = site_pwa_fresh_check( array() === $names, 'no ' . $kind . ' left', array() === $names ? '0 remaining' : implode( ', ', $names ) ) && $ok;
	}
}

echo "\n" . ( $ok ? "FRESH-INSTALL CHECK PASSED\n" : "FRESH-INSTALL CHECK FAILED\n" );
exit( $ok ? 0 : 1 );
