<?php
/**
 * Plugin Name:       Colorplate – Page-Specific Color Palettes for Block Themes
 * Description:       Give any page or post its own color palette, from your block theme’s palettes or ones you make.
 * Version:           1.0.0
 * Requires at least: 6.6
 * Requires PHP:      7.4
 * Author:            Anders Norén
 * Author URI:        https://andersnoren.se
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       colorplate
 *
 * @package Colorplate
 */

defined( 'ABSPATH' ) || exit;

require __DIR__ . '/inc/colors.php';
require __DIR__ . '/inc/palettes.php';
require __DIR__ . '/inc/pages.php';
require __DIR__ . '/inc/resolve.php';
require __DIR__ . '/inc/output.php';
require __DIR__ . '/inc/library.php';
require __DIR__ . '/inc/lamplighter.php';
require __DIR__ . '/inc/pair.php';
require __DIR__ . '/inc/editor.php';

add_action( 'init', 'colorplate_register_meta' );
add_action( 'rest_api_init', 'colorplate_register_rest_field' );
add_action( 'rest_api_init', 'colorplate_register_routes' );
add_action( 'rest_api_init', 'colorplate_register_library_routes' );
add_action( 'enqueue_block_editor_assets', 'colorplate_enqueue_editor' );
add_action( 'admin_notices', 'colorplate_classic_theme_notice' );
add_filter( 'rest_request_after_callbacks', 'colorplate_save_autosave', 10, 3 );
add_action( 'wp', 'colorplate_apply' );
add_filter( 'wp_theme_json_data_user', 'colorplate_filter_user_data' );
// Lamplighter's palettes and setting, for pages with palettes of their own.
add_filter( 'lamplighter_palettes', 'colorplate_lamplighter_palettes' );
add_filter( 'option_lamplighter', 'colorplate_lamplighter_option' );
add_filter( 'default_option_lamplighter', 'colorplate_lamplighter_option' );
// Where core clears its own theme.json caches.
add_action( 'switch_theme', 'colorplate_delete_palette_cache' );
add_action( 'start_previewing_theme', 'colorplate_delete_palette_cache' );
