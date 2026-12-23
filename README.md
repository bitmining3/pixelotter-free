# PixelOtter (free edition)

Media library manager with folders for WordPress. Moving or renaming a folder never changes the URL of a file.

This repository holds the source code of the free plugin published on WordPress.org: https://wordpress.org/plugins/pixelotter/

## Build the interface

The admin interface is written in React (JSX) in `src/manager/index.jsx` and compiled with [esbuild](https://esbuild.github.io/) to `build/manager.js`, which is the file the plugin loads. The compiled file is not minified.

```
npm install
npm run build
```

Everything else (PHP, CSS, translations) is plain source and is used as is.

## About PixelOtter Pro

PixelOtter Pro is a separate paid edition sold on https://unifypixels.com/. Its code is not part of this repository or of the plugin on WordPress.org. The interface source here is generated from the full source with the Pro parts removed, so it contains only what the free plugin does.

## License

GPL-2.0-or-later, see `LICENSE`.
