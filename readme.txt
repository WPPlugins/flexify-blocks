=== Flexify Blocks & Addons for Gutenberg ===
Contributors: wpflexify
Tags: block editor, blocks, gutenberg blocks, dynamic content, wordpress blocks
Requires at least: 6.3
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.2.6
License: GPLv3
License URI: https://opensource.org/licenses/GPL-3.0

Build responsive layouts and show dynamic post content with container, text, heading, image, button, icon, and Offcanvas blocks.

== Description ==

Flexify Blocks adds blocks to the WordPress Block Editor for arranging page content, styling layouts, displaying dynamic post and author information, and querying posts.

Use Advanced Query Loop to build custom, inherited, or hand-picked post queries. Filter results by post type, taxonomy, author, date, metadata, and related terms. Design repeated query items with responsive layouts, then add page numbers, Previous/Next links, Load More, or Infinite Scroll pagination.

Use Marquee to create an animated strip of native blocks. Add Marquee Items, adjust speed and spacing, and offer visitors a playback control.

Choose Advanced Slider or Advanced Carousel from the block inserter. Advanced Carousel starts with three visible slides on desktop, two on tablet, and one on mobile. Both use Slider Items in a Slider Wrapper and support navigation arrows, dots, a counter, a progress bar, and a scrollbar. Use Interactive Preview to test playback in the editor.

Use the Container block to organize core WordPress blocks and Flexify Blocks in nested layouts. Add Text, Heading, Image, Button, and Icon blocks for common page content. The Icons block groups Icon blocks together.

Use the Offcanvas block to add a drawer panel on the left, right, top, or bottom. Set a responsive offset, choose an icon or text trigger, and configure the overlay and page scrolling. The close button also has responsive size and position controls.

Use Contact Form 7 Styler or Fluent Forms Styler to add an existing form and style its fields, submit button, and validation messages in the editor. Each styler requires its corresponding form plugin to be active.

Adjust layout and appearance from the block settings. Depending on the block, controls include responsive widths and spacing, alignment, typography, backgrounds, hover styles, overlays, borders, shadows, and visibility by device. An optional Custom CSS panel is available for users who want to write CSS.

Selected blocks can display dynamic values from the current post, including its title, excerpt, category or tag, date, time, author information, and featured image details. The Image block can also use the current post's featured image or the author's profile image. Dynamic links can use the current post or author URL.

Insert Flexify Blocks from the Block Editor inserter and configure each block in its settings sidebar.

== Features ==

* Marquee: Build a looping strip of native blocks with adjustable speed, spacing, and playback controls.
* Advanced Slider: Build a slider with custom slides, navigation, and an interactive editor preview.
* Advanced Carousel: Display several slides side by side and adjust how many are visible at each screen size.
* Advanced Query Loop: Query posts with custom, inherited, or hand-picked sources; filter results and display them with responsive layouts and pagination options.
* Query layouts: Design repeated query items as a grid, auto layout, list, or masonry layout. Use Previous/Next, page numbers, Load More, or Infinite Scroll pagination.
* Container layouts: Add nested content, use column layout presets, and adjust width, direction, wrapping, alignment, and gaps. Add a tilt, triangle, curve, wave, or arrow shape divider.
* Text and headings: Add text or headings, choose the HTML tag, style typography, and optionally link the content.
* Local fonts: Use fonts from the WordPress Font Library in Flexify typography controls.
* Images: Choose an image size, add a caption or link, and use a featured image or author profile image dynamically.
* Buttons: Set button text, link behavior, and icon placement. Button text and links can use supported dynamic values.
* Icons: Group Icon blocks in an Icons block. Choose a Font Awesome icon or upload or paste an SVG; adjust icon styling and add a link.
* Offcanvas: Add a drawer panel on the left, right, top, or bottom. Set responsive offsets, configure the overlay and page scroll behavior, and style the close button.
* Form stylers: Style existing Contact Form 7 and Fluent Forms forms and preview their success and error states in the editor.
* Responsive controls: Configure supported layout, spacing, and typography settings for desktop, tablet, and mobile. Hide a block on selected device sizes.
* Styling controls: Use color, gradient, or image backgrounds, hover backgrounds, overlays, borders, border radius, and shadows. Add a CSS ID or class, or enter optional custom CSS.
* Dynamic content: Use supported current-post and author values in Text, Heading, Button, and Image blocks. Dynamic text supports before, after, and fallback text.
* Block settings: Enable or disable the completed Flexify Blocks block types from the plugin settings page.
* Breakpoints Manager: Add custom responsive previews and configure breakpoint widths from the Editor Toolkit settings. This module can be switched on or off in Flexify Blocks settings.

== Installation ==

1. In your WordPress dashboard, go to Plugins > Add New Plugin and search for Flexify Blocks. Select Install Now, then Activate.
2. Create or edit a page or post using the WordPress Block Editor.
3. Select the inserter (+), search for a block such as Marquee, Advanced Slider, Advanced Carousel, Advanced Query Loop, Container, Text, Heading, Image, Button, Icons, or Offcanvas, and insert it.
4. To add an individual Icon block, first insert the Icons block, then add an Icon inside it. To create columns, insert a Container and choose a layout preset or add blocks inside it.
5. Select a block and adjust its content and appearance in the settings sidebar.
6. To use custom responsive previews, open Flexify Blocks > Settings > Editor Toolkit and enable Breakpoints Manager.
7. Preview the page at desktop, tablet, and mobile sizes, then publish or update it.

