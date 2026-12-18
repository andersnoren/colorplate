<?php
/**
 * Test of Colorplate's CSS reader, outside of WordPress: what it prints for a
 * second palette from sound stylesheets, and that it prints nothing from
 * broken ones.
 *
 * Run from the plugin's folder, on the command line only:
 * php tests/pair-test.php
 *
 * Not part of the release. It stops at once when loaded any other way.
 *
 * @package Colorplate
 */
if ( 'cli' !== PHP_SAPI ) {
	exit;
}
define( 'ABSPATH', '/' );
function apply_filters( $hook, $value ) { return $value; }
function esc_html( $text ) { return $text; }
function wp_is_block_theme() { return true; }
require __DIR__ . '/../inc/pair.php';

$first  = ':root{--c--base:#fff;--c--contrast:#000;--c--size:13px}body{background-color:var(--c--base);color:var(--c--contrast);font-size:18px}a:where(:not(.wp-element-button)){color:#00aa55;text-decoration:underline}.wp-element-button,.wp-block-button__link{background:linear-gradient(90deg,#000 0%,#333 100%);color:#fff}@media (min-width:600px){.x{color:red}}.only-first{color:blue}.has-base-color{color:var(--c--base) !important}';
$second = ':root{--c--base:#000;--c--contrast:#fafafa;--c--size:13px}body{background-color:var(--c--base);color:var(--c--contrast);font-size:18px}a:where(:not(.wp-element-button)){text-decoration:underline}.wp-element-button,.wp-block-button__link{background-color:#fe4c57;color:#fff}@media (min-width:600px){.x{color:green}}.has-base-color{color:var(--c--base) !important}.only-second{color:pink}';
$media  = '@media (prefers-color-scheme: dark)';
$attr   = ':root[data-theme="dark"]';

$fails = 0;
$check = function ( $label, $ok, $got = '' ) use ( &$fails ) {
	echo ( $ok ? 'ok    ' : 'FAIL  ' ) . $label . ( $ok ? '' : "\n      got: " . var_export( $got, true ) ) . "\n";
	$fails += $ok ? 0 : 1;
};

echo "Sound input\n";
$css = colorplate_build_second_css( $first, $second, 'dark', $media );
$check( 'media query: prints the changed rules', false !== strpos( $css, '--c--base:#000' ) && 0 === strpos( $css, $media . '{' ) && '}' === substr( $css, -1 ), $css );
$check( 'media query: ends with color-scheme', false !== strpos( $css, ':root{color-scheme:dark}}' ), $css );
$css = colorplate_build_second_css( $first, $second, 'dark', $attr );
$check( 'selector: weighs nothing, inside :where()', false !== strpos( $css, ':root:where(:root[data-theme="dark"]){--c--base:#000' ), $css );
$check( 'the same stylesheet twice: only color-scheme', $media . '{:root{color-scheme:dark}}' === colorplate_build_second_css( $first, $first, 'dark', $media ) );
$check( 'a comment with a bracket in it is skipped', '' !== colorplate_build_second_css( $first . '/* } { */', $second . '/* a{ */', 'dark', $media ) );
$check( 'brackets and semicolons in quotes and url()', '' !== colorplate_build_second_css( $first . '.q{content:"};{";background:url(data:image/svg+xml;base64,AA==)}', $second . '.q{content:"};{";background:url(data:image/svg+xml;base64,AA==)}', 'dark', $media ) );
$check( 'an empty custom property', '' !== colorplate_build_second_css( ':root{--x: ;--y:1}', ':root{--x: ;--y:2}', 'dark', $media ) );
$check( 'an escaped character in a selector', '' !== colorplate_build_second_css( '.sm\:hidden{color:red}', '.sm\:hidden{color:blue}', 'dark', $attr ) );
$css = colorplate_build_second_css( '.a{color:red;&:hover{color:blue}}', '.a{color:green;&:hover{color:blue}}', 'dark', $attr );
$check( 'a rule with rules nested in it, under a selector', false !== strpos( $css, ':where(:root[data-theme="dark"]) .a{color:green;&:hover{color:blue}}' ), $css );

echo "\nBroken input: nothing is printed\n";
$broken = array(
	'a bracket left open at the end'          => $second . '.z{color:red',
	'a bracket closed twice'                  => 'body{color:red}}' . $second,
	'a quote left open'                       => $second . '.z{content:"abc}',
	'a comment left open'                     => $second . '/* .z{color:red}',
	'a parenthesis left open'                 => $second . '.z{color:rgb(0,0,0}',
	'brackets closed in the wrong order'      => $second . '.z{color:rgb(0,0,0})',
	'text after the last rule'                => $second . ' garbage',
	'a rule without a selector'               => '{color:red}' . $second,
	'a statement before a rule'               => '@charset "utf-8";' . $second,
	'a declaration without a colon'           => $second . '.z{color red}',
	'a declaration without a property'        => $second . '.z{:red}',
	'a declaration without a value'           => $second . '.z{color:}',
	'markup in the stylesheet'                => $second . '</style><script>alert(1)</script>',
	'cut off in the middle of a rule'         => substr( $second, 0, 120 ),
);
foreach ( $broken as $label => $css ) {
	$check( $label . ' (in the second)', '' === colorplate_build_second_css( $first, $css, 'dark', $media ), colorplate_build_second_css( $first, $css, 'dark', $media ) );
	$check( $label . ' (in the first)', '' === colorplate_build_second_css( $css, $second, 'dark', $media ), colorplate_build_second_css( $css, $second, 'dark', $media ) );
	$check( $label . ' (under a selector)', '' === colorplate_build_second_css( $first, $css, 'dark', $attr ), colorplate_build_second_css( $first, $css, 'dark', $attr ) );
}
$check( 'keyframes that differ, under a selector', '' === colorplate_build_second_css( $first . '@keyframes k{from{color:red}to{color:blue}}', $second . '@keyframes k{from{color:green}to{color:blue}}', 'dark', $attr ) );
$check( 'keyframes that differ, under a media query: printed inside it', '' !== colorplate_build_second_css( $first . '@keyframes k{from{color:red}to{color:blue}}', $second . '@keyframes k{from{color:green}to{color:blue}}', 'dark', $media ) );
$check( 'a condition with a bracket left open', '' === colorplate_build_second_css( $first, $second, 'dark', ':root[data-theme="dark"' ) );
$check( 'a condition with a parenthesis left open', '' === colorplate_build_second_css( $first, $second, 'dark', '@media (prefers-color-scheme: dark' ) );
$check( 'both stylesheets empty: only color-scheme', $media . '{:root{color-scheme:dark}}' === colorplate_build_second_css( '', '', 'dark', $media ) );

echo "\n" . ( $fails ? "$fails FAILED" : 'All passed' ) . "\n";
exit( $fails ? 1 : 0 );
