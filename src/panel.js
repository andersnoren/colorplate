/**
 * The Color palette panel in a page's or post's settings.
 */
import { __, _x, sprintf } from '@wordpress/i18n';
import { useDispatch, useSelect } from '@wordpress/data';
import { useCallback, useEffect, useRef, useState } from '@wordpress/element';
import {
	PluginDocumentSettingPanel,
	store as editorStore,
} from '@wordpress/editor';
// The experimental components are the ones core's own sidebars use (ItemGroup
// for the rows in Styles → Colors), so the panel looks like the rest of the
// editor. Recheck them on each release.
/* eslint-disable @wordpress/no-unsafe-wp-apis */
import {
	BaseControl,
	Button,
	Dropdown,
	ExternalLink,
	FlexItem,
	Icon,
	MenuGroup,
	MenuItem,
	NavigableMenu,
	__experimentalHStack as HStack,
	__experimentalItem as Item,
	__experimentalItemGroup as ItemGroup,
	__experimentalToggleGroupControl as ToggleGroupControl,
	__experimentalToggleGroupControlOption as ToggleGroupControlOption,
	__experimentalVStack as VStack,
} from '@wordpress/components';
/* eslint-enable @wordpress/no-unsafe-wp-apis */
import { check, chevronDown } from '@wordpress/icons';
import { store as noticesStore } from '@wordpress/notices';

import Library from './library';
import { forgetPreview, usePreview } from './preview';

/**
 * A palette's first four colors as stripes, as core previews color variations
 * in Styles → Browse styles. The white base keeps semitransparent colors
 * from showing the sidebar through them.
 *
 * Hidden from screen readers: the title beside it names the palette.
 *
 * @param {Object} props
 * @param {Object} props.palette A palette, with its colors by slug.
 */
export function Swatches( { palette } ) {
	// No colors (None): an empty swatch of the same size, with the diagonal
	// line core uses for no color, so the rows line up.
	if ( ! Object.keys( palette.values ?? {} ).length ) {
		return (
			<span className="colorplate-swatches is-empty" aria-hidden="true" />
		);
	}
	return (
		<span className="colorplate-swatches" aria-hidden="true">
			{ Object.values( palette.values )
				.slice( 0, 4 )
				.map( ( color, index ) => (
					<span key={ index } style={ { background: color } } />
				) ) }
		</span>
	);
}

/**
 * Palettes in the groups the menus show them in: the theme's light and dark
 * ones, the side the site's own colors are on first, then the site's own
 * palettes. Empty groups are left out, and so is the first entry, the site's
 * colors.
 *
 * @param {Object[]} palettes Palettes, the site's colors first.
 * @return {{label: string, palettes: Object[]}[]} The groups.
 */
export function groupPalettes( palettes ) {
	const themes = palettes.filter( ( palette ) => palette.kind === 'theme' );
	const groups = [
		{
			label: _x( 'Light', 'group of palettes', 'colorplate' ),
			palettes: themes.filter( ( palette ) => ! palette.dark ),
		},
		{
			label: _x( 'Dark', 'group of palettes', 'colorplate' ),
			palettes: themes.filter( ( palette ) => palette.dark ),
		},
	];
	// The side the site's own colors are on comes first.
	if ( palettes[ 0 ].dark ) {
		groups.reverse();
	}
	groups.push( {
		/* translators: Title of the dialog with the palettes made on this site, and the heading over them in the list of palettes. */
		label: __( 'Your palettes', 'colorplate' ),
		palettes: palettes.filter( ( palette ) =>
			[ 'custom', 'lamplighter' ].includes( palette.kind )
		),
	} );
	return groups.filter( ( group ) => group.palettes.length );
}

/**
 * The palette picker: a row that opens a menu under it, with the site's
 * colors first, the theme's palettes grouped into dark and light, then the
 * site's own palettes.
 *
 * @param {Object}               props
 * @param {Object[]}             props.palettes Palettes to choose from, the site's colors first.
 * @param {Object}               props.value    The chosen palette.
 * @param {(id: string) => void} props.onChange Called with a palette's id.
 * @param {(() => void)|null}    props.onNew    Starts a new palette (null: not offered).
 * @param {(() => void)|null}    props.onEdit   Opens the chosen palette in the dialog, a theme palette as a copy (null: not offered).
 * @param {string}               props.label    What is picked, for the menu's name.
 * @param {string}               props.named    The same with the chosen palette's name, for the row's.
 */
