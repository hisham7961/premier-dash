# Connectors: what each one tells, what it asks for and how far it is proven

No real account of any provider has been connected to this platform. "Proven" below means that the reader was held against answers written by hand in the shape of the provider's own documentation, and never that a provider answered. What the documentation does not say stands under "What it does not tell".

The tables and the sections by provider are written by `php artisan premier:connectors-doc` out of `backend/resources/connect/`, the same files the reading goes by. `docs/v7/data/MANIFEST.md` says what such a file may say, `docs/v7/OWN_SYSTEMS_CONTRACT.md` what a system of one's own has to answer.

## What none of them can do

Every connector only asks. It has no question that changes anything at a provider, the check of its manifest refuses one, and the one way out of the platform sends nothing a manifest does not name. Some providers have no key that only reads, or decide by the role of a user how far it reaches: their section says so under "Its key can do more than read", and so does the page before the key is typed.

## How far a connector is proven

| Word on the page | What it means |
|---|---|
| Known, not built yet | There is no reader. The page says why, and what can be brought in as a file. |
| Waits for somebody outside | The provider gives no interface, or only to those it accepts. Nobody here can change that. |
| Built, not tried yet | There is a reader and nothing it was held against. |
| Tried on invented answers | Every dataset was read from answers in the shape of the documentation, hostile ones among them. |
| Read a trial account | A test account of the provider has answered here. |
| Read a real account, confirmed by a person | A real account has answered on this installation, and a person has compared what came in. |
| Used to read, no longer does | Each of its accounts meets another answer now than the one described. |
| No longer used | It leads to what took its place, and what it brought stays. |

What was read from a trial or a real account is never written by a release. It follows from what an account on this installation has shown (`connect_evidence`), and is lost again when the reader changes.

## All that are built

<!-- all of them, written by premier:connectors-doc -->

| Connector | Area | Proven by | What it tells | Interface, and when its documentation was read |
|---|---|---|---|---|
| Mercury (`mercury`) | Banking | 7 invented answers | `movements`, `balances` | v1, 2026-12-26 |
| Wise (`wise`) | Banking | 5 invented answers | `movements`, `balances` | 2026Q4, 2026-12-26 |
| Amazon (sellers) (`amazon_seller`) | Commerce | 14 invented answers | `orders`, `returns`, `listings`, `stock`, `payouts` | orders 2026-01-01, finances 2024-06-19 and v0, listings 2021-08-01, sellers v1, 2026-12-26 |
| BigCommerce (`bigcommerce`) | Commerce | 11 invented answers | `orders`, `returns`, `listings`, `promotions` | v2/v3, 2026-12-26 |
| Magento / Adobe Commerce (`magento`) | Commerce | 11 invented answers | `orders`, `returns`, `listings`, `promotions` | V1, 2026-12-26 |
| Salla (`salla`) | Commerce | 10 invented answers | `orders`, `listings`, `promotions` | admin/v2, 2026-12-26 |
| Shopify (`shopify`) | Commerce | 16 invented answers | `orders`, `returns`, `listings`, `promotions`, `payouts` | 2026-10, 2026-12-26 |
| Trendyol (`trendyol`) | Commerce | 18 invented answers | `orders`, `returns`, `listings`, `payouts` | v2, 2026-12-26 |
| WooCommerce (`woocommerce`) | Commerce | 8 invented answers | `orders`, `returns`, `listings`, `promotions` | wc/v3, 2026-12-26 |
| Zid (`zid`) | Commerce | 10 invented answers | `orders`, `returns`, `listings`, `promotions` | v1, 2026-12-26 |
| noon (`noon`) | Commerce | 6 invented answers | `orders` | v1, 2026-12-26 |
| DHL (`dhl`) | Logistics | 7 invented answers | `parcels` | v1, 2026-12-26 |
| FedEx (`fedex`) | Logistics | 5 invented answers | `parcels` | v1, 2026-12-26 |
| LogesTechs (`logestechs`) | Logistics | 7 invented answers | `parcels` | v5, 2026-12-26 |
| UPS (`ups`) | Logistics | 6 invented answers | `parcels` | v1, 2026-12-26 |
| Amazon Ads (`amazon_ads`) | Marketing | 10 invented answers | `ad_days`, `campaigns` | v1, 2026-12-27 |
| Apple Ads (`apple_ads`) | Marketing | 7 invented answers | `ad_days`, `campaigns` | v1, 2026-12-26 |
| Google Ads (`google_ads`) | Marketing | 11 invented answers | `ad_days`, `campaigns`, `creatives` | v26, 2026-12-26 |
| Google Analytics 4 (`ga4`) | Marketing | 3 invented answers | `web_days` | v1beta, 2026-12-26 |
| Google Search Console (`search_console`) | Marketing | 4 invented answers | `search_days` | v3, 2026-12-26 |
| Meta Ads (`meta_ads`) | Marketing | 13 invented answers | `ad_days`, `campaigns`, `creatives` | v26.0, 2026-12-26 |
| Microsoft Advertising (`microsoft_ads`) | Marketing | 8 invented answers | `ad_days`, `campaigns` | v13, 2026-12-27 |
| Snapchat Ads (`snapchat_ads`) | Marketing | 9 invented answers | `ad_days`, `campaigns`, `creatives` | v1, 2026-12-26 |
| A platform of one's own (`own_platform`) | Own | 9 invented answers | `plans`, `subscriptions`, `bills`, `usage_days`, `service_checks`, `incidents` | v1, 2026-12-26 |
| A shop or interface of one's own (`own_shop`) | Own | 7 invented answers | `orders`, `returns`, `listings` | v1, 2026-12-26 |
| A supplier portal (`supplier_portal`) | Own | 6 invented answers | `supplies`, `freights` | v1, 2026-12-26 |
| A warehouse system (`own_warehouse`) | Own | 5 invented answers | `stock`, `freights` | v1, 2026-12-26 |
| Marketing figures of one's own (`own_marketing`) | Own | 6 invented answers | `campaigns`, `ad_days`, `web_days` | v1, 2026-12-26 |
| Parcels of one's own or of another delivery company (`own_logistics`) | Own | 6 invented answers | `parcels`, `payouts` | v1, 2026-12-26 |
| MyFatoorah (`myfatoorah`) | Payments | 11 invented answers | `charges`, `refunds`, `disputes`, `payouts`, `balances` | v3, 2026-12-26 |
| PayPal (`paypal`) | Payments | 9 invented answers | `charges`, `refunds`, `disputes`, `payouts`, `balances` | v1, 2026-12-26 |
| Stripe (`stripe`) | Payments | 17 invented answers | `charges`, `refunds`, `disputes`, `payouts`, `balances` | 2026-12-16.endive, 2026-12-26 |
| Tabby (`tabby`) | Payments | 7 invented answers | `charges`, `refunds`, `disputes` | v2, 2026-12-26 |
| Tamara (`tamara`) | Payments | 4 invented answers | `disputes` | v1, 2026-12-26 |
| Amazon Web Services (`aws`) | Technology | 8 invented answers | `cost_lines`, `resources` | 2016-11-15, 2026-12-27 |
| Anthropic (`anthropic`) | Technology | 8 invented answers | `cost_lines`, `usage_days` | 2026-10-21, 2026-12-27 |
| App Store Connect (`app_store_connect`) | Technology | 5 invented answers | `usage_days` | v1, 2026-12-27 |
| Cloudflare (`cloudflare`) | Technology | 7 invented answers | `cost_lines`, `resources` | v4, 2026-12-27 |
| DigitalOcean (`digitalocean`) | Technology | 8 invented answers | `cost_lines`, `resources` | v2, 2026-12-27 |
| GitHub (`github`) | Technology | 11 invented answers | `work_items`, `resources` | 2026-03-10, 2026-12-27 |
| GitLab (`gitlab`) | Technology | 10 invented answers | `work_items`, `resources` | v4, 2026-12-27 |
| Google Cloud (`google_cloud`) | Technology | 7 invented answers | `cost_lines`, `resources` | v2, 2026-12-27 |
| Google Play (`google_play`) | Technology | 6 invented answers | `usage_days` | v1, 2026-12-27 |
| Grafana (`grafana`) | Technology | 3 invented answers | `incidents` | 1, 2026-12-27 |
| Hetzner Cloud (`hetzner`) | Technology | 9 invented answers | `resources` | v1, 2026-12-27 |
| LiteLLM (`litellm`) | Technology | 6 invented answers | `cost_lines`, `usage_days` | 1, 2026-12-27 |
| Microsoft Azure (`azure`) | Technology | 7 invented answers | `cost_lines`, `resources` | 2026-06-01, 2026-12-27 |
| OpenAI (`openai`) | Technology | 12 invented answers | `cost_lines`, `usage_days` | v1, 2026-12-27 |
| Own telemetry (Prometheus) (`own_telemetry`) | Technology | 5 invented answers | `service_checks` | v1, 2026-12-27 |
| Sentry (`sentry`) | Technology | 16 invented answers | `service_checks`, `usage_days`, `incidents`, `resources` | 0, 2026-12-27 |
| Stripe Billing (`stripe_billing`) | Technology | 8 invented answers | `subscriptions`, `plans`, `bills` | 2026-12-16.endive, 2026-12-27 |

<!-- end -->

## Those that are not

<!-- not built, written by premier:connectors-doc -->

| Provider | Area | Where it stands | What comes in as a file until then | Why |
|---|---|---|---|---|
| Another bank | Banking | waits for somebody outside | `movements`, `balances` | Banks give an interface to a company by a contract of their own, each in its own way. Ask your bank for a statement as a file each day or each month: MT940, CAMT.053, OFX, Excel or CSV can be brought in. If it offers an interface that only reads, send its documents to the administrator, who can describe it here. |
| Mashreq | Banking | waits for somebody outside | `movements`, `balances` | Mashreq gives its interface for statements and balances to corporate customers it has taken on for it: the client ID, the secret and the address come from the bank. Ask your relationship manager for Account Statement and Account Balance, for reading only and without Payment Initiation. Until then bring in the statement as a file, best as MT940. |
| Payoneer | Banking | waits for somebody outside | `movements`, `balances` | Payoneer gives the number and secret of an application only to those it accepts, and its documentation cannot be read without its site letting one in. Ask your account manager at Payoneer for an application with the right to read alone, for balances and transactions of your own account. Until then download the transactions report and bring it in as a file. |
| Relay | Banking | waits for somebody outside | `movements`, `balances` | Relay offers no public interface. Its help page of 11 August 2026 says so and asks businesses that need one to tell its Customer Experience team. Until then export the transactions in Relay and bring them in as a file. |
| Wio Bank | Banking | waits for somebody outside | `movements`, `balances` | Wio publishes no documentation of an interface for its business customers. Ask the support in the Wio Business app whether one that only reads can be had for your company. Until then download the statement for a period in the app and bring it in as a file. |
| Aramex | Logistics | waits for somebody outside | `parcels`, `payouts` | Aramex describes its tracking to customers only: what its update codes mean stands in a manual its site does not hand out, and each question carries the name and password of the account. Ask your account manager for the manual of the Shipments Tracking API with the list of update codes, and for a user that can only track. Until then bring in the shipment report and the COD statement as files. |
| Fulfilled by noon | Logistics | waits for somebody outside | `stock`, `parcels` | noon describes questions about orders and about stock that lies with the seller, and none about what lies in its own warehouses. The orders and the payouts of noon are read by its own connector. For the stock in its warehouses export the inventory report in Seller Lab and bring it in as a file, or ask your account manager at noon for a described question about it. |
| M5AZN | Logistics | waits for somebody outside | `parcels`, `stock`, `payouts` | M5AZN publishes no documentation of an interface: its shops are joined from its own panel. Ask its support or your account manager for an interface that only reads shipments with their states, stock by warehouse and the cash paid out, together with its description and a key for this platform alone. Until then export the shipments, the stock and the cash statement from the panel and bring them in as files. |
| SMSA | Logistics | waits for somebody outside | `parcels`, `payouts` | SMSA gives the description of its interface to customers with a contract, and what can be read in the open names its questions and not its answers. Ask your account manager for the documentation of tracking with the list of its states, and for a key that only tracks. Until then bring in the shipment report and the COD statement as files. |
| Torod | Logistics | waits for somebody outside | `parcels`, `payouts` | The documentation of Torod cannot be read from here: its page shows no content. Ask Torod for the description of its orders and tracking questions, and for a key that cannot create or cancel a shipment. Until then export the orders from its panel and bring them in as a file. |
| TikTok Ads | Marketing | known, not built yet | `ad_days`, `campaigns` | Its reader is not built yet. TikTok shows the documentation of what it answers only inside its developer portal, so the reader would have been guessed. Bring in the report of the Ads Manager as a file until then. |
| Delivery Syria | Own | known, not built yet | `parcels`, `payouts` | It does not answer questions yet. Its contract is ready: "A delivery system of one's own" (own_logistics), version v1, in docs/v7/OWN_SYSTEMS_CONTRACT.md, with an example of every answer. Bring its parcels and settlements in as files until then. |
| Lynomia | Own | known, not built yet | `subscriptions`, `cost_lines` | It does not answer questions yet. Its contract is ready: "A platform of one's own" (own_platform), version v1, in docs/v7/OWN_SYSTEMS_CONTRACT.md, with an example of every answer. Bring its subscriptions and costs in as files until then. |
| Store Syria | Own | known, not built yet | `orders`, `stock`, `payouts` | It does not answer questions yet. Its contract is ready: "A shop or interface of one's own" (own_shop), version v1, in docs/v7/OWN_SYSTEMS_CONTRACT.md, with an example of every answer. Bring its orders in as a file until then. |
| Uptime Kuma | Technology | waits for somebody outside | `service_checks` | Uptime Kuma tells other programs how things stand now and not how long a day they stood well. Let a Prometheus of your own ask it for its /metrics and connect that as Own telemetry: each monitor is then read here by day. |

