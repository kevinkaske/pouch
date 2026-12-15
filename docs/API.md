# API and webhooks

Pouch has a JSON API for connecting other apps and services, such as accounting, a warehouse or a spreadsheet sync,
and webhooks that tell them about orders and stock changes as they happen. Both are set up in **Admin → API**, which
only store owners can open.

## Keys

Make a key in **Admin → API**. It's shown once, so copy it then; Pouch stores only a hash of it. A key is either:

- **Read only:** can `GET` products, stock, orders and customers.
- **Read and write:** can also add and change products, change stock and fulfill orders.

Send it in the `Authorization` header on every request:

```shell
curl https://shop.example.com/api/v1 -H "Authorization: Bearer pouch_..."
```

```json
{"api_version": "v1", "store": {"name": "Sample Store", "currency": "USD", "url": "https://shop.example.com/"},
 "key": {"name": "Warehouse", "access": "write"}}
```

Anyone with a key can read every order and customer. Keep keys on servers, never in a web page or app that customers
download, and delete keys you no longer use. A deleted key stops working at once.

## Conventions

- Send and receive JSON (`Content-Type: application/json`). Fields you leave out of a change keep their value.
- Money is in minor units (cents) as whole numbers, in the store's currency: `"price_cents": 2800` is $28.00.
- Times are ISO 8601, such as `2026-12-12T16:28:38+00:00`. Filters such as `updated_since` accept the same.
- Lists take `?page=` and `?per_page=` (default 25, at most 100) and answer
  `{"data": [...], "meta": {"page": 1, "per_page": 25, "total": 76, "total_pages": 4}}`.
  Products and stock are listed oldest first; categories in the store's order; orders, customers, discounts and
  return requests newest first.
- Each key can make 120 requests a minute (set `POUCH_API_RATE_LIMIT`, or `0` for no limit). Every answer has
  `X-RateLimit-Limit`, `X-RateLimit-Remaining` and `X-RateLimit-Reset` (seconds until the count starts again).
- Single records answer `{"data": {...}}`.
- Errors answer with an HTTP status and
  `{"error": {"code": "invalid", "message": "Some fields need fixing.", "fields": {"price_cents": "..."}}}`.

| Status | Code | Meaning |
| --- | --- | --- |
| 400 | `invalid_json`, `invalid_filter` | The body isn't a JSON object, or a filter can't be read. |
| 401 | `unauthorized` | No key, or the key is wrong or was deleted. |
| 403 | `read_only` | A read-only key tried to change something. |
| 404 | `not_found` | No record has that id. |
| 405 | `method_not_allowed` | The URL doesn't take that method; the `Allow` header lists the ones it does. |
| 409 | `invalid_status` | The record can't move to that status, such as fulfilling an unpaid order. |
| 409 | `provider_unavailable` | A refund to the original payment needs a payment provider that isn't set up. |
| 422 | `invalid` | A field needs fixing; `fields` says which and why. |
| 429 | `rate_limited` | The key made too many requests this minute; wait for `Retry-After` seconds. |
| 502 | `refund_failed` | The payment provider refused the refund; `message` says why. |

## Endpoints

All paths start with `/api/v1`.

