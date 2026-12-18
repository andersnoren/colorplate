<?php
/**
 * A page's second palette without Lamplighter: its styles printed under a
 * condition, by default the visitor's light or dark system setting.
 *
 * The page is built with its first palette (or the site's colors). For the
 * second, WordPress builds the global styles once more with that palette in
 * place, and the rules that differ are printed after the page's own, inside
 * the condition. The result is cached until the page's styles or the palette
 * change.
 *
 * With Lamplighter active this prints nothing: Lamplighter switches the pair.
 *
 * @package Colorplate
 */

defined( 'ABSPATH' ) || exit;

/**
 * Returns the view's second palette if this file is to print it: on a block
 * theme, without Lamplighter.
 *
 * @return array|null The palette.
 */
function colorplate_get_second() {
	if ( function_exists( 'lamplighter_get_config' ) || ! wp_is_block_theme() ) {
		return null;
	}
	return colorplate_resolve()['second'];
}

/**
 * Returns a palette's background as a hex code, by the color its styles put
 * behind the page.
 *
 * @param array $palette A palette, as colorplate_get_palette() returns it.
 * @return string|null
 */
function colorplate_get_palette_hex( $palette ) {
	$site   = colorplate_get_site_colors();
	$values = $palette['colors'] + array_column( (array) ( $palette['data']['settings']['color']['palette'] ?? array() ), 'color', 'slug' ) + array_column( array_merge( $site['theme'], $site['custom'] ), 'color', 'slug' );
	$role   = colorplate_color_roles( $palette['data']['styles'] ?? array() )['background'];
	$rgb    = colorplate_rgb( $role['raw'] ?? $values[ $role['slug'] ] ?? '', $values );
	return $rgb ? colorplate_hex( $rgb ) : null;
}

/**
 * Returns which mode the second palette is for: dark if its background is
 * darker than the page's, else light.
 *
 * @param array $second The second palette.
 * @return string `dark` or `light`.
 */
function colorplate_get_second_scheme( $second ) {
	$luminance = fn( $hex ) => $hex ? colorplate_luminance( colorplate_rgb( $hex, array() ) ) : null;
	$page      = $luminance( colorplate_get_background()['hex'] );
	$other     = $luminance( colorplate_get_palette_hex( $second ) );
	if ( null === $page || null === $other ) {
		return null !== $other && $other >= 0.2 ? 'light' : 'dark';
	}
	return $other < $page ? 'dark' : 'light';
}

/**
 * Returns the condition the second palette applies under: a media query for
 * the visitor's system setting, unless a filter says otherwise.
 *
 * @param string $scheme `dark` or `light`: the mode the second palette is for.
 * @return string An at-rule such as `@media (prefers-color-scheme: dark)`, or
 *                a selector such as `:root[data-theme="dark"]`.
 */
function colorplate_get_condition( $scheme ) {
	$default = "@media (prefers-color-scheme: $scheme)";
	/**
	 * Filters the condition a page's second palette applies under.
	 *
	 * By default the visitor's system setting. A site with a dark mode of
	 * its own can return what that sets instead: another media query
	 * (starting with `@media`), or a selector for the root element, such as
	 * `:root[data-theme="dark"]` or `html.dark`. A selector starting with
	 * `body` is taken as one for the body element.
	 *
	 * @param string $condition The condition.
	 * @param string $scheme    `dark` or `light`: the mode the second
	 *                          palette is for.
	 * @param int    $post_id   The page or post shown, or 0.
	 */
	$condition = apply_filters( 'colorplate_condition', $default, $scheme, colorplate_resolve()['post_id'] );
	$condition = is_string( $condition ) ? trim( preg_replace( '/[{};<>]/', '', $condition ) ) : '';
	return '' !== $condition ? $condition : $default;
}

/**
 * Stops the reading of CSS that isn't as expected.
 *
 * The reader below is a small one, for the CSS WordPress prints. Whatever it
 * can't follow (a bracket or quote left open, text outside of a rule, a
 * declaration without a property) stops it here, and the second palette is
 * then not printed at all: the page shows its first palette, which is better
 * than a palette applied in part.
 *
 * @param string $what What was found.
 * @throws UnexpectedValueException Always.
 * @return never
 */
function colorplate_css_error( $what ) {
	throw new UnexpectedValueException( esc_html( $what ) );
}

/**
 * Removes comments from CSS, outside of quotes.
 *
 * @param string $css CSS.
 * @return string
 */
