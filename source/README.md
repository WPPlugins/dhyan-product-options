# Dhyan Product Options: JavaScript and CSS source

The files in `../assets/` (`admin-app.js`, `frontend.js`, `admin.css`,
`style-frontend.css` and their RTL copies) are built from the sources in this
folder. They are licensed under the GPL, version 2 or later, like the rest of
the plugin (see `../LICENSE`).

- `src/admin/` is the admin app (React, via `@wordpress/element`), styled with Tailwind (`src/admin/tailwind.css`).
- `src/frontend/` is the storefront script, and `src/frontend/style.css` is the storefront stylesheet.
- `src/static/` holds static files copied into `assets/` unchanged.

## Rebuild

You need Node.js 20 or later.

```bash
cd source
npm install
npm run build          # admin-app.js, frontend.js, admin.css (+ RTL), *.asset.php
npm run build:styles   # style-frontend.css and style-frontend-rtl.css
```

The build writes to `source/assets/`. Copy its contents over `../assets/` to use
your build in the plugin.