| Method | Path | What it does |
| --- | --- | --- |
| GET | `/api/v1` | Checks your key and shows the store's name and currency. |
| GET | `/products` | Lists products. Filters: `status` (`draft`, `active`, `archived`), `category_id`, `updated_since`. |
| POST | `/products` | Adds a product (write keys). |
| GET | `/products/{id}` | One product, with its variants and images. |
| PATCH | `/products/{id}` | Changes a product, including its options (write keys). `PUT` and `POST` work too. |
| GET | `/variants/{id}` | One variant. |
| PATCH | `/variants/{id}` | Changes a variant's price, SKU, stock, weight or image (write keys). |
| GET | `/products/{id}/images` | The product's images, in order. |
| POST | `/products/{id}/images` | Uploads an image (write keys). |
| GET | `/images/{id}` | One image. |
| PATCH | `/images/{id}` | Changes an image's alt text or position (write keys). |
| DELETE | `/images/{id}` | Deletes an image (write keys). |
| GET | `/inventory` | Stock for every product without variants and every variant. Filter: `sku`. |
| POST | `/inventory` | Sets or changes one item's stock (write keys). |
| GET | `/orders` | Lists orders. Filters: `status`, `email`, `customer_id`, `number`, `external_id`, `created_since`, `updated_since`. |
| POST | `/orders` | Makes an order, such as a sale in your shop or on a marketplace (write keys). |
| GET | `/orders/{id}` | One order. |
| POST | `/orders/{id}/fulfill` | Marks a paid order fulfilled, with optional tracking (write keys). |
| GET | `/orders/{id}/refunds` | The order's refunds. |
| POST | `/orders/{id}/refunds` | Refunds money or records returned items (write keys). |
| GET | `/categories` | Lists categories. |
| POST | `/categories` | Adds a category (write keys). |
| GET | `/categories/{id}` | One category. |
| PATCH | `/categories/{id}` | Changes a category (write keys). |
| DELETE | `/categories/{id}` | Deletes a category; its products are kept without one (write keys). |
| GET | `/discounts` | Lists discount codes. Filters: `code`, `active` (`true` or `false`). |
| POST | `/discounts` | Adds a discount code (write keys). |
| GET | `/discounts/{id}` | One discount code. |
| PATCH | `/discounts/{id}` | Changes a discount code (write keys). |
| DELETE | `/discounts/{id}` | Deletes a discount code; orders keep the code they used (write keys). |
| GET | `/returns` | Lists customers' return requests. Filters: `status`, `order_id`, `updated_since`. |
| GET | `/returns/{id}` | One return request. |
| POST | `/returns/{id}` | Approves or declines a request that's waiting (write keys). `PATCH` works too. |
| GET | `/reviews` | Lists product reviews. Filters: `status`, `product_id`, `updated_since`. |
| GET | `/reviews/{id}` | One review. |
| PATCH | `/reviews/{id}` | Approves, rejects or replies to a review (write keys). |
| DELETE | `/reviews/{id}` | Deletes a review (write keys). |
| GET | `/gift_cards` | Lists gift cards. Filters: `email`, `status` (`active`, `used_up`, `disabled`), `code`, `updated_since`. |
| POST | `/gift_cards` | Issues a gift card (write keys). |
| GET | `/gift_cards/{id}` | One gift card, with its balance changes. |
| PATCH | `/gift_cards/{id}` | Changes a card's balance, or disables or enables it (write keys). |
| GET | `/customers` | Lists customer accounts. Filters: `email`, `updated_since`. |
| GET | `/customers/{id}` | One customer account. |

### Products

```json
{
  "id": 7, "name": "Linen Apron", "handle": "linen-apron", "description": "…", "status": "active",
  "category": {"id": 2, "name": "Kitchen", "handle": "kitchen"},
  "url": "https://shop.example.com/products/linen-apron",
  "price_cents": 3200, "max_price_cents": 3600, "compare_at_cents": null,
  "sku": null, "track_inventory": true, "inventory": 12, "digital": false, "software": false,
  "update_months": null, "gift_card": false,
  "weight_grams": 300, "tax_class": {"id": 1, "name": "Reduced rate"},
  "options": ["Color", "Size"],
  "variants": [
    {"id": 1, "product_id": 7, "name": "Natural / S/M", "options": ["Natural", "S/M"], "price_cents": 3200,
     "compare_at_cents": null, "sku": "APRON-NAT-SM", "inventory": 8, "weight_grams": null, "image_id": 4}
  ],
  "images": [{"id": 4, "product_id": 7, "url": "https://shop.example.com/uploads/products/….jpg", "alt": "Apron on a hook", "position": 0}],
  "created_at": "…", "updated_at": "…"
}
```

For a product with variants, `price_cents` is the lowest variant price, `max_price_cents` the highest, and
`inventory` the total. Weights are in grams, whatever unit the store uses; a variant's `weight_grams` is `null` when
it uses its product's weight. `tax_class` is `null` for products taxed at the standard rate.

