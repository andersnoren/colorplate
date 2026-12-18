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
 * @param array|false|null $set A palette to apply, or false for none again.
 * @return array|null
 */
function colorplate_applied( $set = null ) {
	static $palette = null;
	if ( null !== $set ) {
		$palette = $set ? $set : null;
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
	if ( ! $palette && ! colorplate_get_second() ) {
		return;
	}
	// After WordPress has put the global styles in line, which these follow.
	add_action( 'wp_enqueue_scripts', 'colorplate_enqueue', 20 );
	add_action( 'wp_head', 'colorplate_print_theme_color', 1 );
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
}

/**
 * Removes the stylesheets WordPress caches for a request, before and after a
 * page with a palette. WordPress marks that cache as not to be kept between
 * requests, and an object cache that follows this has nothing to remove. One
 * that doesn't would otherwise hand the site's stylesheet to this page, and
 * this page's stylesheet to the next.
 */
function colorplate_forget_stylesheet() {
	// The last two are from WordPress 6.6, which cached the settings too.
	foreach ( array( 'wp_get_global_stylesheet', 'wp_get_global_styles_svg_filters', 'wp_get_global_styles_custom_css', 'wp_get_global_settings_custom', 'wp_get_global_settings_theme' ) as $key ) {
		wp_cache_delete( $key, 'theme_json' );
	}
}

/**
 * Puts the palette's colors in place of the site's own.
 *
 * A theme palette, as the Site Editor when a palette is picked under Styles:
 * the site's color settings are removed and the palette's take their place.
 * Typography, spacing and everything else stay. Colors the site has added to
 * the palette are kept, since content may use them.
 *
 * A palette of the library has colors of its own, which go over those of the
 * theme palette it was copied from, or over the site's, and over the colors
 * the site has added.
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
	$own     = $palette['colors'] ?? array();
	$recolor = fn( $entries ) => array_map( fn( $color ) => isset( $color['slug'], $own[ $color['slug'] ] ) ? array( 'color' => $own[ $color['slug'] ] ) + $color : $color, array_values( (array) $entries ) );
	$added   = array();
	foreach ( $presets as $preset ) {
		if ( ! empty( $site['settings']['color'][ $preset ]['custom'] ) ) {
			$added[ $preset ]['custom'] = $site['settings']['color'][ $preset ]['custom'];
		}
	}
	if ( $own ) {
		// Its colors go over the palette it was copied from, or over the
		// theme's colors as the site has them.
		$base = $colors['settings']['color']['palette'] ?? $site['settings']['color']['palette']['theme'] ?? colorplate_get_palettes()['default']['data']['settings']['color']['palette'] ?? array();
		if ( $base ) {
			$colors['settings']['color']['palette'] = $recolor( $base );
		}
		if ( isset( $added['palette'] ) ) {
			$added['palette']['custom'] = $recolor( $added['palette']['custom'] );
		}
	}
	if ( $palette['replace'] ) {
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
	if ( $own && ! $palette['replace'] && isset( $added['palette'] ) ) {
		$colors['settings']['color']['palette']['custom'] = $added['palette']['custom'];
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
 * Tells the browser whether the page is dark or light, so its own form
 * controls and scrollbars match, and prints the styles of a second palette.
 */
function colorplate_enqueue() {
	$css = '';
	if ( colorplate_applied() ) {
		$background = colorplate_get_background();
		if ( $background['hex'] ) {
			$css = ':root{color-scheme:' . ( $background['dark'] ? 'dark' : 'light' ) . '}';
		}
	}
	$second = colorplate_get_second();
	if ( $second ) {
		$css .= colorplate_get_second_css( $second );
	}
	if ( '' === $css ) {
		return;
	}
	// Right after WordPress's global styles, as part of them: the styles of
	// single blocks that come later on the page then still come later.
	if ( wp_style_is( 'global-styles', 'enqueued' ) ) {
		wp_add_inline_style( 'global-styles', $css );
		return;
	}
	wp_register_style( 'colorplate', false, array(), '1' );
	wp_add_inline_style( 'colorplate', $css );
	wp_enqueue_style( 'colorplate' );
}

/**
 * Prints the page's background as the browser's theme color (the address bar,
 * on phones). First in the head, so it wins over a tag from the theme. Not
 * where Lamplighter prints a pair of its own.
 *
 * With a second palette that follows the visitor's system setting, one tag
 * for each mode. Under a condition of the site's own, the browser can't be
 * told, so the tag is the page's first color.
 */
function colorplate_print_theme_color() {
	$hex = colorplate_get_background()['hex'];
	if ( ! $hex || has_action( 'wp_head', 'lamplighter_print_head' ) ) {
		return;
	}
	$second = colorplate_get_second();
	// A second palette that can't be printed doesn't count.
	if ( $second && '' === colorplate_get_second_css( $second ) ) {
		$second = null;
	}
	$other  = $second ? colorplate_get_palette_hex( $second ) : null;
	$scheme = $other ? colorplate_get_second_scheme( $second ) : '';
	if ( $other && colorplate_get_condition( $scheme ) === "@media (prefers-color-scheme: $scheme)" ) {
		printf( '<meta name="theme-color" content="%s" media="(prefers-color-scheme: %s)">' . "\n", esc_attr( $hex ), 'dark' === $scheme ? 'light' : 'dark' );
		printf( '<meta name="theme-color" content="%s" media="(prefers-color-scheme: %s)">' . "\n", esc_attr( $other ), esc_attr( $scheme ) );
	} elseif ( colorplate_applied() ) {
		printf( '<meta name="theme-color" content="%s">' . "\n", esc_attr( $hex ) );
	}
}
