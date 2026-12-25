=== PixelOtter – Media Folders ===
Contributors: unifypixels
Tags: media, media library, folders, organize, attachments
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.30.20
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Media library manager with folders. Stable URLs, big libraries, its own interface.

== Description ==

PixelOtter organizes the WordPress media library in folders. Moving or renaming a folder never changes the URL of a file, so nothing breaks on your site.

* Folders and sub-folders, with the number of media and the weight of each folder.
* Drag and drop media and folders, reorder folders, "Move to…" with folder creation, undo of a move.
* First tidy-up on activation: arrange existing media by type in one step.
* Folders also in the "Choose media" window, with uploads into the open folder.
* Made for big libraries (tens of thousands of files): fast uploads, thumbnails created in the background, estimated time left, automatic retry and real error messages.
* Optimize images when you upload them: keep the format or convert to WebP or AVIF, choose the quality and the largest side, with a before/after preview. Original size is respected.
* Search, filter by type, filter images without alternative text, large view with editable fields and keyboard shortcuts.
* Bulk delete with confirmation and progress.
* Interface in English, French, Spanish, German, Brazilian Portuguese, Italian, Dutch and Japanese, chosen by each user.
* Works with the block editor, Elementor and other builders that use the WordPress media library.

PixelOtter does not contact any server, does not track anything and has no ads.

= PixelOtter Pro =

An optional paid edition, sold separately by UNIFYPIXELS, adds tools such as duplicate detection and merging, unused media, bulk alternative text, optimizing or converting images already in the library, and folder download links. It is a separate plugin: nothing in this free plugin is locked or limited, and it never asks you to buy anything.

== Installation ==

1. Upload the plugin or install it from Plugins > Add New.
2. Activate it.
3. Open PixelOtter in the admin menu (or Media > PixelOtter).

== Frequently Asked Questions ==

= Does moving a file to a folder change its URL? =

No. Folders are only an organization layer. The files stay where WordPress put them and every address stays the same.

= Who can use it? =

Users who can upload files can use PixelOtter. Creating, renaming and deleting folders and moving a selection need the Editor role (filter `pixelpup_manage_capability`).

= What happens when I delete the plugin? =

Folders and their organization are removed only if you tick the option on the Settings page (PixelOtter > Settings). Your media are never deleted.

= Where is the source code of the JavaScript? =

The interface is built from a readable, unminified bundle (`build/manager.js`) compiled from React with esbuild. The source and build instructions are in the public repository: https://github.com/bitmining3/pixelotter-free

== Screenshots ==

1. Organize your media library into color-coded folders and sub-folders.
2. Select several files and move or delete them in one go.
3. Move files to any folder from a simple dialog.
4. Optimize images before uploading, with a live before/after preview.
5. Browse your files in a large viewer without leaving the folder.

== Changelog ==

= 0.30.20 =
* If the free and the Pro edition are both active, the second one no longer crashes the site: it stays out of the way and shows a notice.

= 0.30.19 =
* Moving media, undoing a move and bulk moves check the right to edit each media. Media attached to posts the user cannot read are no longer counted or returned by the side routes.

= 0.30.18 =
* Readme links to the renamed source repository.

= 0.30.17 =
* New otter icon in the admin menu.

= 0.30.16 =
* Redrawn otter icon in the admin menu.

= 0.30.15 =
* New otter icon in the admin menu.

= 0.30.14 =
* New name: PixelOtter – Media Folders, as asked by the plugin review team. Same plugin, same features.

= 0.30.13 =
* Changes after the first review: the menu icon style is added with wp_add_inline_style(), the library-wide scan needs the management capability, the media list leaves out files attached to posts the user cannot read, and long file names are shortened only for uploads.

= 0.30.12 =
* First release on WordPress.org.
