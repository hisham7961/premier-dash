# What a source can tell: the datasets of the fabric

One definition for whoever brings facts in (manifests, files, messages) and whoever reads them (figures, views, cases, guardians). The code of it is `Fabric\Datasets\*`, held to its tables by `EveryDatasetHasItsTableTest`.
A connector fills the fields its provider really tells. What it does not tell stays empty and is listed in its gaps; nothing is filled in with a nought, an average or a guess.

## 1. What every fact carries

| Column | Meaning |
|---|---|
| `legal_entity_id` | the company, always that of the source |
| `connect_source_id` | the source; `key` is unique inside it and nowhere else |
| `key` | the source's own number for it, as text |
| `revision`, `fabric_record_id` | which revision stands here, and the record it came from |
| `seen_at` | the moment the source gives for this state (its "updated at"), otherwise the moment it was read |
| `taken_at` | when it came in |
| `gone_at` | the source no longer has it; the fact stays |
| `on_day` | the day it counts for: a moment is turned into the day of the company, a day told by the source is taken as told. What stands without a day of its own has the day of `seen_at`, the last time it was told |

Money is `numeric(20,6)` in the currency beside it and never converted here; what has more places stands to its last digit in the record. `is_tax_inside` says whether tax is in the amounts: yes, no or not known. Quantities are `numeric(18,4)`. A code is lower case, `[a-z0-9_.:-]`. What the source calls a state is kept as `said_state` beside ours. A person is a digest made for this company; no name, address, number or message is taken in.
A child row (`↳`) belongs to its parent and goes in, changes and leaves with it.
**What a row is silent of** stays as it was told before: a field, a whole kind of child row, a field of a child row. What is told empty is not known any more. An amount stays only while the currency it was told in stays; where a row tells another one, its other amounts have to be told again. A currency that no row told is that of the source, but not for `paid_amount`, `cod_amount` and `original_amount` of a row that is in another currency than its source: those name their own or the row is turned down.
**What nobody can be known by.** A dash, a nought, "guest" and the like make no digest: the thing then has no person. A key that is somebody's address or telephone number is turned down. `account_hint` keeps the last four signs and `declaration` the last six, however much is told.
**What lasts** (`Datasets::GOES_ON`: a subscription, a dispute, an open bill, a parcel on its way…) is as old as its end where a company keeps data only for a time, and stays while it goes on. Whatever stands goes on taking news, however old it is.
**What was only a test** is left out of `Read::of`, and so is what belongs to a payment or an order of the same source that was one.

## 2. Selling

**`orders`** (`fabric_orders`, moment `placed_at`): `number` (as people call it), `placed_at`, `state` placed · confirmed · processing · shipped · delivered · completed · cancelled · returned · failed · unknown, `said_state`, `payment_state` unpaid · authorised · paid · partly_paid · refunded · partly_refunded · failed · unknown, `pay_way` card · cod · bank · wallet · later · other · unknown, `currency`, `goods` (lines before any reduction), `reduction`, `shipping`, `other_charges`, `tax`, `total` (what the customer owes), `is_tax_inside`, `coupon`, `channel` (web, app, shop, marketplace…), `country`, `city`, `customer` (digest), `is_first_order` (only if told), `came_source`, `came_medium`, `came_campaign`, `is_test`, `confirmed_at`, `shipped_at`, `delivered_at`, `cancelled_at`, `cancel_reason`, `refs` (numbers of the same thing elsewhere: `{invoice, payment, parcel, marketplace}`).
↳ **`order_lines`** (`fabric_order_lines`): `product_key`, `variant_key`, `sku`, `barcode`, `name`, `quantity`, `unit_price`, `reduction`, `tax`, `total`, `cost` (only if told), `returned_quantity`, `is_gift`, `category`.

**`returns`** (`fabric_returns`, `made_at`): `order_key`, `kind` return · refund · cancellation · exchange, `stage` asked · approved · received · refunded · refused · unknown, `reason`, `currency`, `amount`, `shipping_back`, `fee`, `is_restocked`, `made_at`, `closed_at`. ↳ **`return_lines`**: `line_key`, `sku`, `quantity`, `amount`, `condition` sellable · damaged · unknown.

