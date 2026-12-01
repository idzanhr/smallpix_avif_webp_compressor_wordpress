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

## License

Copyright (C) 2026 Marko Idžan (https://idzan.hr), with contributions from Claude (Anthropic).

Licensed under the **GNU General Public License v3.0 or later** (GPL-3.0-or-later), the same license as this repository. See [`LICENSE`](LICENSE) (also shipped inside the plugin zip). You may use, study, modify and redistribute it; modified versions you distribute must stay under GPL-3.0-or-later with source available.
