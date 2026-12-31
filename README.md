# AskMerra for Magento 2

Connects a Magento 2.4 store to [AskMerra](https://askmerra.com), the AI shopping assistant that
answers shoppers' questions and recommends products from your catalog.

- **Catalog sync, two ways** - per store view, choose **Push API** (changes reach AskMerra within
  about a minute) or **Product feed** (a JSON or Google Shopping XML file AskMerra downloads).
- **Only what changed** - built for catalogs of 50,000+ products. Product, price and stock changes
  are picked up by Magento's change log (imports, ERP integrations and direct SQL included); only
  products whose content changed are rebuilt and sent. Feed files are rewritten from stored entries
  in seconds, never rebuilt from scratch.
- **You choose what AskMerra knows** - pick the product attributes to send (skin type, ingredients,
  size, colour...), the brand attribute, the description, images, product types, visibility, stock
  rules and excluded categories, or hide single products.
- **The chat on your storefront** - the widget script goes into the `<head>` of every page, from the
  settings (script URL + site key): Luma, Hyvä and Breeze through the layout, ScandiPWA by adding it
  to the PWA's page; other headless storefronts read the settings over GraphQL.
- **Add to cart from the chat**, into the real Magento cart, with the mini cart refreshing.
- **Orders in the chat** (off by default) - a customer who is signed in can ask where their own order
  is, track the parcel, and buy a product again. See [Orders in the chat](#orders-in-the-chat).
- **Sales attribution** - orders are reported (with the shopper's analytics consent) so AskMerra can
  show the sales the assistant helped with.
- **Admin tools** - connection check, sync status page with errors and actions, product payload
  preview, a products grid action, CLI commands, an admin warning when AskMerra refuses the key.

## Requirements

- Magento Open Source / Adobe Commerce 2.4.4 or later, PHP 8.1 - 8.5 (tested on 2.4.7-p4 with ScandiPWA on
  PHP 8.3, and 2.4.9 with Luma on PHP 8.4 and with Hyvä 1.5 on PHP 8.5)
- Magento cron running every minute (`bin/magento cron:run`)
- An AskMerra shop with its keys (AskMerra dashboard > API keys): the **secret key** (`sk_live_...`)
  for the Push API, the **site key** (`pk_live_...`) for the widget

## Install

The module is installed with Composer from its public GitHub repository. Add the repository and the
install preference to the project's `composer.json` (merge them into the `repositories` and `config`
sections it already has):

```json
"repositories": {
    "askmerra": {
        "type": "vcs",
        "url": "https://github.com/clogg74/askmerra-magento2.git",
        "no-api": true
    }
},
"config": {
    "preferred-install": {
        "askmerra/*": "source",
        "*": "dist"
    }
}
```

With `no-api` and the `source` preference, Composer clones the repository over HTTPS and never calls
the GitHub API for it: servers need no GitHub token or SSH key, and API rate limits or an old token
configured on the server do not get in the way.

```bash
composer require askmerra/magento2-connector:^1.0
bin/magento module:enable AskMerra_Connector
bin/magento setup:upgrade
bin/magento setup:di:compile                 # production mode
bin/magento setup:static-content:deploy      # production mode
bin/magento cache:flush
```

Releases are Git tags (`v1.0.0`); Composer picks the versions from them. Updating:
`composer update askmerra/magento2-connector`.

`composer config repositories.askmerra vcs https://github.com/clogg74/askmerra-magento2.git` also adds
the repository, but recent Composer versions rewrite the whole `repositories` section into a list when
they do; editing `composer.json` keeps the diff to these lines.

`setup:upgrade` creates three tables, the **Hide from AskMerra** product attribute, the secret part of
the feed URLs, and puts the **AskMerra product sync** indexer on **Update by Schedule**.

## Set up (5 minutes)

1. **Stores > Configuration > AskMerra > AI Shopping Assistant**, at the scope of the store view
   (or website) to connect:
   - **Enable AskMerra**: Yes
   - **Secret key** and **Site key** from the AskMerra dashboard
   - **Check connection** - checks the keys as typed, before saving
2. **Catalog**: choose **How AskMerra gets the catalog**, the **Product attributes to include** and
   the **Brand attribute**. Save.
3. Push API: products start flowing within a minute. Product feed: copy the **Feed URL** shown under
   *Product feed* into AskMerra (Catalog > Add source > Feed URL) once it says *Published*.
4. In AskMerra, add the store's domain to the widget's allowed domains. The chat appears on the
   storefront (see [Storefront](#storefront) for headless stores).
5. Follow it under **Marketing > AskMerra > Sync status**.

One AskMerra shop has one currency. Store views in another currency (or another brand) connect to
their own AskMerra shop: switch the configuration scope to that store view and enter its keys there.
Store views in the same currency but another language can share a shop: each sends its own language.

## How the sync works

```
 product saved / imported / ERP SQL / stock change
        |  database triggers (Magento change log, "Update by Schedule")
        v
 askmerra_products_cl --(indexer cron)--> askmerra_queue (store view, product)
        |                                     ^  daily check: missing products, products that left the
        |                                     |  catalog, special prices and catalog rules starting or
        |                                     |  ending today; weekly full rebuild (configurable)
        |                                     |  every 15 min: products that sold out through orders
        v
 askmerra_process_queue (cron, every minute, up to 50 s)
        |  build the product as AskMerra sees it, hash it, compare with askmerra_product_state
        |  unchanged -> nothing is sent
        +--> Push API store view:  batchUpsert (up to 500 per call, 10 MB) / batchDelete
        +--> Feed store view:      store the finished entry, mark the feed changed
                                         |
                       askmerra_feed_generate (cron, configurable) - writes the file from the
                       stored entries, only when something changed, never half built
```

- **Change detection** - triggers on the product tables (attributes, websites, categories, media,
  stock items, product relations, catalog rule prices) fill Magento's change log, so changes made by
  imports, ERP integrations or plain SQL are seen like admin saves. Variants queue their configurable,
  bundle or grouped product.
- **Stock** - orders change what can be bought through MSI reservations without touching a product
  row; a light check every 15 minutes compares each product's salable state with what was sent.
- **Dates** - a special price or catalog price rule that starts or ends today changes no row; the
  daily check (at **Daily maintenance at**) queues those products. A full catalog rule reindex is
  compared before/after, and products whose rule price changed are queued.
- **Only changed content is sent** - every product is built, hashed and compared with what AskMerra
  has. A full rebuild of 50,000 products sends nothing when nothing changed. This matters: AskMerra
  re-reads a product with AI (billed usage) when its name, description, categories, brand or
  attributes change.
- **Removals** - products that are deleted, disabled, hidden, out of stock (when excluded) or moved
  out of the website are removed from AskMerra; the daily check also catches products that left the
  catalog in ways no trigger saw.
- **Failures** - every kind of failure is handled and recovers by itself:
  - a product AskMerra rejects is marked failed with AskMerra's message (status page), as is a
    product too large to send or one with the same SKU as another product AskMerra has;
  - when AskMerra does not answer, the store view pauses with growing pauses (1 minute ... 6 hours)
    and resumes by itself, without giving up on any product;
  - a rate limit pauses the store view as long as AskMerra asks; a request too large is split;
  - a refused key pauses the store view, shows an admin warning and resumes by itself once the key
    works;
  - a product edited while it is being sent is sent again with the edit; an old copy (another id or
    language) is removed before the new one is recorded, and never when another product has that id.
- **Feed safety** - AskMerra deactivates every product missing from a feed, so a store view's first
  feed is written only once its whole catalog is ready, and a file is never published with products
  missing.
- **Switching between Push API and feed** (in the admin, with `config:set` or a deployed config) -
  noticed within a minute; the whole catalog is sent again the new way, the new feed is published
  once complete, and the feed file of a store view that no longer uses a feed is deleted. Remove the
  source you no longer use in the AskMerra dashboard.
- **A new key or store settings** - a new secret key or API URL (from a test shop to the live one,
  say) sends the whole catalog to the new AskMerra shop. A change to the locale, currencies, base
  URLs, URL suffix or tax display of a store view rebuilds its catalog within a minute, and only the
  products it changed are sent. Both are noticed however the configuration changes (admin,
  `config:set`, a deployed `config.php`).

Measured on a 1,145-product catalog: building and comparing every product takes about 2 seconds; a
feed file is written from stored entries in 0.3 seconds; the stock check takes 0.06 seconds.

## Settings

All settings are per store view unless marked *global*.

| Group | Setting | What it does |
| --- | --- | --- |
| Connection | Enable AskMerra | Turns everything on for the scope |
| | Secret key | Push API key, stored encrypted, never sent to the browser |
| | Site key | Public widget key |
| | Language | `Automatic` uses the store view locale (ro_RO -> ro); AskMerra serves en, ro, it, fr, de, es |
| Catalog | How AskMerra gets the catalog | **Push API** (recommended) or **Product feed** |
| | Product identifier | Product ID (recommended, never changes) or SKU. Changing it replaces the catalog in AskMerra |
| | Product attributes to include | Multi-select of every product attribute; sent under their store view labels. Dropdowns become their labels, multi-selects lists, yes/no booleans |
| | Brand attribute | Sent as the product's brand |
| | Description | Description, short description, or both; HTML, Page Builder markup and widget codes are removed |
| | Include variant options | Configurable products: the sizes/colours a shopper can pick become attributes |
| | Images per product | 1-20, main image first |
| | Product types / visibility | Which products are sent |
| | Include out-of-stock products | Yes (recommended): AskMerra knows them but does not recommend them |
| | Send stock quantity | Simple, virtual and downloadable products |
| | Exclude categories | Category IDs; subcategories too. Single products: **Hide from AskMerra** on the product |
| Sync | Products per request | *global*, 1-500 |
| | Daily maintenance at | *global*, server time |
| | Full rebuild | *global*, weekly (Sunday), daily, monthly or never |
| Product feed | Format | JSON (all attributes) or Google Shopping XML (standard attributes; also usable in Google Merchant Center) |
| | Regenerate the feed | *global*, every 1, 3, 6, 8, 12 or 24 hours (written only when something changed) |
| | Feed URLs | Per store view, ready to copy |
| Storefront widget | Show the chat widget | Adds the script to the `<head>` of every page |
| | Widget script URL | The `src` of AskMerra's snippet (dashboard > Install); with the site key it makes the snippet |
| | Position, Open on page load, Show on the checkout page (No) | |
| | Know the product being viewed | Product pages tell the assistant which product the shopper is looking at |
| | Add to cart from the chat / After adding to cart | Into the Magento cart; products with options open their page |
| | Report orders to AskMerra | Order number, total and products - no name, e-mail or address |
| | Analytics consent | Automatic (Google Consent Mode / Tag Manager), Magento cookie notice, Not needed, Manual. Without Google Consent Mode on the site, Automatic never gets consent and no order is reported: choose another mode |
| Orders in the chat | Let signed-in customers ask about their orders | No by default. Read [Orders in the chat](#orders-in-the-chat) first; flush the page cache after changing it |
| | Recent orders the assistant sees / Orders not older than | 1-10 (5) / 3, 6, 12 (default) or 24 months, or no limit. An order number reaches older orders too, within the period |
| | Include the ordered products / "Buy again" button | With No, product names stay in Magento: the assistant sees where an order is, not what was in it |
| | Order status in the chat | AskMerra's clear wording, or the store's own status names |
| | Statuses that mean "delivered" | None by default: see [Statuses](#statuses) |
| | Where tracking is kept | Magento shipments, or order fields: see [Tracking written by an ERP](#tracking-written-by-an-erp) |
| | Tracking pages of the couriers | A link with `{number}` per courier, for tracking numbers that come without one |
| | Access time | 5-60 minutes (15): how long the pass to a customer's orders is valid |
| Advanced | API URL | Only for an AskMerra test environment |
| | Request timeout, Debug log | *global*; the debug log writes every request to `var/log/askmerra.log` |

Saving catalog or connection settings rebuilds the affected store views' catalog (still sending only
what changed).

## Admin

- **Marketing > AskMerra > Sync status** - per store view: products in AskMerra, waiting, failed,
  last sent, daily check and full rebuild results, the feed file, the latest errors with links to the
  products, and the actions *Send changes now*, *Write the feed now*, *Retry failed products*,
  *Run the daily check now*, *Full rebuild*, *Give the feeds new URLs* and *Remove its products from
  AskMerra* (for store views that stopped syncing). **Preview a product** shows any product exactly
  as AskMerra receives it, or why it is not sent, and whether AskMerra has the latest version.
- **Catalog > Products > Actions > Send to AskMerra now** queues the selected products.
- **Hide from AskMerra** (product page, AskMerra group, per store view).
- An admin warning appears when AskMerra refuses a store view's key, and the status page warns when
  cron is not running or the indexer is not on *Update by Schedule*.

## Command line

```bash
bin/magento askmerra:test                      # checks every store view's keys
bin/magento askmerra:status                    # what the Sync status page shows
bin/magento askmerra:sync                      # sends the queue now instead of waiting for cron
bin/magento askmerra:sync --rebuild            # first sync of a large catalog, with progress
bin/magento askmerra:sync --check              # runs the daily check first
bin/magento askmerra:sync --product=24-MB01,57 # only these products (ids or SKUs)
bin/magento askmerra:sync --retry-failed --store=default --time=300
bin/magento askmerra:feed:generate [--force]   # writes the feed files now
bin/magento askmerra:payload 24-MB01 --store=default   # a product as AskMerra receives it
bin/magento askmerra:remove --store=default    # takes a store view's products out of AskMerra
bin/magento askmerra:orders:new-secret         # ends every pass to customers' orders at once
```

## Storefront

### Luma, Hyvä, Breeze

Nothing to do: with **Show the chat widget** on and a site key set, every page has the AskMerra script
in its `<head>` (layout container `head.additional`, `async`: it never delays the page) with the store
view's site key and language. On product pages the assistant knows the product. The chat stays off
the checkout page unless asked for; other one-step checkouts can be added in `etc/frontend/di.xml`
(`checkoutActions`).

`view/frontend/web/js/storefront.js` (plain JavaScript, no RequireJS) connects the chat to Magento:

- **Add to cart** - `POST /askmerra/cart/add` with the form key. Simple and virtual products go into
  the cart (the mini cart refreshes: Luma customer data, Hyvä `reload-customer-section-data`);
  products with options, out of stock or with required custom options open their page.
  `document` receives an `askmerra:cart-added` event for themes that open a cart drawer, with
  `detail: {externalId, sku, name, cartQty}` (`cartQty`: the items in the cart after the add). The
  handler resolves `true` once the product is in the cart, so the chat's button shows it was added.
- **Orders** - on the success page the order is passed to `AskMerra.trackPurchase()`; AskMerra sends
  it once the shopper's analytics consent allows it.
- **Consent** - *Magento cookie notice* grants it when the shopper accepts the notice.

The widget script and API hosts are allowed in Magento's Content Security Policy
(`etc/csp_whitelist.xml`, plus the hosts set under Advanced). If the chat shows an avatar from
another host, allow it in `img-src`.

### ScandiPWA

ScandiPWA serves its own HTML page instead of Magento's layout, so the module adds the same script to
the `<head>` of that page (`Plugin\View\AddWidgetToHead`, before the full page cache stores it).
Nothing to change in the theme for the chat to show. The settings the PWA needs are in
`window.AskMerraMagento`: `singlePageApp: true`, `addToCart`, `afterAdd`, `productIdentifier`.

[Orders in the chat](#orders-in-the-chat) need neither the extension below nor a build: the chat asks
Magento's GraphQL who is signed in, with the sign-in the PWA keeps in the browser.

The cart and the order success page live in the PWA. The ScandiPWA extension in
[`scandipwa/`](scandipwa/README.md) (`@askmerra/scandipwa`, shipped in this Composer package) connects
them - two lines in the theme's `package.json`, then build the theme:

- **Add to cart** from the chat with the PWA's own cart (mini cart, notifications and cart
  customizations as with the PWA's own button); products with options open their page.
- **The cart icon and mini cart** also show products the AskMerra widget adds by itself (with the
  chat's add to cart turned off here): the PWA reads its cart again on the widget's
  `askmerra:cart-added` event.
- **Orders** reported on the checkout success step.
- **The product being viewed**, once the AskMerra widget offers `AskMerra.setProduct()` (the widget
  reads `productId` only when it starts, and a single-page app changes product without loading a
  page).

### Other headless storefronts (PWA Studio...)

The storefront loads the widget itself; Magento gives it the settings:

```graphql
{
  askMerraWidgetConfig {
    enabled script_url site_key locale position open_on_load api_url
    product_identifier product_context add_to_cart after_add_to_cart track_purchases consent_mode
    order_access
  }
}
```

```js
// Once, when the app starts (send the Store header of the store view).
const { data } = await fetch('/graphql', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json', Store: storeCode },
    body: JSON.stringify({ query: '{ askMerraWidgetConfig { enabled script_url site_key locale position open_on_load api_url consent_mode order_access } }' }),
}).then((response) => response.json());
const config = data.askMerraWidgetConfig;

if (config.enabled) {
    window.AskMerraSettings = Object.assign({}, window.AskMerraSettings);
    if (config.consent_mode === 'granted') window.AskMerraSettings.consent = { analytics: true };
    // On a product page opened directly: window.AskMerraSettings.productId = product.id (or sku).

    // Orders in the chat: the widget calls this when the shopper writes.
    if (config.order_access) {
        window.AskMerraSettings.orderAccess = {
            platform: 'magento2',
            get: async () => {
                const customerToken = getCustomerToken(); // where your storefront keeps it
                if (!customerToken) return { signed_in: false };

                const { data } = await fetch('/graphql', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', Store: storeCode, Authorization: `Bearer ${customerToken}` },
                    body: JSON.stringify({ query: '{ askMerraOrderAccess { signed_in token expires_in customer } }' }),
                }).then((response) => response.json());

                return data?.askMerraOrderAccess ?? null;
            },
        };
    }

    const script = document.createElement('script');
    script.src = config.script_url;
    script.async = true;
    script.dataset.siteKey = config.site_key;
    if (config.locale) script.dataset.locale = config.locale;
    if (config.position) script.dataset.position = config.position;
    if (config.open_on_load) script.dataset.open = 'true';
    if (config.api_url) script.dataset.apiUrl = config.api_url;
    document.body.appendChild(script);
}

// Add to cart with the PWA's own cart (GraphQL addProductsToCart); externalId is the product id
// or SKU, as product_identifier says. Return true (or a promise of true) once the product is in
// the cart: the chat's button then shows it was added.
window.AskMerra?.on('add_to_cart', ({ externalId, sku, url }) => { /* add sku to the cart, or open url */ });

// Order success page:
window.AskMerra?.trackPurchase({
    transaction_id: orderNumber, value: grandTotal, currency: 'RON',
    items: [{ item_id: '33', item_name: 'Product', price: 44.6, quantity: 1 }],
});
```

AskMerra asks for the orders on the host of the page: a storefront on a host of its own must pass
`POST /rest/V1/askmerra/orders` on to Magento, as it does with `/graphql`.

`window.AskMerra` exists as soon as the script has run (calls made before the chat is ready are
queued). In ScandiPWA this belongs in a plugin of the app's root component; the module's layout
blocks do not render there because ScandiPWA serves its own HTML shell.

## Orders in the chat

A customer who is signed in to the store can ask the chat about their own orders: where the parcel is,
what they ordered, buy it again. The chat answers and shows a card per order with its number, date,
status, courier, tracking number, a link to the courier's page and the products.

Off by default. Turn it on per store view under **Stores > Configuration > AskMerra > Orders in the
chat**, then **flush the page cache** (every page carries the setting; the same when you turn it off).
Each store view decides about the orders placed in it: where this is off, its orders stay out of the
chat of the website's other store views too.
Luma, Hyvä, Breeze and ScandiPWA need nothing else - there is nothing to rebuild in the PWA. Other
headless storefronts: see [below](#other-headless-storefronts-pwa-studio).

### Before you turn it on

1. **Data processing agreement** - the one with AskMerra ([askmerra.com/dpa](https://askmerra.com/dpa))
   is in place.
2. **Sensitive products** - if an order can reveal something about a customer's health, sex life or
   beliefs (medicines, for example), get legal advice first. Turning *Include the ordered products*
   off keeps the product names of that store view's orders in Magento; that helps, but may not be
   enough.
3. **Privacy policy** - it mentions the assistant and the questions about orders. There is a
   [text to start from](#text-for-your-privacy-policy).
4. **Cookie policy** - it lists what the chat stores in the browser: copy the rows `conversation` and
   `orders` from [askmerra.com/cookies](https://askmerra.com/cookies).
5. **Your team** - decide who answers the conversations the assistant passes on.
6. **Test with two customer accounts** - each sees only its own orders, and after signing out the
   chat is empty.

### How it works

When a customer writes, the chat asks the store who is signed in and gets a pass that is valid for 15
minutes (*Access time*). If the question is about orders, AskMerra hands the pass back to the store, at
`POST /rest/V1/askmerra/orders`, and Magento answers with the orders of that customer.

- The pass is encrypted with a key made from the store's crypt key, a random secret in its database
  (table `flag`, created on install) and its base URL: only this Magento can create or read it, not a
  staging copy on another address, and not whoever has only `app/etc/env.php` - the crypt key alone
  makes no pass. Neither the visitor, the AI nor AskMerra can name a customer, and an order number of
  somebody else gets the same answer as one that does not exist.
- A pass is valid for 60 minutes at most, whatever the settings say, and signing out does not end
  one already given: it lasts its access time. To end every pass at once - after a copy of the
  database and of `env.php` got out, for example - run `bin/magento askmerra:orders:new-secret`.
  Signed-in customers get a new pass on the next page they open; a chat that is already open says it
  cannot see their orders until the page is reloaded.
- Luma, Hyvä and Breeze ask for the pass at `POST /askmerra/orders/access` with the session cookie.
  Only the store's own pages can: the request needs `X-Requested-With: XMLHttpRequest`, and a browser
  that says it comes from another site (`Sec-Fetch-Site` other than `same-origin`) is refused.
  ScandiPWA and other headless storefronts ask Magento's GraphQL with the customer's token.
- The answer holds the order number, date, status, courier, tracking number and link, estimated
  delivery and products. Never names, addresses, phone numbers, e-mails, payment details or amounts.
- Only orders that the customer also sees under *My Orders*: of the same website, from store views
  where this is on, with a status that is visible on the storefront. An order edited in the admin,
  which Magento cancels and goes on with as `000000018-1`, is shown as the new one. A shopper the store
  only remembers by the cart ("Remember Me") is not signed in.
- Answers about orders are removed from the AskMerra chat history after 24 hours, unless the
  conversation is passed to your team. The AI provider receives the order details without the
  tracking number and link, and normally deletes them within 30 days.

### Let AskMerra through your firewall

AskMerra's servers call the store at `https://<the page's host>/rest/V1/askmerra/orders` with the user
agent `AskMerra-Orders/1.0 (+https://askmerra.com)`, follow no redirect and wait 6 seconds. Behind
Cloudflare, another bot protection or a firewall that filters `/rest/`, add a rule that lets this path
through. Without a valid pass the address gives nothing away. To check it:

```bash
curl -i https://www.example.com/rest/V1/askmerra/orders \
    -H 'Content-Type: application/json' -H 'User-Agent: AskMerra-Orders/1.0 (+https://askmerra.com)' \
    -d '{"token": "test"}'
```

`401` with *"The access token is not valid or has expired."* is right: Magento answered. A `403`, a
`503` or an HTML page comes from something in front of it.

### Statuses

| Order in Magento | In the chat |
| --- | --- |
| New, pending payment, payment review | Order placed |
| Processing | Being prepared |
| Any of these with a Magento shipment (or a tracking number, if [the ERP settings](#tracking-written-by-an-erp) say so) | Handed to the courier; *Partly handed to the courier* while products of the order still wait for a shipment |
| Complete | Handed to the courier; *Completed* 30 days after the order, or when there was nothing to ship (downloads, services, store pickup) |
| A status chosen under *Statuses that mean "delivered"* | Delivered |
| On hold, canceled, closed | On hold, canceled (without tracking), refunded |

Magento's *Complete* means invoiced and shipped - not that the parcel arrived. If the store records
deliveries with a status of its own (from the courier or an ERP), choose that status; if it does not,
leave the list empty and the assistant never says "delivered".

With **The store's own status names** the chat shows the status label of the order's store view
(Stores > Order Status) instead; the assistant still gets the meaning from the table above.

### Tracking written by an ERP

With **Magento shipments** the couriers and tracking numbers are those of the order's shipments. Many
ERPs and courier modules write them on the order itself instead, in columns they add to the
`sales_order` table. Choose **Order fields** and tell the module which column holds what:

| Setting | Choose the column with | Good to know |
| --- | --- | --- |
| Tracking number field | the number (AWB) | `-`, `0` and empty padding count as no number |
| Courier field | the courier's name | Shown as it is, without the padding |
| Tracking link field | the link to the courier's page | Only `http` and `https` links are used; `&amp;` is repaired. Without a usable link the **Tracking pages of the couriers** apply |
| Status field | a text for the customer | Optional, with *The store's own status names* |
| Estimated delivery field | a date or a short text | Optional. Shown while the order is on its way and at most 30 days old, because such texts often have no year |
| An order with a tracking number has been handed to the courier | | Yes only if the number is written when the courier takes the parcel. Many stores print the label earlier: leave it on No, and the order counts as shipped by its Magento shipment or when it is complete |

The lists offer the text and date columns of `sales_order`. Columns whose name points to personal or
sensitive data (customer, name, e-mail, phone, address, payment, coupon, note, key...), Magento's own
bookkeeping and ids of other systems are left out, and are refused as well when they are written into
the configuration some other way. If a column you need is missing because of its name, have the ERP
write the value into a column with another name.

The values are checked too, on every answer, because an ERP may write the recipient into any column:
a value that holds the customer's name (words of three letters or more), company, street, city,
postcode, phone number, tax or VAT number as written on that order, or any e-mail address or phone
number with a country code, is left out. A status text then gives way to the store's status name, a tracking link to the **Tracking pages
of the couriers**. The couriers and tracking numbers of Magento shipments are checked the same way,
except for names: a courier called Fan Courier says nothing about a customer called Fan. Still look at
what a column holds before you choose it: customers see it and, except for the tracking number and
link, the AI provider receives it. Fields can also be set in a deployment:

```bash
bin/magento config:set --scope=stores --scope-code=default askmerra/orders/tracking_source fields
bin/magento config:set --scope=stores --scope-code=default askmerra/orders/field_tracking_number erp_parcel_no
```

### Text for your privacy policy

A text to start from, not legal advice. Choose between the options in brackets and add it where the
policy describes the chat. The policy must also name the store, its contact and the customer's rights,
which it should already do.

**English**

> **Questions about your orders in the chat.** If you are signed in to your account, you can ask the
> assistant in our chat about your orders. When you write in the chat, it checks whether you are
> signed in. When you ask about your orders, our shop passes it the recent ones, or the one you
> name: number, date, status, courier, tracking number and link, estimated delivery, products and
> quantities. Our shop does not pass on your name, address, phone number, email address, payment
> details or amounts. The legal basis is [performing our contract with you, Art. 6(1)(b) GDPR] [our
> legitimate interest in answering questions about orders quickly, Art. 6(1)(f) GDPR; you can object
> at any time, on grounds relating to your situation]. The assistant only informs you: it makes no
> decisions about you and cannot change your orders.
>
> AskMerra runs the chat for us as our processor. To write the answer, its AI model provider in the
> USA (currently Anthropic) receives these details, except the tracking number and link, under [the
> EU-U.S. Data Privacy Framework] [the European Commission's standard contractual clauses]; you can
> ask us for a copy of the safeguards. The provider may not use them to train its models and
> normally deletes them within 30 days. In the chat history, the assistant's answer is replaced by a
> short note after 24 hours. If the conversation is passed to our team, the answer is kept as long
> as the conversation: [30] [90] [365] days, like your own messages. Deleted data disappears from
> backups within 30 days. The order details shown in the chat stay in your browser until you close
> the tab, start a new conversation or sign out.

**Romanian**

> **Întrebări despre comenzi în chat.** Dacă v-ați autentificat în contul de client, puteți întreba
> asistentul din chatul nostru despre comenzile dumneavoastră. Când scrieți în chat, acesta verifică
> dacă v-ați autentificat. Când întrebați despre comenzi, magazinul nostru îi transmite asistentului
> comenzile recente sau pe cea indicată de dumneavoastră: numărul, data, starea, curierul, numărul
> AWB și linkul de urmărire, termenul estimat de livrare, produsele și cantitățile. Magazinul nostru
> nu transmite numele, adresa, numărul de telefon sau adresa dumneavoastră de e-mail, nici datele de
> plată ori sumele. Temeiul juridic este [executarea contractului încheiat cu dumneavoastră, art. 6
> alin. (1) lit. (b) din GDPR] [interesul nostru legitim de a răspunde rapid la întrebările despre
> comenzi, art. 6 alin. (1) lit. (f) din GDPR; vă puteți opune în orice moment, din motive legate de
> situația dumneavoastră particulară]. Asistentul doar vă informează: nu ia decizii care vă privesc
> și nu poate modifica comenzile.
>
> AskMerra operează chatul pentru noi, în calitate de persoană împuternicită. Pentru a scrie
> răspunsul, furnizorul său de modele AI din SUA (în prezent Anthropic) primește aceste detalii, cu
> excepția numărului AWB și a linkului de urmărire, pe baza [Cadrului de confidențialitate a datelor
> UE-SUA] [clauzelor contractuale standard ale Comisiei Europene]; ne puteți cere o copie a
> garanțiilor. Furnizorul nu are voie să folosească aceste detalii pentru antrenarea modelelor sale
> și le șterge, de regulă, în cel mult 30 de zile. În istoricul conversației, răspunsul asistentului
> este înlocuit cu o notă scurtă după 24 de ore. În cazul în care conversația este transmisă echipei
> noastre, răspunsul se păstrează la fel de mult ca întreaga conversație: [30] [90] [365] de zile,
> la fel ca mesajele dumneavoastră. Datele șterse dispar din copiile de rezervă în cel mult 30 de
> zile. Detaliile comenzilor afișate în chat rămân în browserul dumneavoastră până când închideți
> fila, începeți o conversație nouă sau vă deconectați.

## Troubleshooting

| Symptom | Check |
| --- | --- |
| Nothing is sent | `bin/magento askmerra:status`. Magento cron must run every minute; the indexer must be on *Update by Schedule* (`bin/magento indexer:set-mode schedule askmerra_products`) |
| A product is missing in AskMerra | *Preview a product* or `bin/magento askmerra:payload <sku>` says why |
| "AskMerra refuses this store view's key" | The secret key was revoked or the AskMerra shop is suspended; fix the key - the queue resumes by itself |
| Feed URL returns 404 | The first feed is written once the whole catalog is ready (status page shows how many products are left); `bin/magento askmerra:sync` speeds it up |
| The chat does not show | Site key set, store domain allowed in AskMerra, browser console; on checkout it is off by default; headless storefronts load it themselves |
| The chat says nothing about a customer's orders | The customer is signed in on the storefront (not only remembered by the cart), the page cache was flushed after turning *Orders in the chat* on, the order is within the period and visible under *My Orders*. If the assistant says it cannot reach the orders, [check the firewall](#let-askmerra-through-your-firewall) |
| An order has no tracking in the chat | *Where tracking is kept* fits the store, and the chosen column (or the Magento shipment) really holds the number; a number without a link needs a row under *Tracking pages of the couriers* |
| Details | `var/log/askmerra.log`; turn on **Debug log** to see every request and response. Orders in the chat: failures only, never a customer's data |

## Uninstall

```bash
# For each store view that synced: turn AskMerra off for it, then
bin/magento askmerra:remove --store=<code>
bin/magento module:uninstall AskMerra_Connector    # Composer installs: removes tables, attribute, settings
```

Feed sources must also be deleted in the AskMerra dashboard: AskMerra keeps a feed's products when the
file disappears.

## Development

`dev/mock-askmerra-api.php` is a local stand-in for the AskMerra Push API that validates every product
like AskMerra does and can simulate rate limits, rejected products, large requests and outages:

```bash
php -S 127.0.0.1:8765 dev/mock-askmerra-api.php
bin/magento config:set askmerra/advanced/api_url http://127.0.0.1:8765
# secret keys: any sk_test_..., sk_test_revoked answers 401
# what it received and a request log: /tmp/askmerra-mock (or $ASKMERRA_MOCK_DIR)
echo '{"mode":"rate_limit"}' > /tmp/askmerra-mock/mode.json   # normal | rate_limit | server_error | reject_first | too_large_over:N
```

Unit tests (from the Magento root, with its development packages installed):

```bash
vendor/bin/phpunit -c dev/tests/unit/phpunit.xml.dist vendor/askmerra/magento2-connector/Test/Unit
```

See [docs/CONNECTOR_SPEC.md](docs/CONNECTOR_SPEC.md) for the platform-independent design (the base
for the WooCommerce plugin) and [CHANGELOG.md](CHANGELOG.md).
