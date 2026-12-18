/**
 * A custom palette's colors in the palette dialog: rows that open core's
 * color picker, a warning for what the colors would make hard to read, and
 * a note on what is set to fixed colors. From Lamplighter's custom palette.
 */
import { __, isRTL, sprintf } from '@wordpress/i18n';
// Experimental, as in panel.js: the rows core's Styles → Colors uses.
/* eslint-disable @wordpress/no-unsafe-wp-apis */
import {
	BaseControl,
	ColorIndicator,
	ColorPicker,
	Dropdown,
	DropdownMenu,
	FlexItem,
	Icon,
	Notice,
	__experimentalHStack as HStack,
	__experimentalItem as Item,
	__experimentalItemGroup as ItemGroup,
} from '@wordpress/components';
/* eslint-enable @wordpress/no-unsafe-wp-apis */
import { useId } from '@wordpress/element';
import { arrowLeft, arrowRight, moreVertical } from '@wordpress/icons';

import { contrastOn } from './color';

// The dialog the rows are in is 384px wide with 32px around its content, and
// the picker needs some 300px.
const BESIDE = { placement: 'right-start', offset: 40, shift: true };
const UNDER = { placement: 'bottom-start', shift: true };

/**
 * Where a row's color picker opens: beside the dialog, level with the row,
 * so the other colors and Save stay in view. On a screen with no room beside
 * the dialog, under the row.
 *
 * @return {Object} Props for the popover.
 */
function pickerPlace() {
	return window.innerWidth >= 1000 ? BESIDE : UNDER;
}

/**
 * One color as a row, as under Styles → Colors → Elements: the site's color
 * now and the palette's (core's color indicators), the name and the value,
 * opening core's color picker.
 *
 * @param {Object}                  props
 * @param {string}                  props.name     The color's name.
 * @param {string}                  props.color    The palette's color.
 * @param {string}                  props.was      The site's color now, which it replaces.
 * @param {(color: string) => void} props.onChange Called with a new color.
 */
function ColorRow( { name, color, was, onChange } ) {
	return (
		<Dropdown
			popoverProps={ pickerPlace() }
			className="colorplate-color"
			renderToggle={ ( { isOpen, onToggle } ) => (
				<Item
					onClick={ onToggle }
					aria-expanded={ isOpen }
					aria-label={ sprintf(
						/* translators: 1: A color's name, such as Contrast. 2: Its value in the palette being edited. 3: The site's value now. */
						__( '%1$s, %2$s, replaces %3$s', 'colorplate' ),
						name,
						color,
						was
					) }
					className="colorplate-item"
				>
					<HStack justify="flex-start">
						<HStack
							spacing={ 1 }
							expanded={ false }
							className="colorplate-color__swatches"
						>
							{ /* The value it replaces, on hover. */ }
							<span
								className="colorplate-color__was"
								title={ sprintf(
									/* translators: %s: A color value, such as #FAFAFA. */
									__( 'The site’s color: %s', 'colorplate' ),
									was
								) }
							>
								<ColorIndicator colorValue={ was } />
							</span>
							<Icon
								icon={ isRTL() ? arrowLeft : arrowRight }
								size={ 16 }
								className="colorplate-color__arrow"
							/>
							<ColorIndicator colorValue={ color } />
						</HStack>
						<FlexItem isBlock className="colorplate-item__title">
							{ name }
						</FlexItem>
						{ /* A color value reads left to right in every language. */ }
						<span className="colorplate-color__value" dir="ltr">
							{ color }
						</span>
					</HStack>
				</Item>
			) }
			renderContent={ () => (
				<div className="colorplate-color__picker">
					<ColorPicker
						color={ color }
						onChange={ onChange }
						enableAlpha
					/>
				</div>
			) }
		/>
	);
}

/**
 * The color rows with their heading and a menu to reset them.
 *
 * @param {Object}                                                     props
 * @param {{slug: string, name: string, color: string, was: string}[]} props.colors   Colors, each with the site's color now.
 * @param {(slug: string, color: string) => void}                      props.onChange Called with a changed color.
 * @param {() => void}                                                 props.onReset  Resets the colors.
 * @param {boolean}                                                    props.changed  Whether they differ from where they started.
 */
export function ColorGroup( { colors, onChange, onReset, changed } ) {
	const id = useId();
	const legend = useId();
	return (
		<div
			role="group"
			aria-labelledby={ id }
			aria-describedby={ legend }
			className="colorplate-group"
		>
			<HStack className="colorplate-colors__header">
				<BaseControl.VisualLabel id={ id }>
					{
						/* translators: Heading for the list of a palette's colors. */
						__( 'Colors', 'colorplate' )
					}
				</BaseControl.VisualLabel>
				<DropdownMenu
					icon={ moreVertical }
					label={
						/* translators: The name of the menu with options for a palette's colors. */
						__( 'Color options', 'colorplate' )
					}
					toggleProps={ { size: 'small' } }
					controls={ [
						{
							/* translators: Menu item that puts a palette's colors back to what they were when the dialog opened it. */
							title: __( 'Reset colors', 'colorplate' ),
							onClick: onReset,
							isDisabled: ! changed,
						},
					] }
				/>
			</HStack>
			<ItemGroup isBordered isSeparated>
				{ colors.map( ( color ) => (
					<ColorRow
						key={ color.slug }
						name={ color.name }
						color={ color.color }
						was={ color.was }
						onChange={ ( value ) => onChange( color.slug, value ) }
					/>
				) ) }
			</ItemGroup>
			<p
				id={ legend }
				className="colorplate-help colorplate-colors__legend"
			>
				{ __(
					'Each row shows the site’s color, then the color that replaces it in this palette.',
					'colorplate'
				) }
			</p>
		</div>
	);
}