function PalettePicker( {
	palettes,
	value,
	onChange,
	onNew,
	onEdit,
	label,
	named,
} ) {
	const site = palettes[ 0 ];
	const shown = groupPalettes( palettes );
	const renderItem = ( palette, close ) => (
		<MenuItem
			key={ palette.id }
			role="menuitemradio"
			className="components-menu-items-choice"
			isSelected={ palette.id === value.id }
			icon={ palette.id === value.id ? check : null }
			onClick={ () => {
				// The chosen one again changes nothing, as in core's menus.
				if ( palette.id !== value.id ) {
					onChange( palette.id );
				}
				close();
			} }
		>
			<HStack justify="flex-start">
				<Swatches palette={ palette } />
				<span
					className="colorplate-item__title"
					title={ palette.title }
				>
					{ palette.title }
				</span>
			</HStack>
		</MenuItem>
	);
	return (
		<Dropdown
			className="colorplate-dropdown"
			popoverProps={ {
				placement: 'bottom-start',
				shift: true,
				className: 'colorplate-popover',
			} }
			renderToggle={ ( { isOpen, onToggle } ) => (
				<ItemGroup isBordered isSeparated>
					<Item
						className="colorplate-item"
						onClick={ onToggle }
						aria-expanded={ isOpen }
						aria-haspopup="menu"
						aria-label={ named }
					>
						<HStack justify="flex-start">
							<Swatches palette={ value } />
							<FlexItem
								isBlock
								className="colorplate-item__title"
							>
								{ value.title }
							</FlexItem>
							<Icon icon={ chevronDown } size={ 18 } />
						</HStack>
					</Item>
				</ItemGroup>
			) }
			renderContent={ ( { onClose } ) => (
				<NavigableMenu
					role="menu"
					aria-label={ label }
					className="colorplate-dropdown__content"
				>
					{ /* The palettes scroll by themselves when the menu is
					     short of room, so the actions under them stay in
					     view. */ }
					<div className="colorplate-dropdown__list">
						<MenuGroup>{ renderItem( site, onClose ) }</MenuGroup>
						{ shown.map( ( group ) => (
							<MenuGroup
								key={ group.label }
								label={
									shown.length > 1 ? group.label : undefined
								}
							>
								{ group.palettes.map( ( palette ) =>
									renderItem( palette, onClose )
								) }
							</MenuGroup>
						) ) }
					</div>
					{ ( onNew || onEdit ) && (
						<MenuGroup>
							{ onEdit && (
								<MenuItem
									onClick={ () => {
										onClose();
										onEdit();
									} }
								>
									{ value.kind === 'custom'
										? /* translators: Menu item that opens the chosen palette for editing. */
											__( 'Edit palette', 'colorplate' )
										: /* translators: Menu item that makes a copy of the chosen theme palette and opens it for editing. */
											__( 'Edit a copy', 'colorplate' ) }
								</MenuItem>
							) }
							{ onNew && (
								<MenuItem
									onClick={ () => {
										onClose();
										onNew();
									} }
								>
									{ __( 'New palette', 'colorplate' ) }
								</MenuItem>
							) }
						</MenuGroup>
					) }
				</NavigableMenu>
			) }
		/>
	);
}

/**
 * The label of a palette by the mode it is for, and the same with the chosen
 * palette's name, for the button that opens the list.
 *
 * @param {boolean} dark  Whether it is the palette for dark mode.
 * @param {string}  title The chosen palette's name.
 * @return {{label: string, named: string}} Both.
 */
function modeLabels( dark, title ) {
	return dark
		? {
				/* translators: Label of the palette a page has in dark mode. */
				label: __( 'Dark mode palette', 'colorplate' ),
				named: sprintf(
					/* translators: %s: The name of the chosen palette, such as Evening, or None. The button opens the list of palettes. */
					__( 'Dark mode palette: %s', 'colorplate' ),
					title
				),
			}
		: {
				/* translators: Label of the palette a page has in light mode. */
				label: __( 'Light mode palette', 'colorplate' ),
				named: sprintf(
					/* translators: %s: The name of the chosen palette, such as Sunrise, or None. The button opens the list of palettes. */
					__( 'Light mode palette: %s', 'colorplate' ),
					title
				),
			};
}