function colorplate_strip_comments( $css ) {
	if ( false === strpos( $css, '/*' ) ) {
		return $css;
	}
	$out    = '';
	$quote  = '';
	$length = strlen( $css );
	for ( $i = 0; $i < $length; $i++ ) {
		$char = $css[ $i ];
		if ( $quote ) {
			if ( '\\' === $char && $i + 1 < $length ) {
				$out .= $char . $css[ ++$i ];
				continue;
			}
			if ( $char === $quote ) {
				$quote = '';
			}
		} elseif ( '"' === $char || "'" === $char ) {
			$quote = $char;
		} elseif ( '/' === $char && '*' === ( $css[ $i + 1 ] ?? '' ) ) {
			$end = strpos( $css, '*/', $i + 2 );
			if ( false === $end ) {
				colorplate_css_error( 'a comment left open' );
			}
			$i    = $end + 1;
			$out .= ' ';
			continue;
		}
		$out .= $char;
	}
	return $out;
}

/**
 * Splits CSS at a character, outside of brackets and quotes.
 *
 * @param string $css CSS, without comments.
 * @param string $at  The character to split at: `}` for rules, `;` for
 *                    declarations, `,` for selectors.
 * @return string[] The pieces, without empty ones.
 */
function colorplate_split_css( $css, $at ) {
	$parts  = array();
	$open   = array();
	$pairs  = array(
		')' => '(',
		'}' => '{',
		']' => '[',
	);
	$quote  = '';
	$start  = 0;
	$length = strlen( $css );
	for ( $i = 0; $i < $length; $i++ ) {
		$char = $css[ $i ];
		if ( $quote ) {
			if ( '\\' === $char ) {
				++$i;
			} elseif ( $char === $quote ) {
				$quote = '';
			}
		} elseif ( '"' === $char || "'" === $char ) {
			$quote = $char;
		} elseif ( '\\' === $char ) {
			// An escaped character in a selector, such as `\:`.
			++$i;
		} elseif ( '(' === $char || '{' === $char || '[' === $char ) {
			$open[] = $char;
		} elseif ( isset( $pairs[ $char ] ) ) {
			if ( array_pop( $open ) !== $pairs[ $char ] ) {
				colorplate_css_error( 'a bracket closed that was not open' );
			}
			// A rule ends with its closing bracket.
			if ( '}' === $at && ! $open && '}' === $char ) {
				$parts[] = substr( $css, $start, $i - $start + 1 );
				$start   = $i + 1;
			}
		} elseif ( $char === $at && ! $open ) {
			$parts[] = substr( $css, $start, $i - $start );
			$start   = $i + 1;
		}
	}
	if ( $quote || $open ) {
		colorplate_css_error( 'a quote or bracket left open' );
	}
	if ( '}' !== $at ) {
		$parts[] = substr( $css, $start );
	} elseif ( '' !== trim( substr( $css, $start ) ) ) {
		colorplate_css_error( 'text outside of a rule' );
	}
	return array_values( array_filter( array_map( 'trim', $parts ), 'strlen' ) );
}

/**
 * Reads a stylesheet as a list of rules.
 *
 * @param string $css CSS.
 * @return array[] Each with `prelude` (the selector or at-rule), `body`, and
 *                 `flat`: whether the body is declarations only.
 */
function colorplate_parse_css( $css ) {
	$rules = array();
	foreach ( colorplate_split_css( $css, '}' ) as $rule ) {
		$open    = strpos( $rule, '{' );
		$prelude = trim( substr( $rule, 0, (int) $open ) );
		// A rule has a selector or an at-rule, and nothing else before it
		// (WordPress prints no `@import` or `@charset` here).
		if ( false === $open || '' === $prelude || false !== strpos( $prelude, ';' ) ) {
			colorplate_css_error( 'a rule without a selector' );
		}
		$body    = trim( substr( $rule, $open + 1, -1 ) );
		$rules[] = array(
			'prelude' => $prelude,
			'body'    => $body,
			'flat'    => false === strpos( $body, '{' ) && '@' !== $prelude[0],
		);
	}
	return $rules;
}

/**
 * Reads a rule's declarations.
 *
 * @param string $body The rule's body.
 * @return string[] Values by property; the last one of a property counts.
 */
function colorplate_parse_declarations( $body ) {
	$out = array();
	foreach ( colorplate_split_css( $body, ';' ) as $declaration ) {
		$colon    = strpos( $declaration, ':' );
		$property = trim( substr( $declaration, 0, (int) $colon ) );
		$value    = false === $colon ? '' : trim( substr( $declaration, $colon + 1 ) );
		// A custom property may be empty; anything else has a value.
		if ( ! preg_match( '/^(?:--[^\s:]+|-?[a-zA-Z][-a-zA-Z0-9]*)$/', $property ) || ( '' === $value && 0 !== strpos( $property, '--' ) ) ) {
			colorplate_css_error( 'a declaration without a property or a value' );
		}
		$out[ $property ] = $value;
	}
	return $out;
}

/**
 * Returns the group of properties a property belongs to: those that can
 * override each other (`background` resets `background-color`).
 *
 * @param string $property A CSS property.
 * @return string
 */
