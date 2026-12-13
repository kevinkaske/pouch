# Pouch roadmap (proposed)

This is a proposal for review, not a commitment. Pouch 0.1.0 deliberately takes the simplest reasonable option for
each decision below, so the product works end to end without locking anything in. Each open decision notes what
0.1.0 does today.

## Open decisions

These shape the architecture and should be settled before the related work starts.

| # | Decision | What 0.1.0 does | Why it matters |
| --- | --- | --- | --- |
| 1 | **Deployment model:** self-hosted, hosted SaaS, or both | Self-hosted, one store per install. Revisit after 1.0. | Multi-tenancy changes the schema (a store id on every table), auth, uploads and billing. |
| 2 | **Payment provider(s)** and how payment fits checkout | **Decided and done:** a pluggable provider interface, with Stripe Checkout first, then PayPal Checkout; merchants turn on either or both and shoppers choose at checkout. Manual payment stays available. | Decides whether checkout redirects to a hosted page, needs webhooks (Pooch supports `csrf_exempt_actions` and `sessionless_paths` for these), and when stock is taken. Card details must never touch Pouch. |
| 3 | **Email delivery:** SMTP, an API provider, or pluggable | **Decided and done:** SMTP via Symfony Mailer, with retries by a Pooch job | Order confirmations and admin notifications. Needs a library choice (Pooch has none built in) and probably a queue run by a Pooch job. |
| 4 | **Customer accounts** or guest checkout only | **Decided and done:** optional accounts with one-time email sign-in links; guest checkout stays. | Accounts add sign-up, password reset, order history and privacy obligations. |
| 5 | **Variants** (size, color) | **Decided and done:** up to 3 options per product; each combination is a variant with its own price, compare-at price, SKU, stock and image. Products without options are unchanged. | |
| 6 | **Taxes** | **Decided and done:** merchant-entered rates per country and state or province, whether shipping is taxed, and whether prices include tax. | Real tax depends on location and product type. Options: rate tables per region, or an external tax service. |
| 7 | **Shipping** | **Decided and done:** zones of countries (or US states, Canadian provinces and Australian states), each with named rates and an optional free-over amount, chosen at checkout. | Zones, weight-based rates, or carrier rates. |
| 8 | **Currencies** | One currency per store; 2-decimal currencies only | Zero-decimal currencies (JPY) and multi-currency need formatting and storage changes. |
| 9 | **Storefront theming** | **Decided:** theme settings (a few built-in themes, colors, logo, homepage hero, footer text), plus developers can override storefront views and CSS from a `themes/` folder. Done. | Options range from more settings to overridable view templates per store. |
| 10 | **Headless/API** | **Decided:** a JSON REST API with admin-created keys (read-only or read-write) for products, inventory, orders and customers, plus signed outgoing webhooks for order and stock events. Done. | Pooch can answer JSON from the same actions; decide whether a public API is a goal. |
| 11 | **Admin roles** | **Decided and done:** fixed roles: Owner (everything), Manager (everything except admins, payments and settings), Staff (orders, products and categories). | Staff accounts with limited permissions. |
| 12 | **Licensing and naming** | MIT, copyright "Cedar + Code"; Composer name `cedar-and-code/pouch`. To settle in Phase 6, before 1.0. | Confirm the license, copyright holder, and that the name and package name are available. |

## Proposed phases

### Phase 1 — Ready for a real small store (done)
- ~~Payment provider integration with a hosted checkout and verified webhooks (decision 2).~~ Done: Stripe Checkout,
  behind a provider interface for adding others.
- ~~Order confirmation and "new order" emails (decision 3).~~ Done, plus shipping emails and admin password reset.
- ~~Admin account management: add admins, change password~~ Done, including password reset by email.
- ~~Order notes and fulfillment details (tracking number) in the admin.~~ Done: tracking details, an order timeline and internal notes.
- ~~Product variants (decision 5).~~ Done: up to 3 options and 100 variants per product. ~~Multiple images per product~~ Done: up to 10, with alt text and ordering.
- ~~Basic SEO: meta descriptions, Open Graph tags, sitemap.~~ Done, plus product structured data and robots.txt.