/**
 * The panel's words about Lamplighter, by a short name.
 *
 * @return {Object} The strings.
 */
function lamplighterText() {
	return {
		/* translators: Lamplighter is the name of a plugin; keep it as it is. */
		note: __(
			'This palette is edited in Lamplighter, in the settings of its toggle.',
			'colorplate'
		),
		/* translators: Lamplighter and Colorplate are the names of plugins; keep them as they are. */
		line: __(
			'Lamplighter, a free plugin by the maker of Colorplate, lets visitors switch between the two with a toggle.',
			'colorplate'
		),
		/* translators: Link to the Plugins screen, after a sentence about the Lamplighter plugin. "It" is Lamplighter. */
		activate: __( 'Activate it', 'colorplate' ),
		/* translators: Link to the plugin installer, after a sentence about the Lamplighter plugin. "It" is Lamplighter. */
		install: __( 'Install it', 'colorplate' ),
	};
}

/**
 * The note under Lamplighter's own palette, which is edited there.
 */
function LamplighterNote() {
	return (
		<p className="colorplate-help components-base-control__help">
			{ lamplighterText().note }
		</p>
	);
}

/**
 * Where the dialog starts for a chosen palette: a custom palette itself, a
 * theme palette as a copy. Nothing for other choices.
 *
 * @param {?Object} palette The chosen palette.
 * @return {?Object} The starting point, or null.
 */
function editStart( palette ) {
	if ( palette?.kind === 'custom' ) {
		return { edit: palette.id };
	}
	return palette?.kind === 'theme' ? { copy: palette.id } : null;
}

/**
 * The panel's sentences about what is being edited. They say “this page”,
 * for pages and every other post type, and “this post” for posts: whole
 * sentences for each, so nothing is put together from parts.
 *
 * @param {boolean} post Whether a post is being edited.
 * @return {Object} The sentences, by a short name.
 */
function sentences( post ) {
	if ( post ) {
		return {
			/* translators: Lamplighter is the name of a plugin; keep it as it is. */
			pairToggle: __(
				'Lamplighter’s toggle switches between the two palettes on this post.',
				'colorplate'
			),
			/* translators: Lamplighter is the name of a plugin; keep it as it is. */
			toggleHidden: __(
				'Without one, Lamplighter’s toggle is hidden on this post.',
				'colorplate'
			),
			followsDark: __(
				'Without one, this post follows the site’s dark mode.',
				'colorplate'
			),
			followsLight: __(
				'Without one, this post follows the site’s light mode.',
				'colorplate'
			),
			siteInDark: __(
				'In dark mode, this post has the site’s colors.',
				'colorplate'
			),
			siteInLight: __(
				'In light mode, this post has the site’s colors.',
				'colorplate'
			),
			choose: __(
				'Choose a palette to give this post its own colors.',
				'colorplate'
			),
			only: __(
				'Applies to this post only. The rest of the site keeps its colors.',
				'colorplate'
			),
			/* translators: %s: The name of a palette, such as Dusk. */
			nowOne: __(
				'%s is now this post’s palette. Save the post to keep it.',
				'colorplate'
			),
			/* translators: %s: The name of a palette, such as Dusk. */
			nowDark: __(
				'%s is now this post’s dark mode palette. Save the post to keep it.',
				'colorplate'
			),
			/* translators: %s: The name of a palette, such as Dusk. */
			nowLight: __(
				'%s is now this post’s light mode palette. Save the post to keep it.',
				'colorplate'
			),
		};
	}
	return {
		/* translators: Lamplighter is the name of a plugin; keep it as it is. */
		pairToggle: __(
			'Lamplighter’s toggle switches between the two palettes on this page.',
			'colorplate'
		),
		/* translators: Lamplighter is the name of a plugin; keep it as it is. */
		toggleHidden: __(
			'Without one, Lamplighter’s toggle is hidden on this page.',
			'colorplate'
		),
		followsDark: __(
			'Without one, this page follows the site’s dark mode.',
			'colorplate'
		),
		followsLight: __(
			'Without one, this page follows the site’s light mode.',
			'colorplate'
		),
		siteInDark: __(
			'In dark mode, this page has the site’s colors.',
			'colorplate'
		),
		siteInLight: __(
			'In light mode, this page has the site’s colors.',
			'colorplate'
		),
		choose: __(
			'Choose a palette to give this page its own colors.',
			'colorplate'
		),
		only: __(
			'Applies to this page only. The rest of the site keeps its colors.',
			'colorplate'
		),
		/* translators: %s: The name of a palette, such as Dusk. */
		nowOne: __(
			'%s is now this page’s palette. Save the page to keep it.',
			'colorplate'
		),
		/* translators: %s: The name of a palette, such as Dusk. */
		nowDark: __(
			'%s is now this page’s dark mode palette. Save the page to keep it.',
			'colorplate'
		),
		/* translators: %s: The name of a palette, such as Dusk. */
		nowLight: __(
			'%s is now this page’s light mode palette. Save the page to keep it.',
			'colorplate'
		),
	};
}

