# Small Images Compressor and Modernizer

A free, lightweight WordPress plugin that compresses images and generates **WebP** and **AVIF** versions **locally** (Imagick or GD) — no API key, no account, no monthly subscription.

The plugin lives in [`small-images-compressor-modernizer/`](small-images-compressor-modernizer/). See its [`readme.txt`](small-images-compressor-modernizer/readme.txt) for the feature list.

## Install

```bash
./build.sh
```

Upload `dist/small-images-compressor-modernizer.zip` in **WP Admin → Plugins → Add New → Upload Plugin**, activate, then open **Media → Image Modernizer**.

## Requirements

- WordPress 6.0+ (tested against 7.3 nightly), PHP 7.4+
- Imagick or GD. WebP works on nearly every host; AVIF needs GD with AVIF (PHP 8.1+) or Imagick with libheif.