To add or change a product, send any of: `name`, `handle`, `description`, `price_cents`, `compare_at_cents`, `sku`,
`track_inventory`, `inventory`, `digital` (`true` for a download, with no shipping; upload its files in the admin),
`software` (`true` for a digital product with versions; publish its releases in the admin), `update_months` (how long
buyers of software get new versions, or `null` for good),
`status`, `category_id`, `weight_grams` and `tax_class_id` (a class from Admin → Taxes). New products need a `name` and `price_cents`, and start as
`draft` unless you send a `status`. The same rules apply as in the admin: handles and SKUs must be unique, and a
compare-at price must be above the price. Send `null` to clear `compare_at_cents`, `sku`, `category_id`, `weight_grams` or `tax_class_id`.

```shell
curl https://shop.example.com/api/v1/products -H "Authorization: Bearer pouch_..." \
  -H "Content-Type: application/json" \
  -d '{"name": "Enamel Mug", "price_cents": 1800, "sku": "MUG-1", "inventory": 24, "status": "active"}'
```

**Options and variants.** Send `options` with a new product, or to change one, as a list of up to 3 options with up to
20 choices each (choices can't contain commas):

```json
{"options": [{"name": "Size", "values": ["S", "M", "L"]}, {"name": "Color", "values": ["Black"]}]}
```

Every combination becomes a variant, as in the admin. New variants start at the product's price (or the lowest
variant price) with no stock. When you change options, variants whose choice you renamed keep their price, SKU and
stock (choices removed and added in the same request, in the same number, count as renamed, in order); variants
whose choice you removed are deleted. Send `"options": []` to remove a product's options. Then set each variant with
`PATCH /variants/{id}`: `price_cents`, `compare_at_cents`, `sku`, `inventory`, `weight_grams` (`null` uses the
product's weight) and `image_id` (one of the product's images, or `null`). Fields you leave out keep their value. A
product with variants takes its price, compare-at price and stock from them, so those can't be set on the product.

**Images.** `POST /products/{id}/images` adds an image to the end of the product's images (up to 10). Send the file as
the body, with its type, and the alt text in the address:

```shell
curl "https://shop.example.com/api/v1/products/7/images?alt=Apron%20on%20a%20hook" \
  -H "Authorization: Bearer pouch_..." -H "Content-Type: image/jpeg" --data-binary @apron.jpg
```

Or upload it as a form, as `image` and `alt` (`curl -F image=@apron.jpg -F alt="Apron on a hook"`). JPEG, PNG, WebP
and GIF work; images are checked by their contents, stripped of metadata and resized as in the admin. The answer is
the new image. `PATCH /images/{id}` changes `alt` and `position` (`0` is first; the first image is the product's main
one), and `DELETE /images/{id}` deletes one, which also unlinks it from variants.

### Stock

`GET /inventory` lists one row per product without variants and per variant:

```json
{"product_id": 7, "variant_id": 2, "name": "Linen Apron", "variant_name": "Natural / L/XL",
 "sku": "APRON-NAT-LXL", "track_inventory": true, "inventory": 5}
```

`POST /inventory` picks an item by `sku`, or by `product_id` (and `variant_id` for a variant), and sends either
`quantity` (the new stock level) or `adjust` (the change, such as `-2` or `10`):

```shell
curl https://shop.example.com/api/v1/inventory -H "Authorization: Bearer pouch_..." \
  -H "Content-Type: application/json" -d '{"sku": "APRON-NAT-LXL", "adjust": -3}'
```

Stock can't go below 0, and the product must track stock. Each change appears in the product's stock history as
"Changed through the API".

### Orders