function colorplate_property_family( $property ) {
	foreach ( array( 'background', 'border', 'outline', 'text-decoration' ) as $family ) {
		if ( 0 === strpos( $property, $family ) ) {
			return $family;
		}
	}
	return $property;
}

/**
 * Returns what a second stylesheet changes in a first one, as rules to print
 * after the first.
 *
 * Both are built by WordPress from the same styles with other colors, so
 * rules can be compared one by one. A declaration is kept when the first
 * stylesheet's rule for the same selector doesn't have it with that value.
 *
 * WordPress's rules mostly weigh the same and count on their order. So once
 * a property has been kept, every later rule that sets it (or one of its
 * group) is kept too, changed or not, and the order holds.
 *
 * A declaration only the first has is undone with `unset`, before the rest.
 * That is exact where the property would be inherited without it, and close
 * elsewhere. Rules with rules inside (media queries) are kept whole when
 * they differ.
 *
 * @param string $first  The page's stylesheet.
 * @param string $second The stylesheet with the second palette.
 * @return array[] Rules, as colorplate_parse_css() returns them.
 */
function colorplate_diff_css( $first, $second ) {
	$flat   = array( array(), array() );
	$nested = array();
	$rules  = array(
		colorplate_parse_css( colorplate_strip_comments( $first ) ),
		colorplate_parse_css( colorplate_strip_comments( $second ) ),
	);
	foreach ( $rules as $index => $sheet ) {
		foreach ( $sheet as $rule ) {
			if ( $rule['flat'] ) {
				$flat[ $index ][ $rule['prelude'] ] = colorplate_parse_declarations( $rule['body'] ) + ( $flat[ $index ][ $rule['prelude'] ] ?? array() );
			} elseif ( 0 === $index ) {
				$nested[ $rule['prelude'] . '{' . $rule['body'] ] = true;
			}
		}
	}
	$out     = array();
	$touched = array();
	$unset   = function ( $prelude, $properties ) use ( &$touched ) {
		foreach ( $properties as $property ) {
			$touched[ colorplate_property_family( $property ) ] = true;
		}
		return array(
			'prelude' => $prelude,
			'body'    => implode( ';', array_map( fn( $property ) => "$property:unset", $properties ) ),
			'flat'    => true,
		);
	};
	// Rules only the first stylesheet has.
	foreach ( array_diff_key( $flat[0], $flat[1] ) as $prelude => $declarations ) {
		$out[] = $unset( $prelude, array_keys( $declarations ) );
	}
	$seen = array();
	foreach ( $rules[1] as $rule ) {
		if ( ! $rule['flat'] ) {
			if ( ! isset( $nested[ $rule['prelude'] . '{' . $rule['body'] ] ) ) {
				$out[] = $rule;
			}
			continue;
		}
		$before = $flat[0][ $rule['prelude'] ] ?? array();
		// Declarations only the first has, at the selector's first rule.
		if ( ! isset( $seen[ $rule['prelude'] ] ) ) {
			$seen[ $rule['prelude'] ] = true;
			$gone                     = array_keys( array_diff_key( $before, $flat[1][ $rule['prelude'] ] ) );
			if ( $gone ) {
				$out[] = $unset( $rule['prelude'], $gone );
			}
		}
		$declarations = colorplate_parse_declarations( $rule['body'] );
		$families     = $touched;
		foreach ( $declarations as $property => $value ) {
			if ( ( $before[ $property ] ?? null ) !== $value ) {
				$families[ colorplate_property_family( $property ) ] = true;
			}
		}
		$kept = array();
		foreach ( $declarations as $property => $value ) {
			if ( isset( $families[ colorplate_property_family( $property ) ] ) ) {
				$kept[] = "$property:$value";
			}
		}
		if ( $kept ) {
			$out[] = array(
				'prelude' => $rule['prelude'],
				'body'    => implode( ';', $kept ),
				'flat'    => true,
			);
		}
		$touched = $families;
	}
	return $out;
}

/**
 * Returns rules as CSS that applies under a condition.
 *
 * @param array[] $rules     Rules, as colorplate_parse_css() returns them.
 * @param string  $condition An at-rule or a selector for the root element.
 * @return string
 */