### Phase 2 — Running a store day to day (done)
- ~~Discount codes.~~ Done: percentage, amount or free shipping, with optional minimum, dates, usage limit and once per customer.
- ~~Shipping zones and rates; regional tax rates (decisions 6 and 7).~~ Done.
- ~~Inventory history (why stock changed) and low-stock email alerts.~~ Done: stock history on each product, a low-stock level setting, and an email when an order reaches it.
- ~~CSV import and export for products and orders.~~ Done: product import and export (with variants and categories), and order export.
- ~~Customer accounts with order history (decision 4).~~ Done: optional accounts with email sign-in links, order
  history, a saved address for checkout, and account deletion.

### Phase 3 — Growing (done)
Build order: reports, staff roles, themes, then the API and webhooks (API keys build on roles).
- ~~Reporting: sales over time, best sellers.~~ Done: sales, orders, average order and items sold against the previous period, a sales chart by day or month, best sellers, a breakdown, and CSV export.
- ~~Staff roles (decision 11).~~ Done: Owner, Manager and Staff roles, checked on every admin page and action.
- ~~Storefront themes (decision 9).~~ Done: Classic, Boutique and Bold themes, accent color, logo, homepage banner
  and footer text, plus developer themes in `themes/` that can restyle and override any storefront view.
- ~~Public API and webhooks for integrations (decision 10).~~ Done: a JSON API for products, stock, orders and
  customers with read-only or read-and-write keys, and signed webhooks for order and stock events with retries.

### Phase 4 — Selling with less friction
Decided December 2026. Build order: refunds and returns, image resizing, then tax classes and weight-based shipping.
The bigger open decisions (more currencies, another payment provider, a hosted multi-store version) stay open.
- ~~Refunds and returns~~ Done: full and partial refunds from the order page (through Stripe, or recorded for
  manual payments), returned items back in stock, a refund email, Stripe dashboard refunds recorded, refunds in
  reports, the API and an `order.refunded` webhook.
- ~~Image resizing~~ Done: 400px and 1000px copies of each product image (phone photos turned upright), used for
  listings, thumbnails and product pages, and a `resize_images` job for older images.
- ~~Tax classes and weight-based shipping~~ Done: tax classes with their own rates by place (falling back to the
  standard rate), product and variant weights, shipping rates for a range of order weights, and each order line's
  share of discount and tax kept for exact refunds and the API.

### Phase 5 — Keeping customers coming back
Decided December 2026. Build order: customer returns with store credit and gift cards, abandoned cart emails,
digital products, then the API and option fixes. The bigger open decisions (more currencies, another payment
provider, a hosted multi-store version) stay open.
- Store credit and gift cards (done): merchants issue gift cards, refunds can go to store credit, and shoppers spend
  a code's balance at checkout (online payment covers the rest).
- Customer returns (done): customers request a return from their order page within the store's return window;
  merchants approve or decline it, then refund it (to the original payment or store credit).
- Abandoned cart emails (done): a reminder with a link back to the cart for shoppers who left checkout unfinished.
- Digital products (done): downloads with no shipping, delivered by a private link after payment, with a download
  limit.
- API and option fixes (done): API coverage for categories, discounts, refunds and return requests (with webhooks),
  a rate limit per key, and renaming an option's choice without losing its variant's price, SKU and stock.

### Phase 6 — Toward 1.0
Decided December 2026. Storefront features first, then payments and the API, then preparing the 1.0 release, so the
security review and docs cover everything. A hosted multi-store version (decision 1) and zero-decimal or multiple
currencies (decision 8) stay open until after 1.0.

Build order:
1. **Sell gift cards in the store** (done). A gift card product whose price, or each variant's (with an option such
   as Amount), is the card's value. Shoppers add the recipient's email, an optional name, message and send date.
   Paid cards are issued and emailed to the recipient, with the buyer told it was sent. No shipping, tax, discount
   or stock, and a gift card can't pay for another. Refunding the order cancels unsent cards and disables sent ones.
   A custom amount chosen by the shopper was left out for now.
