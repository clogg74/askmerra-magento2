# Changelog

## 1.1.0 - 2026-12-16

**Orders in the chat**: a customer who is signed in to the store can ask the chat about their own
orders - where the parcel is, what they ordered, buy it again. Off by default, per store view, under
Stores > Configuration > AskMerra > Orders in the chat. Read
[the README](README.md#orders-in-the-chat) before turning it on: there is a checklist, a text for your
privacy policy and the rule a firewall or Cloudflare needs. The database gets one row in the `flag`
table: the secret of the passes.

- Works on Luma, Hyvä, Breeze and ScandiPWA without changes to the theme (nothing to rebuild in the
  PWA); other headless storefronts ask with the GraphQL query `askMerraOrderAccess`, and
  `askMerraWidgetConfig` tells them whether it is on (`order_access`).
- Magento decides whose orders are shown: the chat gets an encrypted pass that is valid for 5 to 60
  minutes, and only the same Magento can create or read it - its key comes from the crypt key, a random
  secret in the database and the base URL, so a leaked `app/etc/env.php` alone makes no pass.
  `bin/magento askmerra:orders:new-secret` ends every pass at once. `POST /rest/V1/askmerra/orders`
  answers with order number, date, status, courier, tracking number and link, estimated delivery and
  products - never names, addresses, phone numbers, e-mails, payment details or amounts.
- Only the store's own pages can ask for a pass at `/askmerra/orders/access`: `X-Requested-With` is
  required and a browser's `Sec-Fetch-Site` must say `same-origin`.
- Settings: how many orders and how old, products and "Buy again", AskMerra's wording or the store's
  own status names, which statuses mean "delivered" (Magento's "Complete" does not), the couriers'
  tracking pages.
- Tracking from Magento's shipments, or from the order columns an ERP or another module fills. Columns
  whose name points to personal data are left out, and every value is checked against the order's own
  names, address, postcode, phone and tax numbers (and any e-mail address): what holds one is left
  out, a status text giving way to the store's status name and a tracking link to the couriers'
  tracking pages.
- Product names in the chat lose control and invisible characters (such as right-to-left overrides).
- The admin texts are translated (Romanian, German, French, Italian, Spanish).

## 1.0.3 - 2026-10-06

- ScandiPWA: the cart icon and the mini cart show products the AskMerra widget adds by itself
  (with the chat's add to cart turned off, the widget fills the cart through GraphQL and fires
  `askmerra:cart-added`): the extension reads the PWA's cart again then. Rebuild the theme after
  `yarn upgrade @askmerra/scandipwa`.
- The chat's "Add to cart" button shows that the product was added: the add_to_cart handlers of
  ScandiPWA, Luma, Hyvä and Breeze resolve `true` once it is in the cart.
- ScandiPWA: the `askmerra:cart-added` event's detail also carries `name` and `cartQty`, as on the
  other themes.
- The ScandiPWA extension's README gives the right command to update it after a Composer update
  (`yarn upgrade @askmerra/scandipwa`; `yarn install --check-files` keeps the old copy).

## 1.0.2 - 2026-10-05

Found by testing on fresh Magento 2.4.9 stores with Luma and with Hyvä 1.5:

- Changes go out in the same cron minute: a queue run first applies the pending entries of the
  "AskMerra product sync" change log, and `askmerra:sync` right after an edit sends it.
- Orders: a product bought from a grouped product is reported under the grouped product (id and
  name), which AskMerra knows (its parts are usually not shown on their own).
- A store view that stops publishing a feed (switched back to the Push API, or AskMerra turned off
  for it) takes its file offline within a minute; `askmerra:feed:generate` also removes files no
  store view publishes when none sends a feed.
- Downloadable products whose links are bought separately are sent with the price of the cheapest
  link (they had no price).
- The module's log lines go to var/log/askmerra.log only, no longer also to system.log and
  debug.log.
- Add to cart from the chat refuses products that are not shown on their own (a configurable's
  variant).
- Hyvä: the form key comes from Hyvä's own helper.
- The `askmerra:cart-added` event's detail carries `cartQty` (the items in the cart after the add)
  instead of the misleading `qty`.
- PHP 8.5 is supported.
- The consent setting explains that "Automatic" needs Google Consent Mode on the site.

## 1.0.1 - 2026-10-05

Sync fixes (found while building the WooCommerce connector; the database gets one column and one
index - run `bin/magento setup:upgrade`):

- A product edited while a queue run was sending it is no longer dropped from the queue (queue rows
  carry a revision).
- A new secret key or API URL sends the whole catalog to the new AskMerra shop; before, every
  product counted as unchanged and the new shop stayed empty. Changes to a store view's locale,
  currencies, base URLs, URL suffix or tax settings rebuild its catalog.
- Removing an old copy (product identifier or language changed) happens before the new one is
  recorded: a failed removal no longer leaves a duplicate in AskMerra.
- A reused or swapped SKU no longer deletes another product's copy; two products with the same id
  are reported ("same SKU as product N") instead of overwriting each other.
- A rate limit or a refused key pauses the store view at once instead of building and sending every
  following batch; AskMerra not answering pauses it with a growing backoff (1 minute ... 6 hours)
  without counting failed attempts, so an outage no longer marks products "failed for good".
- One product too large to send fails on its own; the rest of its batch is sent.
- "Remove from AskMerra" without a secret key is refused instead of forgetting products that stay in
  AskMerra.
- The status page says when a run was paused instead of reporting an empty success.

## 1.0.0 - 2026-10-05

First release.

- Catalog sync per store view: Push API or product feed (JSON, Google Shopping XML).
- Incremental sync for large catalogs: Magento change log (Update by Schedule indexer), queue with
  retries, content hashes (only changed products are sent), daily check, 15-minute stock check,
  catalog price rule changes, weekly full rebuild.
- Feed files written from stored entries, only when changed, never partial; secret feed URLs.
- Settings: product attributes, brand, description, images, variant options, product types,
  visibility, stock, excluded categories, product identifier, language; "Hide from AskMerra" per
  product.
- Storefront widget in the `<head>` of every page (Luma, Hyvä, Breeze through the layout; ScandiPWA by
  adding it to the PWA's page), product context, add to cart into the Magento cart, order reporting
  with analytics consent modes, CSP; GraphQL `askMerraWidgetConfig` for headless storefronts.
- ScandiPWA extension `@askmerra/scandipwa` (folder `scandipwa/`): add to cart with the PWA cart,
  order reporting, product context.
- Admin: connection check, Sync status page with actions and product preview, products grid
  action, key-refused notification; CLI commands; debug log.
- Translations: en_US, ro_RO, it_IT, fr_FR, de_DE, es_ES.
