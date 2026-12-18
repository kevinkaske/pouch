# Changelog

Pouch is in early development. Until 1.0, minor versions may change the database schema and break compatibility;
each release says how to upgrade.

## Unreleased

- The order's admin page shows what plugins add to each software purchase, such as a license key and the sites using it.
- Buy buttons and a cart on any page of your site: add `embed.js` and mark links with `data-pouch-buy`. The cart opens in
  a panel, shares the store's cart and colors, and works on pages with a strict security policy. `/buy/{product slug}` links
  put a product in the cart and go to checkout. See docs/EMBED.md.
- Software products: versioned releases with notes (draft, published, withdrawn), updates for a number of months or for
  good, and a library for signed-in customers at `/library`. In the API, products and order items have `software` and
  `update_months`. Themes that override `orders/show`, `products/show`, `cart/index` or `account/_account` should compare
  their copies. Run the migrations.
- Payment disputes: with Stripe's `charge.dispute.*` events added to its webhook, an order whose payment is disputed shows
  on the dashboard, and its downloads pause until the dispute is settled. Payment plugins can send `disputed` events. Add
  `refund.failed` too: a Stripe refund that fails later stops counting as refunded.
- Sign-in codes: admins can ask for a code from an authenticator app after their password, under **Your account**, with
  single-use recovery codes. Run `composer install` (it adds chillerlan/php-qrcode) and the migrations.
- For plugins that serve software, such as license keys and automatic updates: plugins can keep rows of their own
  (`$context->records()`), limit how often something is done (`$context->tooMany()`), answer at addresses under
  `/plugins/{id}/`, and show buyers details of a purchase on the order page, in My Library and in its emails
  (`purchaseDetails()`). `PouchReleases::forItem()` says what a purchase may download now, and `signedUrl()` makes a
  short-lived download link that works without signing in. Run the migrations. Themes that override
  `library/_software` should compare their copy.