/**
 * A contrast ratio with one decimal, written the way the editor's language
 * writes numbers: 4.5 in English, 4,5 in Swedish.
 *
 * @param {number} ratio The contrast ratio.
 * @return {string} The ratio as text.
 */
const formatRatio = ( ratio ) => {
	const digits = { minimumFractionDigits: 1, maximumFractionDigits: 1 };
	try {
		return ratio.toLocaleString(
			document.documentElement.lang || undefined,
			digits
		);
	} catch {
		return ratio.toFixed( 1 );
	}
};

/**
 * A warning for what the palette's styles would make hard to read with these
 * colors, against the WCAG AA minimum for each (3:1 for headings, as large
 * text).
 *
 * @param {Object}   props
 * @param {Object}   props.values The palette's colors by slug.
 * @param {Object}   props.roles  Which colors its styles use for what, from PHP.
 * @param {Object[]} props.slots  The site's colors, for their names.
 */
export function ContrastNotice( { values, roles, slots } ) {
	// A role's color: a palette color's value, or a fixed color as it is.
	const value = ( role ) =>
		roles[ role ]?.raw ?? values[ roles[ role ]?.slug ];
	const colorName = ( role ) =>
		slots.find( ( color ) => color.slug === roles[ role ]?.slug )?.name ??
		roles[ role ]?.raw ??
		'';
	const hard = [
		{
			/* translators: A part of a site with colors of its own, as named under Styles in the Site Editor. */
			name: __( 'Text', 'colorplate' ),
			roles: [ 'text', 'background' ],
			min: 4.5,
		},
		{
			/* translators: A part of a site with colors of its own, as named under Styles in the Site Editor. */
			name: __( 'Links', 'colorplate' ),
			roles: [ 'accent', 'background' ],
			min: 4.5,
		},
		{
			/* translators: A part of a site with colors of its own, as named under Styles in the Site Editor. */
			name: __( 'Headings', 'colorplate' ),
			roles: [ 'heading', 'background' ],
			min: 3,
		},
		{
			/* translators: A part of a site with colors of its own, as named under Styles in the Site Editor. */
			name: __( 'Buttons', 'colorplate' ),
			roles: [ 'buttonText', 'buttonBack' ],
			min: 4.5,
		},
	]
		.map( ( item ) => {
			const [ front, back ] = item.roles.map( value );
			return {
				...item,
				front: colorName( item.roles[ 0 ] ),
				back: colorName( item.roles[ 1 ] ),
				ratio: front && back ? contrastOn( front, back ) : null,
			};
		} )
		.filter( ( item ) => item.ratio !== null && item.ratio < item.min );
	if ( ! hard.length ) {
		return null;
	}
	return (
		<Notice
			status="warning"
			isDismissible={ false }
			className="colorplate-contrast"
		>
			<p>
				{ __(
					'These may be hard to read with this palette:',
					'colorplate'
				) }
			</p>
			<ul>
				{ hard.map( ( item ) => (
					<li key={ item.name }>
						{ sprintf(
							/* translators: 1: What's hard to read, such as Links. 2: The color it's in, such as Contrast. 3: The color it's on, such as Base. 4: Their contrast ratio, already written the way the language writes numbers, such as 2.1. */
							__(
								'%1$s: “%2$s” on “%3$s” (%4$s:1)',
								'colorplate'
							),
							item.name,
							item.front,
							item.back,
							formatRatio( item.ratio )
						) }
					</li>
				) ) }
			</ul>
		</Notice>
	);
}

/**
 * A note on the parts of the site set to fixed colors under Styles, which a
 * palette's colors don't change.
 *
 * @param {Object}   props
 * @param {string[]} props.fixed Which parts, from PHP.
 */
export function FixedNote( { fixed } ) {
	const labels = {
		/* translators: A part of a site with colors of its own, as named under Styles in the Site Editor. */
		background: __( 'Background', 'colorplate' ),
		/* translators: A part of a site with colors of its own, as named under Styles in the Site Editor. */
		text: __( 'Text', 'colorplate' ),
		/* translators: A part of a site with colors of its own, as named under Styles in the Site Editor. */
		link: __( 'Links', 'colorplate' ),
		/* translators: A part of a site with colors of its own, as named under Styles in the Site Editor. */
		button: __( 'Buttons', 'colorplate' ),
		/* translators: A part of a site with colors of its own, as named under Styles in the Site Editor. */
		heading: __( 'Headings', 'colorplate' ),
		/* translators: A part of a site with colors of its own, as named under Styles in the Site Editor. */
		caption: __( 'Captions', 'colorplate' ),
		/* translators: Part of a site whose color is listed (the Quote block's citation). */
		cite: __( 'Citations', 'colorplate' ),
	};
	const names = fixed.map( ( id ) => labels[ id ] ).filter( Boolean );
	if ( ! names.length ) {
		return null;
	}
	return (
		<div className="colorplate-fixed components-base-control__help">
			<p>
				{
					/* translators: “Styles” is the Styles panel of the Site Editor; use WordPress's own translation of it. */
					__(
						'These are set to fixed colors under Styles, so this palette won’t change them:',
						'colorplate'
					)
				}
			</p>
			<ul>
				{ names.map( ( name ) => (
					<li key={ name }>{ name }</li>
				) ) }
			</ul>
			<p>
				{ __(
					'Choose palette colors for them to make them follow.',
					'colorplate'
				) }
			</p>
		</div>
	);
}