**`listings`** (`fabric_listings`, `seen_at`): `product_key`, `variant_key`, `sku`, `barcode`, `name`, `brand`, `category`, `state` live · draft · hidden · ended · unknown, `price`, `was_price`, `currency`, `is_tax_inside`, `stock` (as the store tells), `weight_grams`, `has_picture`, `has_words`, `place` (marketplace or country site). What it cost before is read from its revisions.

**`promotions`** (`fabric_promotions`, `starts_at`): `code`, `name`, `kind` percent · amount · free_shipping · bundle · gift · other, `value`, `currency`, `starts_at`, `ends_at`, `least_spend`, `used`, `limit`, `state`, `is_platform_paid`.

## 3. Being paid

**`charges`** (`fabric_charges`, `made_at`): `state` authorised · captured · partly_captured · failed · voided · expired · unknown, `said_state`, `way` card · wallet · later · bank · cod · other, `scheme`, `amount`, `captured`, `refunded`, `currency`, `fee`, `fee_tax`, `net`, `failure`, `order_key`, `order_number`, `invoice_number`, `customer`, `made_at`, `captured_at`, `expected_on` (when its payout is due), `payout_key`, `paid_currency`, `paid_amount`, `rate`, `is_test`.
**`refunds`** (`fabric_refunds`, `made_at`): `charge_key`, `order_key`, `amount`, `currency`, `state` asked · done · failed · unknown, `reason`, `fee_back`.
**`disputes`** (`fabric_disputes`, `opened_at`): `charge_key`, `order_key`, `amount`, `currency`, `fee`, `reason`, `state` open · in_review · won · lost · closed · unknown, `answer_by`, `closed_at`, `recovered`.
**`payouts`** (`fabric_payouts`, `made_on`): `state` planned · on_the_way · paid · failed · held · cancelled · unknown, `made_on`, `expected_on`, `arrived_on` (as the payer says), `amount`, `currency`, `gross`, `fees`, `refunds`, `held_back`, `released`, `other`, `covers_from`, `covers_to`, `reference` (what will stand at the bank), `account_hint` (last digits). ↳ **`payout_items`**: `kind` charge · refund · dispute · fee · commission · fulfilment · storage · shipping · advertising · reserve · release · cod · tax · adjustment · other, `for_key` (charge, order or parcel), `for_kind`, `order_number` (of the shop, beside the payment), `amount`, `fee`, `net`, `currency`, `on_day`.
A settlement report of a marketplace and the cash a carrier collected and hands over are payouts too.

## 4. At the bank

A bank account or wallet is a source of kind `bank_account`; its number is kept as a digest and its last digits.
**`balances`** (`fabric_balances`, `at`): `at`, `kind` booked · available · pending · reserved · restricted · credit_line, `amount`, `currency`.
**`movements`** (`fabric_movements`, `booked_on`): `state` pending · booked · reversed, `booked_on`, `value_on`, `amount` (signed), `currency`, `kind` transfer · payout · card · fee · interest · exchange · cash · tax · other · unknown, `reference`, `about` (the text of the bank; read only with `enterprise.view_bank_details`), `other_side` (digest), `other_side_kind` company · person · bank · authority · unknown, `original_amount`, `original_currency`, `rate`, `fee`, `balance_after`, `reverses_key`.

### In the books of another program

What a bookkeeper's program says, brought as a table or read from it. Figures to manage by: no return and no law-grade book is made of them.
**`ledger_balances`** (`fabric_ledger_balances`, `on_day`): `on_day`, `account_code`, `account_name`, `account_kind` asset · liability · equity · income · expense · unknown, `debit`, `credit`, `currency`. Without a number of its own a balance goes by its day, account and currency.
**`ledger_entries`** (`fabric_ledger_entries`, `on_day`): `on_day`, `number`, `about` (read as the text of a bank is), `state` posted · draft · void, `currency`. **`ledger_lines`** (`fabric_ledger_lines`): `account_code`, `account_name`, `account_kind`, `debit`, `credit`, `currency`.

## 5. On the way and in store

