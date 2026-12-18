/**
 * The palette dialog: the site's own palettes, made, named, edited,
 * duplicated and deleted. Opened from the Color palette panel, by users who
 * can edit the site's styles. It saves by itself, apart from the page.
 *
 * Two views, as core's own dialogs for a set of things (the Font Library):
 * the list of palettes, and one palette with a way back.
 */
import apiFetch from '@wordpress/api-fetch';
import { __, _n, isRTL, sprintf } from '@wordpress/i18n';
import { useEffect, useMemo, useRef, useState } from '@wordpress/element';
/* eslint-disable @wordpress/no-unsafe-wp-apis */
import {
	Button,
	DropdownMenu,
	FlexItem,
	Icon,
	MenuGroup,
	MenuItem,
	Modal,
	Notice,
	TextControl,
	__experimentalConfirmDialog as ConfirmDialog,
	__experimentalHStack as HStack,
	__experimentalItem as Item,
	__experimentalItemGroup as ItemGroup,
	__experimentalVStack as VStack,
} from '@wordpress/components';
/* eslint-enable @wordpress/no-unsafe-wp-apis */
import {
	chevronLeft,
	chevronRight,
	close as closeIcon,
	moreVertical,
	plus,
} from '@wordpress/icons';

import { ColorGroup, ContrastNotice, FixedNote } from './colors';
import { Swatches, groupPalettes } from './panel';

const same = ( a, b ) =>
	( a ?? '' ).toLowerCase() === ( b ?? '' ).toLowerCase();

/**
 * A palette to edit, made from one in the list: itself, or a copy of it.
 *
 * @param {Object}  palette A palette from PHP.
 * @param {boolean} copy    Whether to make a new palette from it.
 * @return {Object} What the dialog edits: `id` (empty until saved), `name`,
 *                  `colors`, `from` and `roles`.
 */
function draftOf( palette, copy ) {
	let name = palette.title;
	let from = palette.from ?? '';
	if ( copy && palette.kind === 'site' ) {
		/* translators: The name a new palette starts with, and the button and menu item that make one. */
		name = __( 'New palette', 'colorplate' );
	} else if ( copy ) {
		/* translators: %s: The name of the palette this one is a copy of, such as Dusk. */
		name = sprintf( __( '%s (copy)', 'colorplate' ), palette.title );
	}
	if ( copy && palette.kind === 'theme' ) {
		from = palette.id.slice( 'theme:'.length );
	}
	return {
		id: copy ? '' : palette.id,
		name,
		colors: { ...palette.values },
		from,
		roles: palette.roles,
	};
}

/**
 * The dialog.
 *
 * @param {Object}                       props
 * @param {Object[]}                     props.palettes  Every palette, from PHP.
 * @param {Object}                       props.start     Where to start: `edit` (a palette id) or `copy` (the id of the palette to copy, '' for the site's colors).
 * @param {(palettes: Object[]) => void} props.onChange  Called with the palettes after a save or a delete.
 * @param {(palette: Object) => void}    props.onCreated Called with a palette just made, which becomes the choice of the picker the dialog was opened from.
 * @param {(id: string) => void}         props.onSaved   Called with the id of a palette just changed or deleted.
 * @param {(live: Object|null) => void}  props.onPreview Called with what to show in the canvas: `{ id, colors }`, or null for the page's own palette.
 * @param {() => void}                   props.onClose   Closes the dialog.
 */