2. **Exchanges** (done). A return request can ask for another variant of the same product, at the same price or
   less, or the same item again. Approving it makes a free, linked replacement order holding its stock. The returned
   items are then recorded, refunding any difference. Exchanging for something that costs more isn't offered: the
   customer returns the item and orders the other.
3. **Product reviews** (done). Customers review products they bought, from their order page or an optional follow-up
   email: a 1–5 star rating, an optional title, text and the name to show. Reviews wait for approval on a new admin
   page, where the merchant can also reply or delete them. Product pages show approved reviews, the average and a
   breakdown, which also go into the structured data. Reviews can be turned off in Settings. The API lists and
   moderates them, with a `review.created` webhook.
4. **Catalog filters and search** (done). Category, search and all-products pages can be filtered by price range,
   option choices and "in stock", and sorted by newest, price or best selling. Search also matches SKUs, descriptions
   and option values, and ranks name matches first, with MySQL full-text search and a LIKE fallback. Filters are
   links (`?color=Black`), so they work without JavaScript, and filtered pages aren't indexed. An option value
   containing a comma can't be filtered on yet, since commas separate choices in the link.
5. **A second payment provider: PayPal Checkout** (done), through the provider interface. Settings → Payment turns
   each provider on, and checkout offers each one that's on. PayPal covers verified webhooks, refunds from the
   order page and gift-card partial payments, as Stripe does. Pouch takes the payment when the shopper comes back
   (or from the approval webhook), and the `check_payments` job takes care of payments never finished. This settles
   decision 2 for 1.0. A pending order can't switch to the other provider yet.
6. **More API coverage** (done).
   - Create orders (for a point of sale or marketplace), with stock taken and webhooks sent. They're marked paid,
     or pending with manual payment, and can be fulfilled at once. Callers can set their own prices and shipping
     line, and an `external_id` makes retries safe.
   - Set product options, edit variants, and upload, reorder and delete product images.
   - Issue, look up, adjust and disable gift cards.
   - Read and moderate reviews (done with reviews).
7. **Prepare 1.0.**
   - Settle licensing and naming (decision 12). This needs the owner's decision.
   - A security review of the whole app.
   - An `UPGRADING.md` for moving from 0.x, and tagged, versioned releases with a stable schema promise from 1.0.
   - Bundle the Inter font.
   - A setup check page: PHP extensions, writable folders, jobs running, mail and payments configured.
   - Docs cleanup: install, deploy, jobs and backups.

## Known limitations in 0.1.0
- Stripe and PayPal are the only online payment providers so far. Exchanges are for the same price or less: to swap for
  something that costs more, the customer returns the item and orders the other. Gift cards sold in the store have
  the values the merchant sets; shoppers can't choose their own amount.
- A digital product has one set of files for all its variants. Downloads are streamed by PHP unless you set
  `$config['send_file_header']` so Apache or nginx sends them (see Pooch's README, Sending Files).
- Replacing one option choice with another in the same save (say "Red" for "Slate") counts as a rename, so the variant
  keeps its SKU and stock: change them if it's a different item. Past orders keep the variant's old name.
- Product images are resized but not cropped. Animated GIFs aren't resized. Images uploaded before Pouch used pooch_images keep their
  metadata (such as a photo's location); new uploads are saved without it.
- Changing the store currency doesn't convert existing prices.
- Tax is one combined rate per place and class (rates don't stack, so a Canadian province's rate should include GST).
  Shipping rates are set by the merchant by zone and weight; there are no live carrier rates or label printing.
- Inter is named in the font stack but not bundled; browsers fall back to system fonts unless Inter is installed.
  Bundling it (as Pooch's site does with its fonts) is planned for Phase 6.
- The API doesn't cover settings, shipping zones, taxes or digital products' files.
- Developer themes override storefront views by copying them, so a theme's copies don't pick up later changes to
  Pouch's views. Emails and the admin aren't themed.
