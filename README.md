<p align="center">
  <img src="docs/pouch-logo.svg" alt="Pouch" width="260">
</p>

<p align="center">
  <strong>Small footprint. Big commerce.</strong><br>
  An e-commerce platform by Cedar + Code. Powered by <a href="https://github.com/kevinkaske/pooch">Pooch</a>.
</p>

# Pouch

Pouch is an open source e-commerce platform built on the Pooch PHP framework, designed to make running an online
store simpler. It brings the essentials of online selling — a catalog, a storefront, a cart, checkout and order
management — together in one small, approachable application you host yourself.

> **Status: in development (0.1.0).** Pouch works end to end for a simple store, including online payments with
> Stripe and order emails, but it hasn't been released yet and the database schema may change before 1.0. See [what's included](#whats-included) and the
> [roadmap](ROADMAP.md).

## Contents
- [What's included](#whats-included)
- [Requirements](#requirements)
- [Install](#install)
- [Run it](#run-it)
- [Test it](#test-it)
- [Configuration](#configuration)
- [Project structure](#project-structure)
- [Deploying](#deploying)
- [Brand](#brand)
- [License](#license)

## What's included

**For merchants (the admin, at `/admin`)**
- First-run setup that creates your admin account and names your store, with optional sample products to try things out.
- Products with a price, optional compare-at price, SKU, up to 10 images (with alt text), inventory tracking and a draft / active / archived status.
  Images are resized on upload, so listings and product pages load small copies instead of the full-size photo.
- Product options such as Size and Color (up to 3 per product). Each combination is a variant with its own price,
  compare-at price, SKU, stock and image; shoppers choose from the options on the product page.
- Categories for organizing the storefront.
- Orders, with a simple workflow: *awaiting payment → paid → fulfilled*, or *cancelled* (which returns tracked stock).
  Add tracking details when you fulfill, and keep internal notes on each order's timeline.
- Dashboard with orders to act on, recent sales, and low-stock products.
- Settings for store name, currency, payment instructions and the storefront's accent color.
- Multiple admins with roles: Owner (everything), Manager (everything except admins, payments and store settings) and
  Staff (orders, products and categories). Admins change their own details and password. Sign-in has a limit on failed
  attempts, and each admin can add codes from an authenticator app (with recovery codes). An owner can turn codes off for
  someone who lost theirs. If the only owner is locked out, clear `totp_secret` on their row in `admin_users`.

**For shoppers (the storefront)**
- Home page, product listing with search and categories, and product pages.
- Search that matches names, descriptions, SKUs and option values, with name matches first. Listings can be filtered
  by price, option choices (such as size and color) and stock, and sorted by newest, price or best selling. Filters
  are plain links, so they work without JavaScript and stay out of search engines.
- Search-engine friendly: page descriptions, link previews when shared, product structured data, and a generated sitemap.
- A cart that keeps up with stock: sold-out or removed products are taken out, and quantities are capped at what's available.
- Guest checkout. Each order gets a private page showing its status and, once shipped, its tracking details.

**Email**
- Order confirmations to shoppers, new-order alerts to the store, shipping emails with tracking, and admin password
  resets. Sent over SMTP with any email service.

**Reports**
- Sales, orders, average order and items sold for the last 7, 30 or 90 days or 12 months, compared with the period
  before.
- A sales chart by day or month (with a table view), best sellers, a breakdown of discounts, shipping and tax, and a
  CSV export.

**Themes**
- Three built-in storefront themes (Classic, Boutique and Bold), each with your own accent, background and text
  colors for light and dark mode (checked for readability, with a live preview), plus a homepage banner with an
  optional image and button, and footer text, all from the admin's Theme page.
- A dark mode for the admin, chosen by each admin under Your account (light, dark, or matching their device), with a
  light/dark switch in the sidebar.
- Dark mode: show your store light, dark, or matching each shopper's device, with an optional light/dark switch in
  the header and a separate logo for dark mode.
- Your logo, shown in the store header and emails, and your own browser tab icon, both under Settings.
- Developers can build their own: a folder in `themes/` with its own CSS and copies of any storefront page to change.
  See [docs/THEMES.md](docs/THEMES.md).

**API and webhooks**
- A JSON API for products (with options, variants and images), categories, stock, discounts, orders, refunds, return
  requests, reviews, gift cards and customers, rate limited per key, with read-only or read-and-write keys made by
  store owners. Add and change products, upload images, set stock, issue gift cards, and make and fulfill orders
  from other apps, such as a point of sale or a marketplace (with an external id so a sale is never made twice).
- Signed webhooks for new, paid, fulfilled and cancelled orders and for stock changes, with automatic retries and a
  log of every event sent. See [docs/API.md](docs/API.md).

**Plugins**
- Add features without changing Pouch's code. A plugin can act on store events (such as an order being paid), answer
  requests from other services, and have settings that store owners fill in under Plugins. See
  [docs/PLUGINS.md](docs/PLUGINS.md).
- Plugins live in their own repositories. For example, [ShipStation](https://github.com/kevinkaske/pouch_shipstation)
  downloads paid orders to print labels, and each order is marked fulfilled, with tracking, when it ships.

**Customer accounts**
- Optional: shoppers sign in with a one-time link sent by email, with no password to remember. Guest checkout stays.
- Order history, and a saved address that fills in checkout. Orders placed with the same email join the account.
- Shoppers can delete their account; the store keeps its order records. Admins see a list of customers.

**Shipping and tax**
- Shipping zones: group countries, US states, Canadian provinces or Australian states, and give each zone named rates
  (such as Standard and Express), each with an optional free-shipping amount and order weight range (so a rate can be
  for parcels up to 2 kg, say). Shoppers choose a rate at checkout, and can't check out to places outside every zone.
  Products and variants have weights, entered in the store's unit (lb, oz, kg or g).
- Tax rates by country and by state or province, with the most specific one applying. Choose whether shipping is
  taxed and whether your prices already include tax (as with VAT and GST). Tax classes give some products their own
  rates, such as reduced-rate food or exempt gift cards; they pay the standard rate where their class has none.
- Checkout updates the shipping choices and totals as the shopper fills in their address.

**Inventory**
- Stock history on each product: every order, cancellation and edit, with who made it and the stock afterwards.
- A low-stock level (Settings → Inventory) for the dashboard, and an email when an order brings a product or variant
  down to it.

**CSV import and export**
- Export every product, or orders (all or by status), as a CSV that opens cleanly in Excel and Google Sheets.
- Import products from a CSV: add new ones and update existing ones by handle, including variants and categories.
  Every row is checked first, and nothing changes if any row has a problem.

**Discounts**
- Discount codes for a percentage or amount off, or free shipping. Optional minimum subtotal, start and end dates,
  total usage limit, and once per customer. Shoppers enter codes in their cart.
- Gift cards: issue them with any balance and email the code to the customer. Shoppers spend a card's balance at
  checkout and pay the rest as usual. Each card's history is kept, and you can change a balance or disable a card.
  Replace a code that was lost or seen by someone else: the old one stops working at once and the new one is emailed. The
  dashboard says when a gift card's email couldn't be sent.
- Sell gift cards in the store: shoppers choose the value, who it's for, a message and a send date, and the code is
  emailed to the recipient once the order is paid.

**Buy buttons on other pages**
- Sell from any page on your site, PHP or not: one script adds a cart panel and buy buttons, and checkout happens in
  Pouch. Pages on other sites can link to `/buy/{product}`. See [docs/EMBED.md](docs/EMBED.md).

**Software**
- Digital products with versions: upload each release with its notes as a draft, publish it, or withdraw one with a fault.
  ZIPs are checked, and a WordPress plugin or theme must have the version you entered.
- Updates for a number of months after each purchase, or for good. Buyers keep every version from before their updates
  ended.
- **My library**, where customers signed in with an email link find everything they've bought. Guests use their order
  page. Access ends when the order is refunded or cancelled, or when you turn it off.

**Digital products**
- Sell downloads such as ebooks and patterns: no shipping or street address, private download links once the order
  is paid, with a limit on downloads and days. Orders of only downloads are fulfilled automatically.

**Cart reminders**
- Optionally email shoppers who start checking out but don't finish: one reminder with a link back to their cart, a
  link to stop reminders, and a count of recovered orders.

**Payments**
- Online payments with [Stripe Checkout](https://stripe.com/payments/checkout) and
  [PayPal Checkout](https://developer.paypal.com/docs/checkout/): shoppers pay on the provider's hosted page, so card
  details never reach your server, and orders are marked paid automatically from verified webhooks. Turn on either
  or both; with both, shoppers choose at checkout.
- Or manual payment: orders are placed as *awaiting payment*, and you collect payment your own way and mark them paid.
- Plugins can add other payment providers (see [Payments](#payments)). [Square](https://github.com/kevinkaske/pouch_square)
  is one.
- Disputed Stripe payments show on the dashboard and the order's timeline. Downloads and software on the order pause while
  the dispute is open, stop if it's lost, and work again if it's won.
- Full and partial refunds from the order page: through Stripe or PayPal for online payments, or recorded for manual ones.
  Mark items as returned and put them back in stock, and email the customer. Or refund as store credit on a gift card.
- Return requests: customers ask for a return from their order page within your return window, and choose a refund,
  store credit or an exchange. Approve or decline each one, and refund it from the request once the items arrive.
- Exchanges: customers swap an item for another size or color at the same price or less, or for the same item again.
  Approving one makes a free replacement order to ship, holding its stock; any price difference is refunded when the
  returned items arrive.
- Product reviews: customers rate and review what they bought from their order page (and, if you like, a follow-up
  email). You approve, reject or reply to each one; approved reviews and the average rating show on the product page
  and in its search-engine data.


## Requirements
- PHP 8.3 or newer, with the `mysqli`, `fileinfo` and `gd` extensions (`gd` with JPEG, PNG and WebP support, for
  image uploads and resizing)
- MySQL 8 (or a compatible database such as MariaDB)
- [Composer](https://getcomposer.org)

## Install

```shell
git clone <repository-url> pouch
cd pouch
composer install
cp .env.example .env        # then edit it with your database details
```

Create the database and its tables:

```shell
mysql -u root -p -e "CREATE DATABASE pouch CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
vendor/bin/phinx migrate
```

Database settings are read from `.env` (or real environment variables) by both the app (`config/config.php`) and
the migration tool (`phinx.php`), so you only set them once.

## Run it

```shell
composer serve              # same as: php -S localhost:8000 router.php
```

Open <http://localhost:8000>. The first visit takes you to setup, where you create the admin account. Tick
**Add sample products** to get a small catalog to experiment with: ten products in three categories, with images,
colors and sizes, sale prices, a sold-out product and a gift card in several amounts. Sample products and categories
are labelled as sample data in the store and admin, and the dashboard has a button that removes them all.

Until you set up email, Pouch saves the emails it would send in `storage/mail/`, so you can read them while developing.

To serve Pouch on another address or port, or in a folder such as `https://www.example.com/shop`, set `APP_ADDRESS` in
`.env` to match (for example
`APP_ADDRESS=http://localhost:8080`).

You can also load the sample catalog later with a Pooch job:

```shell
vendor/bin/pooch-job load_sample_data
```

## Test it

```shell
composer lint               # php -l on every PHP file
composer test               # unit tests
```

The integration tests place real orders, so they need a MySQL database of their own. They migrate it and empty
its tables before every test, so never point them at a database you care about:

```shell
mysql -u root -p -e "CREATE DATABASE pouch_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
POUCH_TEST_DB=pouch_test composer test
```

Without `POUCH_TEST_DB`, the integration tests are skipped.

## Configuration

| Where | What |
| --- | --- |
| `.env` | Environment and secrets: `APP_ENV` (`dev` or `prod`), `APP_ADDRESS`, `APP_TIMEZONE`, `JOB_KEY`, `MAIL_DSN`, `MAIL_FROM`, `STRIPE_SECRET_KEY`, `STRIPE_WEBHOOK_SECRET`, and the `DB_*` settings. See `.env.example`. |
| Admin → Settings | Store details: name, tagline, contact email, currency, shipping, tax, payment instructions, accent color, and whether the footer says “Powered by Pouch”. Saved in the database. |
| `config/config.php` | Platform options, using Pooch's [configuration settings](https://github.com/kevinkaske/pooch#configuration), plus Pouch's own (`pouch_*`): the sign-in attempt limit and themes folder. `$config['images']` sets the image size limit and resized copies ([pooch_images](https://github.com/kevinkaske/pooch_images)), and `$config['mail']` the email settings ([pooch_mail](https://github.com/kevinkaske/pooch_mail)). |
| `config/routes.php` | Storefront and admin URLs. |

Pouch currently supports currencies with two decimal places: USD, CAD, AUD, NZD, EUR and GBP. Amounts are stored
as whole cents.

### Payments

Out of the box, orders use **manual payment**: they're placed as *awaiting payment*, the shopper sees your payment
instructions, and you mark the order paid once you've been paid.

To take card payments online with **Stripe Checkout**:

1. In the [Stripe dashboard](https://dashboard.stripe.com), copy your secret key (start with a test key, `sk_test_…`).
2. Add a webhook endpoint at `https://your-store.example/payments/webhook/stripe` that sends these events:
   `checkout.session.completed`, `checkout.session.async_payment_succeeded`, `checkout.session.async_payment_failed`
   and `checkout.session.expired`, plus `charge.refunded` and `refund.failed` so
   refunds made in Stripe's dashboard, or turned down later, show up in Pouch, and `charge.dispute.created`,
   `charge.dispute.updated` and `charge.dispute.closed` for payments customers dispute.
   Copy its signing secret (`whsec_…`).
3. Set both on the server and turn on **Stripe** in **Settings → Payment**:

   ```shell
   STRIPE_SECRET_KEY=sk_test_...
   STRIPE_WEBHOOK_SECRET=whsec_...
   ```

At checkout, Pouch saves the order (holding its stock), then sends the shopper to Stripe to pay. When Stripe reports
the payment, Pouch checks the amount, marks the order paid and sends the order emails. If the shopper leaves without
paying, they can pay later from their order page. Once Stripe expires the checkout (after 24 hours), the order is
cancelled and its stock returned. Refund from the order page in Pouch (or in Stripe's dashboard, which Pouch then
records); cancelling an order doesn't refund it.

To try it locally, forward webhooks with the [Stripe CLI](https://docs.stripe.com/stripe-cli) and use the signing
secret it prints:

```shell
stripe listen --forward-to localhost:8000/payments/webhook/stripe
```

To take payments with **PayPal Checkout**:

1. In the [PayPal developer dashboard](https://developer.paypal.com/dashboard/), create a REST app (start under
   **Sandbox**) and copy its client ID and secret.
2. Add a webhook to the app at `https://your-store.example/payments/webhook/paypal` with these events:
   `Checkout order approved`, `Payment capture completed`, `Payment capture denied` and `Payment capture refunded`.
   Copy its webhook ID.
3. Set them on the server, schedule the `check_payments` job, and turn on **PayPal** in **Settings → Payment**:

   ```shell
   PAYPAL_CLIENT_ID=...
   PAYPAL_CLIENT_SECRET=...
   PAYPAL_WEBHOOK_ID=...
   PAYPAL_ENVIRONMENT=sandbox   # live when you're ready
   ```

The shopper approves the payment on PayPal's page and comes back to your store, which takes the payment, checks the
amount, and marks the order paid. If they close the window after approving, PayPal's webhook does the same. Pouch
verifies every webhook with PayPal before trusting it. Payments that are never finished don't expire on their own,
so the `check_payments` job asks PayPal about any started more than a day ago: it takes approved ones and cancels
abandoned orders, which returns their stock. Refunds work as they do with Stripe. PayPal needs your store on HTTPS
too, and its webhooks can't reach `localhost`; to try it locally, use a tunnel such as ngrok, or rely on the return
to your store and the job.

With both providers on, checkout asks the shopper which to use. An order stays with the provider it was placed with.

**Adding a provider:** implement `PouchPaymentProvider` (in `lib/pouch/payments.php`): start a payment on the
provider's hosted page, verify and read its webhooks, and link to its dashboard. Add `PouchRefundingProvider` for
refunds, and `PouchCapturingProvider` if Pouch takes the payment after the shopper approves it (as with PayPal). Then
ship it in a plugin's `paymentProviders()` (see [docs/PLUGINS.md](docs/PLUGINS.md#payment-providers)), so it doesn't
need changes to Pouch. Pouch handles the orders, stock, timeline and emails. Never collect card details in Pouch itself.

### Email

Pouch sends email over SMTP, so it works with almost any email service (Postmark, SendGrid, Mailgun, Amazon SES and
others). Set two variables:

```shell
MAIL_DSN=smtp://username:password@smtp.example.com:587
MAIL_FROM=orders@your-store.example
```

`MAIL_FROM` must be an address your email service lets you send from. Replies go to the contact email in Settings.
New-order alerts go to that contact email, or to every admin if there isn't one. Use **Settings → Send a test
email** to check it works.

Each email is sent as soon as it's needed. If sending fails, the email is kept and the `send_email` job retries it
(up to 5 times), so run that job every few minutes in production. An email's text can hold sign-in links and
gift card codes, so it's cleared once the email is sent, or by the job 2 days after it's given up on. The job deletes what's
left after 30 days. When a gift card's email is given up on, the dashboard says so: resend it from the card's page within
those 2 days, or issue a replacement code. Sending is handled by
[pooch_mail](https://github.com/kevinkaske/pooch_mail), the email package for Pooch apps.

### Scheduled jobs

| Job | What it does | Suggested schedule |
| --- | --- | --- |
| `send_email` | Retries emails that couldn't be sent straight away, clears the text of ones given up on, and deletes ones over 30 days old. | Every 5 minutes |
| `send_webhooks` | Retries webhook events that couldn't be delivered straight away. | Every minute |
| `run_plugin_events` | Retries plugin events that couldn't be handled straight away. Only needed with plugins that listen for events. | Every minute |
| `send_cart_reminders` | Emails shoppers who left checkout without ordering (when **Cart reminders** are on in Settings), and deletes saved checkouts after 30 days. | Every 15 minutes |
| `send_gift_cards` | Issues and emails gift cards bought in the store on their chosen send date. | Every hour |
| `check_payments` | Asks PayPal about payments started more than a day ago that never finished: takes approved ones and cancels abandoned orders, returning their stock. Also sends again any Stripe or PayPal refund that was saved but never reached the provider, and any order confirmation a stopped request missed. Needed with Stripe or PayPal. | Every hour |
| `send_review_requests` | Emails customers asking for a review, once per order, some days after it's fulfilled (when **Email customers asking for a review** is on in Settings). | Every hour |
| `prune_login_attempts` | Deletes failed sign-in records, and sign-in and password reset links, older than a day. | Daily |
| `load_sample_data` | Adds the sample catalog. Safe to run more than once. | Never (run by hand) |
| `migrate` | Runs new database migrations, for hosts without a shell. | After each upgrade, by hand |
| `resize_images` | Makes resized copies of product images that don't have them, such as ones uploaded before Pouch resized images or after changing `$config['images']['sizes']`. | Once after upgrading, by hand |

Run them with `vendor/bin/pooch-job <name>` from cron. See Pooch's [scheduled jobs](https://github.com/kevinkaske/pooch#scheduled-jobs).

## Project structure

```
pouch/
├── config/              # config.php (platform settings) and routes.php (URLs)
├── controllers/         # Storefront and admin controllers (admin_* require sign-in)
├── docs/                # BRANDING.md (brand guidelines), API.md (API and webhooks), THEMES.md, PLUGINS.md
├── jobs/                # Scheduled tasks, run with vendor/bin/pooch-job
├── lib/pouch/           # Pouch's business logic: cart, orders, catalog, money, settings…
├── migrations/          # Database schema (Phinx)
├── pages/               # 404 and 500 pages
├── plugins/             # Installed plugins, each from its own repository (see docs/PLUGINS.md)
├── sample/              # Sample catalog images, and make-images.mjs, which draws them
├── public/              # Web root: index.php, CSS, JavaScript, images, uploads
│   ├── assets/css/      # tokens.css (design tokens), base, admin and store styles
│   ├── assets/img/brand # Logo, icon and monochrome variants (SVG)
│   └── uploads/         # Product images, store logo and banner uploaded in the admin (not in git)
├── tests/               # PHPUnit unit and integration tests
├── themes/              # Developer storefront themes (see docs/THEMES.md)
└── views/               # Layouts (store, admin, auth) and views
```

Pooch routes URLs by convention (`/controller/action/id`); see its
[README](https://github.com/kevinkaske/pooch#readme) for how controllers, views, forms, sessions and assets work.

## Deploying

Pouch deploys like any Pooch app; follow Pooch's
[deployment guide](https://github.com/kevinkaske/pooch/blob/master/DEPLOYMENT.md). In short: serve only `public/`,
use HTTPS, set `APP_ENV=prod`, `APP_ADDRESS`, `JOB_KEY` and the `DB_*` variables (with a database user made just for
Pouch), then on every deploy run:

```shell
composer install --no-dev --optimize-autoloader
vendor/bin/phinx migrate
vendor/bin/pooch-build
```

Set `MAIL_DSN` and `MAIL_FROM` too (see [Email](#email)), and schedule the `send_email` and `send_webhooks` jobs. For online payments, set
the Stripe or PayPal keys (see [Payments](#payments)); both need your store on HTTPS.
Make sure the web server can write to `public/uploads/products` and `public/uploads/store`, and back them up along with the database.

Downloads and software releases are in `storage/downloads`, outside the web root. The web server needs to write there too, and
it needs a backup: the files aren't kept anywhere else.
The API reads keys from the `Authorization` header; Pouch's `.htaccess` passes it on for Apache, and Nginx passes it by default.
The first time you open the store on a public server, `/setup` asks for the `JOB_KEY` from `.env`, so nobody else can
create the owner account.

No shell on your host? Run `composer install --no-dev -o` and `vendor/bin/pooch-build` on your computer and upload the
result, without `.env`, `storage/`, `public/uploads/`, `tests/`, `docs/`, `site/` and `sample/` (keep `sample/` if you want
the sample products). Then run the migrations after each upload:

```shell
curl -X POST -H "X-Job-Key: $JOB_KEY" https://your-store.example/jobs/migrate
```

Configure your web server never to run scripts from `public/uploads/` (an `.htaccess` file there does this for Apache; on Nginx, add a matching rule).

## Brand

Pouch's brand guidelines live in [docs/BRANDING.md](docs/BRANDING.md). Logo files are in
`public/assets/img/brand/`: the default logo (`pouch-logo.svg`), the full lockup with “Powered by Pooch”
(`pouch-logo-full.svg`), the standalone icon (`pouch-icon.svg`), and monochrome dark and light versions of each.
Design tokens are in `public/assets/css/tokens.css`. [docs/MARKETING.md](docs/MARKETING.md) summarizes what Pouch does
today for the marketing site, and `docs/screenshots/` has screenshots taken with sample data.

The Pouch brand appears in the admin, setup and sign-in screens. Storefronts belong to merchants: they show the
store's own name and accent color, and the “Powered by Pouch” footer note can be turned off.

## License

Pouch is open source software licensed under the [MIT license](LICENSE).

Built by Cedar + Code · Powered by Pooch
