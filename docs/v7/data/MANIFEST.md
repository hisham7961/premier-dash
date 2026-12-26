# How a connector is described: the manifest

A connector is data. One reader (`Connect\Reading\Reader`) carries out every manifest: those that come with the platform (`resources/connect/<provider>.php`), those the owner builds in the builder and those a model proposed. `Connect\Manifest\ManifestCheck` holds each to what stands here, and a test walks all of them.
Nothing in a manifest is run. There is no expression, no code, no address out of an answer other than the next page on the same host and path. What cannot be said this way is a small class behind one of four contracts (§7).

## 1. Shape

```php
return [
    'key' => 'shopify', 'version' => 1, 'names' => ['en' => 'Shopify', 'ar' => 'شوبيفاي'],
    'area' => 'commerce',                       // commerce, marketing, payments, banking, logistics, technology, own
    'api' => ['version' => '2026-10', 'read_on' => '2026-12-27', 'documents' => ['orders' => 'https://…', 'limits' => 'https://…']],
    'settings' => [['key' => 'shop', 'names' => […], 'says' => […], 'example' => 'my-shop', 'pattern' => '/^[a-z0-9][a-z0-9-]{1,60}$/']],   // typed by a person, never a secret
    'hosts' => ['{shop}.myshopify.com'],        // an exact name, or one label of it from a setting; never a pattern, an address or a port other than 443
    'auth' => ['kind' => 'header', 'name' => 'X-Shopify-Access-Token', 'secrets' => [['key' => 'token', 'names' => […], 'says' => […]]],
               'reads' => ['read_orders', 'read_products'], 'refuses' => ['write_*'], 'granted' => ['path' => '/admin/oauth/access_scopes.json', 'rows' => 'access_scopes', 'field' => 'handle'],
               'ends' => null, 'how' => ['en' => '…', 'ar' => '…']],
    'probe' => ['path' => '/admin/api/2026-10/shop.json', 'must' => ['shop.id'], 'name' => 'shop.name'],
    'sources' => ['kind' => 'store', 'one' => ['key' => 'shop.id', 'name' => 'shop.name', 'currency' => 'shop.currency', 'zone' => 'shop.iana_timezone', 'is_tax_inside' => 'shop.taxes_included']],
    'limits' => ['every_ms' => 550, 'left' => ['header' => 'X-Shopify-Shop-Api-Call-Limit', 'as' => 'used/of'], 'again_after' => 'Retry-After', 'a_day' => null],
    'errors' => ['body' => [['when' => 'errors', 'is' => 'refused', 'says' => 'errors']], 'status' => [402 => 'not_allowed']],
    'datasets' => ['orders' => [ … §2 … ]],
    'messages' => [ … §6 … ],
    'gaps' => ['en' => […], 'ar' => […]],       // what this provider does not tell, in words
    'costs' => null,                            // or what asking costs: then off without an approved budget
];
```

`{setting}` and the words `{since} {until} {day} {source} {size} {page} {offset} {cursor}` are the only things put into a host, path, query or body, each escaped for its place. `{source}` is the source's own key.

## 2. A dataset

```php
'orders' => [
    'ask' => ['method' => 'GET', 'path' => '/admin/api/2026-10/orders.json', 'query' => ['status' => 'any', 'limit' => '{size}', 'updated_at_min' => '{since}', 'order' => 'updated_at asc'], 'size' => 250],
    'pages' => ['kind' => 'link'],                                     // §3
    'rows' => 'orders',                                                // where the rows are; '' for the answer itself; 'data[*].items' reaches into lists
    'by' => ['kind' => 'changed', 'overlap_minutes' => 10, 'as' => 'iso'],  // how only what is new is asked: changed, day, cursor, none
    'days' => ['back' => 60, 'at_once' => null],                       // how far back it goes, how many days one question may span
    'every_minutes' => ['least' => 10, 'usual' => 60],
    'whole' => false,                                                  // true: the answer is everything there is, so what is missing is gone
    'zone' => 'source',                                                // or a named one: for days and moments without a zone
    'map' => [ … §4 … ],
    'keep_if' => ['test' => [false]],                                  // rows to take, by the value of a field
    'with' => ['order_lines' => ['rows' => 'line_items', 'map' => […]]],
    'then' => ['returns' => ['path' => '/orders/{key}/refunds.json', 'only_if' => 'refunds']],  // one further question for a row; bounded
    'gaps' => ['cost' => 'Shopify gives the cost with the product and not with the order.'],
],
```

`method` may be `POST` only with `'reading' => 'why this does not change anything, with the address of the documentation that says so'`, and only for a path that ends in a word of the list `search, query, report, reports, list, graphql, searchStream, runReport, batchRunReports, get, details, status, token` or is named with a reason in `ManifestCheck::READING_POSTS`. A body is a map with the same words. For `graphql` the text stands in the manifest and begins with `query`; `mutation` and `subscription` are refused.

## 3. Pages