<!-- end -->

## One by one

<!-- one by one, written by premier:connectors-doc -->

### Mercury (`mercury`)

**To connect it.** In Mercury open All Settings, Tokens, and create an API token of the kind Read Only. It can send no money and needs no list of addresses. Never choose Read and Write. Mercury shows the token once. It deletes a token nobody used for 45 days, which does not happen while this connection is on.

**It asks a person for:** Read-only API token.

**What it may read.** `read_only`. A key that holds one of these is refused: `*Write*`, `RequestSendMoney`.

**Where it asks.** `api.mercury.com`. At most one question every 300 ms.

| It tells | How far back | How it learns what changed | Usually |
|---|---|---|---|
| Bank movements (`movements`) | 2555 days | what changed since the last time | every 2 hours |
| Account balances (`balances`) | what stands now | all of it each time | every 6 hours |

**What it does not tell.**

- Read are the checking and savings accounts. The credit card account and Treasury have lists of their own at Mercury and are not read. Bring in their statements as files.

**Read for it:** <https://docs.mercury.com/reference/getaccounts>, <https://docs.mercury.com/reference/getaccount>, <https://docs.mercury.com/reference/listaccounttransactions>, <https://docs.mercury.com/docs/getting-started>, <https://docs.mercury.com/docs/api-token-security-policies>.

### Wise (`wise`)

**To connect it.** Sign in to Wise with the business account and open the settings of the account. Under Accounting integrations scroll to Developer tools, choose API tokens and add a new token. Wise asks for its second step. The token stays valid until you delete it in the same place.

**It asks a person for:** Number of the business profile, Personal API token.

**What it may read.** `balances`, `balance_statements`.

**Its key can do more than read.** Wise describes no token that only reads: whoever holds this one could also prepare a transfer. The platform asks Wise for balances and statements only and has no way to send it anything. If you do not want to give it, bring in the statement of Wise as a file instead.

**Where it asks.** `api.wise.com`. At most one question every 500 ms.

| It tells | How far back | How it learns what changed | Usually |
|---|---|---|---|
| Bank movements (`movements`) | 2555 days | what changed since the last time | every 6 hours |
| Account balances (`balances`) | what stands now | all of it each time | every 6 hours |

**What it does not tell.**

- Wise lets the owner of an account read its statement this way only where the business is registered in the United States, Canada, Australia, New Zealand, Singapore or Malaysia. Everywhere else Wise asks for a second step by a person each time: download the statement there and bring it in as a file.
- Balances in investments can move by themselves. What they are worth is not read.

**Read for it:** <https://docs.wise.com/api-reference/balance-statement/balancestatementget>, <https://docs.wise.com/api-reference/balance/balanceget>, <https://docs.wise.com/api-reference/balance/balancelist>, <https://docs.wise.com/guides/developer/auth-and-security/personal-api-token>, <https://docs.wise.com/guides/developer/auth-and-security/sca-and-2fa>, <https://docs.wise.com/guides/developer/global-versioning>.

### Amazon (sellers) (`amazon_seller`)

**To connect it.** In Seller Central, as the main user, open Apps and Services, Develop Apps and register as a private developer for your own account. Ask for the roles Inventory and Order Tracking, Finance and Accounting, Product Listing and Selling Partner Insights, for Amazon Fulfillment only if your goods lie in Amazon's stores and you want their stock here, and for no restricted role: no name and no address of a buyer is needed. Create an app of the type SP API, open Authorize and copy the refresh token, then View beside LWA credentials for the client ID and the client secret.

**It asks a person for:** Merchant token, LWA client ID, LWA client secret, Refresh token.

**What it may read.** `inventory_and_order_tracking`, `finance_and_accounting`, `product_listing`, `selling_partner_insights`, `amazon_fulfillment`.

**Its key can do more than read.** Amazon has no role that only reads products or what lies in its stores: "Product Listing" could also change the first, and "Amazon Fulfillment" send goods in and out. Nothing is written from here.

**Where it asks.** `sellingpartnerapi-eu.amazon.com`, `api.amazon.com`. At most one question every 2 s.

| It tells | How far back | How it learns what changed | Usually |
|---|---|---|---|
| Orders of a store (`orders`) | 730 days | what changed since the last time | every 3 hours |
| Returns and cancellations (`returns`) | 730 days | what changed since the last time | every 6 hours |
| Products on offer (`listings`) | what stands now | all of it each time | every 12 hours |
| Stock by place (`stock`) | what stands now | all of it each time | once a day |
| Payouts and settlements (`payouts`) | 730 days | what changed since the last time | once a day |

**What it does not tell.**

- Who bought and where to: restricted, and not asked for
- Which lot of a product lies in Amazon's stores and when it expires
- What advertising brought: that is the connector of Amazon Ads
- More than a thousand products
- Coupons and offers

**Read for it:** <https://developer-docs.amazon.com/sp-api/docs/self-authorization>, <https://developer-docs.amazon.com/sp-api/docs/register-as-a-private-developer>, <https://developer-docs.amazon.com/sp-api/docs/sp-api-endpoints>, <https://developer-docs.amazon.com/sp-api/docs/orders-api>, <https://developer-docs.amazon.com/sp-api/docs/finances-api>, <https://developer-docs.amazon.com/sp-api/docs/listings-items-api>, <https://github.com/amzn/selling-partner-api-models>, <https://developer-docs.amazon.com/sp-api/docs/usage-plans-and-rate-limits>, <https://developer-docs.amazon.com/sp-api/docs/access-orders-pii>.

### BigCommerce (`bigcommerce`)

**To connect it.** As the owner of the store open Settings, Store-level API accounts and create a V2/V3 API token. Set Orders, Order Transactions, Products, Marketing and Information & Settings to read-only and leave all else at none: BigCommerce does not tell us how far a token reaches. The token is shown once. Copy it, and the store hash from the API path.

**It asks a person for:** Store hash, Access token.

**What it may read.** `store_v2_orders_read_only`, `store_v2_transactions_read_only`, `store_v2_products_read_only`, `store_v2_marketing_read_only`, `store_v2_information_read_only`.

**Where it asks.** `api.bigcommerce.com`. At most one question every 250 ms.

| It tells | How far back | How it learns what changed | Usually |
|---|---|---|---|
| Orders of a store (`orders`) | 3650 days | what changed since the last time | every hour |
| Returns and cancellations (`returns`) | 3650 days | what changed since the last time | every 6 hours |
| Products on offer (`listings`) | what stands now | all of it each time | once a day |
| Promotions and codes (`promotions`) | what stands now | all of it each time | once a day |

**What it does not tell.**

- What the payment company keeps and pays out: connect that company
- What a promotion gives, and its codes

**Read for it:** <https://docs.bigcommerce.com/developer/docs/overview/api-fundamentals/api-accounts>, <https://docs.bigcommerce.com/developer/docs/overview/api-fundamentals/rate-limits>, <https://docs.bigcommerce.com/openapi/management/store-information.v2.yaml>, <https://docs.bigcommerce.com/openapi/management/orders.v2.yaml>, <https://docs.bigcommerce.com/openapi/management/orders.v3.yaml>, <https://docs.bigcommerce.com/openapi/catalog-products/products.v3.yaml>, <https://docs.bigcommerce.com/openapi/management/promotions.v3.yaml>.

### Magento / Adobe Commerce (`magento`)

**To connect it.** In the admin of the store open System, Integrations and add one. Under API choose Custom and tick only: Sales, Operations, Orders, View; Credit Memos; Catalog, Products; Stores, Settings; and, where wanted, Marketing, Cart Price Rules and Inventory, Sources. Save, activate, and copy the Access Token. From version 2.4.4 on, Stores, Configuration, Services, OAuth has to allow the access token to be used alone.

**It asks a person for:** Name of the store's server, Access Token of the integration.

**What it may read.** The provider names no rights.

**Its key can do more than read.** In Magento the right to see products or discounts is also the right to change them. The other rights only read. Nothing is written from here.

**Where it asks.** `{own:store}`. At most one question every 700 ms.

| It tells | How far back | How it learns what changed | Usually |
|---|---|---|---|
| Orders of a store (`orders`) | 3650 days | what changed since the last time | every hour |
| Returns and cancellations (`returns`) | 3650 days | what changed since the last time | every hour |
| Products on offer (`listings`) | what stands now | all of it each time | once a day |
| Promotions and codes (`promotions`) | what stands now | all of it each time | once a day |

**What it does not tell.**

- What the payment company keeps and pays out: connect that company
- The parts of a set: the set is one line
- Special prices, prices of groups and the codes of a discount
- Test orders: Magento does not mark them

**Read for it:** <https://developer.adobe.com/commerce/webapi/get-started/authentication/gs-authentication-token>, <https://developer.adobe.com/commerce/webapi/rest/use-rest/performing-searches/>, <https://developer.adobe.com/commerce/webapi/rest/use-rest/retrieve-filtered-responses/>, <https://experienceleague.adobe.com/en/docs/commerce-admin/systems/integrations>, <https://github.com/magento/magento2/blob/2.4-develop/app/code/Magento/Sales/Api/Data/OrderInterface.php>, <https://github.com/magento/magento2/blob/2.4-develop/app/code/Magento/Sales/etc/webapi.xml>, <https://github.com/magento/inventory/blob/develop/InventoryApi/etc/webapi.xml>.

### Salla (`salla`)

**To connect it.** In Salla Partners create a private application with Custom Mode authorization. Enter the address of return shown here as its callback URL. Under the scopes choose Read Only for orders, products, marketing and settings, and nothing that says Read and Write. Copy the client ID and the client secret into the fields, then sign in as the owner of the store and allow reading.

**It asks a person for:** Client ID of the application, Client secret of the application, Refresh token.

**What it may read.** `orders.read`, `products.read`, `marketing.read`, `settings.read`, `offline_access`. A key that holds one of these is refused: `*.read_write`.

**Where it asks.** `api.salla.dev`, `accounts.salla.sa`. At most one question every 550 ms.

| It tells | How far back | How it learns what changed | Usually |
|---|---|---|---|
| Orders of a store (`orders`) | 3650 days | what changed since the last time | every 6 hours |
| Products on offer (`listings`) | what stands now | all of it each time | every 12 hours |
| Promotions and codes (`promotions`) | what stands now | all of it each time | once a day |

**What it does not tell.**

- Whether an order is paid, and what was paid back: ask the payment company
- What Salla pays out: its list of settlements is open to dropshipping applications only
- What Salla keeps of a sale
- A change of an order older than two weeks

**Read for it:** <https://docs.salla.dev/authorization>, <https://docs.salla.dev/orders/list>, <https://docs.salla.dev/orders/details>, <https://docs.salla.dev/order-items/list>, <https://docs.salla.dev/product/list-product>, <https://docs.salla.dev/coupon/list>, <https://docs.salla.dev/merchants/store-info>, <https://docs.salla.dev/pagination>, <https://docs.salla.dev/rate-limiting>, <https://docs.salla.dev/responses>, <https://docs.salla.dev/settlements/list>.

### Shopify (`shopify`)

**To connect it.** In the Shopify Dev Dashboard, in the organisation that owns the store, create an app. Give its version only these scopes: read_orders, read_products, read_customers, read_inventory, read_discounts, read_shopify_payments_accounts, read_shopify_payments_payouts. Add read_all_orders if Shopify allows it to you: without it only the last 60 days of orders can be read. Under Settings, Access requests, ask for protected customer data, for the address too: only the country is read of it. Install the app on the store, then copy the Client ID and the Client secret from its Settings.

**It asks a person for:** Name of the store before .myshopify.com, Client ID, Client secret.

**What it may read.** `read_orders`, `read_products`, `read_customers`, `read_inventory`, `read_discounts`, `read_shopify_payments_accounts`, `read_shopify_payments_payouts`. A key that holds one of these is refused: `write_*`.