function colorplate_scope_css( $rules, $condition ) {
	$css = '';
	$at  = '@' === $condition[0];
	// Inside `:where()` the condition weighs nothing, so each rule weighs
	// what it weighs in WordPress's own stylesheet, as under a media query.
	$where = ':where(' . $condition . ')';
	$body  = (bool) preg_match( '/^body(?![\w-])/', $condition );
	$scope = function ( $selector ) use ( $where, $body ) {
		$selector = trim( $selector );
		$root     = preg_match( '/^(?::root|html)(?![\w-])/', $selector, $match ) ? $match[0] : '';
		$rest     = substr( $selector, strlen( $root ) );
		if ( ! $body ) {
			// The condition is on the root element.
			return $root ? $root . $where . $rest : $where . ' ' . $selector;
		}
		// The condition is on the body element.
		if ( $root ) {
			return '' === $rest ? $where : $root . ' ' . $where . $rest;
		}
		return preg_match( '/^body(?![\w-])/', $selector ) ? 'body' . $where . substr( $selector, 4 ) : $where . ' ' . $selector;
	};
	foreach ( $rules as $rule ) {
		if ( $at ) {
			// Everything goes inside the condition as it is.
			$css .= $rule['prelude'] . '{' . $rule['body'] . '}';
		} elseif ( '@' !== $rule['prelude'][0] ) {
			// The selector takes the condition; rules nested inside it follow.
			$css .= implode( ',', array_map( $scope, colorplate_split_css( $rule['prelude'], ',' ) ) ) . '{' . $rule['body'] . '}';
		} elseif ( preg_match( '/^@(?:media|supports|container|layer)\b/', $rule['prelude'] ) ) {
			// Inside a media query of its own, the rules take the condition.
			$css .= $rule['prelude'] . '{' . colorplate_scope_css( colorplate_parse_css( $rule['body'] ), $condition ) . '}';
		} else {
			// Keyframes, a font: a selector can't make those conditional.
			colorplate_css_error( 'an at-rule a selector cannot hold' );
		}
	}
	return $at ? $condition . '{' . $css . '}' : $css;
}

/**
 * Returns all the global styles as WordPress builds them now: the global
 * stylesheet, and the styles of single blocks, which WordPress adds to a page
 * only for the blocks on it. Here all of them, since one palette can style a
 * block the other doesn't.
 *
 * @return string
 */
function colorplate_get_all_styles() {
	$css  = wp_get_global_stylesheet( array( 'variables', 'presets', 'styles' ) );
	$tree = WP_Theme_JSON_Resolver::resolve_theme_file_uris( WP_Theme_JSON_Resolver::get_merged_data() );
	foreach ( $tree->get_styles_block_nodes() as $node ) {
		$css .= $tree->get_styles_for_block( $node );
	}
	return $css;
}

/**
 * Returns what to print for a second palette, from the two stylesheets.
 *
 * Nothing at all when the CSS reader can't follow either stylesheet or its
 * own result: a second palette is printed whole or not at all.
 *
 * @param string $first     Every style with the page's colors.
 * @param string $second    Every style with the second palette's.
 * @param string $scheme    `dark` or `light`: the mode the second is for.
 * @param string $condition The condition it applies under.
 * @return string CSS, or an empty string.
 */
function colorplate_build_second_css( $first, $second, $scheme, $condition ) {
	try {
		$rules   = colorplate_diff_css( $first, $second );
		$rules[] = array(
			'prelude' => ':root',
			'body'    => 'color-scheme:' . $scheme,
			'flat'    => true,
		);
		$css     = colorplate_scope_css( $rules, $condition );
		// The result has to read as rules too, the condition included.
		colorplate_parse_css( $css );
		return $css;
	} catch ( UnexpectedValueException $error ) {
		return '';
	}
}

/**
 * Returns the CSS for the view's second palette, under its condition, or an
 * empty string when it can't be built.
 *
 * @param array $second The second palette.
 * @return string
 */
function colorplate_get_second_css( $second ) {
	static $built = array();
	$scheme       = colorplate_get_second_scheme( $second );
	$condition    = colorplate_get_condition( $scheme );
	// Kept until the page's own styles, the palette or the condition change.
	// The page's styles are told apart by their source: everything in
	// theme.json, the site's styles and the page's palette, which covers
	// the styles of single blocks too.
	$source = WP_Theme_JSON_Resolver::get_merged_data()->get_raw_data();
	$key    = 'colorplate_pair_' . md5( wp_json_encode( $source ) . wp_json_encode( $second ) . $condition . filemtime( __FILE__ ) . get_bloginfo( 'version' ) );
	if ( isset( $built[ $key ] ) ) {
		return $built[ $key ];
	}
	$cached = colorplate_get_transient( $key );
	if ( is_string( $cached ) ) {
		$built[ $key ] = $cached;
		return $cached;
	}
	// Every style WordPress has for the theme with the page's colors, and
	// then with the second palette's.
	$first = colorplate_get_all_styles();
	$page  = colorplate_applied();
	colorplate_applied( $second );
	wp_clean_theme_json_cache();
	$other = colorplate_get_all_styles();
	colorplate_applied( $page ? $page : false );
	wp_clean_theme_json_cache();
	$css           = colorplate_build_second_css( $first, $other, $scheme, $condition );
	$built[ $key ] = $css;
	// An empty result is kept too, so a page isn't built again on each view.
	set_transient( $key, $css, WEEK_IN_SECONDS );
	return $css;
}