**`parcels`** (`fabric_parcels`, `made_at`): `order_key`, `order_number`, `carrier`, `service`, `direction` out · back, `state` made · picked_up · in_transit · out_for_delivery · delivered · failed · returning · returned · lost · cancelled · unknown, `said_state`, `made_at`, `picked_at`, `promised_on`, `first_try_at`, `delivered_at`, `closed_at`, `tries`, `failure`, `from_country`, `from_city`, `country`, `city`, `zone`, `weight_grams`, `charged_grams`, `pieces`, `price`, `currency`, `price_parts` (code → amount), `cod_amount`, `cod_currency`, `cod_collected_at`, `cod_payout_key`, `return_of`. ↳ **`parcel_events`**: `at`, `state`, `code`, `country`, `city`.
**`stock`** (`fabric_stock`, `on_day`): `place_key`, `place_name`, `place_kind` own · carrier · marketplace · shop · on_the_way, `product_key`, `sku`, `barcode`, `lot`, `expires_on` (empty is unknown, never far away), `unit`, `on_hand`, `free`, `reserved`, `damaged`, `coming`, `unit_value`, `currency`.
**`supplies`** (`fabric_supplies`, `ordered_on`): orders to a supplier that are not in Odoo: `number`, `supplier_key`, `supplier_name`, `state` asked · ordered · partly_received · received · cancelled · unknown, `ordered_on`, `promised_on`, `received_on`, `currency`, `total`, `terms_days`. ↳ **`supply_lines`**: `sku`, `name`, `quantity`, `received`, `refused`, `unit_price`, `total`.
**`freights`** (`fabric_freights`, `booked_on`): one consignment from abroad: `mode` air · sea · road · courier · unknown, `carrier`, `origin`, `destination`, `incoterm`, `state`, `booked_on`, `expected_out`, `left_on`, `expected_in`, `arrived_on`, `cleared_on`, `received_on`, `weight_kg`, `volume_m3`, `declaration` (last signs). ↳ **`freight_lines`**: `supply_key` or `purchase_number`, `sku`, `quantity`, `received`, `unit_price`, `currency`, `weight_kg`, `volume_m3`. ↳ **`freight_costs`**: `kind` freight · insurance · duty · clearance · handling · inland · storage · inspection · tax · other, `amount`, `currency`, `is_recoverable` (tax that comes back; empty is unknown), `is_in_stock_value` (already in the books' valuation), `by` quantity · value · weight · volume · named.
**`defects`** (`fabric_defects`, `on_day`): `sku`, `lot`, `supplier_key`, `kind` damaged · faulty · wrong · expired · short, `stage` inbound · storage · delivery · customer, `quantity`, `amount`, `currency`, `claim_state`.

## 6. Being found

**`campaigns`** (`fabric_campaigns`, `seen_at`): `level` campaign · set · ad, `parent_key`, `campaign_key`, `name`, `state` on · paused · ended · draft · refused · unknown, `said_state`, `purpose`, `kind` search · social · shopping · app · display · video · email · affiliate · other, `starts_on`, `ends_on`, `budget_day`, `budget_all`, `currency`, `bidding`, `learning` learning · done · limited · unknown, `creative_key`, `countries`, `audience` new · returning · broad · list · unknown. What it was before is read from its revisions: this is how a changed budget is seen.
**`creatives`** (`fabric_creatives`, `seen_at`): `campaign_key`, `ad_key`, `format` image · video · carousel · words · collection · other, `theme` (given here by a person, not by the platform), `language`, `seconds`, `headline`, `landing_path`.
**`ad_days`** (`fabric_ad_days`, `on_day`): `campaign_key`, `set_key`, `ad_key`, `country`, `placement`, `device`, `currency`, `spend`, `shown`, `clicks`, `link_clicks`, `reached`, `views`, `is_final` (the platform still changes it or not). ↳ **`ad_claims`**: what the platform says it brought: `action` purchase · lead · cart · checkout · install · signup · other, `window` (as the platform names it), `model`, `number`, `value`, `currency`, `is_counted` (figures are made of it; `FabricAdClaim::counted` is the only condition for that). Claims are signals and never a sale.
**`web_days`** (`fabric_web_days`, `on_day`): `source`, `medium`, `campaign`, `channel`, `country`, `device`, `visits`, `people`, `new_people`, `product_views`, `carts`, `checkouts`, `purchases`, `value`, `currency`, `is_sampled` (the answer it came in was estimated from a part, held back rows with few people, or put some together: said wherever a figure of it is shown).
**`search_days`** (`fabric_search_days`, `on_day`): `page`, `query` (only where the platform gives it), `country`, `device`, `shown`, `clicks`, `position`.

## 7. Subscribers, systems, work

**`subscriptions`** (`fabric_subscriptions`, `started_at`): `customer`, `plan_key`, `state` trial · active · overdue · paused · ending · ended · unknown, `said_state`, `started_at`, `trial_ends_at`, `from_at`, `to_at`, `ends_at`, `ended_at`, `end_reason`, `seats`, `price`, `currency`, `every` day · week · month · year, `every_count`, `reduction`, `reduction_ends_at`, `is_tax_inside`, `project_key`. `price` is what one period costs with all its seats, before `reduction`; a `reduction` of nought is none, and an empty one is not known. Its movement is read from its revisions and dates.
**`plans`** (`fabric_plans`, `seen_at`): `name`, `project_key`, `price`, `currency`, `every`, `every_count`, `state`, `limits`.
**`bills`** (`fabric_bills`, `issued_at`): what was billed to a subscriber: `subscription_key`, `customer`, `number`, `state` draft · open · paid · written_off · void · unknown, `issued_at`, `due_on`, `paid_at`, `total`, `tax`, `paid`, `currency`, `from_day`, `to_day`, `credit`. Billed is not recognised.
**`cost_lines`** (`fabric_cost_lines`, `on_day`): what a service or platform charges: `to_day`, `service`, `project_key`, `resource_key`, `category` compute · storage · network · database · ai · tool · support · platform · fulfilment · tax · credit · other, `region`, `used`, `unit`, `amount`, `currency`, `tags`, `kind` usage · fixed · credit · tax · refund, `is_estimate`, `bill`.
**`usage_days`** (`fabric_usage_days`, `on_day`): `measure` (code: `calls`, `tokens_in`, `tokens_out`, `active_people`, `installs`, `removals`, `rating`, `ratings`, `crash_free`, `cpu`, `memory`, `disk`, `feature:…`, and the words below), `value`, `unit`, `limit`, `project_key`, `resource_key`, `plan_key`, `model`, `platform`, `country`.
Words of `measure` that are counted each day anew and add up over days: `calls`, `failed_calls`, `tokens_in` (read anew), `tokens_out`, `cache_read_tokens`, `cache_write_tokens`, `prompt_tokens` (whether those from the cache are inside is not told), `embedded_tokens`, `images`, `spoken_characters`, `heard_seconds`, `web_searches` · `installs`, `removals`, `updates`, `downloads`, `redownloads`, `restored`, `in_app_purchases`, `other_units`, `refunds`, `bundle_credits`, `proceeds` (its `unit` is the currency), `crashes`, `not_answering` · what became of an error: `accepted`, `filtered`, `rate_limited`, `invalid`, `abuse`, `client_discard`, `cardinality_limited` · of a platform of our own: `documents` (read or made that day). They stand in `OfServices::COUNTED_ANEW`, and a new word is written in both places. `active_people`, `rating`, `ratings`, `crash_free`, `cpu`, `memory` and `disk` are as they were told last.
**`service_checks`** (`fabric_service_checks`, `on_day`): `service_key`, `name`, `project_key`, `watched_seconds`, `up_seconds`, `down_seconds`, `checks`, `failed`, `p50_ms`, `p95_ms`, `errors`, `calls`. What was not watched is not up and not down.
**`incidents`** (`fabric_incidents`, `opened_at`): `service_key`, `project_key`, `kind` outage · errors · slow · security · dependency · other, `severity`, `state`, `opened_at`, `closed_at`, `count`, `code`.
**`resources`** (`fabric_resources`, `seen_at`): `kind` server · database · volume · bucket · network · domain · certificate · licence · seat_plan · app · repository · other, `name`, `project_key`, `region`, `state`, `cpu`, `memory_mb`, `disk_gb`, `seats`, `seats_used`, `price_month`, `currency`, `made_at`, `renews_on`, `ends_on`, `tags`.
**`work_items`** (`fabric_work_items`, `made_at`): `project_key`, `kind` milestone · issue · change · run · release · commits, `number`, `title`, `parent_key`, `state` open · merged · closed · passed · failed · published · cancelled · unknown, `labels`, `made_at`, `due_on`, `merged_at`, `closed_at`, `count`, `version`, `is_prerelease`. Nobody is named: this is about a project and not about people.
**`case_events`** (`fabric_case_events`, `at`): one step of one case of a process: `process`, `case_key`, `activity`, `at`, `zone`, `team`, `cost`, `currency`, `outcome`, `is_end`.