**Where it asks.** `{shop}.myshopify.com`. At most one question every 500 ms.

**It can send word** that something changed. A message is only a hint: what changed is asked for afterwards.

| It tells | How far back | How it learns what changed | Usually |
|---|---|---|---|
| Orders of a store (`orders`) | 3650 days | what changed since the last time | every hour |
| Returns and cancellations (`returns`) | 3650 days | what changed since the last time | every 3 hours |
| Products on offer (`listings`) | what stands now | all of it each time | every 12 hours |
| Promotions and codes (`promotions`) | what stands now | all of it each time | once a day |
| Payouts and settlements (`payouts`) | 3650 days | what changed since the last time | every 12 hours |

**What it does not tell.**

- Orders older than 60 days, unless Shopify allows read_all_orders
- What goods cost
- What other payment companies pay out
- Goods on their way back without a refund

**Read for it:** <https://shopify.dev/docs/apps/build/authentication-authorization/client-credentials-grant>, <https://shopify.dev/docs/api/usage/access-scopes>, <https://shopify.dev/docs/api/admin-graphql/latest/queries/orders>, <https://shopify.dev/docs/api/admin-graphql/latest/objects/Order>, <https://shopify.dev/docs/api/admin-graphql/latest/objects/Refund>, <https://shopify.dev/docs/api/admin-graphql/latest/queries/productVariants>, <https://shopify.dev/docs/api/admin-graphql/latest/queries/discountNodes>, <https://shopify.dev/docs/api/admin-graphql/latest/objects/ShopifyPaymentsAccount>, <https://shopify.dev/docs/apps/build/apis/graphql-admin/rate-limits>, <https://shopify.dev/docs/api/usage/versioning>, <https://shopify.dev/docs/apps/build/webhooks>, <https://shopify.dev/docs/apps/launch/protected-customer-data>.

### Trendyol (`trendyol`)

**To connect it.** Sign in to the seller panel of Trendyol as its owner, open the account information (Hesap Bilgilerim) and there the integration information (Entegrasyon Bilgileri). Copy the seller number, the API Key and the API Secret Key into the fields.

**It asks a person for:** Seller number (Supplier ID), Currency of the storefront, API Key, API Secret Key.

**What it may read.** The provider names no rights.

**Its key can do more than read.** Trendyol has one key for reading and writing. Nothing is written from here, but whoever holds the key could.

**Where it asks.** `apigw.trendyol.com`. At most one question every 2100 ms.

| It tells | How far back | How it learns what changed | Usually |
|---|---|---|---|
| Orders of a store (`orders`) | 30 days | what changed since the last time | every 3 hours |
| Returns and cancellations (`returns`) | 730 days | what changed since the last time | every 6 hours |
| Products on offer (`listings`) | what stands now | all of it each time | once a day |
| Payouts and settlements (`payouts`) | what stands now | all of it each time | once a day |

**What it does not tell.**

- Orders whose last change is more than a month old
- Promotions
- Payouts outside Turkey: Trendyol does not tell their currency
- Products that wait for approval, and those beyond the first 10,000
- What of an invoice of Trendyol is transport, advertising or service: it is one amount

**Read for it:** <https://developers.trendyol.com/docs/2-authorization>, <https://developers.trendyol.com/docs/1-servis-limitleri>, <https://developers.trendyol.com/docs/sipariş-paketlerini-çekme-getshipmentpackages>, <https://developers.trendyol.com/reference/getclaims>, <https://developers.trendyol.com/reference/filterapprovedproducts>, <https://developers.trendyol.com/reference/filterapprovedproductsinventoryandprice>, <https://developers.trendyol.com/reference/getpaymentorder>, <https://developers.trendyol.com/docs/cari-hesap-ekstresi-entegrasyonu>.

### WooCommerce (`woocommerce`)

**To connect it.** In WordPress open WooCommerce, Settings, Advanced, REST API and add a key. Choose as its user somebody who may manage the store, and "Read" as its permission: WooCommerce does not tell us how far a key reaches, so nothing else may be chosen. Copy the consumer key and the consumer secret. The store must answer under https at the root of its server.

**It asks a person for:** Name of the store's server, Consumer key, Consumer secret.

**What it may read.** `read`.

**Where it asks.** `{own:store}`. At most one question every 700 ms.

**It can send word** that something changed. A message is only a hint: what changed is asked for afterwards.

| It tells | How far back | How it learns what changed | Usually |
|---|---|---|---|
| Orders of a store (`orders`) | 3650 days | what changed since the last time | every hour |
| Returns and cancellations (`returns`) | 3650 days | what changed since the last time | every 3 hours |
| Products on offer (`listings`) | what stands now | all of it each time | every 12 hours |
| Promotions and codes (`promotions`) | what stands now | all of it each time | once a day |

**What it does not tell.**

- What payment companies pay out: ask them
- Variants of a product
- What goods cost
- Whether an order was a test

**Read for it:** <https://developer.woocommerce.com/docs/apis/rest-api/authentication/>, <https://developer.woocommerce.com/docs/apis/rest-api/v3/orders/>, <https://developer.woocommerce.com/docs/apis/rest-api/v3/refunds/>, <https://developer.woocommerce.com/docs/apis/rest-api/v3/products/>, <https://developer.woocommerce.com/docs/apis/rest-api/v3/coupons/>, <https://developer.woocommerce.com/docs/apis/rest-api/v3/system-status/>, <https://developer.woocommerce.com/docs/apis/rest-api/v3/webhooks/>.

### Zid (`zid`)

**To connect it.** In the partner dashboard of Zid create a private application (Apps, All Apps, Create application). Under General settings choose the scopes Orders (Read), Coupons (Read) and Store Core (Read), and none that says Read and Write. Activate the application on your store and take the two tokens and the number of the store: Zid Bridge hands them out, and shows them once. The store may need the add-on Direct Integration (APIs). Zid does not tell here how far a token reaches, so choose the scopes with care.

**It asks a person for:** Number of the store, Currency of the store, Authorization token, Manager token.

**What it may read.** `third_order_read`, `third_coupons_read`. A key that holds one of these is refused: `*_write`.

**Where it asks.** `api.zid.sa`. At most one question every 1050 ms.

| It tells | How far back | How it learns what changed | Usually |
|---|---|---|---|
| Orders of a store (`orders`) | 3650 days | what changed since the last time | every hour |
| Returns and cancellations (`returns`) | 3650 days | what changed since the last time | every 4 hours |
| Products on offer (`listings`) | what stands now | all of it each time | every 12 hours |
| Promotions and codes (`promotions`) | what stands now | all of it each time | once a day |

**What it does not tell.**

- What Zid or a marketplace behind it keeps of a sale
- Test orders
- Refunds made at the payment company alone
- The messages Zid sends can be ordered only by writing, so nothing is pushed here

**Read for it:** <https://docs.zid.sa/authorization-2536541m0>, <https://docs.zid.sa/zid-bridge-tool-2536546m0>, <https://docs.zid.sa/credentials-and-headers-2537308m0>, <https://docs.zid.sa/list-orders-47478075e0>, <https://docs.zid.sa/view-order-47478076e0>, <https://docs.zid.sa/order-fields-reference-2537236m0>, <https://docs.zid.sa/money-vat-and-currency-2537234m0>, <https://docs.zid.sa/returns-credit-notes-and-refunds-2537243m0>, <https://docs.zid.sa/list-products-47478287e0>, <https://docs.zid.sa/list-coupons-47478023e0>, <https://docs.zid.sa/rate-limits-2537305m0>, <https://docs.zid.sa/scopes-and-permissions-2537307m0>.

### noon (`noon`)

**To connect it.** In noon's Access app choose Add Service Account, give it a name and the smallest role that may list orders, and add it to the project. A file with the ending .json is downloaded. Copy key_id, private_key and project_code from it into the fields, then keep the file in a safe place or delete it.

**It asks a person for:** Project code, key_id from the file, private_key from the file.

**What it may read.** The provider names no rights.

**Its key can do more than read.** noon does not tell how far a role reaches. Give the service account the smallest one that lists orders. Nothing is written from here.

**Where it asks.** `noon-api-gateway.noon.partners`. At most one question every 100 ms.

| It tells | How far back | How it learns what changed | Usually |
|---|---|---|---|
| Orders of a store (`orders`) | 3650 days | what changed since the last time | every 6 hours |

**What it does not tell.**

- Orders that noon sends from its own stores
- Returns
- What noon keeps and pays out: take the file from noon and give it here
- Products, their prices and their stock: noon tells them only for a number that is already known

**Read for it:** <https://noon-docs.noonpartners.dev/docs/authentication/authenticating-requests>, <https://noon-docs.noonpartners.dev/docs/api-reference/fbpi/fbpi-service-list-fbpi-orders>, <https://noon-docs.noonpartners.dev/docs/api-reference/fbpi/fbpi-service-get-fbpi-order>, <https://noon-docs.noonpartners.dev/docs/api-reference/warehouse_platform/warehouse-platform-service-list-warehouses>, <https://noon-docs.noonpartners.dev/docs/api-reference/impex/impex-service-create-export>, <https://noon-docs.noonpartners.dev/docs/overview/rate-limiting>.

### DHL (`dhl`)

**To connect it.** On developer.dhl.com sign in, create an app only for this platform and add to it "Shipment Tracking - Unified" and nothing else: the key of an app opens everything the app was given. Once DHL has approved it, open the app and choose "Show key". A new key may ask 250 times a day, once in five seconds; for more parcels ask DHL on the same page to raise it.

**It asks a person for:** House of DHL, Name of the account, Number of one of your parcels, API key.

**What it may read.** `track`.

**Where it asks.** `api-eu.dhl.com`. At most one question every 5 s and 250 a day.

| It tells | How far back | How it learns what changed | Usually |
|---|---|---|---|
| Shipments (`parcels`) | 60 days | by the numbers other sources told | once a day |

**What it does not tell.**

- What a parcel cost, and the weight it was charged for: that stands on the invoice
- What was collected at the door
- Whether a parcel went back to the sender: DHL has no word for it
- More than 250 parcels a day, until DHL raises the limit of the key

**Read for it:** <https://support-developer.dhl.com/support/solutions/articles/47001197243>, <https://support-developer.dhl.com/support/solutions/articles/47001197242>, <https://support-developer.dhl.com/support/solutions/articles/47001248615>, <https://support-developer.dhl.com/support/solutions/articles/47001209322>, <https://support-developer.dhl.com/support/solutions/articles/47001224413>, <https://github.com/netresearch/dhl-sdk-api-unified-tracking>.

### FedEx (`fedex`)

**To connect it.** On developer.fedex.com create an organization, then a project only for this platform. Choose "Track API" alone: not Ship, not Pickup, not Rate. Whoever holds the keys of a project can do everything the project was given. Move the project to production, copy the API key and the secret key from its overview, and enter them here.

**It asks a person for:** Name of the account, Number of one of your parcels, API key, Secret key.

**What it may read.** `track`.

**Where it asks.** `apis.fedex.com`. At most one question every 500 ms and 100000 a day.

| It tells | How far back | How it learns what changed | Usually |
|---|---|---|---|
| Shipments (`parcels`) | 90 days | by the numbers other sources told | every 4 hours |

**What it does not tell.**

- What a parcel cost, and the weight it was charged for: that stands on the invoice
- What was collected at the door
- Numbers FedEx has given out twice are left out, because it cannot be told which one is yours
- Stamps of a direct injection (FAD) are not answered here

**Read for it:** <https://developer.fedex.com/api/en-us/catalog/track/v1/docs.html>, <https://developer.fedex.com/api/en-us/catalog/authorization/v1/docs.html>, <https://developer.fedex.com/api/en-us/guides/ratelimits.html>, <https://developer.fedex.com/api/en-us/guides/api-reference.html>.

### LogesTechs (`logestechs`)

**To connect it.** In the portal of your delivery company, which runs on LogesTechs, open your profile, API Keys, and make a key with the usage "API Integration", only for this platform. Where that page is missing, ask the delivery company: its administrator makes one under Partners, API Integrations.

**It asks a person for:** Name of the delivery company, API key.

**What it may read.** `packages`.

**Its key can do more than read.** LogesTechs has no key that only reads: whoever holds it could also make and cancel packages. The platform asks only for the states of packages and has no way to send anything. If you do not want to give this key, bring in the parcels and the cash statements as files.

**Where it asks.** `apisv5.logestechs.com`. At most one question every 1 s.

| It tells | How far back | How it learns what changed | Usually |
|---|---|---|---|
| Shipments (`parcels`) | 90 days | by the numbers other sources told | every 4 hours |

**What it does not tell.**

- The amount to collect, the weight and the place of a package: its answer for them is not described
- What the delivery company pays out: bring its cash statement as a file
- Its messages about a change are not taken in: they carry no number of their own, and are sent only once