/**
 * The help text under the second palette: what shows it to visitors.
 *
 * @param {Object}  pair    How a second palette is shown on this site, from PHP.
 * @param {boolean} forDark Whether the second palette is for dark mode.
 * @param {boolean} isSet   Whether the page has a second palette.
 * @param {boolean} first   Whether the page has a first palette.
 * @param {Object}  text    The sentences for a page or for a post.
 * @return {string} The text.
 */
function secondHelp( pair, forDark, isSet, first, text ) {
	if ( pair.lamplighter === 'active' ) {
		if ( isSet ) {
			return text.pairToggle;
		}
		if ( first ) {
			return text.toggleHidden;
		}
		return forDark ? text.followsDark : text.followsLight;
	}
	// A condition of the site's own, set by a developer.
	if ( pair.own ) {
		if ( isSet ) {
			return forDark
				? __( 'Shown when the site is in dark mode.', 'colorplate' )
				: __( 'Shown when the site is in light mode.', 'colorplate' );
		}
		return forDark
			? __(
					'Choose a palette for when the site is in dark mode.',
					'colorplate'
				)
			: __(
					'Choose a palette for when the site is in light mode.',
					'colorplate'
				);
	}
	if ( isSet ) {
		return forDark
			? __( 'Shown on devices set to dark mode.', 'colorplate' )
			: __( 'Shown on devices set to light mode.', 'colorplate' );
	}
	return forDark
		? __( 'Choose a palette for devices set to dark mode.', 'colorplate' )
		: __( 'Choose a palette for devices set to light mode.', 'colorplate' );
}

/**
 * The second palette: the one the page has in the other mode. Named for the
 * mode it is for, the opposite of the page's first palette (or of the site's
 * colors, when the page has none).
 *
 * @param {Object}                         props
 * @param {Object[]}                       props.palettes Every palette, the site's colors first.
 * @param {Object}                         props.first    The page's palette, or the site's colors.
 * @param {Object|null}                    props.second   The second palette, if set.
 * @param {(id: string) => void}           props.onChange Called with a palette's id, '' for none.
 * @param {(() => void)|null}              props.onNew    Starts a new palette (null: not offered).
 * @param {((start: Object) => void)|null} props.onEdit   Opens the dialog at a starting point (null: not offered).
 * @param {Object}                         props.pair     How a second palette is shown on this site, from PHP.
 * @param {number}                         props.focus    Moves focus to the picker each time it goes up from 0.
 * @param {Object}                         props.text     The sentences for a page or for a post.
 * @param {boolean}                        props.noHelp   Leaves the help out, when the panel shows it under the pair.
 */
