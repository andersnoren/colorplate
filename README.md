# Colorplate – Page-Specific Color Palettes for Block Themes

[![Try it in WordPress Playground](https://img.shields.io/badge/Try_it_in-WordPress_Playground-3858e9?logo=wordpress&logoColor=white)](https://playground.wordpress.net/?blueprint-url=https://raw.githubusercontent.com/andersnoren/colorplate/main/blueprints/blueprint-github.json)
[![License: GPL v2 or later](https://img.shields.io/badge/license-GPL--2.0--or--later-blue)](https://www.gnu.org/licenses/gpl-2.0.html)
[![WordPress 6.6+](https://img.shields.io/badge/WordPress-6.6%2B-3858e9?logo=wordpress&logoColor=white)](https://wordpress.org/download/)
[![PHP 7.4+](https://img.shields.io/badge/PHP-7.4%2B-777bb4?logo=php&logoColor=white)](https://www.php.net/)

![Colorplate: page-specific color palettes for block themes](.wordpress-org/banner-1544x500.png)

Give any page or post its own color palette, from your block theme’s palettes or ones you make.

One page, its own colors.

A launch page in your product’s colors, an essay that reads better after dark, a landing page that stands apart from the blog: Colorplate lets you give any page or post its own color palette, picked in the editor. The whole page follows, header and footer included, while the rest of the site keeps its colors. A block theme’s palette normally applies to the whole site. To give one page different colors, you’d need custom CSS or a template of its own.

The palettes are your block theme’s own, the same ones you find under Styles › Colors in the Site Editor, so the page looks the way the theme’s designer meant it to in those colors. Only the colors change. Your fonts, spacing and layout stay as they are. If your theme has no palette you like, or none at all, make your own in a few clicks.

A colorplate is a page printed in color and bound in among a book’s black-and-white pages. Colorplate does the same for your site.

![The same page in two of the Ipsum theme’s palettes, and in front of them in the site’s own colors](.wordpress-org/screenshot-4.png)

## How it works

- **Your theme’s palettes.** Open the page’s settings in the editor and pick a palette under Color palette. The editor shows the page in its new colors right away.
- **Or your own.** Make a palette from your site’s colors or as a copy of any palette you already have, and change any of its colors. Your palettes are kept in a library and can be used on as many pages as you like.
- **The whole page.** The header, the footer and every block, pattern and template part on the page follow the palette, wherever they use the theme’s colors.
- **A palette for dark mode, too.** Give a page a second palette for the opposite mode, and visitors see whichever matches their device’s light or dark setting.
- **Light and fast.** No script on the front end. On Twenty Twenty-Five, a page with a palette gets under 100 bytes more (a theme-color tag and one line of CSS) and takes about 1.5 ms and two small database queries more to build on the server. Pages without a palette get no extra markup, CSS or database queries.
- **Works with page caches.** The colors are part of the page, so a cached page shows them. When you change a palette, Colorplate asks common caching plugins and hosts to clear their caches.

It works with block themes. Colorplate offers the theme’s color variations (under Styles › Colors in the Site Editor) and the colors of its full style variations. Once you’ve changed your site’s colors under Styles, the colors the theme came with are offered too, as Theme default. Child themes work too, and so do variations you save with the Create Block Theme plugin. Classic themes don’t have palettes in this form: Colorplate does nothing while one is active, and says so on the Plugins screen.

## The panel

**Color palette** is in the settings of a page or post, in the post editor and when a page is edited in the Site Editor.

<p>
	<img src=".wordpress-org/screenshot-1.png" width="49%" alt="The Color palette panel in the editor, with a palette picked for the page">
	<img src=".wordpress-org/screenshot-2.png" width="49%" alt="The palette menu: the theme’s palettes under Light and Dark, your own palettes, and New palette">
</p>

- **Palette** lists Default (the site’s colors), then the theme’s palettes, light and dark ones in separate groups, then Your palettes. The menu ends with Edit palette or Edit a copy for the chosen palette, and New palette.
- **Add a dark mode palette** (or a light mode one, when the page’s palette is dark) shows a second picker. With two palettes set, the pickers are labeled Dark mode palette and Light mode palette, and **Show in the editor** chooses which of the two the editor shows. That choice isn’t saved.
- Picking a palette is an edit to the page: it’s saved with the page, shown in previews, kept in revisions, and undo works.

Anyone who can edit a page can pick its palette. Making and changing palettes is for users who can edit the site’s styles (`edit_theme_options`, administrators by default), since one palette can be used on many pages. Other users see the palettes and none of the editing controls.

## Your palettes

The palette dialog opens from New palette, Edit palette or Edit a copy in the picker’s menu.

![The palette dialog, with each of the site’s colors next to the color that replaces it](.wordpress-org/screenshot-3.png)

- **New palette** starts from your site’s current colors, or as a copy of any palette you already have, the theme’s or your own. A copy of a theme palette keeps that palette’s own styles, such as gradient buttons, and changes its colors.
- **Colors** lists every color in your site’s palette, in the same order as under Styles › Colors, including colors you’ve added there. Each shows the color it replaces and opens a color picker, and the page in the editor shows each change as you make it. **Reset colors**, in the menu beside Colors, puts them back.
- A contrast warning lists what would be hard to read, going by what your theme’s styles use: text and links on the background, headings, and button text on the button background.
- A palette made from your site’s colors changes palette colors only. Colors set to fixed values under Styles stay the same, and the dialog lists them so you can change them to palette colors.
- **Duplicate** and **Delete** are in the palette’s options menu. Before a palette is deleted, a confirmation shows how many pages use it. The pages that used it go back to the site’s colors.
- Beside Save, the dialog says how many pages use the palette, since saving a change updates every one of those pages at once. The dialog saves by itself, apart from the page.
- A palette made in the dialog becomes the palette of the picker the dialog was opened from. That’s an edit to the page, so save the page to keep it.

Each theme keeps its own palettes, and each page keeps a choice for each theme, so switching themes and back doesn’t lose anything.

## The dark mode palette

A page’s second palette is shown to visitors whose device is set to dark mode, or light mode when the page’s first palette is the dark one. Light and dark are worked out from the palettes’ background colors.

![A page with a light and a dark mode palette, as visitors see it with their device in light and in dark mode](.wordpress-org/screenshot-5.png)

The switch is done with CSS alone. On the server, WordPress builds all of the page’s styles once with each palette, and Colorplate keeps only the rules that differ, printed under `@media (prefers-color-scheme: dark)` (or `light`) at the end of WordPress’s own global styles. That’s usually a few hundred bytes, when the two palettes differ only in their main colors. Between palettes that also color buttons, links and other blocks differently, as in some of WordPress’s default themes, it can reach about 15 KB before compression. The result is cached for a week, so it’s built once a week for each pair. The browser’s `color-scheme` and the theme-color tags follow the same condition.

If the styles can’t be read reliably, for example because a theme or block prints broken CSS, the second palette isn’t printed at all, and the page shows its first palette in both modes.

### Works with Lamplighter

[Lamplighter](https://github.com/andersnoren/lamplighter), by the same author, adds a toggle that lets visitors switch a site between light and dark. With both active:

- **A page with two palettes:** Lamplighter’s toggle switches between the page’s own pair. The visitor’s stored choice still applies across the site.
- **A page with one palette:** the page keeps it. The toggle isn’t shown on that page, and Lamplighter prints nothing there.
- **A page with only the second palette:** the page has the site’s colors and the toggle switches to the page’s own second palette.
- Lamplighter’s own custom palette can be chosen for a page, and is edited in Lamplighter.

Everything goes through Lamplighter’s existing hooks. Neither plugin needs the other.

## For developers

### Post types

Every post type that has its own page on the site and uses the block editor gets the panel. The `colorplate_post_types` filter changes the list:

```php
add_filter( 'colorplate_post_types', function ( $types ) {
	return array_diff( $types, array( 'post' ) );
} );
```

### Who can pick

`colorplate_can_pick` decides who can pick a page’s palette. By default, anyone who can edit the page. Users it refuses don’t get the panel, and the REST API refuses their changes to it.

```php
add_filter( 'colorplate_can_pick', function ( $can, $post_id ) {
	return $can && current_user_can( 'publish_pages' );
}, 10, 2 );
```

### The palettes of a view

`colorplate_choice` filters the palettes of the view being shown, on every page of the front end. `$choice` has `palette` and `second`, each a palette id or `''` for the site’s colors. Ids are `theme:<slug>` for the theme’s palettes (the slug of the variation’s title, such as `theme:evening`), `custom:<id>` for yours, and `lamplighter:own` for Lamplighter’s custom palette. `$post_id` is the page or post shown, the posts page on the blog, or 0 elsewhere.

```php
add_filter( 'colorplate_choice', function ( $choice, $post_id ) {
	if ( ! $choice['palette'] && $post_id && has_category( 'night', $post_id ) ) {
		$choice['palette'] = 'theme:evening';
	}
	return $choice;
}, 10, 2 );
```

A palette that doesn’t exist in the active theme is ignored.

### When the dark mode palette applies

For a site with a dark mode of its own, `colorplate_condition` sets when the second palette applies: another media query (starting with `@media`), or a selector for the root element, such as `:root[data-theme="dark"]` or `html.dark`. A selector starting with `body` is taken as one for the body element. `$scheme` is `dark` or `light`, the mode the second palette is for.

```php
add_filter( 'colorplate_condition', function ( $condition, $scheme ) {
	return ':root[data-theme="' . $scheme . '"]';
}, 10, 2 );
```

A selector is wrapped in `:where()`, so the rules weigh what they weigh in WordPress’s own stylesheet. The theme-color tag can’t follow a selector, so with one, only the first palette’s is printed. With Lamplighter active, Lamplighter takes over and this filter isn’t used.

### Caching

When a palette is changed or deleted, Colorplate calls the cache-clearing function of each of these caching plugins and hosts that is active: WP Super Cache, W3 Total Cache, WP Rocket, LiteSpeed Cache, WP Fastest Cache, WP-Optimize, Autoptimize, Cache Enabler, Breeze, Hummingbird, SpeedyCache, Jetpack Boost, Nginx Helper, SiteGround, WP Engine, Kinsta, GoDaddy, Bluehost, Pantheon and WordPress.com. Tested with WP Super Cache; the others weren’t tested. If a page still shows its old colors, clear the cache by hand.

Hosts and other caches can clear theirs on the `colorplate_clear_caches` action:

```php
add_action( 'colorplate_clear_caches', function () {
	my_host_purge_page_cache();
} );
```

### How the palette is applied

On a page with a palette, the palette becomes the request’s global styles through the `wp_theme_json_data_user` filter, and WordPress builds every stylesheet itself. For one of the theme’s palettes, or a copy of one, the site’s own color settings are set aside and the palette’s are used, as the Site Editor does when a palette is picked; colors added to the palette under Styles are kept, since content may use them. A palette made from the site’s colors changes only the palette’s colors. Nothing about the site’s styles is saved or changed.

WordPress keeps the styles of single blocks in one transient, `wp_styles_for_blocks`. On a palette page Colorplate answers it from a copy of its own for that palette, so pages with and without a palette don’t rewrite each other’s copy. If the transient isn’t in the shape Colorplate expects, Colorplate steps aside and lets WordPress write.

## What it stores

- **For each page or post with a palette:** post meta `_colorplate`, with the choice for each theme as JSON text. Revisions and autosaves get their own copy.
- **Your palettes:** the option `colorplate_palettes`, keyed by theme, not autoloaded.
- **Cached copies:** the theme’s palettes in the transient `colorplate_palettes` for a day (rebuilt when the theme, its version or WordPress changes, and skipped when `WP_DEVELOPMENT_MODE` is `theme` or `all`), and the block styles and dark mode styles for each palette and pair in transients starting with `colorplate_` for a week.

Deactivating keeps everything. Deleting the plugin removes the post meta, the option and the transients. Nothing is kept in the visitor’s browser, no cookies are set and nothing is sent anywhere.

## Known limits

- **The Site Editor on WordPress 6.6 to 6.9** doesn’t preview a page’s palette. The post editor and the site itself show it.
- **The editor’s preview on WordPress 7.2** puts the palette’s styles after the site’s, so a color the site has set under Styles on something the theme itself doesn’t color still shows in the editor, though not on the site.
- **Object caches that keep what WordPress asks them not to keep** (the `theme_json` group): Colorplate deletes the cached stylesheets before and after a palette page, but a request that reads between the two would get the palette’s stylesheet. Caches that follow WordPress have no such window.

## FAQ

### Is the palette saved with the page?

Yes. It’s part of the page’s edits, so previews show the palette before you publish, revisions keep it, and undo works.

### Do form controls and scrollbars follow the palette?

Yes. The browser is told when a palette is dark, so its own form controls and scrollbars match, and the browser’s theme color follows the page.

## Requirements

- WordPress 6.6 or later
- PHP 7.4 or later
- A block theme

## Installation

Install Colorplate from the [WordPress.org plugin directory](https://wordpress.org/plugins/colorplate/), or from your own site: go to Plugins › Add Plugin, search for “Colorplate”, then install and activate it.

Then open a page in the editor, open Color palette in its settings, and pick a palette.

### From source

The built files are part of the repository, so a clone works as it is. The release on WordPress.org has only the built plugin; the source in `src/`, the build tools and the tests are here. Clone it into `wp-content/plugins/` and activate the plugin:

```sh
git clone https://github.com/andersnoren/colorplate.git
```

## Development

Install the tools once:

```sh
npm install
```

| Command | What it does |
| --- | --- |
| `npm run build` | Builds the editor script and styles from `src/` into `build/` |
| `npm start` | Rebuilds them on every change |
| `npm run lint:js` | Checks the JavaScript |
| `npm run lint:style` | Checks the styles |
| `php tests/pair-test.php` | Tests the CSS reader behind the dark mode palette, with sound and broken stylesheets |
| `php tests/palettes-test.php` | Tests that a theme palette listed twice, with its keys in another order, counts as one |
| `phpcs` | Checks the PHP against the rules in `phpcs.xml.dist` |

The PHP follows the WordPress coding standards (WordPress-Extra and PHPCompatibilityWP), as set up in `phpcs.xml.dist`. `phpcs` needs [PHP_CodeSniffer](https://github.com/PHPCSStandards/PHP_CodeSniffer) with the [WordPress Coding Standards](https://github.com/WordPress/WordPress-Coding-Standards) and [PHPCompatibilityWP](https://github.com/PHPCompatibility/PHPCompatibilityWP) installed, and is run from the plugin’s folder.

The code is organized like this:

- `colorplate.php` is the main plugin file.
- `inc/palettes.php` reads the theme’s palettes and resolves a palette id to its colors.
- `inc/colors.php` holds the color math: reading color values and luminance.
- `inc/pages.php` registers the page’s setting: the post meta, the REST field, the post types and who can pick.
- `inc/resolve.php` decides the palettes of the view being shown.
- `inc/output.php` applies the palette to the request’s global styles, and prints `color-scheme` and the theme-color tags.
- `inc/pair.php` builds the dark mode palette’s styles, and holds the CSS reader.
- `inc/library.php` stores your palettes, counts the pages that use them, clears page caches and registers their REST routes.
- `inc/lamplighter.php` pairs a page’s palettes with Lamplighter.
- `inc/editor.php` gives the editor the palettes and their previews, and shows the notice for classic themes.
- `src/` holds the editor’s source: the panel in `src/panel.js`, the palette dialog in `src/library.js`, its color rows in `src/colors.js`, the color math in `src/color.js`, and the canvas preview in `src/preview.js`. `build/` holds the built files.
- `tests/pair-test.php` tests the CSS reader on the command line, outside of WordPress.
- `tests/palettes-test.php` tests the duplicate check for the theme’s palettes, the same way.
- Two blueprints set up the WordPress Playground demo, a site on the Ipsum theme with pages in several of its palettes. `.wordpress-org/blueprints/blueprint.json`, for the Live Preview button on WordPress.org, installs Colorplate from the plugin directory; `blueprints/blueprint-github.json`, for the badge above, installs it from this repository. Change the demo content in both.

## Support

- **Questions and help with your site** go in the [Colorplate support forum](https://wordpress.org/support/plugin/colorplate/) on WordPress.org.
- **Bugs and feature requests** go in [GitHub Issues](https://github.com/andersnoren/colorplate/issues). Include the theme and the palettes on the page, and the steps that show the problem.

## License

Colorplate is free software, released under the [GNU General Public License, version 2 or later](https://www.gnu.org/licenses/gpl-2.0.html).