**Read for it:** <https://docs.logestechs.com>.

### UPS (`ups`)

**To connect it.** On developer.ups.com, signed in with the profile that holds the shipper number, open Apps and add an app only for this platform. Choose the product "Tracking" and nothing else: not Shipping, not Pickup, not Rating. Then enter its client ID and client secret here.

**It asks a person for:** Name of the account, Number of one of your parcels, Client ID, Client secret.

**What it may read.** `track`.

**Where it asks.** `onlinetools.ups.com`. At most one question every 1 s.

| It tells | How far back | How it learns what changed | Usually |
|---|---|---|---|
| Shipments (`parcels`) | 120 days | by the numbers other sources told | every 6 hours |

**What it does not tell.**

- Where an open parcel stands, but for "out for delivery": the list of codes is shown to customers only. Whoever has signed in at developer.ups.com can bring it
- What a parcel cost, and the weight it was charged for: that stands on the invoice
- When the cash of a parcel was collected or paid out

**Read for it:** <https://github.com/UPS-API/api-documentation/blob/main/Tracking.yaml>, <https://github.com/UPS-API/api-documentation/blob/main/OAuthClientCredentials.yaml>.

### Amazon Ads (`amazon_ads`)

**To connect it.** Create a security profile for Login with Amazon in the Amazon developer console, and apply for access to the Amazon Ads API with it: Amazon looks at the application and answers by mail. Enter the address of return shown here under Allowed Return URLs in the web settings of the profile. Copy its client ID and client secret into the fields. Then a user who may only view the advertising account allows the reading.

**It asks a person for:** Client ID of the security profile, Client secret of the security profile, Refresh token.

**What it may read.** `advertising::campaign_management`. A key that holds one of these is refused: `advertising::audiences`.

**Its key can do more than read.** Amazon knows one right for campaigns and their reports. It reaches as far as the user who allows it, so let a user who may only view the advertising account do it. Nothing is written from here.

**Where it asks.** `advertising-api-eu.amazon.com`, `api.amazon.com`. At most one question every 500 ms.

| It tells | How far back | How it learns what changed | Usually |
|---|---|---|---|
| Advertising by day (`ad_days`) | 730 days | day by day, and the last 61 days again | every 12 hours |
| Campaigns, ad sets and ads (`campaigns`) | what stands now | all of it each time | every 6 hours |

**What it does not tell.**

- Accounts of Europe, the Middle East and Africa are read. Those of the Americas and the Far East answer at another address and are not.
- Purchases after a click are counted. Amazon also shows sales of whoever only saw the advertisement, so its page may show more.
- The first reading of days waits until somebody confirms the name of the storage in which Amazon puts its reports. Should Amazon move them, it asks again.
- Campaigns of Amazon DSP are not read.

**Read for it:** <https://d3a0d0y2hgofx6.cloudfront.net/en-us/guides/account-management/authorization/authorization-grants.md>, <https://d3a0d0y2hgofx6.cloudfront.net/en-us/guides/account-management/authorization/refresh-tokens.md>, <https://d3a0d0y2hgofx6.cloudfront.net/en-us/guides/account-management/accounts/retrieve-accounts.md>, <https://d3a0d0y2hgofx6.cloudfront.net/en-us/guides/reporting/ads-v1/overview.md>, <https://d3a0d0y2hgofx6.cloudfront.net/en-us/guides/reporting/ads-v1/building-queries.md>, <https://d3a0d0y2hgofx6.cloudfront.net/en-us/guides/reporting/ads-v1/limits.md>, <https://d3a0d0y2hgofx6.cloudfront.net/en-us/guides/reporting/ads-v1/dates.md>, <https://d3a0d0y2hgofx6.cloudfront.net/en-us/guides/reporting/ads-v1/metrics/amazon-retail-conversions/purchases.md>, <https://d3a0d0y2hgofx6.cloudfront.net/en-us/guides/reporting/ads-v1/metrics/costs-and-fees/costs.md>, <https://d3a0d0y2hgofx6.cloudfront.net/en-us/guides/campaign-management/global-campaigns.md>, <https://d1y2lf8k3vrkfu.cloudfront.net/openapi/en-us/dest/AmazonAdsAPIALLReportsContract_prod_3p.json>.

### Apple Ads (`apple_ads`)

**To connect it.** In Apple Ads open Account Settings, User Management, and invite a user with the role API Account Read Only. Make a key pair on your computer with OpenSSL (curve prime256v1). The invited user signs in, opens Account Settings, API, and pastes the public key. Apple then shows clientId, teamId and keyId: copy them into the fields together with the private key.

**It asks a person for:** Number of the ad account, clientId, teamId, keyId, The private key you made.

**What it may read.** `searchadsorg`.

**Its key can do more than read.** Apple knows one right for its advertising. What it may do is decided by the role of the user: choose API Account Read Only. Nothing is written from here.

**Where it asks.** `api.ads.apple.com`, `appleid.apple.com`. At most one question every 500 ms.

| It tells | How far back | How it learns what changed | Usually |
|---|---|---|---|
| Advertising by day (`ad_days`) | 730 days | day by day, and the last 31 days again | every 12 hours |
| Campaigns, ad sets and ads (`campaigns`) | what stands now | all of it each time | every 12 hours |

**What it does not tell.**

- Days are told by campaign and not by advertisement.
- Only installs are told and no purchases.
- Only campaigns of the App Store; Apple Maps is not asked for.
- The account of Apple is kept in one of few currencies; the dinar is not among them.

**Read for it:** <https://developer.apple.com/documentation/apple-ads-platform-api/implementing-oauth-for-the-apple-ads-platform-api>, <https://developer.apple.com/documentation/apple-ads-platform-api/calling-apple-ads-platform-api>, <https://developer.apple.com/documentation/apple-ads-platform-api/rate-limits>, <https://developer.apple.com/documentation/apple-ads-platform-api/get-ad-accounts-_id_>, <https://developer.apple.com/documentation/apple-ads-platform-api/get-app-campaign-reports>, <https://developer.apple.com/documentation/apple-ads-platform-api/post-campaigns-query>, <https://developer.apple.com/documentation/apple-ads-platform-api/post-adgroups-query>, <https://developer.apple.com/documentation/apple-ads-platform-api/post-ads-query>, <https://ads.apple.com/app-store/help/campaigns/0022-use-the-apple-ads-platform-api>.

### Google Ads (`google_ads`)

**To connect it.** In the Google Cloud console make a project, enable the Google Ads API in it and apply for Explorer access on its overview page: without it only test accounts answer. Make a service account in the same project and a key for it as JSON. In Google Ads open Admin, Access and security, Users, add the address of the service account and choose Read only. A second administrator may have to approve it. Copy client_email and private_key from the JSON file into the fields, then keep the file in a safe place or delete it.

**It asks a person for:** Customer ID, client_email of the service account, private_key of the service account.

**What it may read.** `https://www.googleapis.com/auth/adwords`.

**Its key can do more than read.** Google knows one right for all of Google Ads. What it may do is decided by the access level you give the service account in Google Ads: choose Read only. Nothing is written from here.

**Where it asks.** `googleads.googleapis.com`, `oauth2.googleapis.com`. At most one question every 500 ms and 2880 a day.

| It tells | How far back | How it learns what changed | Usually |
|---|---|---|---|
| Advertising by day (`ad_days`) | 1100 days | day by day, and the last 31 days again | every 6 hours |
| Campaigns, ad sets and ads (`campaigns`) | what stands now | all of it each time | every 6 hours |
| Ad creatives (`creatives`) | what stands now | all of it each time | once a day |

**What it does not tell.**

- Without Explorer access of the project only test accounts answer.
- Conversions are added for up to 30 days and longer where the window was set so; the last 31 days are read again each time.
- Days are told by campaign and not by advertisement.
- What was spent is not the bill of Google.

**Read for it:** <https://developers.google.com/google-ads/api/rest/common/search>, <https://developers.google.com/google-ads/api/rest/auth>, <https://developers.google.com/google-ads/api/docs/oauth/service-accounts>, <https://developers.google.com/identity/protocols/oauth2/service-account>, <https://developers.google.com/google-ads/api/docs/api-policy/access-levels>, <https://developers.google.com/google-ads/api/docs/conversions/reporting>, <https://developers.google.com/google-ads/api/docs/reporting/segmentation>, <https://developers.google.com/google-ads/api/fields/v26/campaign>, <https://developers.google.com/google-ads/api/fields/v26/campaign_budget>, <https://developers.google.com/google-ads/api/fields/v26/ad_group_ad>, <https://developers.google.com/google-ads/api/docs/account-management/get-account-hierarchy>.

### Google Analytics 4 (`ga4`)

**To connect it.** In the Google Cloud console make a project and enable the Google Analytics Data API and the Google Analytics Admin API in it. Make a service account there and a key for it as JSON. In Google Analytics open Admin, Property access management, add the address of the service account and give it the role Viewer. Copy client_email and private_key from the JSON file into the fields, then keep the file in a safe place or delete it.

**It asks a person for:** Property ID, client_email of the service account, private_key of the service account.

**What it may read.** `https://www.googleapis.com/auth/analytics.readonly`. A key that holds one of these is refused: `https://www.googleapis.com/auth/analytics`, `https://www.googleapis.com/auth/analytics.edit`.

**Where it asks.** `analyticsadmin.googleapis.com`, `analyticsdata.googleapis.com`, `oauth2.googleapis.com`. At most one question every 500 ms.

| It tells | How far back | How it learns what changed | Usually |
|---|---|---|---|
| Website visits by day (`web_days`) | 1100 days | day by day, and the last 13 days again | every 12 hours |

**What it does not tell.**

- Google leaves out rows with very few people and puts what is left over under "(other)", so sums can be lower than in its own pages.
- The last 12 days still change, also where a visit came from, and are read again.
- Whoever refuses cookies may be missing.

**Read for it:** <https://developers.google.com/analytics/devguides/reporting/data/v1/rest/v1beta/properties/runReport>, <https://developers.google.com/analytics/devguides/reporting/data/v1/rest/v1beta/RunReportResponse>, <https://developers.google.com/analytics/devguides/reporting/data/v1/api-schema>, <https://developers.google.com/analytics/devguides/reporting/data/v1/quotas>, <https://developers.google.com/analytics/devguides/config/admin/v1/rest/v1beta/properties/get>, <https://support.google.com/analytics/answer/11198161>, <https://developers.google.com/identity/protocols/oauth2/service-account>.

### Google Search Console (`search_console`)

**To connect it.** In the Google Cloud console make a project and enable the Google Search Console API in it. Make a service account there and a key for it as JSON. In Search Console open Settings, Users and permissions, add the address of the service account and choose Restricted. Copy client_email and private_key from the JSON file into the fields, then keep the file in a safe place or delete it.

**It asks a person for:** client_email of the service account, private_key of the service account.

**What it may read.** `https://www.googleapis.com/auth/webmasters.readonly`. A key that holds one of these is refused: `https://www.googleapis.com/auth/webmasters`.

**Where it asks.** `www.googleapis.com`, `oauth2.googleapis.com`. At most one question every 200 ms.

| It tells | How far back | How it learns what changed | Usually |
|---|---|---|---|
| Search results by day (`search_days`) | 480 days | day by day, and the last 5 days again | once a day |

**What it does not tell.**

- A day is that of California, not that of the company.
- What only few people typed is left out by Google.
- Only the usual web results: no pictures, news or Discover.

**Read for it:** <https://developers.google.com/webmaster-tools/v1/searchanalytics/query>, <https://developers.google.com/webmaster-tools/v1/sites/list>, <https://support.google.com/webmasters/answer/7687615>, <https://developers.google.com/identity/protocols/oauth2/service-account>.

### Meta Ads (`meta_ads`)

**To connect it.** Your business needs an app of its own at Meta for Developers with the Marketing API added to it. In Meta Business Suite, open the settings of the business, Users, System users, and add one as an employee and not as an administrator. Give it your advertising accounts with the right to view their performance and nothing more. Then generate a token for your app and tick ads_read, and nothing else. For your own accounts no review by Meta is needed; until Meta raises the app to full access it answers fewer questions an hour. If your business has to use tokens that expire, make a new one every 60 days and enter it here.

**It asks a person for:** Access token of the system user.

**What it may read.** `ads_read`. A key that holds one of these is refused: `ads_management`, `business_management`, `pages_manage_*`, `catalog_management`.

**Where it asks.** `graph.facebook.com`. At most one question every 1 s.

| It tells | How far back | How it learns what changed | Usually |
|---|---|---|---|
| Advertising by day (`ad_days`) | 1100 days | day by day, and the last 29 days again | every 6 hours |
| Campaigns, ad sets and ads (`campaigns`) | what stands now | all of it each time | every 6 hours |
| Ad creatives (`creatives`) | what stands now | all of it each time | once a day |