function SecondPalette( {
	palettes,
	first,
	second,
	onChange,
	onNew,
	onEdit,
	pair,
	focus,
	text,
	noHelp,
} ) {
	const wrapper = useRef();
	useEffect( () => {
		if ( focus ) {
			wrapper.current?.querySelector( 'button' )?.focus();
		}
	}, [ focus ] );
	const none = {
		...palettes[ 0 ],
		values: {},
		/* translators: The choice of no second palette for a page. */
		title: _x( 'None', 'no second palette', 'colorplate' ),
	};
	const choices = [
		none,
		...palettes.slice( 1 ).filter(
			( palette ) =>
				palette.id !== first.id &&
				// The site's own colors under another name: a choice only
				// when the page's first palette is another one.
				( ! palette.same || first.id !== '' )
		),
	];
	const value = second ?? none;
	const { label, named } = modeLabels( ! first.dark, value.title );
	return (
		<VStack spacing={ 2 } className="colorplate-picker" ref={ wrapper }>
			<BaseControl.VisualLabel>{ label }</BaseControl.VisualLabel>
			<PalettePicker
				palettes={ choices }
				value={ value }
				onChange={ onChange }
				onNew={ onNew }
				onEdit={
					onEdit && editStart( second )
						? () => onEdit( editStart( second ) )
						: null
				}
				label={ label }
				named={ named }
			/>
			{ ! noHelp && (
				<p className="colorplate-help components-base-control__help">
					{ secondHelp(
						pair,
						! first.dark,
						!! second,
						!! first.id,
						text
					) }
				</p>
			) }
			{ second?.kind === 'lamplighter' && <LamplighterNote /> }
		</VStack>
	);
}

/**
 * The panel. It also shows the page's palette in the canvas, for everyone
 * editing the page, whether they can change it or not.
 */
