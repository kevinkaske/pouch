# Buy buttons on other pages

A product can have its own page outside Pouch, in plain HTML, PHP or anything else. If the page is on the same site as the
store (the same `https://www.example.com`, in any folder), shoppers can fill a cart there without leaving it, and it's the
same cart they see in the store.

```html
<script src="/shop/embed.js" defer></script>

<a href="/shop/buy/blue-mug" data-pouch-buy="blue-mug">Buy the Blue Mug</a>
<a href="/shop/cart" data-pouch-cart>Cart <span data-pouch-cart-count></span></a>
```

`/shop` is the folder Pouch is in; leave it out if Pouch is at the root of the site. The page needs no Pouch code, database
access or PHP.

| Attribute | What it does |
| --- | --- |
| `data-pouch-buy="blue-mug"` | Adds the product with this slug (the end of its address in the store) and opens the cart panel. |
| `data-pouch-variant="12"` | With `data-pouch-buy`: which variant of a product with options, by its id (from the API, or `?variant=` in the store). |
| `data-pouch-quantity="2"` | With `data-pouch-buy`: how many to add. 1 if it's left out. |
| `data-pouch-cart` | Opens the cart panel. |
| `data-pouch-cart-count` | Shows how many items are in the cart. Hidden while it's empty. |

Always give the link a real `href` too, as above: it's used when JavaScript is off or the store can't be reached. From your
own script, call `PouchCart.add('blue-mug')` or `PouchCart.open()`.

A product with options (and no `data-pouch-variant`), or a gift card, opens its page in the store, where the shopper chooses.

## Buy links

`/buy/{product slug}`, with an optional `?variant={id}`, puts the product in the cart and goes to checkout, or to the cart when
other things are in it. It works anywhere, including emails and other sites. Opening it twice doesn't add the product twice.

On a different site (another domain, or `shop.example.com` from `www.example.com`), browsers keep the cart's cookie private to
the store, so the panel can't work there. The script notices and leaves the links alone: they go to the store.

## Looks

The panel uses the store's colors from **Theme**, and the visitor's system font. Set a font with CSS on your page:

```css
[data-pouch-cart-panel] { --pouch-cart-font: "Inter", sans-serif; }
```

Your page's other styles don't affect the panel, and the panel's don't affect your page.

## Security policy

With a `Content-Security-Policy`, the page needs `script-src 'self'`, `connect-src 'self'` and `img-src 'self'` (or a
`default-src` with `'self'`). No inline styles or scripts are used. The cart can only be read by pages on the store's own
site, and changing it takes the session's CSRF token.

The script asks the store for the cart only after the visitor uses it, so pages can be cached as usual.