**What it does not tell.**

- Meta does not say whether tax is in what was spent, and it is not its bill.
- The last 28 days still change; each reading asks for them again.
- What was spent on advertisements deleted before the first reading may be missing.
- No reach over several days: the days cannot be added.

**Read for it:** <https://developers.facebook.com/docs/marketing-api/reference/ad-account/insights/>, <https://developers.facebook.com/docs/marketing-api/insights/best-practices>, <https://developers.facebook.com/docs/marketing-api/reference/ads-action-stats/>, <https://developers.facebook.com/docs/marketing-api/reference/ad-campaign-group/>, <https://developers.facebook.com/docs/marketing-api/reference/ad-campaign/>, <https://developers.facebook.com/docs/marketing-api/reference/adgroup>, <https://developers.facebook.com/docs/marketing-api/reference/ad-creative>, <https://developers.facebook.com/docs/marketing-api/currencies>, <https://developers.facebook.com/docs/marketing-api/get-started/authorization>, <https://developers.facebook.com/docs/marketing-api/get-started/authentication>, <https://developers.facebook.com/docs/graph-api/reference/user/permissions/>, <https://developers.facebook.com/docs/graph-api/results>, <https://developers.facebook.com/docs/graph-api/guides/error-handling>, <https://developers.facebook.com/docs/marketing-api/best-practices/storing_adobjects>, <https://developers.facebook.com/docs/graph-api/overview/rate-limiting>, <https://developers.facebook.com/docs/graph-api/changelog/versions>.

### Microsoft Advertising (`microsoft_ads`)

**To connect it.** Register an application in the Azure portal under App registrations, for accounts in any organisation and personal Microsoft accounts. Enter the address of return shown here as its redirect URI for the web, and create a client secret: it is shown only once. The developer token is requested by a super admin in the Microsoft Advertising Developer Portal under Account. Then a user with the role Viewer allows the reading.

**It asks a person for:** Customer ID (cid), Client ID of the application, Client secret of the application, Developer token, Refresh token.

**What it may read.** `https://ads.microsoft.com/msads.manage`. A key that holds one of these is refused: `https://ads.microsoft.com/ads.manage`.

**Its key can do more than read.** Microsoft knows one right for all of its advertising. It reaches as far as the user who allows it, so let a user with the role Viewer do it. Nothing is written from here.

**Where it asks.** `campaign.api.bingads.microsoft.com`, `reporting.api.bingads.microsoft.com`, `clientcenter.api.bingads.microsoft.com`, `login.microsoftonline.com`. At most one question every 500 ms.

| It tells | How far back | How it learns what changed | Usually |
|---|---|---|---|
| Advertising by day (`ad_days`) | 730 days | day by day, and the last 31 days again | every 12 hours |
| Campaigns, ad sets and ads (`campaigns`) | what stands now | all of it each time | every 6 hours |

**What it does not tell.**

- Microsoft tells its days in UTC, so a day begins at three in the morning in Kuwait and differs a little from the page of Microsoft Advertising.
- Microsoft does not say which conversions are purchases. Their number and value are shown as its own claim and not as purchases.
- The first reading of days waits until somebody confirms the name of the storage in which Microsoft puts its reports. Should Microsoft move them, it asks again.
- A daily budget that several campaigns share is not shown.

**Read for it:** <https://learn.microsoft.com/en-us/advertising/guides/authentication-oauth?view=bingads-13>, <https://learn.microsoft.com/en-us/advertising/guides/get-started?view=bingads-13>, <https://learn.microsoft.com/en-us/advertising/customer-management-service/searchaccounts?view=bingads-13>, <https://learn.microsoft.com/en-us/advertising/campaign-management-service/getcampaignsbyaccountid?view=bingads-13>, <https://learn.microsoft.com/en-us/advertising/reporting-service/campaignperformancereportrequest?view=bingads-13>, <https://learn.microsoft.com/en-us/advertising/reporting-service/campaignperformancereportcolumn?view=bingads-13>, <https://learn.microsoft.com/en-us/advertising/guides/request-download-report?view=bingads-13>, <https://learn.microsoft.com/en-us/advertising/guides/reports?view=bingads-13>, <https://learn.microsoft.com/en-us/advertising/guides/handle-service-errors-exceptions?view=bingads-13>.

### Snapchat Ads (`snapchat_ads`)

**To connect it.** In Snapchat Ads Manager open Business Details as an administrator of the organisation and create an OAuth application under OAuth Apps. Enter the address of return shown here as its redirect URI. The client secret is shown only once: copy both into the fields at once. Then a user with the role Reports of the ad account allows the reading.

**It asks a person for:** Client ID of the application, Client secret of the application, Refresh token.

**What it may read.** `snapchat-marketing-api`. A key that holds one of these is refused: `snapchat-offline-conversions-api`.

**Its key can do more than read.** Snapchat knows one right for all of its advertising. It reaches as far as the user who allows it, so let a user with the role Reports of the ad account do it. Nothing is written from here.

**Where it asks.** `adsapi.snapchat.com`, `accounts.snapchat.com`. At most one question every 150 ms.

| It tells | How far back | How it learns what changed | Usually |
|---|---|---|---|
| Advertising by day (`ad_days`) | 1100 days | day by day, and the last 9 days again | every 6 hours |
| Campaigns, ad sets and ads (`campaigns`) | what stands now | all of it each time | every 6 hours |
| Ad creatives (`creatives`) | what stands now | all of it each time | once a day |

**What it does not tell.**

- Days are told by campaign and not by advertisement.
- What was brought counts swipes of the last seven days only. The Ads Manager usually shows more.
- Whether an advertisement is a picture or a film is not known.

**Read for it:** <https://developers.snap.com/marketing-api/Ads-API/authentication>, <https://developers.snap.com/marketing-api/Ads-API/measurement>, <https://developers.snap.com/marketing-api/Ads-API/organizations>, <https://developers.snap.com/marketing-api/Ads-API/api-patterns>, <https://developers.snap.com/marketing-api/Ads-API/rate-limits>, <https://developers.snap.com/marketing-api/Ads-API/campaigns>, <https://developers.snap.com/marketing-api/Ads-API/ad-squads>, <https://developers.snap.com/marketing-api/Ads-API/ads>, <https://developers.snap.com/marketing-api/Ads-API/creatives>, <https://developers.snap.com/marketing-api/Ads-API/delivery-status>.

### A platform of one's own (`own_platform`)

**To connect it.** Give whoever looks after the platform the page "Contract for systems of one's own" (docs/v7/OWN_SYSTEMS_CONTRACT.md). It says which questions have to be answered and shows an answer to each. Then enter the name of the server and the key made for it here.

**It asks a person for:** Name of the server, Reading key.

**What it may read.** `premier.read`.

**Where it asks.** `{own:server}`. At most one question every 500 ms.

| It tells | How far back | How it learns what changed | Usually |
|---|---|---|---|
| Subscription plans (`plans`) | what stands now | all of it each time | once a day |
| Subscriptions (`subscriptions`) | 3650 days | what changed since the last time | every hour |
| Bills to subscribers (`bills`) | 3650 days | what changed since the last time | every hour |
| Usage by day (`usage_days`) | 1100 days | day by day, and the last 3 days again | every 6 hours |
| Availability of services (`service_checks`) | 1100 days | day by day, and the last 3 days again | every 6 hours |
| Service incidents (`incidents`) | 3650 days | what changed since the last time | every hour |

**What it does not tell.**

- A subscriber is a number here. Names, addresses and telephone numbers of subscribers are neither asked for nor kept.
- What is told is what your platform says; money that came in is compared with the payment provider and the bank only once they are connected.

**Read for it:** <https://github.com/hisham7961/premier-dash/blob/main/docs/v7/OWN_SYSTEMS_CONTRACT.md>.

### A shop or interface of one's own (`own_shop`)

**To connect it.** Give whoever looks after the shop the page "A shop of one's own"; it comes with the platform. It says which four questions the shop has to answer and shows an answer to each. Then enter the name of the server and the key made for it here.

**It asks a person for:** Name of the shop's server, Reading key.

**What it may read.** `premier.read`.

**Where it asks.** `{own:shop}`. At most one question every 500 ms.

**It can send word** that something changed. A message is only a hint: what changed is asked for afterwards.

| It tells | How far back | How it learns what changed | Usually |
|---|---|---|---|
| Orders of a store (`orders`) | 3650 days | what changed since the last time | every hour |
| Returns and cancellations (`returns`) | 3650 days | what changed since the last time | every hour |
| Products on offer (`listings`) | what stands now | all of it each time | every 12 hours |

**What it does not tell.**

- What the shop does not answer: a place left out is shown as not told

**Read for it:** <https://github.com/hisham7961/premier-dash/blob/main/docs/v7/data/OWN_SHOP.md>.

### A supplier portal (`supplier_portal`)

**To connect it.** Give whoever looks after the portal of the supplier the page "Parcels, stock and supplies of one's own" (docs/v7/data/OWN_SUPPLY.md). It says which questions have to be answered and shows an answer to each. Then enter the name of the server and the key made for it here.

**It asks a person for:** Name of the server, Reading key.

**What it may read.** `premier.read`.

**Where it asks.** `{own:server}`. At most one question every 500 ms.

| It tells | How far back | How it learns what changed | Usually |
|---|---|---|---|
| Orders to suppliers (`supplies`) | 3650 days | what changed since the last time | every hour |
| Consignments from abroad (`freights`) | 3650 days | what changed since the last time | every hour |

**What it does not tell.**

- Whatever the system does not answer: a place left out is shown as not told

**Read for it:** <https://github.com/hisham7961/premier-dash/blob/main/docs/v7/data/OWN_SUPPLY.md>.

### A warehouse system (`own_warehouse`)

**To connect it.** Give whoever looks after the warehouse system the page "Parcels, stock and supplies of one's own" (docs/v7/data/OWN_SUPPLY.md). It says which questions have to be answered and shows an answer to each. Then enter the name of the server and the key made for it here.

**It asks a person for:** Name of the server, Reading key.

**What it may read.** `premier.read`.

**Where it asks.** `{own:server}`. At most one question every 500 ms.

| It tells | How far back | How it learns what changed | Usually |
|---|---|---|---|
| Stock by place (`stock`) | what stands now | all of it each time | once a day |
| Consignments from abroad (`freights`) | 3650 days | what changed since the last time | every hour |

**What it does not tell.**

- Whatever the system does not answer: a place left out is shown as not told

**Read for it:** <https://github.com/hisham7961/premier-dash/blob/main/docs/v7/data/OWN_SUPPLY.md>.

### Marketing figures of one's own (`own_marketing`)

**To connect it.** Give whoever looks after the system the page "Marketing of one's own" (docs/v7/data/OWN_MARKETING.md). It says which four questions have to be answered and shows an answer to each. Then enter the name of the server and the key made for it here.

**It asks a person for:** Name of the server, Reading key.

**What it may read.** `premier.read`.

**Where it asks.** `{own:server}`. At most one question every 500 ms.

| It tells | How far back | How it learns what changed | Usually |
|---|---|---|---|
| Campaigns, ad sets and ads (`campaigns`) | what stands now | all of it each time | every 6 hours |
| Advertising by day (`ad_days`) | 1100 days | day by day, and the last 29 days again | every 6 hours |
| Website visits by day (`web_days`) | 1100 days | day by day, and the last 29 days again | every 6 hours |

**What it does not tell.**

- Only totals by day and campaign. Lists of recipients, subscribers or partners are not taken.
- What is told is what your system says; it is not checked with the shop here.

**Read for it:** <https://github.com/hisham7961/premier-dash/blob/main/docs/v7/data/OWN_MARKETING.md>.

### Parcels of one's own or of another delivery company (`own_logistics`)

**To connect it.** Give whoever looks after the delivery system the page "Parcels, stock and supplies of one's own" (docs/v7/data/OWN_SUPPLY.md). It says which questions have to be answered and shows an answer to each. Then enter the name of the server and the key made for it here.

**It asks a person for:** Name of the server, Reading key.

**What it may read.** `premier.read`.

**Where it asks.** `{own:server}`. At most one question every 500 ms.

| It tells | How far back | How it learns what changed | Usually |
|---|---|---|---|
| Shipments (`parcels`) | 3650 days | what changed since the last time | every hour |
| Payouts and settlements (`payouts`) | 3650 days | what changed since the last time | every hour |

**What it does not tell.**

- Whatever the system does not answer: a place left out is shown as not told

**Read for it:** <https://github.com/hisham7961/premier-dash/blob/main/docs/v7/data/OWN_SUPPLY.md>.

### MyFatoorah (`myfatoorah`)

