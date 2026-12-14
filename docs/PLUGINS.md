# Plugins

Plugins add features to a Pouch store without changing Pouch's code. A plugin can:

- **Hear store events**, such as an order being paid, and act on them (send it to another service, say).
- **Answer requests** at its own address, `/plugins/{id}`, for services that call the store.
- **Have settings** that the store owner fills in under **Admin → Plugins**.
- **Keep a little state**, such as when it last synced.

Pouch comes with one plugin, [ShipStation](#shipstation). It's off until an owner turns it on.

> **Plugins are PHP code that runs inside Pouch, with the same access as Pouch.** They can read and change every
> order and customer. Only install plugins you trust, from people you trust.

## Installing a plugin

1. Put the plugin's folder in `plugins/`, for example `plugins/shipstation/`. The folder name is the plugin's id:
   lowercase letters, numbers and dashes.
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

An event can run more than once (if your method fails after doing part of its work, for example), so make handlers
safe to repeat.

### Answering requests

A plugin that's on answers requests to `/plugins/{id}`, with any method, query string and body. Override
`handleRequest()` and return a `PouchPluginResponse`:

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

`PouchPluginRequest` has `method`, `query` (and `query($name)`, which returns a string or null), `headers` (and
`header($name)`), `body` (up to 1 MB), and `username` and `password` from HTTP Basic authentication.
`PouchPluginResponse::text()`, `::json()` and `::xml()` make responses; add headers with `withHeader($name, $value)`.

### The context

Event handlers and `handleRequest()` get a `PouchPluginContext`:

| | |
| --- | --- |
| `$context->db` | The database ([MysqliDb](https://github.com/ThingEngineer/PHP-MySQLi-Database-Class)). |
| `$context->settings` | The store's settings, such as `store_name` and `currency`. |
| `$context->config` | Pouch's `$config`. |
| `$context->url()` | The plugin's full address, such as `https://shop.example.com/plugins/order-alerts`. |
| `$context->state()`, `$context->saveState(array)` | The plugin's own saved values. `saveState` merges into what's there. |
| `$context->notify($email, ...)` | Sends a customer email from `PouchNotifications`, such as `notify('orderShipped', $order_id)`. |

Plugins can use Pouch's classes in `lib/pouch/`. These are the most useful, and the ones Pouch keeps stable:

- `PouchApi::order($db, $order_row)` turns an order row into the API's order object.
- `PouchOrders::changeStatus()`, `updateTracking()` and `addNote()` change an order and record it on the order's
  timeline.
- `PouchMoney::format()` and `PouchMoney::toDecimalString()` format amounts, which are always whole cents.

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

Pouch's own tests do this for the ShipStation plugin, in `tests/Unit/ShipStationTest.php` and
`tests/Integration/ShipStationOrdersTest.php`.

## ShipStation

The ShipStation plugin connects the store to [ShipStation](https://www.shipstation.com) as a **Custom Store**:

- ShipStation downloads paid orders that need shipping from the store. It gets the items, with SKUs, weights, pictures
  and options; the shipping address; and the shipping method that was chosen.
- When you make a label in ShipStation, ShipStation tells the store. The order is marked fulfilled, with the carrier,
  tracking number and a tracking link for USPS, UPS, FedEx and DHL. The customer gets the "Your order has shipped"
  email, unless you turn that off.

To set it up:

1. In the admin, open **Plugins → ShipStation**. Choose a username and a password (at least 16 characters), save, and
   choose **Turn on**.
2. In ShipStation, open **Settings → Selling Channels → Store Setup**, choose **Connect a Store**, then
   **Custom Store**.
3. Paste the **URL to custom XML page** from the plugin's page, and enter the same username and password.
4. Enter the order statuses as Pouch names them:

   | ShipStation | Pouch |
   | --- | --- |
   | Awaiting Payment | `pending` |
   | Awaiting Shipment | `paid` |
   | Shipped | `fulfilled` |
   | Cancelled | `cancelled` |
   | On-Hold | `on-hold` (Pouch doesn't use it) |

5. Test the connection and connect.

ShipStation downloads orders on its own schedule. Choose **Update All Stores** in ShipStation to fetch them now. The
plugin's page shows when ShipStation last downloaded orders and last sent a shipment.

Notes:

- The store must be reachable from the internet over `https://`, so ShipStation can call it.
- Only orders that are paid (or were paid and then cancelled) and have something to ship are sent. Downloads and gift
  cards are left off the item list. A discount is sent as a negative line so the items add up to the order total.
- Weights are sent in grams, from each product or variant as it is now.
- Orders are matched by their order number. If ShipStation reports a shipment for an order that's unpaid or cancelled,
  Pouch leaves the order as it is, notes the shipment on the order's timeline, and tells ShipStation it was refused.
