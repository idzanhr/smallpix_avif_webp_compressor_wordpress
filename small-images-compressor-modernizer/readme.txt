=== Small Images Compressor and Modernizer ===
Tags: image optimization, compress images, webp, avif, convert webp
Requires at least: 6.0
Tested up to: 7.3
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv3 or later
License URI: https://www.gnu.org/licenses/gpl-3.0.html

Free, local image compression plus WebP and AVIF. No API key, no account, no credits, no subscription.

== Description ==

Everything runs on your own server with PHP's Imagick or GD extension. Nothing is uploaded anywhere.

* Lossy JPEG compression (adjustable quality, progressive, metadata stripped, colour profile kept)
* Lossless PNG optimization, optional lossy PNG (256-colour palette)
* WebP and AVIF versions of every image and every thumbnail size
* Results are only kept when they are smaller than the original
* Automatic optimization of new uploads (in the background via WP-Cron, or immediately)
* Bulk optimization of the existing Media Library with progress, pause and retry
* Backups of originals with one-click restore per image or for the whole library
* Delivery via `<picture>` tags (any host) or server rewrite rules (Apache/LiteSpeed automatic, Nginx snippet provided)
* Resize big uploads (sets WordPress' big image threshold)
* Media Library column and attachment details panel
* WP-CLI: `wp sicm optimize --all`, `wp sicm restore --all`, `wp sicm stats`, `wp sicm env`
* Compatible with WordPress 7.1+ client-side media processing
* Tiny: ~10 PHP/JS/CSS files, no frameworks, nothing loaded on the front end except an output filter in `<picture>` mode

= AVIF requirements =
AVIF needs either PHP 8.1+ with GD compiled with AVIF support, or Imagick built with libheif/libavif. Check **Media → Image Modernizer → Server & delivery**.

== Frequently Asked Questions ==

= Where are files stored? =
Next to the originals: `photo.jpg.webp`, `photo.jpg.avif`. Backups go to `wp-content/uploads/sicm-backups/`.

= How do I undo everything? =
Media → Image Modernizer → Bulk optimize → Restore everything (or `wp sicm restore --all`).

== Credits ==

Author: Marko Idžan – https://idzan.hr
Contributor: Claude (Anthropic) – AI coding assistant

== License ==

Small Images Compressor and Modernizer is free software released under the GNU General Public License v3.0 or later (GPL-3.0-or-later). The full text is in the LICENSE file shipped with the plugin and at https://www.gnu.org/licenses/gpl-3.0.html.

It is an independent, from-scratch implementation and contains no code from other image optimization plugins.

== Changelog ==

= 1.0.0 =
* First release.
