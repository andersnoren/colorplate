=== Colorplate – Page-Specific Color Palettes for Block Themes ===
Contributors: Anlino
Tags: color palette, colors, block themes, style variations, dark mode
Requires at least: 6.6
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Give any page or post its own color palette, from your block theme’s palettes or ones you make.

== Description ==

One page, its own colors.

A launch page in your product’s colors, an essay that reads better after dark, a landing page that stands apart from the blog: Colorplate lets you give any page or post its own color palette, picked in the editor. The whole page follows, header and footer included, while the rest of the site keeps its colors. A block theme’s palette normally applies to the whole site. To give one page different colors, you’d need custom CSS or a template of its own.

The palettes are your block theme’s own, the same ones you find under Styles › Colors in the Site Editor, so the page looks the way the theme’s designer meant it to in those colors. Only the colors change. Your fonts, spacing and layout stay as they are. If your theme has no palette you like, or none at all, make your own in a few clicks.

A colorplate is a page printed in color and bound in among a book’s black-and-white pages. Colorplate does the same for your site.

= How it works =

* **Your theme’s palettes.** Open the page’s settings in the editor and pick a palette under Color palette. The editor shows the page in its new colors right away.
* **Or your own.** Make a palette from your site’s colors or as a copy of any palette you already have, and change any of its colors. Your palettes are kept in a library and can be used on as many pages as you like.
* **The whole page.** The header, the footer and every block, pattern and template part on the page follow the palette, wherever they use the theme’s colors.
* **A palette for dark mode, too.** Give a page a second palette for the opposite mode, and visitors see whichever matches their device’s light or dark setting.
* **Light and fast.** No script on the front end. On Twenty Twenty-Five, a page with a palette gets under 100 bytes more (a theme-color tag and one line of CSS) and takes about 1.5 ms and two small database queries more to build on the server. Pages without a palette get no extra markup, CSS or database queries.
* **Works with page caches.** The colors are part of the page, so a cached page shows them. When you change a palette, Colorplate asks common caching plugins and hosts to clear their caches.

= Your palettes =

* **New palette** starts from your site’s current colors, or as a copy of any palette you already have, the theme’s or your own.
* Each color shows the color it replaces and opens a color picker, and the page in the editor shows each change as you make it.
* A contrast warning shows when text, links, headings or buttons would be hard to read against their background.
* The dialog tells you how many pages use a palette, since saving a change updates every one of those pages at once.
* You’re asked to confirm before a palette is deleted. The pages that used it go back to the site’s colors.

Anyone who can edit a page can pick its palette. Making and changing palettes is for users who can edit the site’s styles, administrators by default, since one palette can be used on many pages.

= Works with Lamplighter =

