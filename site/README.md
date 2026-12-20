# Pouch marketing

Run `php -S 127.0.0.1:8081 -t site/public` from the repository root and open http://127.0.0.1:8081/. Deploy only the static contents of `site/public`.

The studio header assets come from PageRelic marketing. Refresh the Pouch logo and favicon from the app. The catalog previews use the setup sample data from 624fc71, captured at 1440×900 with full-page screenshots. Orders and Dashboard use `docs/screenshots`. Check the variant editor framing in `site.css` after refreshing previews. Review version and feature claims against `docs/MARKETING.md`.

The plugin directory lives in `public/plugins/index.html`. Add an article inside `.plugin-list` with a unique ID, a searchable `data-category`, and a setup guide link. Search reads these entries directly. The FAQ lives in `public/faq/index.html`. Keep the shared header and footer in sync across all pages. The Guides menu links to `public/merchant-guide/` and `public/technical-guide/`.
