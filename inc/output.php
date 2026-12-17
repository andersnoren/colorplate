<?php
/**
 * The front end: makes the page's palette the global styles of the request,
 * so WordPress builds every stylesheet with it.
 *
 * @package Colorplate
 */

defined( 'ABSPATH' ) || exit;

/**
 * Holds the palette applied to this request.
 *
 * @param array|null $set A palette to apply.
 * @return array|null
 */
function colorplate_applied( $set = null ) {
	static $palette = null;
	if ( $set ) {
		$palette = $set;
	}
	return $palette;
}

/**
 * Whether the site's styles were read before the palette was known.
 *
 * @param bool $set True to record a read.
 * @return bool
 */
function colorplate_read_early( $set = false ) {
	static $read = false;
	$read        = $read || $set;
	return $read;
}

/**
 * Applies the view's palette, once WordPress knows what is being shown.
 */
function colorplate_apply() {
	if ( is_admin() || colorplate_applied() || ! wp_is_block_theme() ) {
		return;
	}
	$palette = colorplate_resolve()['palette'];
	if ( ! $palette ) {
		return;
	}
	colorplate_applied( $palette );
	// WordPress keeps the styles it has read for the rest of the request. If
	// something asked for them before now, they are read again.
	if ( colorplate_read_early() ) {
		wp_clean_theme_json_cache();
	}
	colorplate_forget_stylesheet();
	add_action( 'shutdown', 'colorplate_forget_stylesheet' );
	add_filter( 'pre_transient_wp_styles_for_blocks', 'colorplate_get_block_styles' );
	add_filter( 'pre_set_transient_wp_styles_for_blocks', 'colorplate_keep_block_styles' );
	add_action( 'wp_enqueue_scripts', 'colorplate_enqueue' );
	add_action( 'wp_head', 'colorplate_print_theme_color', 1 );
}

/**
 * Removes the stylesheets WordPress caches for a request, before and after a
 * page with a palette. WordPress marks that cache as not to be kept between
 * requests, and an object cache that follows this has nothing to remove. One
 * that doesn't would otherwise hand the site's stylesheet to this page, and
 * this page's stylesheet to the next.
 */
function colorplate_forget_stylesheet() {
	foreach ( array( 'wp_get_global_stylesheet', 'wp_get_global_styles_svg_filters', 'wp_get_global_styles_custom_css' ) as $key ) {
		wp_cache_delete( $key, 'theme_json' );
	}
}

/**
 * Replaces the colors in the site's own styles with the palette's.
 *
 * As the Site Editor when a palette is picked under Styles: the site's color
 * settings are removed and the palette's take their place. Typography,
 * spacing and everything else stay. Colors the site has added to the palette
 * are kept, since content may use them.
 *
 * @param WP_Theme_JSON_Data $theme_json The site's styles.
 * @return WP_Theme_JSON_Data
 */
function colorplate_filter_user_data( $theme_json ) {
	$palette = colorplate_applied();
	if ( ! $palette ) {
		colorplate_read_early( true );
		return $theme_json;
	}
	if ( ! $theme_json instanceof WP_Theme_JSON_Data ) {
		return $theme_json;
	}
	$presets = array( 'palette', 'gradients', 'duotone' );
	$site    = $theme_json->get_data();
	$colors  = $palette['data'];
	if ( $palette['replace'] ) {
		$added = array();
		foreach ( $presets as $preset ) {
			if ( ! empty( $site['settings']['color'][ $preset ]['custom'] ) ) {
				$added[ $preset ]['custom'] = $site['settings']['color'][ $preset ]['custom'];
			}
		}
		$site = colorplate_remove_colors( $site );
		if ( $added ) {
			$site['settings']['color'] = $added;
		}
		$theme_json = new WP_Theme_JSON_Data( $site + array( 'version' => WP_Theme_JSON::LATEST_SCHEMA ), 'custom' );
	}
	// The palette's colors take the theme's place in the list, as when the
	// Site Editor saves a palette.
	foreach ( $presets as $preset ) {
		if ( isset( $colors['settings']['color'][ $preset ] ) ) {
			$colors['settings']['color'][ $preset ] = array( 'theme' => $colors['settings']['color'][ $preset ] );
		}
	}
	return $theme_json->update_with( $colors );
}