export default function Panel() {
	const { postType, postId, saved, choice } = useSelect( ( select ) => {
		const editor = select( editorStore );
		return {
			postType: editor.getCurrentPostType(),
			postId: editor.getCurrentPostId(),
			saved: editor.getCurrentPost()?.colorplate,
			choice: editor.getEditedPostAttribute( 'colorplate' ),
		};
	}, [] );
	const { editPost } = useDispatch( editorStore );
	const { createSuccessNotice } = useDispatch( noticesStore );
	const {
		postTypes = [],
		canEdit = false,
		pair = { lamplighter: 'none', link: '', own: false },
	} = window.colorplateEditor ?? {};
	// The palettes, as PHP gave them and as the dialog changes them.
	const [ palettes, setPalettes ] = useState(
		() => window.colorplateEditor?.palettes ?? []
	);
	// Where the palette dialog starts, while it is open.
	const [ dialog, setDialog ] = useState( null );
	// The palette the dialog is editing, to show in the canvas, and a count
	// that goes up when saved palettes have to be asked for again.
	const [ editing, setEditing ] = useState( null );
	const [ version, setVersion ] = useState( 0 );
	// Whether the canvas shows the page's second palette. Not saved.
	const [ showSecond, setShowSecond ] = useState( false );
	// Whether the second picker was asked for, on a site where it starts as
	// a button.
	const [ addSecond, setAddSecond ] = useState( false );
	// In a pair the light mode picker is above the dark one, so a choice can
	// move a picker. These counts put focus back on the one that moved.
	const [ focusSecond, setFocusSecond ] = useState( 0 );
	const [ focusFirst, setFocusFirst ] = useState( 0 );
	const firstPicker = useRef();
	useEffect( () => {
		if ( focusFirst ) {
			firstPicker.current?.querySelector( 'button' )?.focus();
		}
	}, [ focusFirst ] );

	const text = sentences( postType === 'post' );
	const supported = postTypes.includes( postType ) && !! saved;
	// A palette that is gone (another theme's, deleted, or removed in a theme
	// update) shows as Default. The stored choice stays until another one is
	// made.
	const chosen =
		( supported &&
			palettes.find( ( palette ) => palette.id === choice?.palette ) ) ||
		palettes[ 0 ];
	// The second palette, for the other mode with Lamplighter's toggle. One
	// that is gone, or the same as the first, counts as none.
	const second =
		( supported &&
			choice?.second &&
			choice.second !== chosen?.id &&
			palettes.find( ( palette ) => palette.id === choice.second ) ) ||
		null;
	const shown = showSecond && second ? second : chosen;
	usePreview(
		editing ? editing.id : ( shown?.id ?? '' ),
		postId,
		editing ? editing.colors : null,
		version
	);
	// Edits have the saved value's shape (it also says whether the user can
	// pick), so the editor sees a choice put back as no change.
	const pick = useCallback(
		( id ) => {
			editPost( {
				colorplate: {
					...saved,
					palette: id,
					second: choice?.second ?? '',
				},
			} );
			const next = palettes.find( ( palette ) => palette.id === id );
			if ( second && next && !! next.dark !== !! chosen?.dark ) {
				setFocusFirst( ( count ) => count + 1 );
			}
		},
		[ editPost, saved, choice?.second, palettes, second, chosen?.dark ]
	);
	const pickSecond = ( id ) => {
		// The canvas goes back to the first palette with the next second one.
		setShowSecond( false );
		// Beside a dark first palette, setting or clearing the second moves
		// it above or below the first.
		if ( chosen?.dark && !! id !== !! second ) {
			setFocusSecond( ( count ) => count + 1 );
		}
		editPost( {
			colorplate: {
				...saved,
				palette: choice?.palette ?? '',
				second: id,
			},
		} );
	};

	// The dialog, opened from the second picker: a palette made there becomes
	// the page's second, and the canvas shows the second palette afterwards.
	const openSecond = ( start ) => {
		setShowSecond( true );
		setDialog( { ...start, second: true } );
	};
	// A palette made in the dialog becomes the choice of the picker the
	// dialog was opened from. That happens behind the dialog, so a notice
	// says it.
	const created = ( palette ) => {
		// The mode the palette is for, when the page has or gets a pair.
		let dark = null;
		if ( dialog?.second ) {
			pickSecond( palette.id );
			setShowSecond( true );
			dark = ! chosen.dark;
		} else {
			pick( palette.id );
			dark = second ? palette.dark : null;
		}
		let message = text.nowOne;
		if ( dark !== null ) {
			message = dark ? text.nowDark : text.nowLight;
		}
		createSuccessNotice( sprintf( message, palette.title ), {
			type: 'snackbar',
			id: 'colorplate-created',
		} );
	};
	// And from the first: the canvas shows the first palette afterwards.
	const openFirst = ( start ) => {
		setShowSecond( false );
		setDialog( start );
	};

	if ( ! supported || saved.can_pick === false || ! chosen ) {
		return null;
	}
	const named = palettes
		// A palette with the colors the site has now would change nothing,
		// unless the page already has it.
		.filter( ( palette ) => ! palette.same || palette.id === chosen.id )
		.map( ( palette ) =>
			palette.id
				? palette
				: {
						...palette,
						title:
							/* translators: The choice of no palette for a page: the page keeps the site's own colors. */
							_x( 'Default', 'no palette', 'colorplate' ),
					}
		);
	const chosenNamed = named.find( ( palette ) => palette.id === chosen.id );
	// With a second palette, the first is named for its mode too.
	// The label over it stays in place either way.
	const firstLabels = second
		? modeLabels( chosen.dark, chosenNamed.title )
		: {
				/* translators: Label of the palette a page has, over the control that picks it. */
				visible: _x( 'Palette', 'label', 'colorplate' ),
				label: __( 'Color palette', 'colorplate' ),
				named: sprintf(
					/* translators: %s: The name of the chosen palette, such as Evening. The button opens the list of palettes. */
					__( 'Color palette: %s', 'colorplate' ),
					chosenNamed.title
				),
			};
	let firstHelp;
	if ( ! chosen.id && second ) {
		firstHelp = chosen.dark ? text.siteInDark : text.siteInLight;
	} else if ( ! chosen.id ) {
		firstHelp = text.choose;
	} else if ( ! second ) {
		firstHelp = text.only;
	}
	// The second picker starts as a link, so a page with no palettes has one
	// picker. It is open once asked for or set, and, with Lamplighter
	// active, on a page with a palette: there it says that the toggle is
	// hidden without a second one.
	const showSecondPicker =
		!! second ||
		addSecond ||
		( pair.lamplighter === 'active' && !! chosen.id );
	const firstBlock = (
		<VStack
			key="first"
			spacing={ 2 }
			className="colorplate-picker"
			ref={ firstPicker }
		>
			<BaseControl.VisualLabel>
				{ firstLabels.visible ?? firstLabels.label }
			</BaseControl.VisualLabel>
			<PalettePicker
				palettes={ named }
				value={ chosenNamed }
				onChange={ pick }
				onNew={ canEdit ? () => openFirst( { copy: '' } ) : null }
				onEdit={
					canEdit && editStart( chosen )
						? () => openFirst( editStart( chosen ) )
						: null
				}
				label={ firstLabels.label }
				named={ firstLabels.named }
			/>
			{ firstHelp && (
				<p className="colorplate-help components-base-control__help">
					{ firstHelp }
				</p>
			) }
			{ chosen.kind === 'lamplighter' && <LamplighterNote /> }
		</VStack>
	);
	// With Lamplighter, the help for a pair is about both palettes, so it goes
	// under the two, wherever the second one is.
	const pairHelp = !! second && pair.lamplighter === 'active';
	const secondBlock = showSecondPicker && (
		<SecondPalette
			key="second"
			palettes={ palettes }
			first={ chosen }
			second={ second }
			onChange={ pickSecond }
			onNew={ canEdit ? () => openSecond( { copy: '' } ) : null }
			onEdit={ canEdit ? openSecond : null }
			pair={ pair }
			focus={ ( addSecond ? 1 : 0 ) + focusSecond }
			text={ text }
			noHelp={ pairHelp }
		/>
	);
	// In a pair the light mode palette is above the dark one, whichever is
	// the page's first, so a pair reads the same way on every page.
	const lightFirst = ! ( second && chosen.dark );
	return (
		<PluginDocumentSettingPanel
			name="palette"
			title={ __( 'Color palette', 'colorplate' ) }
			className="colorplate-panel"
		>
			<VStack spacing={ 4 }>
				{ lightFirst ? firstBlock : secondBlock }
				{ lightFirst ? secondBlock : firstBlock }
				{ pairHelp && (
					<p className="colorplate-help components-base-control__help colorplate-pair-help">
						{ text.pairToggle }
					</p>
				) }
				{ ! showSecondPicker && (
					<HStack justify="flex-start">
						<Button
							variant="link"
							onClick={ () => setAddSecond( true ) }
						>
							{ chosen.dark
								? /* translators: Button that shows the choice of a second palette for a page, for light mode. */
									__(
										'Add a light mode palette',
										'colorplate'
									)
								: /* translators: Button that shows the choice of a second palette for a page, for dark mode. */
									__(
										'Add a dark mode palette',
										'colorplate'
									) }
						</Button>
					</HStack>
				) }
				{ second && (
					<ToggleGroupControl
						label={
							/* translators: Label of a control that picks which of a page's two palettes the editor shows. */
							__( 'Show in the editor', 'colorplate' )
						}
						value={ showSecond === chosen.dark ? 'light' : 'dark' }
						onChange={ ( value ) =>
							setShowSecond(
								( value === 'light' ) === chosen.dark
							)
						}
						isBlock
						__next40pxDefaultSize
						__nextHasNoMarginBottom
					>
						{ /* Light first, as the pickers above. */ }
						<ToggleGroupControlOption
							value="light"
							label={ _x(
								'Light',
								'palette mode',
								'colorplate'
							) }
						/>
						<ToggleGroupControlOption
							value="dark"
							label={ _x( 'Dark', 'palette mode', 'colorplate' ) }
						/>
					</ToggleGroupControl>
				) }
				{ second && pair.lamplighter !== 'active' && pair.link && (
					<p className="colorplate-help components-base-control__help">
						{ lamplighterText().line }{ ' ' }
						<ExternalLink href={ pair.link }>
							{ pair.lamplighter === 'installed'
								? lamplighterText().activate
								: lamplighterText().install }
						</ExternalLink>
					</p>
				) }
			</VStack>
			{ dialog && (
				<Library
					palettes={ palettes }
					start={ dialog }
					onChange={ setPalettes }
					onCreated={ created }
					onSaved={ ( id ) => {
						forgetPreview( id );
						setVersion( ( count ) => count + 1 );
					} }
					onPreview={ setEditing }
					onClose={ () => setDialog( null ) }
				/>
			) }
		</PluginDocumentSettingPanel>
	);
}
