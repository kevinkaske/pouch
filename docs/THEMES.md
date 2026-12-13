# Storefront themes

Merchants choose a theme and set its colors, homepage banner and footer on the admin
**Theme** page, and their logo and tab icon under **Settings**. That covers most stores. This guide is for developers who want to
go further with a theme of their own.

## Built-in themes

| Theme | Look |
| --- | --- |
| Classic | Clean and simple, sans-serif, soft corners. The default. |
| Boutique | Serif headings, a cream background, square corners, a centered header. |
| Bold | Big type, rounded shapes, and a homepage banner in the accent color. |

Each is a set of `--store-*` token values (in `lib/pouch/themes.php`) plus a class on
`<body>`: `theme-classic`, `theme-boutique` or `theme-bold`. Storefront styles in
`public/assets/css/store.css` use only `--store-*` tokens; never the admin's `--pouch-*` ones.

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
