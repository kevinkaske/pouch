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

> **Status: in development (0.1.0).** Pouch works end to end for a simple store, but it doesn't take online payments
> or send email yet, and the database schema may change before 1.0. See [what's included](#whats-included) and the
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
- Categories for organizing the storefront.
- Orders, with a simple workflow: *awaiting payment → paid → fulfilled*, or *cancelled* (which returns tracked stock).
  Add tracking details when you fulfill, and keep internal notes on each order's timeline.
- Dashboard with orders to act on, recent sales, and low-stock products.
- Settings for store name, currency, flat-rate shipping (with an optional free-shipping threshold), a single tax rate,
  payment instructions and the storefront's accent color.
- Multiple admins: add and remove admins, and change your own details and password. Sign-in has a limit on failed attempts.

**For shoppers (the storefront)**
- Home page, product listing with search and categories, and product pages.
- Search-engine friendly: page descriptions, link previews when shared, product structured data, and a generated sitemap.
- A cart that keeps up with stock: sold-out or removed products are taken out, and quantities are capped at what's available.
- Guest checkout. Each order gets a private page showing its status and, once shipped, its tracking details.

**Email**
- Order confirmations to shoppers, new-order alerts to the store, shipping emails with tracking, and admin password
  resets. Sent over SMTP with any email service.

**Not yet** — on the [roadmap](ROADMAP.md): online payments (orders are placed as *awaiting payment*, and you mark them
paid yourself), product variants, multiple images, customer accounts, discounts, shipping and
tax rules beyond a flat rate, and storefront themes.

## Requirements
- PHP 8.3 or newer, with the `mysqli` and `fileinfo` extensions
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
**Add sample products** to get a small catalog to experiment with. Sample products and categories are labelled as
sample data in the store and admin, and the dashboard has a button that removes them all.

Until you set up email, Pouch saves the emails it would send in `storage/mail/`, so you can read them while developing.

To serve Pouch on another address or port, set `APP_ADDRESS` in `.env` to match (for example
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
| `.env` | Environment and secrets: `APP_ENV` (`dev` or `prod`), `APP_ADDRESS`, `APP_TIMEZONE`, `JOB_KEY`, `MAIL_DSN`, `MAIL_FROM`, and the `DB_*` settings. See `.env.example`. |
| Admin → Settings | Store details: name, tagline, contact email, currency, shipping, tax, payment instructions, accent color, and whether the footer says “Powered by Pouch”. Saved in the database. |
| `config/config.php` | Platform options, using Pooch's [configuration settings](https://github.com/kevinkaske/pooch#configuration), plus Pouch's own (`pouch_*`): upload folder and size limit, and the sign-in attempt limit. |
| `config/routes.php` | Storefront and admin URLs. |

Pouch currently supports currencies with two decimal places: USD, CAD, AUD, NZD, EUR and GBP. Amounts are stored
as whole cents.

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
(up to 5 times), so run that job every few minutes in production.

### Scheduled jobs

| Job | What it does | Suggested schedule |
| --- | --- | --- |
| `send_email` | Retries emails that couldn't be sent straight away. | Every 5 minutes |
| `prune_login_attempts` | Deletes failed sign-in records older than a day. | Daily |
| `load_sample_data` | Adds the sample catalog. Safe to run more than once. | Never (run by hand) |

Run them with `vendor/bin/pooch-job <name>` from cron. See Pooch's [scheduled jobs](https://github.com/kevinkaske/pooch#scheduled-jobs).

## Project structure

```
pouch/
├── config/              # config.php (platform settings) and routes.php (URLs)
├── controllers/         # Storefront and admin controllers (admin_* require sign-in)
├── docs/BRANDING.md     # Brand guidelines: names, copy, colors, logo use
├── jobs/                # Scheduled tasks, run with vendor/bin/pooch-job
├── lib/pouch/           # Pouch's business logic: cart, orders, catalog, money, settings…
├── migrations/          # Database schema (Phinx)
├── pages/               # 404 and 500 pages
├── public/              # Web root: index.php, CSS, JavaScript, images, uploads
│   ├── assets/css/      # tokens.css (design tokens), base, admin and store styles
│   ├── assets/img/brand # Logo, icon and monochrome variants (SVG)
│   └── uploads/products # Product images uploaded in the admin (not in git)
├── tests/               # PHPUnit unit and integration tests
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

Set `MAIL_DSN` and `MAIL_FROM` too (see [Email](#email)), and schedule the `send_email` job.
Make sure the web server can write to `public/uploads/products`, and back that folder up along with the database.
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
