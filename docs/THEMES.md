# Storefront themes

Merchants choose a theme and set its colors, homepage banner and footer on the admin
**Theme** page, and their logo and tab icon under **Settings**. That covers most stores.
This guide is for developers who want to go further with a theme of their own.

## Built-in themes

| Theme | Look |
| --- | --- |
| Classic | Clean and simple, sans-serif, soft corners. The default. |
| Boutique | Serif headings, a cream background, square corners, a centered header. |
| Bold | Big type, rounded shapes, and a homepage banner in the accent color. |

Each is a set of `--store-*` token values (in `lib/pouch/themes.php`) plus a class on
`<body>`: `theme-classic`, `theme-boutique` or `theme-bold`. Storefront styles in
`public/assets/css/store.css` use only `--store-*` tokens; never the admin's `--pouch-*` ones.

## Colors

Every theme lets merchants choose three colors on the Theme page, with a live preview:
**accent** (buttons, links, highlights), **background** and **text**, once for light mode and
once for dark. Each theme keeps its own colors, so switching themes doesn't carry one theme's
palette over to another, and **Reset to … colors** goes back to the theme's defaults.

The **color mode** says which palette shoppers see: light, dark, or whatever their device is
set to (`prefers-color-scheme`). Merchants can also show a light/dark switch in the store
header; a shopper's choice is kept in their browser and set as `data-color-mode="light"` or
`"dark"` on `<html>` before the page is drawn. Pouch writes the palettes as CSS for each case,
so a theme's CSS only needs the tokens below. A **logo for dark mode** (under Settings) is
shown in place of the logo wherever the dark palette is: the header has both, as
`.store-logo-light` and `.store-logo-dark`. A theme that replaces `layouts/_store_header.php`
should keep those classes and the switch (`data-color-mode-switch`).

Pouch refuses colors that would be hard to read: text and the accent need a contrast of at
least 4.5:1 with the background. The rest of the palette is worked out from the three:

| Token | What it is |
| --- | --- |
| `--store-accent`, `--store-background`, `--store-text` | The chosen colors. |
| `--store-accent-contrast` | Text on the accent: white or near-black, whichever reads better. |
| `--store-accent-hover` | Buttons on hover. |
| `--store-muted`, `--store-surface`, `--store-border` | Softer text, panels and lines. A theme's own values are kept while its background and text are unchanged; otherwise they're blended from the background and text. |
| `--store-control-border` | Borders of form fields (at least 3:1 with the background). |
| `--store-danger` | Error messages: a lighter red on dark backgrounds. |
| `--store-color-scheme` | `light` or `dark`, so the browser draws matching form controls. |

Use these tokens rather than fixed colors in a theme's CSS, so it works with any palette.

## Developer themes

A developer theme is a folder in `themes/`:

```
themes/
  my-shop/
    theme.json        required
    theme.css         optional: loaded after Pouch's storefront styles
    views/            optional: files here replace Pouch's storefront views
      layouts/_store_header.php
      products/_card.php
```

- The folder name is the theme's id: lowercase letters, numbers and dashes, and not
  `classic`, `boutique` or `bold`.
- `theme.json` needs a `name`. `description` is shown on the Theme page, and `base`
  (`classic`, `boutique` or `bold`) says which built-in theme's tokens and body class to
  start from. The body also gets `theme-<your id>`.
- `colors` (optional) sets the theme's default colors and can add colors of its own:

  ```json
  "colors": {
    "background": "#F4ECE4",
    "accent": "#7A3E2B",
    "sale": { "label": "Sale badge", "default": "#B42318", "hint": "Sale prices and badges." }
  }
  ```

  `accent`, `background` and `text` take a hex color. Any other name (lowercase letters,
  numbers and dashes, up to six of them) adds a color the merchant can change, with a
  `label`, a `default` and an optional `hint`; your CSS uses it as `--store-color-<name>`
  (here `--store-color-sale`). Added colors need a contrast of at least 3:1 with the background.
- `dark_colors` (optional) sets the defaults for dark mode the same way, as hex colors for
  `accent`, `background`, `text` and any colors the theme added. Anything not set comes from
  the base theme's dark colors (or, for added colors, their light default).
- `"lock_colors": true` keeps the theme's own colors: the Theme page doesn't offer to change them.
- Once the folder is there, the theme appears on the Theme page. Choosing it there makes
  it live. If the folder is removed later, the store falls back to Classic.

Copy `docs/theme-example/` into `themes/` to start from a working example.

### Overriding views

Any storefront view can be replaced by a file at the same path under your theme's
`views/` folder: for example `views/products/show.php` for the product page, or
`views/cart/_summary.php` for the order summary. Pouch looks in the theme first and falls
back to its own file, so a theme only needs the files it changes.

The storefront layout is split so you can replace part of it:

| File | What it is |
| --- | --- |
| `layouts/store.php` | The whole page. If your theme has one, Pouch uses it instead of its own. |
| `layouts/_store_head.php` | Everything inside `<head>`: title, sharing tags, styles, scripts. |
| `layouts/_store_header.php` | Store name or logo, navigation, search, account and cart. |
| `layouts/_store_footer.php` | Footer text, copyright, contact email. |

In theme views:

- Include partials with `storePartial('cart/_summary')`, not `includePartial()`, so your
  theme's copies are used. A theme's own `layouts/store.php` should call
  `storePartial('layouts/_store_head')` in its `<head>`, and `storeView()` where the page
  goes.
- Escape everything you print with `h()`, as Pouch's views do.
- Keep form field names, `csrfField()` and the `id`s and `data-*` attributes that
  `public/assets/js/scripts.js` uses (checkout, product options). Start from a copy of
  Pouch's file and change it.

Theme files are PHP that runs on your server: install themes only from people you trust.
Emails and the admin aren't themed.

### Upgrading

Built-in themes and theme settings carry across upgrades. Overridden views are copies, so
when Pouch changes a view you've overridden, your copy doesn't get the change: check the
CHANGELOG for storefront view changes, and compare your copies with Pouch's after
upgrading.
