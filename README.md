# Small Images Compressor and Modernizer

A free, lightweight WordPress plugin that compresses images and generates **WebP** and **AVIF** versions **locally** with PHP's Imagick or GD. No API key, no account, no credits, no monthly subscription — nothing leaves your server.

Author: **Marko Idžan** – <https://idzan.hr>

The plugin lives in [`small-images-compressor-modernizer/`](small-images-compressor-modernizer/) (~75 KB, 14 files).

## Features

- JPEG compression (adjustable quality, progressive, EXIF stripped, colour profile kept)
- Lossless PNG optimization, optional lossy PNG (256-colour palette)
- WebP + AVIF for the original and every thumbnail size, kept only when smaller
- Automatic optimization of new uploads (background via WP-Cron, or immediately)
- Bulk optimization in the admin, with pause / retry / restore everything
- Backups of originals and one-click restore (per image or whole library)
- Delivery via `<picture>` tags or server rewrite rules (Apache/LiteSpeed automatic, Nginx snippet provided)
- Resize big uploads (WordPress big-image threshold)
- Media Library column + attachment details panel
- WP-CLI commands
- Compatible with WordPress 7.1+ client-side media processing

## Install

```bash
./build.sh
```

Upload `dist/small-images-compressor-modernizer.zip` in **WP Admin → Plugins → Add New → Upload Plugin**, activate, then open **Media → Image Modernizer**.

## ⚠️ Important

### Big sites: use WP-CLI for the existing library

The admin bulk optimizer works, but on large libraries (and anywhere you have SSH, e.g. a VPS) WP-CLI is faster and immune to browser/PHP timeouts:

```bash
wp sicm env              # what this server can encode (Imagick/GD, WebP, AVIF)
wp sicm optimize --all   # optimize everything not yet optimized
wp sicm optimize --all --retry   # also retry images that failed before
wp sicm optimize 12 34 --force   # re-optimize specific IDs (from backup)
wp sicm stats            # library totals and savings
wp sicm restore --all    # undo everything (restore originals, delete WebP/AVIF)
```

It is safe to stop and re-run `optimize --all`; already optimized images are skipped.

### New uploads depend on WP-Cron

With the default "Process in the background" setting, an upload is optimized ~5–30 seconds later, on the next page load that triggers WP-Cron. If your host sets `DISABLE_WP_CRON`, make sure a real cron job runs `wp-cron.php` (or `wp cron event run --due-now`), otherwise uploads stay "Queued…". Turning background processing off optimizes during the upload instead (slower uploads, especially with AVIF).

### AVIF needs server support

AVIF requires PHP 8.1+ GD built with AVIF, or Imagick built with libheif/libavif. Check **Media → Image Modernizer → Server & delivery** or `wp sicm env`. Without it the plugin still produces WebP.

### Disk space

Backups keep a copy of every original in `wp-content/uploads/sicm-backups/`. Together with the `.webp` / `.avif` files (saved next to originals as `photo.jpg.webp`, `photo.jpg.avif`), plan for uploads to grow ~1.5–2× during the first run. Turn backups off only if you have your own backups.

### Delivery and caching

- **`<picture>` mode** (default) works on any host and with any page cache/CDN. Themes with CSS like `figure > img` may need a tweak because images get wrapped in `<picture>`.
- **Rewrite mode** keeps the same image URLs. Apache/LiteSpeed rules are written to `wp-content/uploads/.htaccess`; Nginx needs the snippet from the Server & delivery tab. A CDN in front must respect `Vary: Accept`.
- Add `sicm-skip` to an image's class to leave it untouched.

### Switching from another optimizer (e.g. ShortPixel)

Deactivate the old plugin, activate this one, then run `wp sicm optimize --all` (or the admin bulk optimizer). Images the old plugin already compressed are kept as they are when re-compression wouldn't make them smaller.

### Uninstalling

Uninstall removes settings and per-image records but leaves image files, WebP/AVIF files and backups in place. Run **Restore everything** / `wp sicm restore --all` first if you want your untouched originals back.

## Requirements

- WordPress 6.0+ (tested against the 7.3 nightly), PHP 7.4+
- Imagick or GD

## License

Copyright (C) 2026 Marko Idžan (https://idzan.hr), with contributions from Claude (Anthropic).

Licensed under the **GNU General Public License v3.0 or later** (GPL-3.0-or-later), the same license as this repository. See [`LICENSE`](LICENSE) (also shipped inside the plugin zip). You may use, study, modify and redistribute it; modified versions you distribute must stay under GPL-3.0-or-later with source available.
