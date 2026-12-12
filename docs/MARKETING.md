# Pouch marketing site handoff

A brief for whoever builds Pouch's marketing site. Read it with [BRANDING.md](BRANDING.md), which is the source of
truth for names, copy, colors and logo use. This file covers what the product **actually does today**, so the
site doesn't promise more than that.

## Status to communicate

- Pouch is **in development**. The current version is **0.1.0**, which hasn't been released yet.
- It's **open source under the MIT license**. The license and its "Cedar + Code" copyright holder still need final
  confirmation from the owner.
- It's **self-hosted**: a merchant installs it on their own PHP server. There's no hosted or SaaS offering, so don't
  suggest signing up, pricing plans or free trials.
- Calls to action that have a real destination today: **View on GitHub** / **Get started** (the README's install
  steps) at `https://github.com/kevinkaske/pouch`, and **Read the documentation** (the README). Don't add links
  to destinations that don't exist, such as a demo store or a pricing page.

## What Pouch does today (safe to claim)

**Running the store (admin)**
- Guided first-run setup: create the admin account and name the store in one screen, with optional sample products.
- Products: price, optional "compare-at" sale price, SKU, up to 10 images with alt text, and draft / active / archived status.
  Images are resized automatically, so storefront pages load small copies instead of full-size photos.
- Product options and variants: up to 3 options (such as Size and Color) per product, and each combination has its
  own price, sale price, SKU, stock and image. Shoppers pick their options on the product page, and stock is
  tracked per variant.
- Stock history for every product (orders, cancellations and edits, and who made them), plus low-stock email alerts
  at a level the merchant chooses.
- CSV import and export: bring a catalog in (or bulk-edit it) from a spreadsheet, and export products and orders.
  Imports are all-or-nothing, with row-by-row error messages.
- Discount codes: a percentage or amount off, or free shipping, with optional minimum spend, start and end dates,
  usage limits, and once-per-customer codes.
- Inventory tracking. The storefront never sells more than you have in stock, even when two shoppers check out at
  the same moment.
- Categories to organize the storefront.
- Online card payments with Stripe Checkout: shoppers pay on Stripe's secure hosted page (card details never touch
  the merchant's server), and orders are marked paid automatically. Or manual payment, where the merchant collects
  payment their own way.
- Orders with a simple workflow: awaiting payment → paid → fulfilled, or cancelled, which returns stock automatically.
- Fulfillment with optional tracking details (carrier, number, link), which customers see on their order page.
- An order timeline showing what happened and which admin did it, plus internal notes that only admins see.
- Refunds and returns: full or partial refunds from the order page (through Stripe for card payments, or recorded
  for manual payments), returned items put back in stock, and a refund email to the customer. Refunds made in
  Stripe's dashboard are picked up too, and reports show refunds.
- Dashboard: orders awaiting payment, orders ready to fulfill, paid sales for the last 30 days, low-stock products.
- Settings: store name and tagline, currency (USD, CAD, AUD, NZD, EUR, GBP) and payment instructions.
- Themes: three built-in storefront themes (Classic, Boutique and Bold), with the merchant's accent color, logo, a
  homepage banner (heading, text, button and image) and footer text. Developers can add their own themes in a
  `themes/` folder: their own CSS, and copies of any storefront page to change.
- API and webhooks: a JSON API for products, stock, orders and customers, with read-only or read-and-write keys
  that store owners make and can delete at any time. Write keys can add and change products, set stock and fulfill
  orders. Signed webhooks announce new, paid, fulfilled and cancelled orders and stock changes, with automatic
  retries and a log of each event. Good for connecting accounting, a warehouse or a spreadsheet.
- Reports: sales, orders, average order and items sold for the last 7, 30 or 90 days or 12 months, each compared with
  the period before; a sales chart by day or month; best sellers; a breakdown of discounts, shipping and tax; CSV export.
- Optional customer accounts: shoppers sign in with a one-time email link (no passwords), see their order history,
  and save an address that fills in checkout. Guest checkout stays. Past orders with the same email join the account.
  Shoppers can delete their account. Admins see a customer list with order counts and totals.
- Shipping zones (countries, US states, Canadian provinces, Australian states) with named rates such as Standard and
  Express, each with an optional free-shipping amount and an optional order-weight range (weight-based shipping).
  Product and variant weights in lb, oz, kg or g. Shoppers choose at checkout.
- Tax rates by country and by state or province, optional tax on shipping, and tax-inclusive pricing for VAT and GST
  stores. Tax classes for products taxed differently (reduced-rate or exempt items). Pouch applies the rates the
  merchant enters; it isn't a tax-compliance service.
