# Plugins

Plugins add features to a Pouch store without changing Pouch's code. A plugin can:

- **Hear store events**, such as an order being paid, and act on them (send it to another service, say).
- **Answer requests** at its own address, `/plugins/{id}` and addresses under it, for services that call the store.
- **Add payment providers**, which shoppers choose at checkout alongside Stripe and PayPal.
- **Have settings** that the store owner fills in under **Admin → Plugins**.
- **Keep a little state**, such as when it last synced, and **rows of its own**, such as license keys.
- **Show buyers details of a software purchase**, such as a license key, and give software that updates itself
  short-lived download links.

Plugins aren't part of Pouch: each comes from its own repository. For example,
[ShipStation](https://github.com/kevinkaske/pouch_shipstation) connects a store to ShipStation as a Custom Store, and
[Square](https://github.com/kevinkaske/pouch_square) lets customers pay with Square.

> **Plugins are PHP code that runs inside Pouch, with the same access as Pouch.** They can read and change every
> order and customer. Only install plugins you trust, from people you trust.

## Installing a plugin

1. Put the plugin's folder in `plugins/`, usually by cloning its repository, for example
   `git clone https://github.com/kevinkaske/pouch_shipstation.git plugins/shipstation`. The folder name is the
   plugin's id (lowercase letters, numbers and dashes), so use the name the plugin's instructions give. Git ignores
   `plugins/`, so installed plugins aren't committed with Pouch.
2. In the admin, open **Plugins**, choose the plugin, fill in its settings and choose **Turn on**.

Only store owners can see the Plugins page. Turning a plugin off keeps its settings. If a plugin can't be loaded (its
folder is missing, or its code has an error), the Plugins page says why, and the rest of the store keeps working.

## Writing a plugin

A plugin is a folder with two files:

```
plugins/order-alerts/
├── plugin.json
└── plugin.php
```

`plugin.json` describes it:

```json
{
	"name": "Order alerts",
	"description": "Posts each paid order to a chat channel.",
	"version": "1.0.0",
	"author": "Your name",
	"url": "https://example.com/order-alerts",
	"class": "OrderAlertsPlugin"
}
```

`name` and `class` are required. Give your class a name that's unlikely to clash with another plugin's.

`plugin.php` defines the class, which extends `PouchPlugin`. Override only the methods you need:

```php
<?php
final class OrderAlertsPlugin extends PouchPlugin{
	//Fields on the plugin's settings page
	public function settingsFields(){
		return array(
			'webhook_url' => array('label' => 'Chat webhook URL', 'type' => 'secret', 'required' => true),
			'channel' => array('label' => 'Channel', 'default' => '#orders'),
		);
	}

	//Store events to hear, with the method that handles each
	public function events(){
		return array('order.paid' => 'orderPaid');
	}

	public function orderPaid(array $order, PouchPluginContext $context){
		$text = 'Order '.$order['number'].' was paid: '.PouchMoney::format($order['total_cents'], $order['currency']);
		//...post $text to $this->setting('webhook_url')...
		//Throw an exception if it fails, and Pouch tries again later
	}
}
```

### Settings

`settingsFields()` returns fields by name (lowercase letters, numbers and `_`). Each field can have:

| Key | Meaning |
| --- | --- |
| `label` | Required. The field's label. |
| `type` | `text` (the default), `secret`, `checkbox` or `select`. |
| `hint` | A line of help under the label. |
| `options` | For `select`: `value => label`. |
| `default` | The value before the owner saves one. |
| `required` | `true` if the plugin can't be turned on without it. |
| `max`, `min` | Length limits in characters. `max` is 200 if you leave it out. |

A `secret`, such as a password or API key, is never shown again once it's saved. Leaving it blank keeps the saved one.
Read a setting with `$this->setting('name')`, or all of them with `$this->settings()`.

For checks of your own, override `validateSettings(array $settings)` and return `array(field => message)`.

### Events

`events()` returns `array(event => method name)`. The events are the same as the
[webhook events](API.md#webhooks), and the data your method gets is the same object a webhook sends in `data`. For
example, an order from `order.paid` has `id`, `number`, `status`, `email`, `items`, `total_cents` and so on.

| Event | When |
| --- | --- |
| `order.created` | An order is placed |
| `order.paid` | An order is paid |
| `order.fulfilled` | An order is fulfilled |
| `order.cancelled` | An order is cancelled |
| `order.refunded` | An order is refunded, in full or in part, or items are returned |
| `inventory.updated` | Stock changes |
| `inventory.low` | Stock falls to the low-stock level |
| `return.requested` | A customer asks to return items |
| `return.updated` | A return request is approved, declined, refunded or exchanged |
| `review.created` | A customer reviews a product |

Events are saved with the change that caused them, so a change that's undone never reaches your plugin. Your method
runs after the response has gone to the browser. If it throws an exception, Pouch tries again after 1 minute,
5 minutes, 30 minutes, 2 hours and 12 hours, then marks the event failed. The plugin's admin page lists recent events
with any errors, and owners can run a failed event again. Retries need the `run_plugin_events` job (see
[Scheduled jobs](../README.md#scheduled-jobs)).

An event can run more than once (if your method fails after doing part of its work, or takes longer than 10 minutes
so another run picks it up, for example), so make handlers safe to repeat. `$context->event_id` stays the same across
runs, so you can keep the ids you've acted on in your plugin's state.

### Answering requests

A plugin that's on answers requests to `/plugins/{id}` and to addresses up to three parts under it, such as
`/plugins/{id}/check`, with any method, query string and body. Override `handleRequest()` and return a
`PouchPluginResponse`:

```php
public function handleRequest(PouchPluginRequest $request, PouchPluginContext $context){
	if(!hash_equals((string)$this->setting('token'), (string)$request->header('X-Token'))){
		return PouchPluginResponse::text(401, 'Unauthorized');
	}
	return PouchPluginResponse::json(array('ok' => true));
}
```

These requests have no session and no CSRF token, because other services make them. **Check who's calling** before
doing anything, as above.

`PouchPluginRequest` has `method`, `path` (what follows `/plugins/{id}/`, such as `check`, or `''`), `query` (and
`query($name)`, which returns a string or null), `headers` (and `header($name)`), `body` (up to 1 MB), `ip` (the
caller's address, as the web server saw it), and `username` and `password` from HTTP Basic authentication.

To limit how often something can be done, such as checking keys, call `$context->tooMany($name, $max, $seconds)`. It
counts one use of `$name` and returns true once there have been more than `$max` in the current window of `$seconds`
(up to a day):

```php
if($context->tooMany('ip:'.$request->ip, 60, 3600)){
	return PouchPluginResponse::json(array('error' => 'Too many requests.'), 429);
}
```
`PouchPluginResponse::text()`, `::json()` and `::xml()` make responses; add headers with `withHeader($name, $value)`.

### Payment providers

A plugin can add ways to pay. Return provider objects from `paymentProviders()`:

```php
public function paymentProviders(PouchPluginContext $context){
	return array(new AcmePayProvider($this->setting('api_key'), $this->setting('webhook_secret')));
}
```

Each provider is a class that implements `PouchPaymentProvider` (in `lib/pouch/payments.php`), the same interface
Pouch's Stripe and PayPal support use:

| Method | What it does |
| --- | --- |
| `id()` | A short id for URLs and orders, such as `acmepay`: up to 20 lowercase letters, digits, `-` and `_`. It can't be one Pouch uses (`manual`, `store_credit`, `stripe`, `paypal`) or another provider's. Don't change it once orders use it. |
| `name()` | The name shoppers and merchants see, such as `AcmePay`. |
| `isConfigured()` | True when the settings it needs are filled in. Until then, it isn't offered. |
| `start($order, $items, $settings, $return_url, $cancel_url, $previous)` | Starts a payment on the provider's own hosted page. Return `array('url' => …, 'reference' => …)`: Pouch sends the shopper to `url` and keeps `reference` (the provider's id for this attempt) on the order. Send the shopper back to `$return_url` when they finish and `$cancel_url` if they give up. `$previous` is the last attempt's reference, which you may reuse if it's still open. |
| `readWebhook($payload, $server)` | Called for each request to `/payments/webhook/{id}`. **Verify it really came from the provider** (a signature, usually) and throw `PouchPaymentException` if not. Return `null` for events Pouch doesn't need, or an event: `paid`, `failed` or `expired` for an attempt; `refunded` for a refund made in the provider's dashboard (give the refund's own id and amount when you can, so it's matched by id); `refund_failed` when a refund the provider accepted fails later; or `disputed` when the customer disputes the payment with their bank, and again as that moves on. The comments in `payments.php` list each event's fields. Throw `PouchPaymentUnknownException` when the webhook is genuine but you couldn't read it now (a lookup at the provider failed): Pouch answers 503, so the provider sends it again. |
| `dashboardUrl($payment_reference)` | A link to the payment in the provider's dashboard, or `null`. |

Pouch does the rest: it only marks an order paid when a `paid` event's amount and currency match what's due, ignores
repeats, takes stock, records the timeline and sends the emails.

To let merchants refund from the order page, also implement `PouchRefundingProvider`: `refund($payment_reference,
$amount_cents, $idempotency_key)` returns `array('reference' => …, 'status' => 'succeeded' | 'pending')`. Pass the
idempotency key to the provider, because Pouch sends a refund again with the same key if it didn't hear back. Throw
`PouchPaymentUnknownException` when you can't tell whether the provider got the request (no answer, or an error on its
side), and `PouchPaymentException` when it clearly refused.

If Pouch takes the payment after the shopper approves it (as with PayPal), or the provider can be asked what became
of an attempt, also implement `PouchCapturingProvider`. The shopper comes back to `/payments/complete/{id}`, where
`capture($reference)` takes the payment (or just reports it, if the provider already took it) and returns a `paid` or
`failed` event, or `null` while it's still processing. `$reference` is the `token` query parameter the provider adds
to the address, or the order's latest attempt if it adds none. Then, once a day, the `check_payments` job calls
`check($reference)` for attempts that never finished: return a `paid` event if it was paid after all, `expired` to
cancel the order and free its stock (stop the attempt at the provider first, so it can't be paid later), or `null` to
ask again later.

The [Square plugin](https://github.com/kevinkaske/pouch_square) is a complete example. Once the plugin is on and its
provider is set up, the owner turns the provider on under **Settings → Payment**, which
also shows its webhook address. If the plugin is turned off, checkout stops offering the provider, and its webhooks
and refunds stop working until it's on again: turn the provider off in Settings first, and wait for unpaid orders to
finish. Never collect card details in Pouch itself: send shoppers to the provider's page.

### The context

Event handlers and `handleRequest()` get a `PouchPluginContext`:

| | |
| --- | --- |
| `$context->db` | The database ([MysqliDb](https://github.com/ThingEngineer/PHP-MySQLi-Database-Class)). |
| `$context->settings` | The store's settings, such as `store_name` and `currency`. |
| `$context->config` | Pouch's `$config`. |
| `$context->url($path = '')` | The plugin's full address, such as `https://shop.example.com/plugins/order-alerts`, or one under it: `url('check')`. |
| `$context->state()`, `$context->saveState(array)` | The plugin's own saved values. `saveState` merges into what's there. |
| `$context->stateOnce($name, $value)` | Saves `$value` under `$name` unless something is saved there already, in one step, and returns what's saved. For a value made once and kept, such as an id, so two requests at once agree on it. |
| `$context->records($kind)` | The plugin's own rows of one kind: see [Keeping records](#keeping-records). |
| `$context->tooMany($name, $max, $seconds)` | Counts a use and says whether there have been too many: see [Answering requests](#answering-requests). |
| `$context->event_id` | While handling an event, the event's id. It's the same each time the event is tried, so a plugin whose work mustn't happen twice can note the ids it has acted on in its state. Otherwise `null`. |
| `$context->notify($email, ...)` | Sends a customer email from `PouchNotifications`, such as `notify('orderShipped', $order_id)`. |

Plugins can use Pouch's classes in `lib/pouch/`. These are the most useful, and the ones Pouch keeps stable:

- `PouchApi::order($db, $order_row)` turns an order row into the API's order object.
- `PouchOrders::changeStatus()`, `updateTracking()` and `addNote()` change an order and record it on the order's
  timeline.
- `PouchMoney::format()` and `PouchMoney::toDecimalString()` format amounts, which are always whole cents.
- `PouchReleases::forItem()`, `latest()` and `signedUrl()` for software: see [Software purchases](#software-purchases).

### Keeping records

`$context->state()` is one small set of values. For rows, such as a license key for each purchase, use
`$context->records($kind)`, where `$kind` is your own name for a set (a-z, 0-9 and `_`, up to 32 characters). Each
record has a key (up to 191 characters), an array of data (up to 64 KB as JSON) and, if it belongs to a purchase, an
order item id:

| | |
| --- | --- |
| `get($key)` | The record, as `array('key', 'data', 'order_item_id', 'created_at', 'updated_at')`, or null. |
| `add($key, $data, $order_item_id = null)` | Saves a new record. Returns false, changing nothing, if one has this key already, so two requests at once can't both make it. |
| `put($key, $data, $order_item_id = null)` | Saves a record, replacing one with the same key. |
| `delete($key)` | Deletes it. True if there was one. |
| `forItem($order_item_id)` | A purchase's records, oldest first. |
| `latest($limit = 50, $offset = 0)` and `count()` | For listing them, such as on your admin page. |

Other plugins' records, and your other kinds, are separate. Pouch keeps records when a plugin is turned off. To find a
record by something secret, such as a license key a customer sends, use a hash of it as the key
(`hash('sha256', $license_key)`), so the database doesn't hold what someone could use.

### Software purchases

For software products (products with **Software** ticked, which have releases), a plugin can show buyers details of their purchase, such as a license
key, and can let software that updates itself download new versions.

**Details for buyers.** Override `purchaseDetails(array $purchase, PouchPluginContext $context)` and return rows of
`array('label' => ..., 'value' => ..., 'hint' => ...)` in plain text. Pouch shows them with the purchase on the buyer's order page,
in **My Library**, in the emails with the downloads, and to the store on the order's admin page. `$purchase` has `order_id`, `order_number`, `item_id`,
`product_id`, `product_slug`, `name`, `variant_name`, `access`, `problem` and `updates_until`. The order email can be
sent before your `order.paid` handler runs, so make what you show here when it's first needed, in a way that's safe to
repeat: `records()->add()` keeps the first if two requests make one at once. Keep it quick, as it runs while the page
or email is made.

**What a purchase may download.** `PouchReleases::forItem($db, $order_item_id)` returns `array($order, $entry)`, or
null if there's no such software purchase. `$entry` has:

- `access`: null when the buyer may download, or why not: `unpaid`, `cancelled`, `refunded`, `disputed` (the payment
  is being disputed, or the dispute was lost) or `revoked` (the store turned the purchase's downloads off);
- `problem`: the same, as a message for the buyer;
- `updates_until`: when updates end, or null if they don't;
- `releases`: the published releases the buyer may download, newest first (none while `access` isn't null). After
  updates end, the newest of these is the last one from before then. Withdrawn releases are left out.

It's worked out from the order each time, so refunds, disputes and downloads turned off apply at once. To say what's
out whether or not someone may have it, use `PouchReleases::latest($db, $product_id)`.

**Download links.** `PouchReleases::signedUrl($context->config, $item_id, $release_id, $seconds)` makes a link that
downloads one release without signing in, for up to `$seconds` (a day at most), such as for an updater to fetch in the
background. Each use checks the purchase again, as above, and counts as a download on the order. The links are signed
with a key made from the server's `JOB_KEY`, so it returns null without a `JOB_KEY` of at least 16 characters, and
changing `JOB_KEY` ends every link. A link that's no good answers 403 with a short reason in plain text.

### The admin page

Besides the settings form, a plugin's admin page can show:

- **Setup steps:** `setupSteps(PouchPluginContext $context)` returns a list of plain-text steps.
- **Details:** `adminDetails(PouchPluginContext $context)` returns rows of `array('label' => ..., 'value' => ...,
  'hint' => ..., 'copy' => true)`. With `copy`, the value gets a copy button, which is useful for an address to paste
  elsewhere.

### Testing a plugin

Make your plugin's class with its settings and call its methods:

```php
require_once ROOT.'/plugins/order-alerts/plugin.php';
$plugin = new OrderAlertsPlugin('order-alerts', array('name' => 'Order alerts'), ROOT.'/plugins/order-alerts', array('channel' => '#test'));
$response = $plugin->handleRequest(new PouchPluginRequest('GET', array('name' => 'Pat')), new PouchPluginContext($db, 'order-alerts', array(), array()));
```

The [ShipStation plugin](https://github.com/kevinkaske/pouch_shipstation) has tests that do this, run with Pouch's
PHPUnit and test database. Copy its `tests/bootstrap.php` to load Pouch from a plugin's own repository.

### Publishing a plugin

Keep each plugin in its own repository, with `plugin.json` and `plugin.php` at the top, so it can be cloned straight
into `plugins/`. Say in its README which folder name to clone it as.