- Setting up a store on a public server takes the `JOB_KEY` from `.env`, so nobody else can create the owner account first.
- A `migrate` job runs migrations on hosts without a shell. The dashboard says when email is off or failing.
- A store in a folder: `APP_ADDRESS` can include it (`https://www.example.com/shop`).
- Plugins can add payment providers. A plugin returns provider objects from `paymentProviders()` (the same
  `PouchPaymentProvider` interface as Stripe and PayPal, plus refunds and capturing if it supports them); once the
  plugin is on, the owner turns the provider on under **Settings → Payment**, and checkout offers it. Webhooks go to
  `/payments/webhook/{id}` as for the built-in providers. See docs/PLUGINS.md. The first is
  [Square](https://github.com/kevinkaske/pouch_square).
- A capturing payment provider's return page works without the provider adding its reference to the address: the
  order's latest attempt is used.
- Payment providers can match refunds by the provider's refund id (`refund_cents` on a `refunded` event), so a refund
  made in the provider's dashboard is counted even while one of Pouch's is pending, and can report a refund that fails
  later (`refund_failed`): it stops counting, any returned items stay returned, and the order's timeline says so.
  Events that arrive before Pouch has saved the refund they're about are asked for again. A webhook the provider
  couldn't be asked about gets a 503, so it's sent again.
- A shopper is never sent to pay an order that was cancelled (by the payment check job, say) while their payment
  was being started, and the check job never cancels an order whose shopper has just started a new attempt.
- A refund that fails at the provider moves its returned items (and the return) onto a "no money moved" record, and
  says when the order's gift cards include disabled ones.
- An email whose last attempt was cut
  off no longer stays "sending" forever. Email subjects made too long by product, customer or store names are shortened.
- Requires pooch_images 0.2 (`composer update`; no migration): cut-short GIFs are refused, GIFs are saved without
  comments and hidden data, and Pooch 1.9.3, where a database query that fails no longer breaks the ones after it.
- Customer sign-in links are now handled by [pooch_signin_passwordless](https://github.com/kevinkaske/pooch_signin_passwordless)
  (`composer install` and `vendor/bin/phinx migrate`; links sent before the update stop working). Requests sent at the
  same moment can't get past the hourly limit, and the confirm page says which email is signing in.
- Gift cards: **Issue a replacement code** on a card's page makes a new code, stops the old one working at once (also for
  carts that already have it), and emails the new one. The balance and history stay, with who replaced it and when. The
  dashboard and the Gift cards page list cards whose email was given up on, with a **Resend** button while the
  email's text is kept (2 days). Run the new migrations (`vendor/bin/phinx migrate`). Shoppers with a gift card in their
  cart during the update enter its code again.
- Requires pooch_mail 0.4 (`composer install`): an email's text is cleared once it's sent, or 2 days after it's given up
  on, since it can hold sign-in links and gift card codes. A new migration clears the text of emails already sent.
  Keep the `send_email` job running. Backups made before the update still hold the text.
- Plugins can save a value once with `$context->stateOnce()`, so two requests at once agree on it.
- Security review fixes:
  - Admin sign-in also locks out guessing spread across many addresses (one email from any address) or many emails (one
    address on any email), at four times the usual limit. Run the new migration (`vendor/bin/phinx migrate`), which
    adds an index for it.
  - Changing an admin's sign-in email now asks for their current password, and the old address gets an email saying
    it changed.
  - When `APP_ENV` isn't set, a real web server (Apache, or nginx with PHP-FPM) now runs Pouch as `prod`, so a
    forgotten setting no longer shows PHP errors to visitors or lets webhooks reach local addresses. Jobs and other
    commands do too when `APP_ADDRESS` names a real site; PHP's built-in server and local commands still default to
    `dev`.
  - One visitor can ask for at most 10 customer sign-in links an hour (across any emails), so the sign-in form can't
    be used to send the store's email to endless addresses. Run the new migration. The `prune_login_attempts` job
    also deletes sign-in and password reset links older than a day.
  - CSV exports also neutralize cells that start with a tab or carriage return, which spreadsheets can read as
    formulas.
- Bug fixes from the review:
  - A free item that ships (a $0 sample, say) now pays for shipping; before, shipping was dropped whenever the
    subtotal was zero.
  - Gift cards bought in the store: their emails are saved with the cards, so if sending stops partway the
    `send_email` job sends the rest. Before, a code could be lost. Cart reminders and review requests are saved the
    same way.
  - The `check_payments` job moves on from attempts the provider keeps failing to answer, so they can't hold up
    later orders.
  - A plugin event that runs longer than 10 minutes can be picked up by another run, but a late run no longer
    overwrites the newer result. Plugins get `$context->event_id` to tell events they've already handled.
  - A PayPal payment's reference is saved with the order's paid status, so refunds always use the capture (before,
    a request that stopped in between could leave the checkout's id).
  - Online refunds are safe when something goes wrong partway:
    - If Stripe or PayPal can't be reached, or fails on its side, the refund stays set aside (it may have gone
      through) and the `check_payments` job sends it again with the same idempotency key, so it's refunded once. A
      refund the provider turns down is freed to try again.
    - A refund that was saved but never sent (the request stopped) is sent by the same job.
    - A refund is recorded once, even if two runs send it, and a late error can't undo one that went through. Closing
      its return and emailing the customer happen in the same step, so a recovered refund does both.
    - After 23 hours a refund isn't sent again (the provider may have forgotten the key). The order page asks the
      merchant to check with the provider and click **It went through** or **It didn't go through**.
    - An error while the job sends a refund again doesn't free it either (the first try may have gone through); it
      stays set aside until a resend works or the merchant settles it.
    - Gift cards bought on an order are only disabled for a full refund once the refunds are confirmed, not while
      one is still waiting to reach the provider.
    - Refunds on one order settle one after another (the order is locked first), so two finishing at once still
      see each other, and an answer from Stripe or PayPal without the refund's id counts as no answer.
    - Run the new migrations.
  - Each order's confirmation (and the store's new-order email) is sent once, saved with a mark on the order. If a
    request stops after an order is paid online but before its emails are saved, the `check_payments` job sends them.
    Run the new migrations (existing orders count as confirmed, except online checkouts still waiting for payment).
  - Refunds suggested for returns of an item's units one at a time now add up to exactly what the line cost.
  - PayPal: a product named, or with a SKU of, "0" no longer stops the payment.
  - A product URL made from a long name no longer ends in a dash (which made the product fail to save).
- Requires pooch_mail 0.2 (`composer update kevinkaske/pooch_mail`), for saving an email in the same transaction as
  the change it's about.