- Multiple admins with staff roles: Owner (everything), Manager (everything except admins, payments and store
  settings) and Staff (orders, products and categories). Admins can change their own details and password. Sign-in has protection against password guessing.

**Shopping (storefront)**
- Home page, product listing with search and categories, and product pages with an image gallery.
- A cart that keeps up with stock.
- Guest checkout. No account needed.
- A private order page for each order, showing its status and tracking once it ships.
- Search-engine friendly: meta descriptions, Open Graph link previews, product structured data (price and stock), a generated sitemap and robots.txt.
- Responsive on phones, and keyboard accessible.
- The storefront carries the **merchant's** brand (store name or logo, theme and accent color), not Pouch's. "Powered by Pouch" in
  the footer is optional.

**Email**
- Order confirmation emails to shoppers, new-order alerts to the store, and shipping emails with tracking.
- "Forgot your password?" for admins.
- Works with any email service that offers SMTP. Emails that fail to send are retried automatically.
- Emails carry the merchant's store name and accent color.

**Under the hood**
- Built on [Pooch](https://github.com/kevinkaske/pooch), a small PHP framework. Requires PHP 8.3+ and MySQL.
- Money is stored as whole cents, never floating point.
- Tested with automated unit and database tests.

## Not available yet (don't claim)

- Payment providers other than Stripe (PayPal and others). Store credit, exchanges, or customers requesting returns
  themselves (returns are recorded by the merchant).
- Image cropping or editing in the admin (images are resized, not cropped or edited).
- Automatic tax calculation (rates are entered by the merchant), stacked tax rates (one combined rate per place),
  live carrier rates or label printing (weight-based rates are set by the merchant).
- Customer passwords or social sign-in (accounts use email sign-in links only).
- Custom roles or per-person permissions (the three roles are fixed).
- A theme marketplace or store, a visual drag-and-drop page builder, or themed emails (emails use the store name
  and accent color only).
- A hosted version, an app store, or ready-made integrations with particular services (the API and webhooks let
  developers build their own).
- API coverage beyond products, stock, orders (read and fulfill) and customers: no categories, discounts, order
  creation or refunds through the API yet. Reports beyond sales and best sellers (for example
  customer cohorts or traffic analytics).

These are on the proposed [roadmap](../ROADMAP.md), which isn't a commitment. If the site mentions them at all,
call them *planned* and don't give dates.

Fair angles: small, simple and self-hosted; you own the code and the data; quick to set up; honest about being early.
Use "Own your store. Own your code." only with the license and self-hosting points above.

## Assets

| What | Where |
| --- | --- |
| Default logo (icon + wordmark) | `public/assets/img/brand/pouch-logo.svg` |
| Full lockup with "Powered by Pooch" (marketing) | `public/assets/img/brand/pouch-logo-full.svg` |
| Icon only | `public/assets/img/brand/pouch-icon.svg` |
| Monochrome dark / light versions | `public/assets/img/brand/*-mono-dark.svg`, `*-mono-light.svg` |
| Favicon | `public/favicon.svg` |
| Design tokens (CSS custom properties) | `public/assets/css/tokens.css` (`--pouch-*` are the brand tokens) |

The logo SVGs use live Inter text for the wordmark. For a final site, consider converting the text to paths so it
renders the same everywhere (see BRANDING.md).

## Screenshots

`docs/screenshots/` holds real screenshots of Pouch 0.1.0, taken at 1440px wide (desktop) and 390px (mobile).
They show **sample data**: "Sample Store", products named "Sample …", customers named "… Sample" with
`example.com` addresses. If you caption them, say they show sample data.

| File | Shows |
| --- | --- |
| `admin-dashboard.png` | Admin dashboard |
| `admin-orders.png`, `admin-order.png` | Order list and one order |
| `admin-products.png`, `admin-product-edit.png` | Product list and the product editor |
| `admin-settings.png` | Store settings |
| `admin-sign-in.png` | Sign-in screen (Pouch branded, with the tagline) |
| `store-home.png`, `store-product.png`, `store-cart.png`, `store-checkout.png` | Storefront, desktop |
| `store-*-mobile.png` | Storefront on a phone |
| `store-product-options.png`, `admin-product-variants.png` | A product with options (Color and Size) in the store, and its variants in the admin |

## Working in this repository

The app lives in this repository. Please:
- Keep the marketing site in its own top-level folder (for example `site/`), and don't change app files outside it.
  If something in the app needs to change, ask.
- Stage and commit only your own files, and leave `.env`, `vendor/` and uploads out of commits.
