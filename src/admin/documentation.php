<?php
/**
 * Settings → Site PWA → Documentation.
 *
 * @package SitePwa
 */

declare(strict_types=1);

namespace SitePwa\Admin;

use SitePwa\App\Icons;
use SitePwa\Plugin;

/**
 * The documentation tab (#122): one card per topic, a topic per settings tab
 * plus how the app works, privacy and the developers' contract, and a list of
 * topics in the side column. Each topic is a partial under templates/docs/.
 *
 * Documentation travels with the change: a PR that changes what an
 * administrator sees or configures updates the topic that describes it.
 * DocumentationTest fails when a settings tab has no topic, or a listed
 * topic has no file.
 */
final class Documentation {

	/**
	 * The tab's id.
	 */
	public const TAB = 'documentation';

	/**
	 * The topics, in reading order: id => title, icon, and the settings tab it
	 * documents ('' for a topic of its own).
	 *
	 * @return array<string, array{title: string, icon: string, tab: string}>
	 */
	public static function topics(): array {
		return array(
			'how-it-works'  => array(
				'title' => __( 'How the app works', 'site-pwa' ),
				'icon'  => 'home',
				'tab'   => '',
			),
			'general'       => array(
				'title' => __( 'General and access', 'site-pwa' ),
				'icon'  => 'wrench',
				'tab'   => 'general',
			),
			'invites'       => array(
				'title' => __( 'Invite links', 'site-pwa' ),
				'icon'  => 'link',
				'tab'   => 'invites',
			),
			'design'        => array(
				'title' => __( 'Design', 'site-pwa' ),
				'icon'  => 'palette',
				'tab'   => 'design',
			),
			'install'       => array(
				'title' => __( 'Install', 'site-pwa' ),
				'icon'  => 'download',
				'tab'   => 'install',
			),
			'news'          => array(
				'title' => __( 'News and pages', 'site-pwa' ),
				'icon'  => 'news',
				'tab'   => 'news',
			),
			'notifications' => array(
				'title' => __( 'Notifications', 'site-pwa' ),
				'icon'  => 'bell',
				'tab'   => 'notifications',
			),
			'usage'         => array(
				'title' => __( 'App usage', 'site-pwa' ),
				'icon'  => 'user',
				'tab'   => SettingsPage::TAB_USAGE,
			),
			'other-plugins' => array(
				'title' => __( 'Other plugins', 'site-pwa' ),
				'icon'  => 'grid',
				'tab'   => '',
			),
			'privacy'       => array(
				'title' => __( 'Privacy', 'site-pwa' ),
				'icon'  => 'lock',
				'tab'   => '',
			),
			'developers'    => array(
				'title' => __( 'For developers', 'site-pwa' ),
				'icon'  => 'document',
				'tab'   => '',
			),
		);
	}

	/**
	 * A topic's partial.
	 *
	 * @param string $topic The topic id.
	 */
	public static function file( string $topic ): string {
		return Plugin::dir() . 'templates/docs/' . $topic . '.php';
	}

	/**
	 * Print the topics, one card each.
	 */
	public static function render(): void {
		foreach ( self::topics() as $topic => $info ) {
			printf(
				'<div class="card site-pwa-doc" id="site-pwa-doc-%1$s"><h2>%2$s<span>%3$s</span></h2>',
				esc_attr( $topic ),
				Icons::svg( $info['icon'] ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed drawing from Icons::PATHS.
				esc_html( $info['title'] )
			);
			if ( '' !== $info['tab'] ) {
				printf(
					'<p class="site-pwa-doc-tab"><a href="%1$s" data-site-pwa-tab-link="%2$s">%3$s</a></p>',
					esc_url( admin_url( 'options-general.php?page=' . SettingsPage::SLUG . '&tab=' . $info['tab'] ) ),
					esc_attr( $info['tab'] ),
					esc_html__( 'Open this tab', 'site-pwa' )
				);
			}
			$file = self::file( $topic );
			if ( is_readable( $file ) ) {
				include $file;
			}
			echo '</div>';
		}
	}

	/**
	 * Print the side column's quick navigation, drawn like Free Form
	 * Certificate's: a search box, then one bordered tile per topic with the
	 * topic's icon. The search filters the tiles and the topic cards together
	 * (assets/js/admin-tabs.js).
	 */
	public static function contents(): void {
		printf(
			'<p class="site-pwa-doc-search"><input type="search" id="site-pwa-doc-search" placeholder="%1$s" aria-label="%2$s"></p>',
			esc_attr__( 'Search documentation…', 'site-pwa' ),
			esc_attr__( 'Search documentation', 'site-pwa' )
		);
		echo '<ul class="site-pwa-doc-contents">';
		foreach ( self::topics() as $topic => $info ) {
			printf(
				'<li><a href="#site-pwa-doc-%1$s">%2$s<span>%3$s</span></a></li>',
				esc_attr( $topic ),
				Icons::svg( $info['icon'] ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed drawing from Icons::PATHS.
				esc_html( $info['title'] )
			);
		}
		echo '</ul>';
		printf( '<p class="site-pwa-doc-search-empty" hidden>%s</p>', esc_html__( 'No topic matches this search.', 'site-pwa' ) );
	}
}