== Credits ==

- [Font Awesome](https://github.com/FortAwesome/Font-Awesome) – Used under MIT and SIL OFL licenses.

== Frequently Asked Questions ==

= Do I need to know how to code? =
You can create layouts and adjust the available styles using the Block Editor controls. The Custom CSS panel is optional and is intended for users who want to write CSS.

= Where do I find Flexify Blocks? =
Open the Block Editor inserter (+) and search for the block name, or browse the Flexify Blocks category.

= Does Flexify Blocks work with the WordPress Block Editor? =
Yes. Flexify Blocks adds blocks to the standard WordPress Block Editor. The final appearance can vary with your theme's styles, so preview the page with your active theme before publishing.

= Can I adjust blocks for mobile and tablet? =
Supported layout, spacing, and typography controls include desktop, tablet, and mobile values. You can also hide a block on selected device sizes.

= Who can edit Custom CSS? =
Go to Flexify Blocks > Settings > Editor Toolkit > Custom CSS access. The default setting, **WordPress CSS permissions**, requires the `edit_css` capability. Choose **Administrators only** to also require `manage_options`. Reload any open editors after changing this setting. Existing styles stay active, and users without Custom CSS access can still use the regular styling controls.

= What dynamic content can I display? =
Selected blocks can display values from the current post, such as its title, excerpt, category or tag, date, time, author information, and featured image details. Dynamic images can use the current post's featured image or the author's profile image. Selecting a different post as the source is not available in this release.

= Can I use an Icon block by itself? =
The Icon block is designed to be inserted inside the Icons block. Insert Icons first, then add one or more Icon blocks inside it.

= Does Flexify Blocks require another plugin? =
Most blocks work with Flexify Blocks alone. Contact Form 7 Styler requires Contact Form 7, and Fluent Forms Styler requires Fluent Forms. Create a form in the corresponding plugin, then select it in the block settings.

= How do I enable custom breakpoints? =
Open Flexify Blocks > Settings > Editor Toolkit and turn on Breakpoints Manager. Reload the Block Editor to see its responsive preview controls.

= How do I use a locally hosted font in Flexify Blocks? =
Go to Flexify Blocks > Settings > Performance. Under Load Google Fonts Locally, turn on Use WordPress fonts and select Open Font Library. Upload a font file or install a Google Font, then activate it. Reload the Block Editor and choose the font marked Local in the block's Typography control. To switch an existing block to the local copy, select that option for the block.

The WordPress Font Library is available from WordPress 6.5 with a block theme and from WordPress 7.0 with a classic theme.

= Do you provide support? =
Yes, we provide support through WordPress.org forums for free version users.


== Changelog ==

= 1.2.6 =
* New - Add Contact Form 7 Styler and Fluent Forms Styler blocks for styling existing forms in the block editor.

= 1.2.5 =
* Security - Only users with permission to edit CSS can add or change custom CSS in blocks and improve Security checks.
* Security - Require permission to list users before adding or changing dynamic author email and custom author fields in Text, Heading and Button blocks.
* Security - Check post access in Advanced Query Loop previews and limit custom field suggestions to permitted post types and visible field names.
* Fix - Support media query ranges such as `(width <= 767px)` in Custom CSS.
* Improve - Load the dashboard fonts from the plugin's own files.

= 1.2.4 =
* New - Add Marquee and Marquee Item for scrolling content with adjustable speed, spacing, and a pause button.
* New - Add Advanced Slider and its Advanced Carousel variation, with separate inserter entries and eight shared child blocks.

= 1.2.3 =
* New - Use locally hosted WordPress Font Library fonts in Flexify typography controls.
* New - Open the WordPress Font Library from Performance settings to add and activate fonts.

= 1.2.2 =
* Fix - Keep existing masonry cards in place with Load More and Infinite Scroll.
* Fix - Require same-origin links for Advanced Query Loop pagination and prevent hangs caused by output buffering.
* Security - Sanitize SVG uploads and block SVGs on upload paths that cannot sanitize them.
* Security - Filter HTML in new and cached admin changelogs before display.

= 1.2.1 =
* New - Add the Navigation block to build and style responsive menus with submenus and a mobile toggle.

= 1.2.0 =
* New - Add Breakpoints Manager to configure responsive breakpoints and preview them in the block editor.
* New - Set site-wide responsive defaults for the width, column gap, row gap, and padding of Container blocks.

= 1.1.6 =
* Improve - Refine the changelog display in the plugin admin.
* Improve - Organize block styles for easier maintenance.

= 1.1.5 =
* New - Add Offcanvas block with responsive panel offsets, overlay, and page scroll and style controls.

= 1.1.1 =
* Fix - Prevent copied blocks in FSE templates from sharing CSS IDs.
* Improve - Keep automatic block ID updates out of undo history.

= 1.1.0 =
* New - Advanced Query Loop and its Query Template, Query No Results, and pagination blocks.
* Fix - Ensure compatibility with Full Site Editing (FSE) theme templates, template parts, and patterns.

= 1.0.1 =
* Improve icon picker control.

= 1.0.0 =
* Initial release.
* New - Container Block
* New - Text Block
* New - Heading Block
* New - Image Block
* New - Button Block
* New - Icons Group Block
* New - Icon Block