**To connect it.** In the MyFatoorah portal, with the main account, open Integration Settings, API Key, and add a key. Under Permissions tick only GetInvoicesReport, GetDepositsReport, GetDepositedInvoicesReport and GetAccountStatementReport. Never tick a permission that creates or changes payments, refunds or suppliers. Choose a day on which it ends and note it here. The user who made the key has to stay active, or the key ends with that user.

**It asks a person for:** Where the account is, Name of the account, API key.

**What it may read.** `GetInvoicesReport`, `GetDepositsReport`, `GetDepositedInvoicesReport`, `GetAccountStatementReport`. A key that holds one of these is refused: `*Refund`, `*Payment`, `*Supplier`, `Transfer*`, `Super*`.

**Where it asks.** `{country}.myfatoorah.com`. At most one question every 250 ms.

| It tells | How far back | How it learns what changed | Usually |
|---|---|---|---|
| Payments of customers (`charges`) | 1095 days | what changed since the last time | every hour |
| Refunds (`refunds`) | 1095 days | what changed since the last time | every hour |
| Disputed payments (`disputes`) | 1095 days | what changed since the last time | every hour |
| Payouts and settlements (`payouts`) | 1095 days | what changed since the last time | every 6 hours |
| Account balances (`balances`) | what stands now | all of it each time | every 6 hours |

**What it does not tell.**

- Fees that are not charged for a single payment, such as a subscription or the fee of a deposit, are in the statement of the account and are not read.
- How far a key reaches is not told by MyFatoorah. Give one that only reads reports.
- MyFatoorah does not say whose a key is. After another key was given, nothing is read until a person gives the source to its company once more.

**Read for it:** <https://docs.myfatoorah.com/docs/reports>, <https://docs.myfatoorah.com/reference/get-invoices-report>, <https://docs.myfatoorah.com/reference/get-deposits-report>, <https://docs.myfatoorah.com/reference/get-deposited-invoices-report>, <https://docs.myfatoorah.com/reference/get-account-statement>, <https://docs.myfatoorah.com/docs/api-key>.

### PayPal (`paypal`)

**To connect it.** With the business account open developer.paypal.com, Apps & Credentials, switch to Live and create an app only for this platform. Under its features switch on Transaction search and switch off everything else, above all accepting payments, payouts, invoicing and disputes: this platform refuses an app that can move money. Copy the client ID and the secret. It can take some hours until PayPal gives the right to search.

**It asks a person for:** Client ID, Secret.

**What it may read.** `https://uri.paypal.com/services/reporting/search/read`, `https://uri.paypal.com/services/reporting/balances/read`. A key that holds one of these is refused: `*/services/payments/*`, `*/payments/payouts*`, `*/services/disputes/update*`, `*/services/invoicing*`, `*/services/vault/*`, `*/services/subscriptions*`.

**Where it asks.** `api-m.paypal.com`. At most one question every 250 ms.

| It tells | How far back | How it learns what changed | Usually |
|---|---|---|---|
| Payments of customers (`charges`) | 1094 days | what changed since the last time | every 3 hours |
| Refunds (`refunds`) | 1094 days | what changed since the last time | every 3 hours |
| Disputed payments (`disputes`) | 1094 days | what changed since the last time | every 3 hours |
| Payouts and settlements (`payouts`) | 1094 days | what changed since the last time | every 3 hours |
| Account balances (`balances`) | what stands now | all of it each time | every 6 hours |

**What it does not tell.**

- A transaction can take three hours until PayPal lists it.
- PayPal does not say whether it lists a transaction by the day it was made or the day it changed. The last twelve days are read again each time, a later change may be seen only when the past is read again, and no transaction is taken as gone.
- Payments the company itself makes with PayPal, and exchanges between its currencies, are not read. They can be brought in as a file.

**Read for it:** <https://developer.paypal.com/api/transaction-search/v1/search-get/>, <https://developer.paypal.com/reports/reference/t-codes>, <https://developer.paypal.com/api/transaction-search/v1>, <https://developer.paypal.com/api/rest/authentication/>.

### Stripe (`stripe`)

**To connect it.** In the Stripe Dashboard open Developers, API keys, and create a key with custom permissions. Set Read for charges and refunds, for the balance, for payouts and for disputes. Leave everything else at None and choose Write nowhere. Stripe shows the key once: copy it here. It costs nothing.

**It asks a person for:** Account ID, Restricted key.

**What it may read.** `charge_read`, `balance_read`, `payout_read`, `dispute_read`. A key that holds one of these is refused: `*_write`.

**Where it asks.** `api.stripe.com`. At most one question every 50 ms.

**It can send word** that something changed. A message is only a hint: what changed is asked for afterwards.

| It tells | How far back | How it learns what changed | Usually |
|---|---|---|---|
| Payments of customers (`charges`) | 1825 days | what changed since the last time | every hour |
| Refunds (`refunds`) | 1825 days | what changed since the last time | every hour |
| Disputed payments (`disputes`) | 1825 days | what changed since the last time | every hour |
| Payouts and settlements (`payouts`) | 1825 days | what changed since the last time | every 6 hours |
| Account balances (`balances`) | what stands now | all of it each time | every 6 hours |

**What it does not tell.**

- How far a key reaches is not told by Stripe. Give one that only reads.
- The address and the full number of a card or of a bank account are never taken in.
- Stripe does not say whose a key is. After another key was given, nothing is read until a person gives the source to its company once more.

**Read for it:** <https://docs.stripe.com/api/charges/object>, <https://docs.stripe.com/api/refunds/object>, <https://docs.stripe.com/api/disputes/object>, <https://docs.stripe.com/api/payouts/object>, <https://docs.stripe.com/api/balance_transactions/list>, <https://docs.stripe.com/reports/balance-transaction-types>, <https://docs.stripe.com/api/balance/balance_object>, <https://docs.stripe.com/currencies>, <https://docs.stripe.com/keys/permissions-reference>, <https://docs.stripe.com/keys/restricted-api-keys>, <https://docs.stripe.com/rate-limits>.

### Tabby (`tabby`)

**To connect it.** In the Tabby dashboard, as the admin of the workspace, open Sales, Stores, and choose Integrations under the store. Copy the live secret key and the merchant code. A key can only be taken back by Tabby: write to partner support if it was ever seen by somebody else.

**It asks a person for:** Country of the store, Merchant code, Live secret key.

**What it may read.** `payments`, `disputes`.

**Its key can do more than read.** Tabby gives a store one secret key and no key that only reads: whoever holds it could also give money back. The platform asks Tabby questions only and has no way to send it anything. If you do not want to give this key, bring in the settlement reports as files instead.

**Where it asks.** `{country}`. At most one question every 250 ms.

| It tells | How far back | How it learns what changed | Usually |
|---|---|---|---|
| Payments of customers (`charges`) | 1095 days | what changed since the last time | every hour |
| Refunds (`refunds`) | 1095 days | what changed since the last time | once a day |
| Disputed payments (`disputes`) | 1095 days | what changed since the last time | every 6 hours |

**What it does not tell.**

- Payouts, fees and VAT are not in the interface of Tabby. They stand in the settlement report, which Tabby sends by e-mail and offers in the dashboard under Money: bring it in as a file.
- Tabby does not say whose a key is. After another key was given, nothing is read until a person gives the source to its company once more.

**Read for it:** <https://docs.tabby.ai/api-reference/payments/list-of-all-payments>, <https://docs.tabby.ai/api-reference/disputes/get-disputes-list>, <https://docs.tabby.ai/api-reference/overview>, <https://docs.tabby.ai/pay-in-4-custom-integration/payment-statuses>, <https://docs.tabby.ai/merchant-dashboard/stores-and-listing>, <https://docs.tabby.ai/merchant-dashboard/payouts-and-settlements/settlement-reports>.

### Tamara (`tamara`)

**To connect it.** In the Tamara Partners Portal, as an admin, open General settings, API tokens, and generate a new token. Tamara asks for the code it sends by e-mail. Make a token for this platform alone, so that it can be taken back without stopping the shop.

**It asks a person for:** Name of the account, API token.

**What it may read.** `claims`.

**Its key can do more than read.** Tamara gives no token that only reads: whoever holds it could also give money back. The platform asks Tamara for the list of claims only and has no way to send it anything. If you do not want to give this token, bring in the settlement reports as files instead.

**Where it asks.** `api.tamara.co`. At most one question every 500 ms.

| It tells | How far back | How it learns what changed | Usually |
|---|---|---|---|
| Disputed payments (`disputes`) | 1095 days | what changed since the last time | every 6 hours |

**What it does not tell.**

- Tamara has no list of payments, refunds or settlements in its interface. The settlement report holds all three: download it in the Partners Portal under Billings, Settlement Dashboard, and bring it in as a file.
- Tamara does not say whose a key is. After another key was given, nothing is read until a person gives the source to its company once more.

**Read for it:** <https://docs.tamara.co/reference/list-claims>, <https://docs.tamara.co/reference/relevant-information-claims>, <https://docs.tamara.co/docs/api-token-management>, <https://docs.tamara.co/docs/pp-settle-invoice-reports>.

### Amazon Web Services (`aws`)

**To connect it.** In the AWS console open IAM, Policies, and create a policy that allows only ce:GetCostAndUsage, ec2:DescribeInstances, ec2:DescribeVolumes and rds:DescribeDBInstances. Create a user without console access, attach this policy and nothing else, and create an access key for it. Never use the key of the root user. Asking for costs is billed by AWS at 0.01 US dollars for each question and stays off until a budget for it is approved; the rest costs nothing.

**It asks a person for:** Region, Access key ID, Secret access key.

**What it may read.** `ce:GetCostAndUsage`, `ec2:DescribeInstances`, `ec2:DescribeVolumes`, `rds:DescribeDBInstances`. A key that holds one of these is refused: `iam:*`, `ec2:Run*`, `ec2:Terminate*`, `ec2:Stop*`, `rds:Delete*`, `organizations:*`.

**Where it asks.** `sts.{region}.amazonaws.com`, `ec2.{region}.amazonaws.com`, `rds.{region}.amazonaws.com`, `ce.us-east-1.amazonaws.com`. At most one question every 500 ms.

**Asking may cost money.** Nothing is asked before a budget for this account was released.

| It tells | How far back | How it learns what changed | Usually |
|---|---|---|---|
| Service costs (`cost_lines`) | 390 days | day by day, and the last 35 days again | once a day |
| Rented resources (`resources`) | what stands now | all of it each time | every 12 hours |

**What it does not tell.**

- Servers, disks and databases are those of one region. For another region connect the account once more and leave its costs off, or they are there twice.
- The costs are those before any division of a yearly payment over its months: such a payment stands on the day it was billed. Credits, refunds and taxes stand apart.
- Only the costs of this one account are asked for, also where it pays for an organisation. Connect each other account on its own.
- Until the bill of a month is written its days are an estimate and are told as one.
- How far a key reaches is not told by AWS. Give one with the four rights named above and no other.

**Read for it:** <https://docs.aws.amazon.com/aws-cost-management/latest/APIReference/API_GetCostAndUsage.html>, <https://aws.amazon.com/aws-cost-management/aws-cost-explorer/pricing/>, <https://docs.aws.amazon.com/cur/latest/userguide/Lineitem-columns.html>, <https://docs.aws.amazon.com/AWSEC2/latest/APIReference/API_DescribeInstances.html>, <https://docs.aws.amazon.com/AWSEC2/latest/APIReference/API_DescribeVolumes.html>, <https://docs.aws.amazon.com/AmazonRDS/latest/APIReference/API_DescribeDBInstances.html>, <https://docs.aws.amazon.com/STS/latest/APIReference/API_GetCallerIdentity.html>, <https://docs.aws.amazon.com/IAM/latest/UserGuide/reference_sigv-create-signed-request.html>.

### Anthropic (`anthropic`)

**To connect it.** This needs a Claude Enterprise organisation. Its primary owner signs in to claude.ai, opens Organization settings, API, and turns on Analytics API. Then under Keys choose Create key, tick the scope read:analytics and nothing else, and copy the key: it is shown once. An organisation that only has the Claude Console cannot make such a key. There, bring the costs in as a file.

**It asks a person for:** Name of the organisation, Analytics API key.

**What it may read.** `read:analytics`. A key that holds one of these is refused: `org:admin`, `delete:compliance_user_data`.

**Where it asks.** `api.anthropic.com`. At most one question every 1500 ms.

| It tells | How far back | How it learns what changed | Usually |
|---|---|---|---|
| Service costs (`cost_lines`) | 360 days | day by day, and the last 35 days again | once a day |
| Usage by day (`usage_days`) | 360 days | day by day, and the last 35 days again | once a day |

**What it does not tell.**

- Only for Claude Enterprise. The admin key of a Claude Console organisation can also manage it, so it is not taken.
- The interface is in beta. Nothing before 1 January 2026 and nothing older than 365 days is told.
- A day can arrive up to 24 hours late. Credits, taxes and the invoice are not told.