| kind | needs |
|---|---|
| `none` | the whole answer is one page |
| `number` | `param`, `from` (0 or 1), `of` (where the number of pages or rows stands), or it ends with a page that is not full |
| `offset` | `param`, `size`, `of` |
| `cursor` | `param`, `next` (where the next one stands), `more` (a flag, if there is one) |
| `link` | the `Link` header, `rel="next"` |
| `address` | `next`: a whole address in the answer, taken only on the same host and path |
| `days` | one question for each span of days |

A page that repeats the one before, a cursor that does not move, more pages than `Reader::MOST_PAGES` and an answer over the ceiling end the run as `partial` with the reason. A number told by the provider for the whole is compared with what came.

## 4. A field

`'placed_at' => 'created_at'` takes a value where it stands. Otherwise a list, the first the place, the rest what is done to it, in this order: `['total_price', 'money']`, `['customer.email', 'person:customer']`, `['financial_status', 'one_of' => ['paid' => 'paid', 'pending' => 'unpaid'], 'else' => 'unknown']`.

| Word | Does |
|---|---|
| `text`, `code`, `flag`, `integer`, `decimal` | reads it strictly; what is not that is refused and not turned into a nought |
| `money` · `money:minor` · `money:micro` · `money:100` | an amount as it stands · in the smallest unit of its currency · in millionths · in hundredths whatever the currency |
| `moment` · `moment:unix` · `moment:ms` · `moment:Y-m-d H:i:s` | a point in time; without a zone it is in the `zone` of the dataset |
| `day` | a day as told |
| `currency` | ISO 4217, upper case |
| `person:customer` | a digest for this company; what went in is forgotten |
| `last:4` | only the last characters |
| `minus` | the other sign |
| `one_of`, `else` | our word for theirs; a word nobody described is `unknown`, and told as a change of the source |
| `first_of` | the first place that holds something |
| `sum_of` | adds places of the same row; one that is missing makes the whole unknown |
| `is` | a value that is the same for every row, with the reason in `gaps` or `says` |
| `list_of`, `map_of` | a list of codes; codes with amounts |

`currency` of a row comes from the row; where the provider gives none, from the source, and then the manifest says `'currency' => ['source']`.

## 5. Signing in

| kind | |
|---|---|
| `header` | `name`, `before` (what stands before the value) |
| `bearer` | |
| `basic` | two secrets, or one with an empty other half |
| `query` | only where the provider knows nothing else; the address is never logged |
| `refresh` | a lasting right exchanged for a short one: `ask` (the exchange, on a host of the manifest), `token`, `lasts`, `rotates` (a new lasting one comes back and is kept in the same transaction) |
| `client` | a number and a secret of an application exchanged the same way |
| `signed` | a class of §7: `sigv4`, `jwt_es256`, `jwt_rs256`, `hmac` |

A right is given by a person who pastes what the provider's own page shows, or by the provider's consent page (`consent`: address, scopes, `state` and PKCE kept here, the way back is one page of the platform). `reads` is all that is asked for. Where `granted` can be asked, a scope of `refuses` stops the account until somebody takes it away at the provider; where it cannot, the account carries "how far this right reaches is not told by the provider".

## 6. Messages the provider sends

`['signed' => ['kind' => 'hmac_sha256', 'header' => '…', 'over' => 'body' | 't.body', 'as' => 'hex' | 'base64', 'moment' => 'header or null', 'within_minutes' => 5], 'once' => 'where its own number stands', 'kind' => 'header or place of the event', 'means' => ['orders/updated' => ['orders', 'id']], 'takes' => false]`.
`means` says which dataset is asked again and for which key. `takes` is true only where the message is the whole row in the shape of the dataset. How the message is switched on at the provider is told to the person in words: nothing is registered from here.

## 7. The four contracts for what data cannot say

`Connect\Contracts\SignsARequest` (a signature over the request), `Connect\Contracts\MakesAReport` (ask for a report, look whether it is ready, take it), `Connect\Contracts\ReadsAFile` (a format that is no table), `Connect\Contracts\ShapesARow` (one row told in several places that no word of §4 puts together). None of them holds a way out: they hand back a `Call` or rows, and the gate asks. Named in the manifest by a key of `Connect\Adapters\Known`.

## 8. What is proven

`tests/Fixtures/connect/<provider>/` holds invented answers in the shape of the documentation: `probe.json`, `<dataset>-1.json`, `<dataset>-2.json`, `expected.json` (the rows that must come out). `EveryConnectorKeepsTheContractTest` plays for each: pages to the end, the same page twice, one row changed, an empty answer, 401, 403, 429 with and without a wait, 500 then well, a redirect to another host, a sign-in page with 200, an error inside 200, a body cut off, a field gone, a field new, a word nobody described, a number as text, a currency missing; and that nothing but the declared readings left the building, that no secret stands in what was written down, and that every row carries the company of its source.

`implemented` is a manifest that passes `ManifestCheck`; `fixture_tested` one whose fixtures pass; `sandbox_verified` and `live_verified` are written by `connect_evidence` when an account of that kind read something and a person looked at it. `blocked_external` names what is missing (no public documentation, a contract with the provider, a country), and what can be brought in as a file instead.