[Lamplighter](https://github.com/andersnoren/lamplighter), a free plugin by the maker of Colorplate, adds a toggle that lets visitors switch your site between light and dark mode. With both plugins active, the toggle follows each page’s own palettes. On a page with both a light mode and a dark mode palette, it switches between those two. On a page with a palette of its own and no second one, the page keeps that palette and the toggle is hidden. Neither plugin needs the other.

= Accessible =

The panel and the palette dialog are built from WordPress’s own components. They have names for screen readers, work with a keyboard and follow right-to-left languages.

== Installation ==

1. Install the plugin from Plugins › Add Plugin, or upload it to `/wp-content/plugins/`, and activate it.
2. Open a page or post in the editor, and in its settings open Color palette.
3. Pick one of your theme’s palettes, or choose New palette to make your own.
4. Optionally, choose Add a dark mode palette below it.

== Frequently Asked Questions ==

= Which themes does it work with? =

Block themes. Colorplate offers the theme’s color variations (under Styles › Colors in the Site Editor) and the colors of its full style variations. Once you’ve changed your site’s colors under Styles, the colors the theme came with are offered too, as Theme default. On a theme with a single palette, make your own. Child themes work too, and so do variations you save with the Create Block Theme plugin.

Classic themes don’t have palettes in this form. Colorplate does nothing while one is active, and says so on the Plugins screen.

= Does it apply a style variation’s fonts and spacing too? =

No, only its colors: its palette and the colors its styles give to things like buttons, links and quotes. Its fonts, spacing and other styles are left out. It’s what the Site Editor does when you pick a variation’s colors under Styles › Colors.

= Which pages can have a palette? =

Pages, posts and any other post type that has its own page on the site and uses the block editor. The palette applies to the page’s own view: in the blog, in archives and in search results, a post keeps the site’s colors.

If your posts page is set under Settings › Reading, the palette of that page applies to the blog.

= Is the palette saved with the page? =

Yes. It’s part of the page’s edits, so previews show the palette before you publish, revisions keep it, and undo works.

= Do form controls and scrollbars follow the palette? =

Yes. The browser is told when a palette is dark, so its own form controls and scrollbars match, and the browser’s theme color follows the page.

= Why don’t some colors change? =

Colorplate changes the colors in your theme’s palette. A color set to a fixed value instead of a palette color stays the same, whether it’s set under Styles, in a template or pattern, or as a custom color on a block. Choose a palette color there instead, and it will follow. When you make a palette from your site’s colors, the dialog lists the fixed colors under Styles.

Colors you’ve added to the palette under Styles keep their values on your theme’s palettes, since your content may use them. Your own palettes can change them.

= How does the dark mode palette work? =

The second palette is shown to visitors whose device is set to dark mode, or light mode when the page’s first palette is the dark one. It’s done with CSS alone: Colorplate works out on the server which styles differ between the two palettes and adds only those, so there’s no script and no flash of the wrong colors. That’s usually a few hundred bytes, when the two palettes differ only in their main colors. Between palettes that also color buttons, links and other blocks differently, as in some of WordPress’s default themes, it can reach about 15 KB before compression. Under Show in the editor you choose which of the two the editor shows.

If your site has a dark mode toggle of its own, developers can point the second palette at it with the `colorplate_condition` filter. With Lamplighter, its toggle takes over.

= What does it do to my site’s colors? =

Nothing. The palette applies to the page that has it, and only while it’s shown. Your site’s colors under Styles stay as they are, and every other page keeps them.

= What happens if I switch themes? =

Each page keeps a choice for each theme, and your palettes are kept for each theme too. A page whose palette doesn’t exist in the new theme shows the site’s colors, and switching back brings its palette back.

= Does it work with caching plugins? =

Yes. The colors are part of the page, so every visitor gets the same cached page.

When you change or delete a palette, Colorplate calls the cache-clearing function of each of these caching plugins and hosts that is active: WP Super Cache, W3 Total Cache, WP Rocket, LiteSpeed Cache, WP Fastest Cache, WP-Optimize, Autoptimize, Cache Enabler, Breeze, Hummingbird, SpeedyCache, Jetpack Boost, Nginx Helper, SiteGround, WP Engine, Kinsta, GoDaddy, Bluehost, Pantheon and WordPress.com. It has been tested with WP Super Cache. If you use another cache, or a page still shows its old colors, clear the cache yourself after changing a palette. Hosts can hook into the `colorplate_clear_caches` action to clear theirs.

= Does it work in the Site Editor? =

Yes. The Color palette panel is there when you edit a page in the Site Editor, and the canvas shows the page with its header and footer in the page’s colors.

On WordPress 6.6 to 6.9, the Site Editor doesn’t preview a page’s palette. The post editor and the site itself show it.

= What does the plugin store? =

For each page or post with a palette, its choice, in the page’s own data (and in its revisions). Your palettes, in one setting that isn’t loaded on every page. And copies of what it works out, so it doesn’t do it on every page: your theme’s palettes for a day, and the styles for each palette and pair for a week.

Nothing is kept in the visitor’s browser, no cookies are set and nothing is sent anywhere.

= What happens when I deactivate or delete the plugin? =

When you deactivate it, pages show the site’s colors and everything stays stored, so the palettes come back when you activate it again. When you delete it, the pages’ choices, your palettes and the cached copies are removed.

= Can developers extend it? =

Yes. The `colorplate_post_types` filter changes which post types get the panel, `colorplate_can_pick` decides who can pick a page’s palette, `colorplate_choice` changes the palettes of any view, and `colorplate_condition` sets when the dark mode palette applies. The [README on GitHub](https://github.com/andersnoren/colorplate#for-developers) has code examples.

= Where is the source code? =

On GitHub, at [github.com/andersnoren/colorplate](https://github.com/andersnoren/colorplate). The editor script is built from the files there, and the README explains how to build it.

== Screenshots ==

1. The Color palette panel in the editor, with a palette picked for the page.
2. The palette menu: your theme’s palettes under Light and Dark, your own palettes, and New palette.
3. The palette dialog, with each of your site’s colors next to the color that replaces it.
4. The same page in two of the theme’s palettes, while the rest of the site keeps its colors.
5. A page with a light and a dark mode palette, as visitors see it with their device in light and in dark mode.

== Changelog ==

= 1.0.0 =
* First release.