/**
 * The name the block styles of the applied palette are cached under.
 *
 * @return string
 */
function colorplate_block_styles_key() {
	return 'colorplate_styles_' . md5( get_stylesheet() . ' ' . colorplate_applied()['id'] );
}

/**
 * Whether a value has the shape WordPress caches block styles in.
 *
 * @param mixed $value A cached value.
 * @return bool
 */
function colorplate_is_block_styles( $value ) {
	return is_array( $value ) && is_string( $value['hash'] ?? null ) && is_array( $value['blocks'] ?? null );
}

/**
 * Answers WordPress's cache of block styles with the palette's own copy.
 *
 * WordPress keeps the styles of single blocks in one transient for the whole
 * site, with a hash of the styles they were made from. A page with a palette
 * has other styles, so WordPress would rebuild them and write them over the
 * site's, and the next ordinary page would write those back. With a copy per
 * palette, neither kind of page rebuilds them after its first view.
 * WordPress still compares the hash, so an outdated copy is never used.
 *
 * @param mixed $pre False, for WordPress to read its own.
 * @return mixed
 */
function colorplate_get_block_styles( $pre ) {
	$kept = colorplate_get_transient( colorplate_block_styles_key() );
	return colorplate_is_block_styles( $kept ) ? $kept : $pre;
}

/**
 * Keeps the block styles WordPress built for the palette as the palette's
 * own copy, and has WordPress store the site's again in place of them.
 *
 * @param mixed $value What WordPress is about to cache: the palette's block
 *                     styles.
 * @return mixed The site's block styles as they were cached, if the palette's
 *               are safely in their own copy. Otherwise the value, unchanged.
 */
function colorplate_keep_block_styles( $value ) {
	// Anything in another shape is WordPress's to handle as it sees fit.
	if ( ! colorplate_is_block_styles( $value ) || ! set_transient( colorplate_block_styles_key(), $value, WEEK_IN_SECONDS ) ) {
		return $value;
	}
	remove_filter( 'pre_transient_wp_styles_for_blocks', 'colorplate_get_block_styles' );
	$site = get_transient( 'wp_styles_for_blocks' );
	add_filter( 'pre_transient_wp_styles_for_blocks', 'colorplate_get_block_styles' );
	return colorplate_is_block_styles( $site ) ? $site : $value;
}

/**
 * Returns the page's background as a hex code and whether it is dark, read
 * from the styles WordPress has resolved with the palette in place.
 *
 * @return array `hex` (null if it can't be read) and `dark`.
 */
function colorplate_get_background() {
	$palette = array();
	foreach ( (array) wp_get_global_settings( array( 'color', 'palette' ) ) as $list ) {
		$palette = array_merge( $palette, array_column( (array) $list, 'color', 'slug' ) );
	}
	$rgb = colorplate_rgb( wp_get_global_styles( array( 'color', 'background' ) ), $palette ) ?? colorplate_rgb( $palette['base'] ?? $palette['background'] ?? '', $palette );
	return array(
		'hex'  => $rgb ? colorplate_hex( $rgb ) : null,
		'dark' => $rgb && colorplate_luminance( $rgb ) < 0.5,
	);
}

/**
 * Tells the browser whether the page is dark or light, so its own form
 * controls and scrollbars match.
 */
function colorplate_enqueue() {
	$background = colorplate_get_background();
	if ( ! $background['hex'] ) {
		return;
	}
	wp_register_style( 'colorplate', false, array(), '1' );
	wp_add_inline_style( 'colorplate', ':root{color-scheme:' . ( $background['dark'] ? 'dark' : 'light' ) . '}' );
	wp_enqueue_style( 'colorplate' );
}

/**
 * Prints the page's background as the browser's theme color (the address bar,
 * on phones). First in the head, so it wins over a tag from the theme. Not
 * where Lamplighter prints a pair of its own.
 */
function colorplate_print_theme_color() {
	$hex = colorplate_get_background()['hex'];
	if ( $hex && ! has_action( 'wp_head', 'lamplighter_print_head' ) ) {
		printf( '<meta name="theme-color" content="%s">' . "\n", esc_attr( $hex ) );
	}
}
