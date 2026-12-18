<?php
/**
 * Removes what the plugin has stored when the plugin is deleted: each page's
 * choice of palette, the library of custom palettes, and the cached copies of the theme's palettes and their
 * block styles.
 *
 * @package Colorplate
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_post_meta_by_key( '_colorplate' );
delete_option( 'colorplate_palettes' );
delete_transient( 'colorplate_palettes' );

global $wpdb;
// The block styles kept for each palette, under names made from a hash.
// phpcs:ignore WordPress.DB.DirectDatabaseQuery
$colorplate_transients = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM $wpdb->options WHERE option_name LIKE %s", $wpdb->esc_like( '_transient_colorplate_styles_' ) . '%' ) );
foreach ( $colorplate_transients as $colorplate_transient ) {
	delete_transient( substr( $colorplate_transient, strlen( '_transient_' ) ) );
}