export default function Library( {
	palettes,
	start,
	onChange,
	onCreated,
	onSaved,
	onPreview,
	onClose,
} ) {
	const { colors: site = {}, fixed = [] } = window.colorplateEditor ?? {};
	const slots = useMemo(
		() => [ ...( site.theme ?? [] ), ...( site.custom ?? [] ) ],
		[ site ]
	);
	const custom = palettes.filter( ( palette ) => palette.kind === 'custom' );
	const find = ( id ) => palettes.find( ( palette ) => palette.id === id );

	const first = () => {
		if ( start.copy !== undefined && find( start.copy ) ) {
			return draftOf( find( start.copy ), true );
		}
		const palette = find( start.edit );
		return palette ? draftOf( palette, false ) : null;
	};
	// The palette being edited, as it was when it was opened, and as it is.
	const [ opened, setOpened ] = useState( first );
	const [ draft, setDraft ] = useState( opened );
	// How many pages use each palette: null until it has been counted.
	const [ usage, setUsage ] = useState( null );
	const [ busy, setBusy ] = useState( false );
	const [ error, setError ] = useState( '' );
	// A question to answer before something is thrown away or deleted.
	const [ asking, setAsking ] = useState( null );

	// Whether the name or a color was changed here, which closing or going
	// back would lose. A new palette can be saved as it is; an existing one
	// only once something was changed.
	const edited =
		!! draft &&
		( draft.name !== opened.name ||
			slots.some(
				( color ) =>
					! same(
						draft.colors[ color.slug ],
						opened.colors[ color.slug ]
					)
			) );
	const canSave = !! draft && ( ! draft.id || edited );

	// How many pages use each palette, asked for when the dialog opens.
	useEffect( () => {
		apiFetch( { path: '/colorplate/v1/palettes' } ).then(
			( response ) => setUsage( response.usage ?? {} ),
			() => {}
		);
	}, [] );

	// The canvas shows the palette being edited, changes included.
	useEffect( () => {
		if ( ! draft ) {
			onPreview( null );
			return;
		}
		let base = draft.id;
		if ( ! base ) {
			base = draft.from ? `theme:${ draft.from }` : '';
		}
		onPreview( { id: base, colors: draft.colors } );
	}, [ draft, onPreview ] );
	useEffect( () => () => onPreview( null ), [ onPreview ] );

	const open = ( next ) => {
		setOpened( next );
		setDraft( next );
		setError( '' );
	};
	// Opens another palette, after asking if changes would be lost.
	const leaveFor = ( next ) => {
		if ( ! edited ) {
			open( next );
			return;
		}
		setAsking( {
			message: __( 'Discard the changes to this palette?', 'colorplate' ),
			/* translators: Button that throws away unsaved changes. */
			confirm: __( 'Discard', 'colorplate' ),
			then: () => open( next ),
		} );
	};
	const close = () => {
		if ( ! edited ) {
			onClose();
			return;
		}
		setAsking( {
			message: __( 'Discard the changes to this palette?', 'colorplate' ),
			confirm: __( 'Discard', 'colorplate' ),
			then: onClose,
		} );
	};

	const request = ( options, after ) => {
		setBusy( true );
		setError( '' );
		apiFetch( options ).then(
			( response ) => {
				setBusy( false );
				setUsage( response.usage ?? {} );
				onChange( response.palettes );
				after( response );
			},
			( failure ) => {
				setBusy( false );
				setError(
					failure?.message ??
						__( 'The palette couldn’t be saved.', 'colorplate' )
				);
			}
		);
	};
	const save = () =>
		request(
			{
				path: draft.id
					? `/colorplate/v1/palettes/${ draft.id.slice(
							'custom:'.length
						) }`
					: '/colorplate/v1/palettes',
				method: 'POST',
				data: {
					name: draft.name,
					colors: draft.colors,
					from: draft.from,
				},
			},
			( response ) => {
				const saved = response.palettes.find(
					( palette ) => palette.id === response.id
				);
				if ( ! draft.id && saved ) {
					onCreated( saved );
				}
				onSaved( response.id );
				if ( saved ) {
					open( draftOf( saved, false ) );
				}
			}
		);
	const remove = () =>
		request(
			{
				path: `/colorplate/v1/palettes/${ draft.id.slice(
					'custom:'.length
				) }`,
				method: 'DELETE',
			},
			() => {
				onSaved( draft.id );
				open( null );
			}
		);
	const used = draft?.id ? ( usage?.[ draft.id ] ?? 0 ) : 0;
	const askToDelete = () =>
		setAsking( {
			message: used
				? sprintf(
						/* translators: 1: The name of a palette. 2: The number of pages and posts that use it. */
						_n(
							'Delete “%1$s”? %2$d page uses it and will go back to the site’s colors.',
							'Delete “%1$s”? %2$d pages use it and will go back to the site’s colors.',
							used,
							'colorplate'
						),
						opened.name,
						used
					)
				: sprintf(
						/* translators: %s: The name of a palette. */
						__( 'Delete “%s”? No page uses it.', 'colorplate' ),
						opened.name
					),
			/* translators: Menu item and button that delete a palette. */
			confirm: __( 'Delete', 'colorplate' ),
			then: remove,
		} );

	// Moving between the two views takes the focused button away, so focus
	// goes to the start of the new view. Not when the dialog opens: the
	// dialog places focus itself then.
	const view = useRef();
	const shown = draft ? opened?.id || 'new' : 'list';
	const before = useRef( shown );
	useEffect( () => {
		if ( before.current !== shown ) {
			before.current = shown;
			view.current?.querySelector( 'button, input' )?.focus();
		}
	}, [ shown ] );

	// Beside Save: how many pages a saved palette is on, once counted.
	let usedText;
	if ( draft?.id && usage ) {
		usedText = used
			? sprintf(
					/* translators: %d: The number of pages and posts that use the palette. Saving the palette changes how they look right away. */
					_n(
						'Used on %d page. Saving changes it at once.',
						'Used on %d pages. Saving changes them at once.',
						used,
						'colorplate'
					),
					used
				)
			: __( 'Not used on any page yet.', 'colorplate' );
	}

	// An item in the New palette menu: what a new palette starts as a copy of.
	const startItem = ( palette, text, closeMenu ) => (
		<MenuItem
			key={ palette.id }
			className="components-menu-items-choice"
			onClick={ () => {
				open( draftOf( palette, true ) );
				closeMenu();
			} }
		>
			<HStack justify="flex-start">
				<Swatches palette={ palette } />
				<span className="colorplate-item__title" title={ text }>
					{ text }
				</span>
			</HStack>
		</MenuItem>
	);

	// The dialog is titled for its view: the list, or the palette in it, by
	// the name in its field as it is typed.
	let title =
		/* translators: Title of the dialog with the palettes made on this site, and the heading over them in the list of palettes. */
		__( 'Your palettes', 'colorplate' );
	if ( draft ) {
		title =
			draft.name.trim() ||
			( draft.id ? opened.name : __( 'New palette', 'colorplate' ) );
	}

	return (
		<Modal
			title={ title }
			onRequestClose={ close }
			size="small"
			className="colorplate-library"
			// A clear backdrop: the canvas behind shows the palette being
			// edited, and a tint over it would change its colors.
			overlayClassName="colorplate-library__overlay"
			// With changes that closing would lose, the dialog asks first.
			// Its own close button, Escape and a click outside would play
			// the closing animation before that, so they are replaced or
			// turned off until the changes are saved or discarded.
			isDismissible={ ! edited }
			shouldCloseOnEsc={ ! edited }
			shouldCloseOnClickOutside={ ! edited }
			onKeyDown={ ( event ) => {
				if (
					edited &&
					! asking &&
					event.key === 'Escape' &&
					! event.defaultPrevented
				) {
					event.preventDefault();
					close();
				}
			} }
			headerActions={
				edited && (
					<Button
						icon={ closeIcon }
						size="compact"
						label={
							/* translators: Button that closes the dialog. */
							__( 'Close', 'colorplate' )
						}
						onClick={ close }
					/>
				)
			}
		>
			{ ! draft && (
				<VStack spacing={ 4 } ref={ view }>
					{ ! custom.length && (
						<p>
							{ __(
								'Palettes you make here can be chosen for any page or post, next to the theme’s own.',
								'colorplate'
							) }
						</p>
					) }
					{ !! custom.length && (
						<ItemGroup
							isBordered
							isSeparated
							aria-label={ __( 'Your palettes', 'colorplate' ) }
						>
							{ custom.map( ( palette ) => (
								<Item
									key={ palette.id }
									className="colorplate-item"
									onClick={ () =>
										open( draftOf( palette, false ) )
									}
								>
									<HStack justify="flex-start">
										<Swatches palette={ palette } />
										<FlexItem
											isBlock
											className="colorplate-item__title"
										>
											{ palette.title }
										</FlexItem>
										<Icon
											icon={
												isRTL()
													? chevronLeft
													: chevronRight
											}
										/>
									</HStack>
								</Item>
							) ) }
						</ItemGroup>
					) }
					<HStack justify="flex-start">
						<DropdownMenu
							icon={ plus }
							text={ __( 'New palette', 'colorplate' ) }
							label={ __( 'New palette', 'colorplate' ) }
							toggleProps={ {
								variant: 'secondary',
								__next40pxDefaultSize: true,
							} }
							popoverProps={ {
								className: 'colorplate-start-menu',
							} }
						>
							{ ( { onClose: closeMenu } ) => (
								<>
									<MenuGroup>
										{ startItem(
											find( '' ),
											__(
												'From the site’s colors',
												'colorplate'
											),
											closeMenu
										) }
									</MenuGroup>
									{ groupPalettes(
										// Not Lamplighter's own palette,
										// which is edited there, and not
										// a theme palette with the colors
										// the site has now: the first
										// item starts from those.
										palettes.filter(
											( palette ) =>
												palette.kind !==
													'lamplighter' &&
												! palette.same
										)
									).map( ( group ) => (
										<MenuGroup
											key={ group.label }
											label={ group.label }
										>
											{ group.palettes.map( ( palette ) =>
												startItem(
													palette,
													palette.title,
													closeMenu
												)
											) }
										</MenuGroup>
									) ) }
								</>
							) }
						</DropdownMenu>
					</HStack>
				</VStack>
			) }
			{ draft && (
				<VStack spacing={ 4 } ref={ view }>
					{ /* Back to the list, when there is a list to go back to:
					     with no palettes saved yet it would show only the New
					     palette button. */ }
					{ ( !! custom.length || !! draft.id ) && (
						<HStack>
							<Button
								className="colorplate-library__back"
								icon={ isRTL() ? chevronRight : chevronLeft }
								size="compact"
								variant="tertiary"
								aria-label={
									/* translators: Accessible name of the button that goes back to the list of palettes. */
									__( 'Back to your palettes', 'colorplate' )
								}
								onClick={ () => leaveFor( null ) }
							>
								{ __( 'Your palettes', 'colorplate' ) }
							</Button>
							{ !! draft.id && (
								<DropdownMenu
									icon={ moreVertical }
									label={
										/* translators: The name of the menu with what can be done with a palette. */
										__( 'Palette options', 'colorplate' )
									}
									toggleProps={ { size: 'compact' } }
									controls={ [
										{
											/* translators: Menu item that makes a copy of a palette, to edit. */
											title: __(
												'Duplicate',
												'colorplate'
											),
											onClick: () =>
												leaveFor(
													draftOf(
														find( draft.id ),
														true
													)
												),
											isDisabled: busy,
										},
										{
											/* translators: Menu item and button that delete a palette. */
											title: __( 'Delete', 'colorplate' ),
											onClick: askToDelete,
											isDisabled: busy || ! usage,
										},
									] }
								/>
							) }
						</HStack>
					) }
					<TextControl
						label={
							/* translators: Label of the field for a palette's name. */
							__( 'Name', 'colorplate' )
						}
						value={ draft.name }
						maxLength={ 80 }
						onChange={ ( name ) => setDraft( { ...draft, name } ) }
						__next40pxDefaultSize
						__nextHasNoMarginBottom
					/>
					<ColorGroup
						colors={ slots.map( ( color ) => ( {
							name: color.name,
							slug: color.slug,
							color: draft.colors[ color.slug ] ?? color.color,
							was: color.color,
						} ) ) }
						onChange={ ( slug, color ) =>
							setDraft( {
								...draft,
								colors: { ...draft.colors, [ slug ]: color },
							} )
						}
						changed={ slots.some(
							( color ) =>
								! same(
									draft.colors[ color.slug ],
									opened.colors[ color.slug ]
								)
						) }
						onReset={ () =>
							setDraft( {
								...draft,
								colors: { ...opened.colors },
							} )
						}
					/>
					<ContrastNotice
						values={ draft.colors }
						roles={ draft.roles }
						slots={ slots }
					/>
					<FixedNote fixed={ draft.from ? [] : fixed } />
					{ error && (
						<Notice status="error" isDismissible={ false }>
							{ error }
						</Notice>
					) }
					<HStack alignment="center">
						<FlexItem isBlock>
							{ usedText && (
								<p className="colorplate-help">{ usedText }</p>
							) }
						</FlexItem>
						{ /* As the dialog's close button: it asks first when
						     there are changes to lose. */ }
						<Button
							variant="tertiary"
							onClick={ close }
							__next40pxDefaultSize
						>
							{
								/* translators: Button that closes the palette dialog without saving. */
								__( 'Cancel', 'colorplate' )
							}
						</Button>
						<Button
							variant="primary"
							isBusy={ busy }
							disabled={ busy || ! canSave }
							accessibleWhenDisabled
							onClick={ save }
							__next40pxDefaultSize
						>
							{ __( 'Save', 'colorplate' ) }
						</Button>
					</HStack>
				</VStack>
			) }
			{ asking && (
				<ConfirmDialog
					isOpen
					confirmButtonText={ asking.confirm }
					onConfirm={ () => {
						const { then } = asking;
						setAsking( null );
						then();
					} }
					onCancel={ () => setAsking( null ) }
				>
					{ asking.message }
				</ConfirmDialog>
			) }
		</Modal>
	);
}