```json
{
  "id": 2, "number": 1002, "status": "paid", "email": "riley@example.com", "customer_id": null,
  "shipping_address": {"name": "Riley Sample", "phone": null, "line1": "1 Elm St", "line2": null,
    "city": "Springfield", "region": "IL", "postal_code": "62701", "country": "US"},
  "notes": null, "currency": "USD", "subtotal_cents": 4800,
  "discount": {"code": "WELCOME10", "amount_cents": 480},
  "requires_shipping": true,
  "shipping": {"name": "Standard", "amount_cents": 500, "weight_grams": 1200},
  "tax": {"name": "Illinois", "rate_bps": 625, "amount_cents": 270, "included_in_prices": false},
  "total_cents": 5090, "gift_card_cents": 0, "due_cents": 5090, "refunded_cents": 1000, "dispute": null,
  "refunds": [{"id": 1, "amount_cents": 1000, "method": "stripe", "status": "succeeded", "reference": "re_…",
    "reason": "Chipped", "restocked": true, "items": [{"order_item_id": 3, "quantity": 1}], "created_at": "…"}],
  "payment": {"method": "stripe", "reference": "pi_…"},
  "tracking": null,
  "items": [{"id": 3, "product_id": 2, "variant_id": null, "digital": false, "software": false, "update_months": null, "gift_card": false, "name": "Zip Pouch", "variant_name": null,
    "sku": "ZIP-1", "unit_price_cents": 1600, "quantity": 3, "line_total_cents": 4800,
    "discount_cents": 0, "tax_cents": 396, "tax_rate_bps": 825}],
  "paid_at": "…", "fulfilled_at": null, "cancelled_at": null, "created_at": "…", "updated_at": "…"
}
```