- Requires Pooch 1.9 (`composer update kevinkaske/pooch`). Webhooks and the PayPal client now make their requests
  with Pooch's `PoochHttp`, and webhooks keep refusing addresses on the server's own network (each address a name
  points to is checked, and only those are connected to). Plugin requests are read with Pooch's `PoochRequest`, which
  also finds HTTP Basic credentials that Apache passes as `REDIRECT_HTTP_AUTHORIZATION`.
- Plugins: add features without changing Pouch's code. A plugin is a folder in `plugins/` that store owners turn on
  and set up under **Admin → Plugins**. Plugins can act on store events (the webhook events, retried when they fail),
  answer requests at `/plugins/{id}`, and keep settings and state. See docs/PLUGINS.md. Run the new migration
  (`vendor/bin/phinx migrate`), and schedule the `run_plugin_events` job if you use a plugin that listens for events.
  Plugins live in their own repositories and are cloned into `plugins/`, which git ignores. The first is
  [ShipStation](https://github.com/kevinkaske/pouch_shipstation): ShipStation downloads paid orders that need shipping,
  and when it makes a label, the order is marked fulfilled with tracking.
- Admin: a dark mode. Each admin chooses Light, Dark or Match your device under **Your account → Appearance**, or
  flips between light and dark with the switch at the bottom of the sidebar. Badge,
  message and button colors are now tokens with dark versions; see the Dark mode section of docs/BRANDING.md.
  Run the new migration (`vendor/bin/phinx migrate`).
- Dark mode: every theme has dark colors too, with its own defaults, which merchants can change on the Theme page
  (with a light/dark preview). Choose whether the store is light, dark, or follows each shopper's device, and
  optionally show a light/dark switch in the header that remembers the shopper's choice. Settings has an optional
  logo for dark mode. Developer themes can set `dark_colors` in theme.json.
- Themes: choose a theme's accent, background and text colors, with a live preview. Each theme keeps its own colors,
  and Pouch works out the rest of the palette (muted text, panels, borders, form fields), so dark stores work too.
  Colors that would be hard to read are refused. Developer themes can set their default colors, add colors of their
  own (`--store-color-<name>`) or lock their colors; see docs/THEMES.md. Email buttons use dark text when the accent
  is light.
- Emails: the store's logo, when it has one, replaces the store name at the top of every email.
- Settings: the logo moved from the Theme page to Settings, next to a new tab icon: the icon on the store's browser
  tabs, bookmarks and phone home screens, in place of the Pouch icon. Any image works; it's fitted into a square.
- Sample data: the sample catalog now has ten products in three categories, each with product images. Most come in
  colors or sizes (each color shows its own image), with sale prices, low stock, a sold-out choice and a gift card in
  $25, $50 and $100 amounts.
- Orders: mark an order fulfilled with optional tracking details (carrier, number and link), which customers see on
  their order page. The order page shows whether an order is awaiting payment, paid, shipped or cancelled.
- Orders: a timeline of everything that happened to an order (placed, paid, fulfilled, cancelled, tracking changes),
  showing which admin did it, plus internal notes that only admins see.
- Admins: add and remove admins under **Admins**, and change your own name, email and password under **Your account**.
  Changing your password signs you out everywhere else, and removing an admin signs them out at once.
- SEO: storefront pages have meta descriptions, canonical links and Open Graph tags for link previews, and product
  pages include structured data (price and availability). `/sitemap.xml` and `/robots.txt` are generated, and cart,
  checkout, order and search pages aren't indexed. A new **Store description** setting is used for the home page.
- Products: up to 10 images each, uploaded several at a time, with alt text and a choice of order. The first image
  is used in listings. Product pages show a gallery. Existing images move over automatically.
- Email, sent over SMTP with Symfony Mailer (set `MAIL_DSN` and `MAIL_FROM`): order confirmations to shoppers,
  new-order alerts to the store, shipping emails with tracking, and admin password resets ("Forgot your
  password?"). Emails that can't be sent are retried by the new `send_email` job. In development without SMTP,
  emails are saved in `storage/mail/`. Settings shows whether email is set up and can send a test email.
- Online payments with Stripe Checkout, behind a pluggable payment provider interface. Shoppers pay on Stripe's hosted
  page; signed webhooks mark orders paid (after checking the amount), record failed payments, and cancel orders whose
  checkout expired. Shoppers can pay later from their order page. With online payment, order emails are sent once
  the payment is confirmed. Choose it in **Settings → Payment** once `STRIPE_SECRET_KEY` and `STRIPE_WEBHOOK_SECRET`
  are set. Manual payment is still the default.
- Product options and variants. A product can have up to 3 options (such as Size and Color); every combination is
  a variant with its own price, compare-at price, SKU, stock and image. The product page has a picker for each
  option that updates the price, stock and image, and works without JavaScript too. The cart, checkout, orders,
  emails and low-stock list show the variant, stock is taken from and returned to the variant, and listings show
  "From" the lowest price. Sample data includes a product with options. Products without options are unchanged.
- Discount codes (Admin → Discounts): a percentage or amount off the subtotal, or free shipping, with an optional
  minimum subtotal, start and end dates, total usage limit, and once per customer (by email). Shoppers apply a
  code in their cart; it's checked again when the order is placed, and tax is charged on the discounted subtotal.
  Orders, emails and the admin show the code and amount, and cancelling an order gives its use back.
- Stock history: every stock change (orders, cancellations, admin edits and new products) is recorded with the
  stock afterwards and who made it, and shown on the product's admin page.
- Low-stock alerts: a low-stock level in Settings → Inventory (default 3) drives the dashboard list, and an email
  goes to the store when an order brings a product or variant down to it. It can be turned off.
- CSV export for products (one row per variant) and orders (all, or one status), with formula-safe cells.
- CSV import for products: matched by handle, adds and updates products, variants and categories, and records
  stock changes in the history. Rows are all checked first and nothing is saved if any has a problem. Reads
  Excel's semicolon and Windows-1252 files.
- Shipping zones replace the flat shipping rate: zones of countries, US states, Canadian provinces or Australian
  states, each with named rates and an optional free-shipping amount. Shoppers choose a rate at checkout, and places
  outside every zone can't check out. The free-shipping amount now counts the order after discounts.
- Tax rates by country and by state or province replace the single tax rate, with settings for taxing shipping and for
  prices that include tax. Orders record the shipping method, tax name, rate and whether tax was included.
- Checkout asks for the country first, uses a list of states or provinces for the US, Canada and Australia, and updates
  shipping choices and totals as the address changes. The cart shows totals before shipping and tax.
- Upgrading moves your flat shipping rate into an "Everywhere" zone and your tax rate into an "Everywhere else" rate,
  so totals don't change until you edit them.
- Optional customer accounts. Shoppers sign in with a one-time email link (single use, 30 minutes, at most three an
  hour), confirmed with a button so email link scanners can't use it up. Accounts show order history and keep an
  address that fills in checkout; orders placed with the same email join the account. Shoppers can delete their
  account. A Customers page in the admin lists accounts with order counts and paid totals, and links to their orders.
- Reports: sales, orders, average order and items sold for the last 7, 30 or 90 days or 12 months, compared with the
  previous period; a sales chart by day or month with hover details and a table view; best sellers; a breakdown of
  discounts, shipping and tax; and a CSV export. Reports count paid and fulfilled orders in the store's currency.
- Staff roles: Owner (everything), Manager (everything except admins, payments and store settings) and Staff
  (orders, products and categories). Owners choose a role when adding an admin and can change it from the Admins
  page; a store always keeps at least one owner. The admin menu shows only the pages a role can open, and every
  page and action checks the role. Existing admins become owners on upgrade.
- Storefront themes: a new **Theme** page (owners and managers) to pick a theme (Classic, Boutique or Bold), set the
  accent color, upload a logo, write a homepage banner (heading, text, button and image), and add footer text. The
  accent color and "Powered by Pouch" option move there from Settings. Developers can add their own themes in
  `themes/`, with a `theme.css` and copies of any storefront views to override; see `docs/THEMES.md`. The storefront
  layout is now split into `layouts/_store_head`, `_store_header` and `_store_footer` partials, and storefront views
  include partials with `storePartial()` so themes can replace them.
- API: a JSON API at `/api/v1` for products (list, add, change), stock (list, set, adjust), orders (list, fulfill with
  tracking) and customers. Owners make read-only or read-and-write keys in the new **API** page; only a hash of each
  key is stored. See `docs/API.md`.
- Webhooks: send signed events (`order.created`, `order.paid`, `order.fulfilled`, `order.cancelled`,
  `inventory.updated`, `inventory.low`) to your own endpoints. Events are queued with the change that caused them,
  sent as the request ends, and retried by the new `send_webhooks` job (schedule it every minute) for about 14 hours.
  Each endpoint's page shows recent events, their bodies and your endpoint's answers, and can send a test event or
  resend a failed one. Endpoints must be public `https://` addresses outside development.
- Refunds and returns: a **Refund** button on paid orders (owners and managers) for full or partial refunds. Online
  payments are refunded through Stripe; manual ones are recorded as paid back. Choose returned items to suggest the
  amount (with discount and tax), put them back in stock, and email the customer. Orders show what was refunded, and
  refunds made in Stripe's dashboard are recorded too (add the `charge.refunded` event to your Stripe webhook).
  Reports show refunds made in the period, the order CSV has a Refunded column, the API shows refunds, and a new
  `order.refunded` webhook event announces them.
- Images: product images get 400px and 1000px copies when uploaded (phone photos are turned upright), and the
  storefront and admin use them, so pages load much less. Run `vendor/bin/pooch-job resize_images` once after
  upgrading to make copies of existing images. Needs PHP's `gd` extension; without it, originals are shown as before.
- Tax classes: add classes such as "Reduced rate" or "Exempt" on the Taxes page, give them rates by place, and choose
  a class on each product. A class without a rate for an address pays the standard rate. Orders with mixed rates show
  "Tax" (or the shared tax name) without a percentage. Each order line now keeps its share of the discount and tax,
  so refund suggestions are exact; the API shows these, and products' `tax_class`.
- Weight-based shipping: products and variants have an optional weight (a variant without one uses its product's),
  entered in the store's weight unit (Settings; pounds by default). Shipping rates can be limited to a range of order
  weights, and checkout only offers the rates that fit, or says the order can't be shipped. Orders record their
  weight, shown on the admin order page. The product CSV has a `Weight (g)` column, and the API takes `weight_grams`.
- Email is now sent by [pooch_mail](https://github.com/kevinkaske/pooch_mail), the email package for Pooch apps,
  instead of Pouch's own code. Each email is claimed before sending, so two requests or jobs never send it twice. The
  `send_email` job now also deletes emails sent more than 30 days ago. In `config/config.php`, `mail_dsn` and
  `mail_from` became `$config['mail']['dsn']` and `['from']`; `MAIL_DSN` and `MAIL_FROM` work as before.
- Image uploads are now handled by [pooch_images](https://github.com/kevinkaske/pooch_images), the image package for
  Pooch apps. Uploaded images are now saved without their metadata (such as where a phone photo was taken) and turned
  upright, and images over 40 megapixels are refused. Paths and resized copies are unchanged. PHP's `gd` extension is
  now required. In `config/config.php`, `pouch_upload_dir`, `pouch_store_upload_dir` and `pouch_upload_max_bytes`
  became `$config['images']` (`max_bytes` and `sizes`).
- Pouch now needs Pooch 1.7, which provides the form error helpers (`errorSummary()`, `fieldError()` and
  `fieldErrorAttrs()`) Pouch used to define itself.
- Gift cards and store credit: issue gift cards under **Gift cards** (owners and managers) and email the code to the
  customer, or refund an order as store credit, either back onto the gift card it was paid with or onto a new one.
  Shoppers enter a card's code in their cart, and at checkout the card pays what it can; the rest is paid online or
  by the store's payment instructions, and a card that covers the whole order pays for it. Codes are random (16
  characters), shown once, and stored only as a hash. Each card keeps a history; admins can change a balance (with a
  reason) or disable a lost card. Cancelling an unpaid order gives its gift card amount back. The API shows each
  order's `gift_card_cents` and `due_cents`, and store credit refunds have the `store_credit` method.
- Return requests: customers ask to return items from their order page, within a return window set in **Settings →
  Returns** (30 days after the order ships, or is paid if it isn't shipped; 0 turns it off). They choose the items,
  say why, and pick a refund or store credit. The store gets an email, and the new **Returns** page and the
  dashboard list requests waiting. Approve or decline on the order page, with an optional message: the customer is
  emailed, and approving also sends the store's return instructions (a new setting). **Refund this return** opens the
  refund form with the items, amount and refund method filled in, and marks the request refunded.
- Cart reminders: turn on **Settings → Cart reminders** to email shoppers who give their email at checkout but don't
  order. Each checkout gets one reminder after a delay you choose (4 hours by default; none for checkouts over 3 days
  old), listing the cart with a link that puts it back in the shopper's cart. Checkout tells shoppers about it, and
  every reminder has a link to stop them. Orders placed after a reminder are marked as recovered, on their timeline
  and on the new **Abandoned checkouts** page (from Orders), which also shows reminders sent and paid recovered
  orders. Run the new `send_cart_reminders` job every 15 minutes; saved checkouts are deleted after 30 days, and when
  a customer deletes their account.
- Digital products: tick **Digital product** on a product and upload its files (up to 10, 200 MB each by default,
  set in `$config['downloads']`; PHP's upload limits apply too). Files are kept in `storage/downloads/`, outside
  `public/`, so they're only reachable through a buyer's download link. A cart of downloads checks out with just a
  name, email, country and region (for tax), and no shipping; a mixed cart ships only the physical items. Once an
  order is paid, its download links appear on the order page and in the confirmation email (or a "downloads ready"
  email when the store marks a manual order paid), and an order of only downloads is fulfilled automatically.
  **Settings → Downloads** sets how many times each file can be downloaded (5 by default) and for how many days (30).
  Cancelled and fully refunded orders lose their downloads, and downloads can't be returned through the return form.
  The API has `digital` on products and order items, and `requires_shipping` on orders.
- API: categories and discount codes (list, add, change, delete), refunds (`POST /orders/{id}/refunds`, to the
  original payment or store credit, with returned items and restocking), and customers' return requests (list, and
  approve or decline). New webhook events `return.requested` and `return.updated`. See docs/API.md.
- API: each key can make 120 requests a minute (`POUCH_API_RATE_LIMIT`; `0` turns it off). Over it, the API answers
  `429` with `Retry-After`, and every answer has `X-RateLimit-*` headers.
- Products: renaming an option's choice (say "Sm" to "Small") keeps its variants' price, SKU, stock and image.
  Choices removed and added in the same save, in the same number, count as renamed, in order. Adding an option after
  the existing ones keeps the variants too, as its first choice.
- Catalog filters and search: all-products, category and search pages have a **Filter and sort** panel. Shoppers
  narrow by price range, in stock, and option choices (each option with two or more choices among the products
  listed, such as Color or Size, with counts); choices and stock must hold for the same variant. Sort by name,
  newest, price either way or best selling (paid and fulfilled orders), or best match when searching. Every filter is
  in the address (`?color=Black&in_stock=1&sort=newest`), so it works without JavaScript; filtered and sorted pages
  aren't indexed by search engines. Search now also matches option values and variant SKUs, and ranks products
  whose name matches first, using MySQL full-text search on names and descriptions, with plain matching for short
  words and SKUs. Listings show how many products they have.
- PayPal Checkout, a second online payment provider. Shoppers approve the payment on PayPal's page and come back
  to the store, which takes it, checks the amount and marks the order paid. A verified `CHECKOUT.ORDER.APPROVED`
  webhook does the same if they don't come back. Refunds go through PayPal from the order page, refunds made in
  PayPal are recorded, and gift cards can pay part of an order. A new hourly `check_payments` job asks PayPal about
  payments started over a day ago: approved ones are taken, and abandoned orders are cancelled, which returns their
  stock. Set `PAYPAL_CLIENT_ID`, `PAYPAL_CLIENT_SECRET` and `PAYPAL_WEBHOOK_ID` (and `PAYPAL_ENVIRONMENT=live` when
  ready).
- Payments: **Settings → Payment** now turns each online provider on or off, and checkout lets shoppers choose
  between them when more than one is on. With none on, orders use manual payment, as before. The old single choice
  moves over automatically.
- API: `POST /orders` makes orders from a point of sale or marketplace, placed like checkout orders (stock taken,
  codes checked, webhooks sent). They're marked paid unless `payment.status` is `pending`, can be fulfilled at once,
  and take the caller's own prices and shipping line. A unique `external_id` (also a filter) makes retries safe. A
  customer confirmation is sent only when asked.
- API: products take `options` (creating and renaming variants as the admin does), `PATCH /variants/{id}` changes a
  variant's price, SKU, stock, weight and image, and product images can be uploaded (as the body or a form),
  reordered, given alt text and deleted. Products' images and variants now include their ids.
- API: gift cards can be listed (by email, status or code), read with their history, issued (the code is shown once),
  adjusted and disabled. Reviews are now listed in the endpoint table too.
- Product reviews: once an order is fulfilled, its page links to a review page where the customer rates each product
  (1–5 stars), with an optional title, their review and the name to show it under (first name and last initial to
  start). The store is emailed about each new review, which waits on the new **Reviews** admin page to be approved or
  rejected; you can reply in public or delete it. Product pages show the average rating under the name, and a Reviews
  section with a breakdown by stars and the 20 newest reviews, marked "Verified buyer"; the rating and reviews go into
  the product's structured data for search engines. Settings has a Reviews section to turn reviews off, and to email
  customers asking for a review some days after their order is fulfilled (off by default; needs the new
  `send_review_requests` job). The API lists, moderates, replies to and deletes reviews, and there's a
  `review.created` webhook. Staff can moderate reviews.
- The returns list can show exchanged requests.
- Exchanges: on the return form, customers can ask for an exchange, choosing another variant of each item (at the
  same price or less) or the same item again. Approving it makes a free replacement order, linked both ways, with
  the customer's address and free shipping, holding its stock; it's marked paid and ready to ship, and the approval
  email links to it. If anything is out of stock, the approval stops and the request keeps waiting. When the items
  arrive, **Record the return** fills in the refund form with the difference owed for a cheaper replacement (often
  nothing), and the request becomes Exchanged. The API shows `exchange` requests, their replacement order and the
  difference, and approves them the same way.
- The sample Gift Card product is now a real gift card.
- Gift cards in the store: tick **Gift card** on a product, and its price (or each variant's, with an option such as
  Amount) is the card's value. Shoppers add the recipient's email, and optionally their name, who it's from, a message
  and a send date (up to a year ahead); each recipient is its own cart line. Gift cards aren't shipped, taxed,
  discounted or stock-tracked, and can't be paid for with a gift card. Once the order is paid, Pouch issues each card
  and emails the code to the recipient (only they ever see it), and tells the buyer it was sent; cards with a later
  send date go out with the new `send_gift_cards` job (run it hourly). Order pages and the admin show each card's
  recipient and status. Refunding a gift card cancels it if it hasn't been sent, or disables it. The API shows
  `gift_card` on products and order items.
- Refunds no longer say returned items went back in stock when they don't track stock.
- Pooch 1.8: downloads are sent with its `sendFile()`, so they're streamed in chunks and can be handed to the web
  server (`$config['send_file_header']`, X-Sendfile or X-Accel-Redirect) instead of PHP.
- Fixed: the Settings page showed the new return window empty and couldn't be saved until it was filled in. Its
  fields now come from the settings validator, so new settings can't be left out.
- Fixed: finishing a refund also wrote its order's refunded total onto every other order. Upgrading recounts each
  order's refunded total from its own refunds.
- Run `composer install` and `vendor/bin/phinx migrate` to upgrade. Admins who are signed in during the upgrade are signed out once.

## 0.1.0 (unreleased)

First working version.

- First-run setup that creates the admin account and names the store, with optional sample data.
- Admin: dashboard, products (with one image each, inventory and draft/active/archived status), categories, orders
  (awaiting payment → paid → fulfilled, or cancelled with stock returned) and store settings.
- Storefront: home page, product listing with search and categories, product pages, session cart and guest checkout.
- Orders take stock in a database transaction, so the last item can't be sold twice.
- Manual payment only: orders are placed as "awaiting payment" with the merchant's payment instructions.
- Flat-rate shipping with an optional free-shipping threshold, and a single tax rate.
- Pouch design tokens, logo set and favicon. Storefront colors are separate from the admin's and set per store.
- Unit tests, and integration tests that run against MySQL.