**Read for it:** <https://platform.claude.com/docs/en/manage-claude/usage-cost-analytics-api>, <https://platform.claude.com/docs/en/manage-claude/admin-api-keys>, <https://platform.claude.com/docs/en/manage-claude/analytics-api>, <https://platform.claude.com/docs/en/api/errors>, <https://platform.claude.com/docs/en/manage-claude/usage-cost-api>.

### App Store Connect (`app_store_connect`)

**To connect it.** The Account Holder or an Admin opens App Store Connect, Users and Access, Integrations, App Store Connect API, and generates a team key with the role Sales and no other: a key of one person cannot read sales reports. Copy the issuer ID above the list and the key ID, and download the private key. It costs nothing beside the membership.

**It asks a person for:** Vendor number, Issuer ID, Key ID, Private key (the .p8 file).

**What it may read.** `Sales`. A key that holds one of these is refused: `Admin`, `Finance`, `App Manager`, `Developer`, `Marketing`, `Customer Support`.

**Where it asks.** `api.appstoreconnect.apple.com`. At most one question every 1100 ms.

| It tells | How far back | How it learns what changed | Usually |
|---|---|---|---|
| Usage by day (`usage_days`) | 360 days | day by day, and the last 5 days again | once a day |

**What it does not tell.**

- A report stands from about 8 in the morning Pacific Time on the next day, and a day is a day there, not here.
- Apple does not tell its commission by day. It stands neither here nor apart from the taxes.
- Reports are kept for one year. Reviews, names of buyers and numbers of subscribers are never read.
- A refund of a part of a price is not among the proceeds: Apple writes it as a line of no unit, and it is laid aside. The payout holds it.
- What was paid out is settled by month and comes with the bank or as a file.

**Read for it:** <https://developer.apple.com/documentation/appstoreconnectapi/get-v1-salesreports>, <https://developer.apple.com/help/app-store-connect/reference/reporting/summary-sales-report>, <https://developer.apple.com/help/app-store-connect/reference/reporting/product-type-identifiers>, <https://developer.apple.com/help/app-store-connect/reference/reporting/sales-and-trends-reports-availability>, <https://developer.apple.com/documentation/appstoreconnectapi/creating-api-keys-for-app-store-connect-api>, <https://developer.apple.com/documentation/appstoreconnectapi/generating-tokens-for-api-requests>, <https://developer.apple.com/help/app-store-connect/reference/account-management/role-permissions>, <https://developer.apple.com/documentation/appstoreconnectapi/identifying-rate-limits>.

### Cloudflare (`cloudflare`)

**To connect it.** In the Cloudflare dashboard open My Profile, API Tokens, Create Token, Create Custom Token. Add these permissions, each with Read: Account, Account Settings; Account, Billing; Account, Registrar Domains; Zone, Zone. Choose this account and all its zones, and set Edit nowhere. Cloudflare shows the token once. It costs nothing.

**It asks a person for:** Account ID, API token.

**What it may read.** `Account Settings Read`, `Billing Read`, `Zone Read`, `Registrar Domains Read`. A key that holds one of these is refused: `* Write`, `* Edit`, `* Admin`.

**Where it asks.** `api.cloudflare.com`. At most one question every 500 ms.

| It tells | How far back | How it learns what changed | Usually |
|---|---|---|---|
| Service costs (`cost_lines`) | 365 days | day by day, and the last 35 days again | once a day |
| Rented resources (`resources`) | what stands now | all of it each time | once a day |

**What it does not tell.**

- A site and the domain it stands on are two things here: the site is told as a network and only a domain registered at Cloudflare as a domain.
- Buckets, workers and how much a site was visited are not read; what they cost stands with the costs.
- How far a token reaches is not told by Cloudflare. Give one with the four rights named above.

**Read for it:** <https://developers.cloudflare.com/api/billing/usage/methods/get-v1/>, <https://developers.cloudflare.com/api/accounts/subscriptions/methods/get/>, <https://developers.cloudflare.com/api/zones/methods/list/>, <https://developers.cloudflare.com/api/registrar/registrations/methods/list/>, <https://developers.cloudflare.com/api/accounts/methods/get/>, <https://developers.cloudflare.com/fundamentals/api/reference/limits/>.

### DigitalOcean (`digitalocean`)

**To connect it.** In the DigitalOcean control panel choose the team, open API, Tokens, and generate a token with Custom Scopes. Tick read for account, billing, droplet, block_storage and database and nothing else. Do not tick view_credentials for databases: with it DigitalOcean would send their passwords along. It costs nothing.

**It asks a person for:** Personal access token.

**What it may read.** `account:read`, `billing:read`, `droplet:read`, `block_storage:read`, `database:read`. A key that holds one of these is refused: `*:create`, `*:update`, `*:delete`, `api:write`, `database:view_credentials`.

**Where it asks.** `api.digitalocean.com`. At most one question every 750 ms.

| It tells | How far back | How it learns what changed | Usually |
|---|---|---|---|
| Service costs (`cost_lines`) | 380 days | day by day, and the last 35 days again | once a day |
| Rented resources (`resources`) | what stands now | all of it each time | every 12 hours |

**What it does not tell.**

- Costs begin on 1 December 2025: DigitalOcean tells nothing earlier in this way.
- Reductions and credits stand apart from what they reduce. Taxes are not told by day.
- Clusters, apps and buckets are not listed. What they cost stands with the costs.

**Read for it:** <https://docs.digitalocean.com/reference/api/reference/billing/>, <https://docs.digitalocean.com/reference/api/reference/droplets/>, <https://docs.digitalocean.com/reference/api/reference/block-storage/>, <https://docs.digitalocean.com/reference/api/reference/databases/>, <https://docs.digitalocean.com/reference/api/reference/account/>, <https://docs.digitalocean.com/reference/api/reference/>.

### GitHub (`github`)

**To connect it.** On GitHub open Settings, Developer settings, Personal access tokens, Fine-grained tokens, and generate one. Choose the organization as resource owner and Only select repositories. Under Repository permissions set Read-only for Issues, Pull requests, Actions and Contents; Metadata comes by itself. Releases need Contents: this platform asks for no file with it. Choose Read and write nowhere. An organization may have to approve the token first. It costs nothing.

**It asks a person for:** Owner of the repositories, Fine-grained token.

**What it may read.** `metadata:read`, `issues:read`, `pull_requests:read`, `actions:read`, `contents:read`. A key that holds one of these is refused: `*:write`, `administration:*`, `secrets:*`.

**Where it asks.** `api.github.com`. At most one question every 750 ms.

| It tells | How far back | How it learns what changed | Usually |
|---|---|---|---|
| Project work (`work_items`) | 1825 days | what changed since the last time | every 2 hours |
| Rented resources (`resources`) | what stands now | all of it each time | once a day |

**What it does not tell.**

- How far a fine-grained token reaches is not told by GitHub. Give one that only reads.
- No code, no words of a commit, no title of an issue and nobody's name is taken in, and no figure about a person is made.
- Runs are read by the day they were made, 1,000 a day at most: more than that ends the reading as not whole. The last 7 days are read again, so one that ends later than that is seen to have ended with the weekly comparison. What GitHub charges is brought in as a file.
- The name of a repository is one of its kind only with its owner. After another token or another owner was given, each repository waits until a person gives it to its company once more.

**Read for it:** <https://docs.github.com/en/rest/issues/issues>, <https://docs.github.com/en/rest/issues/milestones>, <https://docs.github.com/en/rest/actions/workflow-runs>, <https://docs.github.com/en/rest/releases/releases>, <https://docs.github.com/en/rest/search/search>, <https://docs.github.com/en/rest/using-the-rest-api/rate-limits-for-the-rest-api>.

### GitLab (`gitlab`)

**To connect it.** On GitLab open the group, Settings, Access tokens, and add a token with the role Reporter and only the scope read_api. Choose a day on which it ends and write it down. GitLab.com offers tokens of a group with a paid plan; without one, a personal token of an account that is Reporter in these projects only does the same. This platform asks for no file and no code with it. It costs nothing.

**It asks a person for:** Number of the group, Group access token.

**What it may read.** `read_api`. A key that holds one of these is refused: `api`, `write_repository`, `write_registry`, `sudo`, `admin_mode`, `create_runner`, `manage_runner`, `k8s_proxy`.

**Where it asks.** `gitlab.com`. At most one question every 250 ms.

| It tells | How far back | How it learns what changed | Usually |
|---|---|---|---|
| Project work (`work_items`) | 1825 days | what changed since the last time | every 2 hours |
| Rented resources (`resources`) | what stands now | all of it each time | once a day |

**What it does not tell.**

- Only projects on gitlab.com. A GitLab on a server of one's own is not read.
- No code, no words of a commit, no title of an issue and nobody's name is taken in, and no figure about a person is made.
- What GitLab charges is brought in as a file.

**Read for it:** <https://docs.gitlab.com/api/issues/>, <https://docs.gitlab.com/api/merge_requests/>, <https://docs.gitlab.com/api/pipelines/>, <https://docs.gitlab.com/api/milestones/>, <https://docs.gitlab.com/api/releases/>, <https://docs.gitlab.com/api/projects/>, <https://docs.gitlab.com/api/groups/>, <https://docs.gitlab.com/api/personal_access_tokens/>, <https://docs.gitlab.com/security/tokens/access_token_scopes/>.

### Google Cloud (`google_cloud`)

**To connect it.** In the Google Cloud console open Billing, Billing export, and switch on the standard usage cost export into a BigQuery dataset. Make a service account and give it the role BigQuery Job User on the project that holds the export, BigQuery Data Viewer on that dataset alone, and Compute Viewer on the project whose servers are to be read. Make a key for it as JSON and copy client_email and private_key here. Google bills questions to BigQuery by what they read, the first 1 TiB of a month is free: asking for costs stays off until a budget for it is approved.

**It asks a person for:** Project ID, Project that holds the export, BigQuery dataset of the export, Table of the export, Location of the dataset, Currency of the billing account, client_email of the service account, private_key of the service account.

**What it may read.** `https://www.googleapis.com/auth/bigquery.readonly`, `https://www.googleapis.com/auth/compute.readonly`. A key that holds one of these is refused: `https://www.googleapis.com/auth/bigquery`, `https://www.googleapis.com/auth/compute`, `https://www.googleapis.com/auth/cloud-platform`.

**Where it asks.** `bigquery.googleapis.com`, `compute.googleapis.com`, `oauth2.googleapis.com`. At most one question every 500 ms.

**Asking may cost money.** Nothing is asked before a budget for this account was released.

| It tells | How far back | How it learns what changed | Usually |
|---|---|---|---|
| Service costs (`cost_lines`) | 1095 days | day by day, and the last 35 days again | once a day |
| Rented resources (`resources`) | what stands now | all of it each time | every 12 hours |

**What it does not tell.**

- Costs begin on the day the export was switched on; Google fills in the month before at most.
- Costs, servers and disks are those of one project. Connect each other project of the billing account on its own.
- What Google charges to the billing account and to no project, such as support or some taxes, is not told here. It stands on the invoice.
- After another key was given the project waits until a person gives it to its company once more: the answer to the first question names no project of its own.
- Databases, clusters and buckets are not listed. What they cost stands with the costs.

**Read for it:** <https://docs.cloud.google.com/billing/docs/how-to/export-data-bigquery-tables/standard-usage>, <https://docs.cloud.google.com/billing/docs/how-to/export-data-bigquery-setup>, <https://docs.cloud.google.com/bigquery/docs/reference/rest/v2/jobs/query>, <https://cloud.google.com/bigquery/pricing>, <https://docs.cloud.google.com/compute/docs/reference/rest/v1/instances/aggregatedList>, <https://docs.cloud.google.com/compute/docs/reference/rest/v1/disks>.

### Google Play (`google_play`)

**To connect it.** In the Google Cloud console make a service account without any role and a key for it as JSON. In the Play Console open Users and permissions, invite the address of the service account, and give it only View app information and download bulk reports, for the whole account. Copy client_email and private_key here. Do not give it financial data, reviews or releases. It costs nothing.

**It asks a person for:** Cloud Storage bucket, Package name of the app, client_email of the service account, private_key of the service account.

**What it may read.** `https://www.googleapis.com/auth/devstorage.read_only`. A key that holds one of these is refused: `https://www.googleapis.com/auth/devstorage.read_write`, `https://www.googleapis.com/auth/devstorage.full_control`, `https://www.googleapis.com/auth/androidpublisher`.

**Where it asks.** `storage.googleapis.com`, `oauth2.googleapis.com`. At most one question every 500 ms.

| It tells | How far back | How it learns what changed | Usually |
|---|---|---|---|
| Usage by day (`usage_days`) | 730 days | day by day, and the last 10 days again | once a day |

**What it does not tell.**

- Google writes these files some days late, and a day is a day in Pacific Time.
- Sales and the commission of Google stand in packed files whose names cannot be foretold. Bring the earnings report in as a file.
- Reviews and whatever names a buyer or an order are never read.