Each item's `discount_cents` and `tax_cents` are its share of the order's discount and tax, and `tax_rate_bps` the
rate it paid (items can differ when products are in tax classes; the order's `tax.rate_bps` is then `0`). They're
`null` on orders placed before Pouch kept them.

`status` is `pending` (awaiting payment), `paid`, `fulfilled` or `cancelled`. `discount` is `null` without a code.
`gift_card_cents` is what a gift card (or store credit) paid, and `due_cents` the rest, paid online or by the store's
payment instructions. `payment.method` is `manual`, `stripe` or `paypal`; its `reference` is the provider's id for
the payment (a Stripe PaymentIntent or a PayPal capture), or for the latest attempt while the order is pending. A
refund's `method` is `store_credit` when it went onto a gift card. `requires_shipping` is
`false` when every item is a download: such an order is fulfilled as soon as it's paid.

**Making orders.** `POST /orders` makes an order from another system, such as a point of sale in your shop or a
marketplace. It's placed like a checkout order: stock is taken, discount and gift card codes are checked, the order
gets the next number, and `order.created` (and `order.paid`) webhooks are sent. Its payment method is `manual`.

```shell
curl https://shop.example.com/api/v1/orders -H "Authorization: Bearer pouch_..." \
  -H "Content-Type: application/json" -d '{
    "email": "pat@example.com", "name": "Pat Doe",
    "shipping_address": {"line1": "1 Main St", "city": "Springfield", "region": "IL", "postal_code": "62701", "country": "US"},
    "items": [{"sku": "APRON-NAT-SM", "quantity": 1}, {"product_id": 2, "quantity": 2, "unit_price_cents": 1500}],
    "payment": {"status": "paid", "reference": "mkt-88213"},
    "external_id": "marketplace-88213"
  }'
```

| Field | |
| --- | --- |
| `email`, `name` | Required. An order whose email has an account is linked to it. |
| `items` | Required, 1 to 50: each a `sku`, or a `product_id` (and `variant_id` for a variant), and a `quantity` (up to 99). Optional `unit_price_cents` sells it at your price instead of the store's. Products must be active and in stock. Gift card products can't be ordered here: issue a card with `POST /gift_cards`. |
| `shipping_address` | `line1`, `line2`, `city`, `region`, `postal_code` and `country`. Required for items that ship, unless you send your own `shipping` line. |
| `country`, `region` | Where the sale happened, for tax, when there's no `shipping_address`. `country` is then required. |
| `phone`, `notes` | Optional. |
| `shipping` | Optional. `{"rate_id": 3}` for one of the store's rates; or your own line, `{"name": "Local pickup", "amount_cents": 0}`. Left out, items that ship use the first rate for the address, as at checkout. |
| `discount_code`, `gift_card_code` | Optional, checked as at checkout. A gift card pays what it can. |
| `payment` | `{"status": "paid"}` (default) marks the order paid; `"pending"` leaves it awaiting payment, to mark paid in the admin. `reference` is your payment's id, kept as the order's `payment.reference`. |
| `fulfill` | `true` marks the paid order fulfilled straight away, such as a sale handed over in your shop. Default `false`. |
| `notify_customer` | `true` emails the customer an order confirmation. Default `false`, and the store isn't emailed about orders made here. |
| `external_id` | Optional: the order's id in your system, up to 100 characters. It's unique: a second order with the same one is refused with `409` and code `duplicate`, with the existing `order_id`, so retrying a request never makes the order twice. Filter with `GET /orders?external_id=`. |

The answer is the new order, with `201`. Problems with the body come back as `422` with `fields` named like
`items.0.quantity` or `shipping_address.city`. A discount code that doesn't apply, or an address the store doesn't
ship to, is a `422` with code `cannot_place`. The timeline shows that the order was made (and marked paid) through
the API, with the key's name.

`POST /orders/{id}/fulfill` marks a paid order fulfilled. Send `tracking_number`, `tracking_carrier` and `tracking_url`
(all optional) and `notify_customer` (default `true`, which sends the shipping email). The order's timeline says it
was fulfilled through the API, with the key's name.

Refunds work as on the admin's refund page. `POST /orders/{id}/refunds` takes:

| Field | |
| --- | --- |
| `amount_cents` | How much to refund. `0` records returned items without a refund. |
| `to` | `original` (default): back through the order's payment provider, or recorded as paid back by you for manual payments. `store_credit`: onto the order's gift card, or a new one. |
| `items` | Returned items, as `[{"order_item_id": 3, "quantity": 1}]`. Optional. |
| `restock` | `true` puts the returned items back in stock. Default `false`. |
| `reason` | Shown on the order's timeline. Optional. |
| `notify_customer` | Default `true`: emails the customer the refund. |
| `return_id` | An approved return request this refund settles: it's marked refunded. Optional. |

It answers `201` with the refund. When store credit made a new gift card, `gift_card_code` is its code, shown only
this once (the customer's email has it too when `notify_customer` is on).

### Categories

```json
{"id": 2, "name": "Kitchen", "handle": "kitchen", "description": "", "position": 0,
 "url": "https://shop.example.com/category/kitchen", "products_count": 12, "created_at": "…", "updated_at": "…"}
```

Send `name`, `handle` (made from the name when left out), `description` and `position` (lower comes first). New
categories need a `name`. To put a product in a category, set the product's `category_id`.

### Discounts

```json
{"id": 5, "code": "SPRING15", "kind": "percent", "percent_bps": 1500, "amount_cents": null,
 "min_subtotal_cents": 5000, "starts_on": "2027-03-01", "ends_on": "2027-03-31", "usage_limit": 100,
 "used_count": 12, "once_per_customer": true, "active": true, "created_at": "…", "updated_at": "…"}
```

`kind` is `percent` (send `percent_bps`, hundredths of a percent: `1500` is 15%), `fixed` (send `amount_cents`) or
`free_shipping`. `starts_on` and `ends_on` are whole days in the store's time zone. `usage_limit`, the dates and
`min_subtotal_cents` take `null` for none. New codes need `code` and `kind`, and are active unless you send
`"active": false`. Codes are stored in capitals.

### Return requests

```json
{"id": 7, "order_id": 41, "order_number": "1041", "status": "requested", "refund_to": "original",
 "reason": "Too small", "response": null, "refund_id": null, "exchange_order_id": null, "exchange_refund_cents": 0,
 "items": [{"order_item_id": 88, "name": "Linen Apron", "variant_name": "Natural / S/M", "quantity": 1,
   "exchange_variant_id": null}],
 "decided_at": null, "created_at": "…", "updated_at": "…"}
```

`status` is `requested`, `approved`, `declined`, `refunded` or `exchanged`. `refund_to` is what the customer asked for:
`original`, `store_credit` or `exchange`. For an exchange, each item's `exchange_variant_id` is the variant wanted
instead (`null` for the same item again). To answer one, `POST /returns/{id}` with `status` (`approved` or
`declined`), an optional `response` (the message to the customer, up to 500 characters) and `notify_customer`
(default `true`, which emails the customer, with your return instructions when approved). Then refund it with
`POST /orders/{id}/refunds` and `return_id`.

Approving an exchange makes a free replacement order, whose id is `exchange_order_id`; if an item is out of stock it
fails with `409` and `exchange_failed`, and the request stays `requested`. When the items arrive, record them with
`POST /orders/{id}/refunds`, `return_id` and the item quantities, with `amount` set to `exchange_refund_cents` (the
difference owed for a cheaper replacement, often 0). The request becomes `exchanged`.

### Reviews

`GET /reviews` lists product reviews, newest first. Filter with `status` (`pending`, `approved` or `rejected`),
`product_id` and `updated_since`.

```json
{"id": 12, "product_id": 2, "product_name": "Zip Pouch", "order_id": 41, "status": "pending", "rating": 4,
 "title": "Sturdy", "body": "Holds all my cables.", "name": "Pat D.", "email": "pat@example.com",
 "reply": null, "replied_at": null, "approved_at": null, "created_at": "…", "updated_at": "…"}
```

`name` is what the review is shown under; `email` is never shown in the store. `GET /reviews/{id}` gets one. To
moderate one, `PATCH /reviews/{id}` with `status` (`approved` or `rejected`) and/or `reply` (your public reply, up to
2,000 characters; empty or `null` removes it). `DELETE /reviews/{id}` deletes it. Only approved reviews show on the
product page and count toward its rating.

### Gift cards

```json
{"id": 9, "last4": "NPQR", "status": "active", "currency": "USD", "initial_cents": 2500, "balance_cents": 1800,
 "email": "friend@example.com", "note": null, "source": "api", "order_id": null, "disabled_at": null,
 "created_at": "…", "updated_at": "…",
 "transactions": [{"kind": "redeemed", "amount_cents": -700, "order_id": 41, "note": null, "created_at": "…"}]}
```

A card's code is secret: Pouch keeps only its last four characters. `status` is `active`, `used_up` or `disabled`.
`source` is how it was made: `admin`, `api`, `refund` (store credit) or `purchase` (bought in the store).
`transactions` (on `GET /gift_cards/{id}` only) are its balance changes, newest first: `issued`, `redeemed` (spent on
an order), `restored` (an unpaid order was cancelled), `refund` (store credit), `adjusted`, or
`replaced` (the store gave it a new code; the amount is 0).

`POST /gift_cards` issues one with `amount_cents` (required), `email` and `note` (optional). It's emailed to `email`
unless you send `"notify_customer": false`. The answer includes the card's `code`: it's only ever shown there, so
keep it or send it on. To look up a card someone gives you, such as at a till, use `GET /gift_cards?code=ABCD-EFGH-JKLM-NPQR`.

`PATCH /gift_cards/{id}` takes `disabled` (`true` stops it being spent, `false` allows it again), or `adjust_cents`
(such as `500` or `-500`) with a `note` saying why, which is kept in its history.

### Customers

Customers are shoppers with an account (see **Customers** in the admin). Guest orders have `customer_id: null`.

```json
{"id": 4, "email": "pat@example.com", "name": "Pat Sample", "phone": null, "address": {...},
 "orders_count": 3, "last_sign_in_at": "…", "created_at": "…", "updated_at": "…"}
```

## Webhooks

Add an endpoint in **Admin → API → Add endpoint**: an `https://` URL on your server, and the events to send it.

| Event | Sent when | `data` |
| --- | --- | --- |
| `order.created` | An order is placed (paid or not) | The order |
| `order.paid` | An order is paid, online or marked paid in the admin | The order |
| `order.fulfilled` | An order is fulfilled | The order |
| `order.cancelled` | An order is cancelled, by an admin or because online payment wasn't finished | The order |
| `order.refunded` | A refund is made or items are returned, from the admin or in the payment provider's dashboard | The order |
| `inventory.updated` | Stock changes for any reason: an order, a cancellation, an edit, an import or the API | A stock row, plus `change`, `reason` and `order_id` |
| `inventory.low` | A change takes stock from above the low-stock level (Settings → Inventory) to it or below | The same, plus `low_stock_threshold` |
| `return.requested` | A customer asks to return items | The return request |
| `return.updated` | A return request is approved, declined, refunded or exchanged | The return request |
| `review.created` | A customer reviews a product (it waits for approval) | The review |
| `ping` | You press **Send test event** | `{"webhook_id": 1}` |

Each event is a `POST` with a JSON body:

```json
{"id": "evt_3f2a…", "type": "order.paid", "created_at": "2026-12-12T16:28:47+00:00", "api_version": "v1",
 "data": {"id": 2, "number": 1002, "status": "paid", "...": "..."}}
```

and these headers:

| Header | Value |
| --- | --- |
| `Pouch-Event` | The event type, such as `order.paid` |
| `Pouch-Event-Id` | The event's `id`. The same event is never sent with two ids, so use it to ignore repeats. |
| `Pouch-Delivery` | This delivery's number, as shown in the admin |
| `Pouch-Signature` | `t=<unix time>,v1=<signature>` |

Answer with any `2xx` status within 10 seconds. Anything else is retried after 1 minute, 5 minutes, 30 minutes,
2 hours and 12 hours, then marked failed; you can send a failed event again from the endpoint's page, which also
shows each event's body and your endpoint's answer. Events are usually sent within a moment of the change. Retries
need the `send_webhooks` job scheduled (every minute). Events may arrive out of order, so compare `updated_at` or
fetch the order from the API when order matters.

### Checking signatures

The signature is the hex HMAC-SHA256 of `<t>.<raw body>`, keyed with the endpoint's signing secret (shown on its page
in the admin). Check it against the raw body, before parsing it, and refuse old timestamps:

```php
function pouchSignatureIsValid(string $body, string $header, string $secret, int $tolerance = 300): bool{
	if(preg_match('/^t=(\d+),v1=([a-f0-9]{64})$/', $header, $m) !== 1 || abs(time() - (int)$m[1]) > $tolerance){
		return false;
	}
	return hash_equals(hash_hmac('sha256', $m[1].'.'.$body, $secret), $m[2]);
}

$body = file_get_contents('php://input');
if(!pouchSignatureIsValid($body, $_SERVER['HTTP_POUCH_SIGNATURE'] ?? '', getenv('POUCH_WEBHOOK_SECRET'))){
	http_response_code(400);
	exit;
}
$event = json_decode($body, true);
```

```js
// Node.js
const crypto = require('crypto');
function pouchSignatureIsValid(body, header, secret, tolerance = 300) {
  const m = /^t=(\d+),v1=([a-f0-9]{64})$/.exec(header || '');
  if (!m || Math.abs(Date.now() / 1000 - Number(m[1])) > tolerance) return false;
  const expected = crypto.createHmac('sha256', secret).update(`${m[1]}.${body}`).digest('hex');
  return crypto.timingSafeEqual(Buffer.from(expected), Buffer.from(m[2]));
}
```

### Where events can go

Endpoints must use `https://` and a public address: Pouch checks the address when sending and won't send events to
`localhost` or private networks, and doesn't follow redirects. In development (`APP_ENV=dev`), `http://` and local
addresses are allowed so you can test with a server on your own machine; set `POUCH_WEBHOOKS_ALLOW_LOCAL=0` to turn
that off.

## Not yet

The API doesn't cover the store's settings, shipping zones, taxes or digital products' files yet; use the admin for those.
