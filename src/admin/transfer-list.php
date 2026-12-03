<?php
/**
 * The two-column picker's markup and script.
 *
 * @package SitePwa
 */

declare(strict_types=1);

namespace SitePwa\Admin;

use SitePwa\App\Icons;
use SitePwa\Plugin;

/**
 * Free Form Certificate's transfer list in the app's admin family: Available
 * with a filter, the moves, Selected. assets/js/admin-transfer.js draws it
 * over every fieldset marked `data-site-pwa-transfer`, from the checkboxes
 * the fieldset holds, which stay the field: the form posts what it posted
 * before, and without the script they work as they are.
 *
 * App notice (#174) and the News tab (#176) print the one template. A
 * fieldset marked `data-site-pwa-transfer-ordered` also orders its Selected
 * column, with two more moves, and the checkboxes post in that order.
 * Other plugins (#198) also pins items with a lock and gives each item in
 * Selected a Hide content switch; the two drawings travel in the template.
 */
final class TransferList {

	/**
	 * The script handle.
	 */
	public const HANDLE = 'site-pwa-admin-transfer';

	/**
	 * Enqueue the script.
	 */
	public static function enqueue(): void {
		$js = Plugin::asset( 'assets/js/admin-transfer.js' );
		wp_enqueue_script(
			self::HANDLE,
			Plugin::url() . $js,
			array(),
			Plugin::assetVersion( $js ),
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
	}

	/**
	 * Print the picker's template, once per page.
	 */
	public static function template(): void {
		$moves = array(
			'add'        => array( 'chevron-right', __( 'Add selected', 'site-pwa' ) ),
			'add-all'    => array( 'chevrons-right', __( 'Add all', 'site-pwa' ) ),
			'remove'     => array( 'chevron-left', __( 'Remove selected', 'site-pwa' ) ),
			'remove-all' => array( 'chevrons-left', __( 'Remove all', 'site-pwa' ) ),
			'up'         => array( 'chevron-up', __( 'Move up', 'site-pwa' ) ),
			'down'       => array( 'chevron-down', __( 'Move down', 'site-pwa' ) ),
		);
		?>
		<template data-site-pwa-transfer-template>
			<div class="site-pwa-transfer">
				<div class="site-pwa-transfer-col" data-transfer-available>
					<div class="site-pwa-transfer-head"><?php esc_html_e( 'Available', 'site-pwa' ); ?></div>
					<input type="search" class="site-pwa-transfer-search" placeholder="<?php esc_attr_e( 'Filter…', 'site-pwa' ); ?>" aria-label="<?php esc_attr_e( 'Filter the list', 'site-pwa' ); ?>">
					<ul class="site-pwa-transfer-items" role="listbox" aria-multiselectable="true" aria-label="<?php esc_attr_e( 'Available', 'site-pwa' ); ?>"></ul>
				</div>
				<div class="site-pwa-transfer-actions">
					<?php foreach ( $moves as $action => $button ) : ?>
						<button type="button" class="site-pwa-btn site-pwa-btn-icon" data-transfer-<?php echo esc_attr( $action ); ?> aria-label="<?php echo esc_attr( $button[1] ); ?>" title="<?php echo esc_attr( $button[1] ); ?>"<?php echo 'up' === $action || 'down' === $action ? ' hidden' : ''; ?>><?php echo Icons::svg( $button[0] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed drawing from Icons::PATHS. ?></button>
					<?php endforeach; ?>
				</div>
				<div class="site-pwa-transfer-col" data-transfer-selected>
					<div class="site-pwa-transfer-head"><?php esc_html_e( 'Selected', 'site-pwa' ); ?></div>
					<ul class="site-pwa-transfer-items" role="listbox" aria-multiselectable="true" aria-label="<?php esc_attr_e( 'Selected', 'site-pwa' ); ?>"></ul>
				</div>
				<span hidden data-transfer-lock><?php echo Icons::svg( 'lock' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed drawing from Icons::PATHS. ?></span>
				<span hidden data-transfer-eye><?php echo Icons::svg( 'eye-off' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed drawing from Icons::PATHS. ?></span>
			</div>
		</template>
		<?php
	}
}
