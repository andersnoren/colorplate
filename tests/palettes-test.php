<?php
/**
 * Test of Colorplate's duplicate check for theme palettes, outside of
 * WordPress: two palettes with the same values count as one, whatever order
 * their keys are in.
 *
 * Run from the plugin's folder, on the command line only:
 * php tests/palettes-test.php
 *
 * Not part of the release. It stops at once when loaded any other way.
 *
 * @package Colorplate
 */
if ( 'cli' !== PHP_SAPI ) {
	exit;
}
define( 'ABSPATH', '/' );
require __DIR__ . '/../inc/palettes.php';

$fails = 0;
$check = function ( $label, $ok ) use ( &$fails ) {
	echo ( $ok ? 'ok    ' : 'FAIL  ' ) . $label . "\n";
	$fails += $ok ? 0 : 1;
};
$same  = fn( $a, $b ) => colorplate_sort_keys( $a ) === colorplate_sort_keys( $b );

$colors = array(
	array( 'slug' => 'base', 'color' => '#000', 'name' => 'Base' ),
	array( 'slug' => 'contrast', 'color' => '#fff', 'name' => 'Contrast' ),
);
$evening = array(
	'settings' => array( 'color' => array( 'palette' => $colors ) ),
	'styles'   => array(
		'color'    => array( 'background' => 'var:preset|color|base', 'text' => 'var:preset|color|contrast' ),
		'elements' => array( 'button' => array( 'color' => array( 'background' => '#ff0', 'text' => '#000' ) ) ),
	),
	'version'  => 3,
);

// The same values, every map's keys in another order, the lists as they are.
$reordered = array(
	'version'  => 3,
	'styles'   => array(
		'elements' => array( 'button' => array( 'color' => array( 'text' => '#000', 'background' => '#ff0' ) ) ),
		'color'    => array( 'text' => 'var:preset|color|contrast', 'background' => 'var:preset|color|base' ),
	),
	'settings' => array(
		'color' => array(
			'palette' => array(
				array( 'name' => 'Base', 'color' => '#000', 'slug' => 'base' ),
				array( 'color' => '#fff', 'name' => 'Contrast', 'slug' => 'contrast' ),
			),
		),
	),
);
$check( 'the same values in another key order count as one', $same( $evening, $reordered ) );
$check( 'the check before the fix counted them as two', $evening !== $reordered );

$other = $evening;
$other['styles']['elements']['button']['color']['background'] = '#f0f';
$check( 'a value that differs counts as two', ! $same( $evening, $other ) );

$other = $evening;
$other['settings']['color']['palette'][0]['color'] = '#111';
$check( 'a color that differs counts as two', ! $same( $evening, $other ) );

$other = $evening;
$other['settings']['color']['palette'] = array_reverse( $colors );
$check( 'the colors in another order count as two', ! $same( $evening, $other ) );

$other = $evening;
unset( $other['styles']['elements'] );
$check( 'a style left out counts as two', ! $same( $evening, $other ) );

$before = $reordered;
colorplate_sort_keys( $reordered );
$check( 'the data passed in is left as it was', $before === $reordered );
$check( 'values that are not arrays pass through', '#fff' === colorplate_sort_keys( '#fff' ) && array() === colorplate_sort_keys( array() ) );

echo $fails ? "\n$fails failed\n" : "\nAll passed\n";
exit( $fails ? 1 : 0 );
