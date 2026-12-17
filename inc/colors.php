<?php
/**
 * Color math: reading color values, and luminance and hex for telling a dark
 * palette from a light one.
 *
 * @package Colorplate
 */

defined( 'ABSPATH' ) || exit;

/**
 * Returns the slug of the palette color a value refers to, in either form
 * theme.json uses (`var:preset|color|slug` or the CSS variable).
 *
 * @param mixed $value A color value.
 * @return string|null The slug, or null for anything else.
 */
function colorplate_preset_slug( $value ) {
	return is_string( $value ) && preg_match( '/^var(?::preset\|color\||\(--wp--preset--color--)([\w-]+)/', $value, $m ) ? $m[1] : null;
}

/**
 * Returns a color as linear sRGB (0–1 each), following preset references
 * into the palette. Reads hex, rgb(), hsl(), white and black; alpha is
 * ignored.
 *
 * @param string $value   Color.
 * @param array  $palette Colors by slug.
 * @return float[]|null
 */
function colorplate_rgb( $value, $palette ) {
	// A palette color can itself refer to another one; three steps at most.
	for ( $step = 0; $step < 3; $step++ ) {
		$slug = colorplate_preset_slug( $value );
		if ( null === $slug ) {
			break;
		}
		$value = $palette[ $slug ] ?? null;
	}
	if ( ! is_string( $value ) ) {
		return null;
	}
	$value = strtolower( trim( $value ) );
	$value = array(
		'white' => '#fff',
		'black' => '#000',
	)[ $value ] ?? $value;
	if ( preg_match( '/^#([0-9a-f]{3,4}|[0-9a-f]{6}|[0-9a-f]{8})$/', $value, $m ) ) {
		$hex  = strlen( $m[1] ) < 6 ? preg_replace( '/(.)/', '$1$1', substr( $m[1], 0, 3 ) ) : $m[1];
		$srgb = array_map( fn( $at ) => hexdec( substr( $hex, $at, 2 ) ) / 255, array( 0, 2, 4 ) );
	} elseif ( preg_match( '/^(rgb|hsl)a?\(\s*([\d.]+)(%|deg)?[\s,]+([\d.]+)(%?)[\s,]+([\d.]+)(%?)/', $value, $m ) ) {
		if ( 'rgb' === $m[1] ) {
			$srgb = array_map( fn( $n, $p ) => min( 1, $n / ( $p ? 100 : 255 ) ), array( $m[2], $m[4], $m[6] ), array( $m[3], $m[5], $m[7] ) );
		} else {
			$s    = min( 1, $m[4] / 100 ) * min( $m[6] / 100, 1 - $m[6] / 100 );
			$srgb = array_map(
				function ( $n ) use ( $m, $s ) {
					$k = fmod( $n + $m[2] / 30, 12 );
					return $m[6] / 100 - $s * max( -1, min( $k - 3, 9 - $k, 1 ) );
				},
				array( 0, 8, 4 )
			);
		}
	} else {
		return null;
	}
	return array_map( fn( $c ) => $c <= 0.04045 ? $c / 12.92 : pow( ( $c + 0.055 ) / 1.055, 2.4 ), $srgb );
}

/**
 * Returns a color's relative luminance (0–1).
 *
 * @param float[]|null $rgb Linear sRGB.
 * @return float|null
 */
function colorplate_luminance( $rgb ) {
	return $rgb ? 0.2126 * $rgb[0] + 0.7152 * $rgb[1] + 0.0722 * $rgb[2] : null;
}

/**
 * Returns a color as a hex code.
 *
 * @param float[] $rgb Linear sRGB.
 * @return string
 */
function colorplate_hex( $rgb ) {
	return '#' . implode( '', array_map( fn( $c ) => sprintf( '%02x', round( 255 * ( $c <= 0.0031308 ? 12.92 * $c : 1.055 * pow( $c, 1 / 2.4 ) - 0.055 ) ) ), $rgb ) );
}