**Read for it:** <https://support.google.com/googleplay/android-developer/answer/6135870>, <https://support.google.com/googleplay/android-developer/answer/2482017>, <https://docs.cloud.google.com/storage/docs/request-endpoints>.

### Grafana (`grafana`)

**To connect it.** In Grafana open Administration, Users and access, Service accounts, and add one with the role Viewer. Where Grafana offers single permissions, choose the role None and give it only annotations:read. Add a token with an end and copy it. It costs nothing. A second person approves the name of the server here.

**It asks a person for:** Name of the server Grafana runs on, Token of a service account.

**What it may read.** `annotations:read`. A key that holds one of these is refused: `*:write`, `*:create`, `*:delete`, `Editor`, `Admin`.

**Where it asks.** `{own:server}`. At most one question every 1 s.

| It tells | How far back | How it learns what changed | Usually |
|---|---|---|---|
| Service incidents (`incidents`) | 60 days | what changed since the last time | every hour |

**What it does not tell.**

- Only where Grafana writes the steps of its alerts as annotations. Where it is set to keep them in Loki alone, there is nothing to read here.
- A step to no data or to an error neither begins nor ends an incident: then nobody was watching. Each thing under a rule is one of its own; where Grafana does not write which one it was, all under the rule stand as one.
- Dashboards and what they show are not read. Connect Prometheus for how long a service was up.

**Read for it:** <https://grafana.com/docs/grafana/latest/developer-resources/api-reference/http-api/api-legacy/annotations/>, <https://grafana.com/docs/grafana/latest/alerting/monitor-status/view-alert-state-history/>, <https://grafana.com/docs/grafana/latest/administration/service-accounts/>, <https://grafana.com/docs/grafana/latest/administration/roles-and-permissions/>.

### Hetzner Cloud (`hetzner`)

**To connect it.** In the Hetzner Console open the project, Security, API tokens, and generate a token with the permission Read. Never choose Read & Write. Do it once for each project. It costs nothing.

**It asks a person for:** Name of the project, API token.

**What it may read.** `read`. A key that holds one of these is refused: `read_write`.

**Where it asks.** `api.hetzner.cloud`. At most one question every 1 s.

| It tells | How far back | How it learns what changed | Usually |
|---|---|---|---|
| Rented resources (`resources`) | what stands now | all of it each time | every 12 hours |

**What it does not tell.**

- No interface of Hetzner tells a bill or what was used up. Bring the invoice in as a file.
- Dedicated servers of Hetzner Robot and storage boxes stand elsewhere and are not read.
- How far a token reaches is not told by Hetzner. Make one with the permission Read.

**Read for it:** <https://docs.hetzner.cloud/reference/cloud>, <https://docs.hetzner.cloud/cloud.spec.json>, <https://docs.hetzner.com/cloud/api/getting-started/generating-api-token/>.

### LiteLLM (`litellm`)

**To connect it.** In the LiteLLM dashboard make a user of its own with the role proxy_admin_viewer: it sees all spend and cannot make or delete keys or users. Make a virtual key for that user and allow it only the route /user/daily/activity/aggregated. Give the key an end and write it down. It costs nothing. A second person approves the name of the server here.

**It asks a person for:** Name of the server LiteLLM runs on, Virtual key.

**What it may read.** `/user/daily/activity/aggregated`. A key that holds one of these is refused: `proxy_admin`.

**Where it asks.** `{own:server}`. At most one question every 1 s.

| It tells | How far back | How it learns what changed | Usually |
|---|---|---|---|
| Service costs (`cost_lines`) | 730 days | day by day, and the last 3 days again | once a day |
| Usage by day (`usage_days`) | 730 days | day by day, and the last 3 days again | once a day |

**What it does not tell.**

- Every amount is reckoned by LiteLLM and stands on the bill of a provider too. Never add the two.
- LiteLLM calls this interface a beta that can change.
- A server that answers only inside a network or at another port cannot be read.

**Read for it:** <https://docs.litellm.ai/docs/proxy/cost_tracking>, <https://docs.litellm.ai/docs/proxy/access_control>, <https://docs.litellm.ai/docs/proxy/virtual_keys>, <https://raw.githubusercontent.com/BerriAI/litellm/main/litellm/types/proxy/management_endpoints/common_daily_activity.py>.

### Microsoft Azure (`azure`)

**To connect it.** In the Azure portal open Microsoft Entra ID, App registrations, and register an application without a redirect address. Under Certificates & secrets make a client secret and copy its value. Then open the subscription, Access control (IAM), and give this application the roles Reader and Cost Management Reader, no other. Write down when the secret ends. It costs nothing.

**It asks a person for:** Directory (tenant) ID, Subscription ID, Application (client) ID, Value of the client secret.

**What it may read.** `https://management.azure.com/.default`.

**Its key can do more than read.** Azure knows one scope here. What it may do is decided by the roles on the subscription: give Reader and Cost Management Reader only. Nothing is written from here.

**Where it asks.** `management.azure.com`, `login.microsoftonline.com`. At most one question every 1500 ms.

| It tells | How far back | How it learns what changed | Usually |
|---|---|---|---|
| Service costs (`cost_lines`) | 390 days | day by day, and the last 40 days again | once a day |
| Rented resources (`resources`) | what stands now | all of it each time | every 12 hours |

**What it does not tell.**

- Costs are estimates until the invoice, without prepaid credits, taxes and support charges.
- The first costs of a new subscription can take up to 48 hours to be told.
- Of resources, machines, disks, public addresses, SQL databases and storage accounts are listed.

**Read for it:** <https://learn.microsoft.com/en-us/rest/api/cost-management/query/usage>, <https://learn.microsoft.com/en-us/azure/cost-management-billing/costs/understand-cost-mgt-data>, <https://learn.microsoft.com/en-us/azure/cost-management-billing/automate/understand-usage-details-fields>, <https://learn.microsoft.com/en-us/azure/cost-management-billing/costs/manage-automation>, <https://learn.microsoft.com/en-us/rest/api/azureresourcegraph/resourcegraph/resources/resources>, <https://learn.microsoft.com/en-us/azure/governance/resource-graph/concepts/work-with-data>, <https://learn.microsoft.com/en-us/rest/api/resources/subscriptions/get>, <https://learn.microsoft.com/en-us/entra/identity-platform/v2-oauth2-client-creds-grant-flow>.

### OpenAI (`openai`)

**To connect it.** Only an owner of the organisation can do this. On the OpenAI platform open Settings, Organization, Admin keys, create a new admin key and choose its permissions: reading of usage and nothing else. Copy the key at once. It costs nothing.

**It asks a person for:** Organisation ID, Admin key.

**What it may read.** `usage read`.

**Its key can do more than read.** An admin key can do more than read when more is ticked. Choose reading of usage only: OpenAI does not tell us what a key may do.

**Where it asks.** `api.openai.com`. At most one question every 1 s.

| It tells | How far back | How it learns what changed | Usually |
|---|---|---|---|
| Service costs (`cost_lines`) | 1095 days | day by day, and the last 35 days again | once a day |
| Usage by day (`usage_days`) | 1095 days | day by day, and the last 3 days again | once a day |

**What it does not tell.**

- What was used by which person or key is not read.
- Searches, files and other tools stand only among the costs, not among the usage.
- The invoice, credits and taxes are not told here. Bring the invoice in as a file.

**Read for it:** <https://developers.openai.com/api/reference/resources/admin/subresources/organization/subresources/usage/methods/costs>, <https://developers.openai.com/api/reference/resources/admin/subresources/organization/subresources/usage/methods/completions>, <https://developers.openai.com/api/reference/resources/admin/subresources/organization/subresources/usage>, <https://help.openai.com/en/articles/9687866-admin-and-audit-logs-api-for-the-api-platform>, <https://developers.openai.com/api/docs/guides/error-codes>.

### Own telemetry (Prometheus) (`own_telemetry`)

**To connect it.** In the web configuration file of Prometheus add a user for this platform under basic_auth_users, with a long password of its own, and serve it over https. Leave --web.enable-admin-api and --web.enable-lifecycle switched off, as they are from the start: without them this interface can only be asked. It costs nothing. A second person approves the name of the server here.

**It asks a person for:** Name of the server Prometheus runs on, User name, Password.

**What it may read.** `query`. A key that holds one of these is refused: `web.enable-admin-api`, `web.enable-lifecycle`.

**Where it asks.** `{own:server}`. At most one question every 1 s.

| It tells | How far back | How it learns what changed | Usually |
|---|---|---|---|
| Availability of services (`service_checks`) | 90 days | day by day, and the last 2 days again | every 6 hours |

**What it does not tell.**

- Prometheus keeps 15 days unless it was told otherwise. A day it no longer holds comes back empty, and is not a day without faults.
- That something answered Prometheus does not say that it answered its customers. The blackbox exporter and Uptime Kuma look from outside; where this Prometheus asks an Uptime Kuma for its /metrics, each of its monitors is read here.
- A server that answers only inside a network or at another port cannot be read.

**Read for it:** <https://prometheus.io/docs/prometheus/latest/querying/api/>, <https://prometheus.io/docs/prometheus/latest/querying/basics/>, <https://prometheus.io/docs/prometheus/latest/querying/functions/>, <https://prometheus.io/docs/concepts/jobs_instances/>, <https://prometheus.io/docs/guides/multi-target-exporter/>, <https://prometheus.io/docs/guides/basic-auth/>, <https://raw.githubusercontent.com/louislam/uptime-kuma/master/server/prometheus.js>.

### Sentry (`sentry`)

**To connect it.** In Sentry open Settings, Developer Settings, Custom Integrations, and create an internal integration. Choose Read for Organization, for Project and for Issue & Event, leave everything else at No Access, and give it no webhook. Copy the token it shows. It costs nothing.

**It asks a person for:** Organisation slug, Where the data is kept, Token of an internal integration.

**What it may read.** `org:read`, `project:read`, `event:read`. A key that holds one of these is refused: `*:write`, `*:admin`, `project:releases`, `org:ci`.

**Where it asks.** `{region}`. At most one question every 500 ms.

| It tells | How far back | How it learns what changed | Usually |
|---|---|---|---|
| Availability of services (`service_checks`) | 90 days | day by day, and the last 2 days again | every 12 hours |
| Usage by day (`usage_days`) | 90 days | day by day, and the last 2 days again | every 12 hours |
| Service incidents (`incidents`) | what stands now | all of it each time | every 6 hours |
| Rented resources (`resources`) | what stands now | all of it each time | once a day |

**What it does not tell.**

- The title of an error, its text, where in the code it came from and whom it touched are never read.
- Counts reach back 90 days.
- The bill of Sentry has no interface. Bring it in as a file.

**Read for it:** <https://docs.sentry.io/api/organizations/retrieve-event-counts-for-an-organization-v2/>, <https://docs.sentry.io/api/events/list-an-organizations-issues/>, <https://docs.sentry.io/api/organizations/list-an-organizations-projects/>, <https://docs.sentry.io/api/pagination/>, <https://docs.sentry.io/api/ratelimits/>, <https://docs.sentry.io/api/auth/>, <https://docs.sentry.io/api/permissions/>.

### Stripe Billing (`stripe_billing`)

**To connect it.** In the Stripe Dashboard open Developers, API keys, and create a key with custom permissions. Set Read for subscriptions, invoices, prices, products and coupons. Leave everything else at None and choose Write nowhere. Stripe shows the key once: copy it here. It costs nothing.

**It asks a person for:** Account ID, Restricted key.

**What it may read.** `subscription_read`, `invoice_read`, `plan_read`, `product_read`, `coupon_read`. A key that holds one of these is refused: `*_write`.

**Where it asks.** `api.stripe.com`. At most one question every 100 ms.

| It tells | How far back | How it learns what changed | Usually |
|---|---|---|---|
| Subscriptions (`subscriptions`) | what stands now | all of it each time | every 12 hours |
| Subscription plans (`plans`) | what stands now | all of it each time | every 12 hours |
| Bills to subscribers (`bills`) | 1825 days | what changed since the last time | every 12 hours |

**What it does not tell.**

- Attempts to pay, fees and payouts are read by the connector for payments of the same account.
- Steps and use of a price are not read, so such a subscription has no price here.
- Names, addresses and cards of customers are never kept.

**Read for it:** <https://docs.stripe.com/api/subscriptions/object>, <https://docs.stripe.com/api/subscriptions/list>, <https://docs.stripe.com/api/prices/object>, <https://docs.stripe.com/api/invoices/object>, <https://docs.stripe.com/api/discounts/object>, <https://docs.stripe.com/billing/subscriptions/overview>, <https://docs.stripe.com/keys/permissions-reference>, <https://docs.stripe.com/keys/restricted-api-keys>.

<!-- end -->
