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
    'sources' => ['kind' => 'store', 'is_one_everywhere' => true, 'one' => ['key' => 'shop.id', 'name' => 'shop.name', 'currency' => 'shop.currency', 'zone' => 'shop.iana_timezone', 'is_tax_inside' => 'shop.taxes_included']],
    'limits' => ['every_ms' => 550, 'left' => ['header' => 'X-Shopify-Shop-Api-Call-Limit', 'as' => 'used/of'], 'again_after' => 'Retry-After', 'a_day' => null],
    'errors' => ['body' => [['when' => 'errors', 'is' => 'error_inside', 'says' => 'errors']], 'status' => [402 => 'not_allowed']],
    'datasets' => ['orders' => [ … §2 … ]],
    'messages' => [ … §6 … ],
    'gaps' => ['en' => […], 'ar' => […]],       // what this provider does not tell, in words
    'costs' => null,                            // or what asking costs: then off without an approved budget
];
```

`{setting}` and the words `{since} {until} {day} {source} {currency} {size} {page} {offset} {cursor}` are the only things put into a host, path, query or body, each escaped for its place. `{source}` is the source's own key and `{currency}` its currency. A place whose word is not known leaves its line of the query or body out. Where a provider wants a day in pieces, `{since_year} {since_month} {since_day}` and the same with `until_` are its numbers. In a question to a dataset the headers may hold `{source}` and a setting too, never a right.

**Hosts.** An exact name of the internet, or one label of it from a setting that lets no dot through, with two fixed labels to its right, or, for a provider with a whole name of its own in each region, `{region}` alone, where that setting is a `one_of` of those whole names. A name inside a network, a number and a port are refused, and so is a name that leads to a private address at the moment of asking, without any exception. A shop or a system on the owner's own server is written `{own:setting}` with a setting of `'is' => 'host'`: that name is asked only once a second person approved it (`connect_hosts`). Every host of a manifest that did not come with the platform waits for the same approval.

**Sources.** The key of a source is its number at the provider, read from the answer, or a setting that stands in the path of the probe, where the key of somebody else is refused. Where a provider tells neither, the key is a setting alone and any right answers under it: after another right was given such a source waits (`whose_not_told`) until a person gives it to its company once more, and `gaps` says so. So does one of a `list` whose key is a name that is one of its kind only under a setting: `'under' => 'owner'` beside `key`. The same number elsewhere is another thing. `is_one_everywhere` says whether that key names one thing at the provider whoever asks (the number of a shop does, a word somebody typed does not): then a second account never gives the same thing twice, and one that is connected again goes on in its row (`life.md`).

**Settings.** Each says in exactly one way what may be typed: `pattern` (from `/^` to `$/`), `one_of`, or `is` (`host`, `zone`, `currency`). None may carry one of the words above, but one that can only be a currency may be called `currency`: it is that of the source.

**Errors.** A rule of `body` is `['when' => place, 'in' => [values], 'is' => word, 'says' => place, 'words' => ['their_code' => word]]`: it holds when something stands at `when` (or one of `in`). `is` and the words are those of `Connect\Contracts\Refused` (`authority_ended`, `not_allowed`, `too_fast`, `gone`, `bad_question`, `their_fault`, `not_an_answer`, `error_inside`). `status` maps a number from 400 on. A word of the provider is passed on, shown and logged only where it stands in `words`; every other one is `other`, because some repeat the right they were asked with.

**Limits.** `every_ms` is needed, 0 where nothing is told. `left` may be `used/of` or `left`, with `resets` (a header) and `resets_as` (`seconds`, `unix`).

**Costs.** Not null means: asked only while whoever holds the budgets says so (`Connect\Contracts\SaysWhetherItMayCost`); without an answer, no.

**Versions.** A connector that changes gets the next `version`; the one before stays as `<provider>.v<N>.php` for accounts that still run on it.

## 2. A dataset

```php
'orders' => [
    'ask' => ['method' => 'GET', 'path' => '/admin/api/2026-10/orders.json', 'query' => ['status' => 'any', 'limit' => '{size}', 'updated_at_min' => '{since}', 'order' => 'updated_at asc'], 'size' => 250],
    'pages' => ['kind' => 'link'],                                     // §3
    'rows' => 'orders',                                                // where the rows are; '' for the answer itself; 'data[*].items' reaches into lists
    'by' => ['kind' => 'changed', 'overlap_minutes' => 10, 'as' => 'iso'],  // how only what is new is asked: changed, day, cursor, none, numbers
    'days' => ['back' => 60, 'at_once' => null],                       // how far back it goes, how many days one question may span
    'every_minutes' => ['least' => 10, 'usual' => 60],
    'whole' => false,                                                  // true: the answer is everything there is, or everything of the days asked for, so what is missing is gone. For `none` and `day`
    'keeps' => false,                                                  // true, for `day`: what a day once told stays, because the source leaves out what was deleted there since
    'zone' => 'source',                                                // or a named one: for days and moments without a zone
    'map' => [ … §4 … ],
    'keep_if' => ['test' => [false]],                                  // rows to take, by the value of a field; `['not' => [0, 1]]` for those to leave out; `{currency}` is that of the source
    'with' => ['order_lines' => ['rows' => 'line_items', 'map' => […]]],
    'then' => ['returns' => ['path' => '/orders/{key}/refunds.json', 'only_if' => 'refunds']],  // one further question for a row; bounded
    'gaps' => ['cost' => 'Shopify gives the cost with the product and not with the order.'],
],
```

`method` may be `POST` only with `'reading' => 'why this does not change anything, with the address of the documentation that says so'`, and only for a path that ends in a word of the list `search, query, report, reports, list, graphql, searchStream, runReport, batchRunReports, get, details, status, token` or is named with a reason in `ManifestCheck::READING_POSTS`. A body is a map with the same words. For `graphql` the text stands in the manifest and begins with `query`; `mutation` and `subscription` are refused.
At whatever path it is asked, no query and no body may say that something is to be changed, however deep it stands: a word under `_method`, `method`, `action`, `cmd`, `command` or `do`, or the act named in a header `X-Amz-Target`, that does not begin with reading, or a text with a `mutation`, a `subscription` or a statement that writes to a table.
No path names a deed, by GET either and however it is written: `/orders/9/refund`, `/cancelOrder`. By POST a path that ends in `status`, `details` or `get` brings no body that names a state.
In a connector written here, a question by POST waits for a person each time and its `reading` is written by a person, never by a rule or a model. It is tried with the system itself only once somebody else has approved that very question (a graph, whose whole text is held, may be tried before). No query, body, header or path of it holds a right or a row of letters and digits as a constant.

`{lately}` in the `probe` is the day a week ago, `2026-12-16`, for a provider that answers only about a day that is over.

Further words of a question (`ask`, `probe`, `one`, `then`, `granted`, the asks of a report): `host` (which of `hosts`; the first otherwise) · `headers` (constants, no right among them; `{once}` is a new number for each question) · `body_as` `json` or `form` · `content` (a JSON content type of their own) · `answer` `json`, `csv`, `xml` or `text` (with `format`, a class of §7). XML is read as the things and lists it means, so that places, pages and `must` work as for JSON: `<item>`, `<member>` and what stands more than once are a list, an element without anything in it is not told · `table` `['separator', 'encoding', 'skip', 'decimal', 'thousands']` · `told_as` (content types beside the usual, never a page) · `nothing` (a status that means "there is none", such as 404) · `packed` `gzip` · `ceiling` in bytes · `bare` with the path `*`: a file at an address the provider made, asked without our right. A list in a query is written as the same name again and again.

Further words of a dataset:

| Word | |
|---|---|
| `must` | places that hold something in every true answer; for a table the headings. What lacks them is no answer |
| `rows_may_miss` | the place of the rows is left out when there are none; only with `must`, or another answer would read as "nothing" |
| `one_row` | the answer, or what stands at `rows`, is the one row. `'list'`: it is a list, and the shape makes the rows out of all of it at once, as where a provider tells steps and we keep what lies between them |
| `one` | a question for one row by `{key}`: used for messages and when somebody looks at one record |
| `then` | what comes back stands in the row at `@name` (`'delivered_at' => '@steps[0].at'`); after `Reader::THEN_A_PART` questions the rows that are finished are kept, and a reading that is left there goes on behind them; a row with more than `Reader::MOST_THEN_PAGES` pages is laid aside. Ask few rows a page where each has many. Where the answer has pages, `pages` (§3; `number`, `offset` or `cursor`) and a `size` of its own stand in it, and it is asked to its end: the pages stand there as one list, and a part is never told as all |
| `report` | `['kind' => key of §7, 'asks' => ['order' => …, 'look' => …, 'address' => …, 'take' => …]]` in place of `ask` and `pages`; `look` and `address` only where the provider has them. Ordered once: where it stands is kept with the run |
| `made` | in place of `ask`, `pages`, `rows` and `must`: a question that is made first, in three steps. See §2a |
| `shape` | a class of §7 that makes rows out of a row |
| `parts` | further questions whose rows belong to the same list: `'parts' => ['sets' => ['ask' => …, 'map' => …]]`. What a part does not say (`pages`, `rows`, `must`, `by`, `days`) is as in the first question; `keep_if`, `with` and `shape` are its own. The list ends with its last part, and only then is what is missing gone. In a list that is read by its time (`changed`, `day`) each part has an `ask` of its own, all are asked for the same time: the days that were named, or what is new since the last reading, up to one moment. How far each goes back behind it (`overlap_minutes`, `overlap_days`) and how far at all (`days.back`) is its own; named days one of them does not reach are refused, and a first reading begins for each where its provider does. One that knows no time says `by` `none`; in one that is read whole no part may be read by time. `'on' => 'made_at'` in the `by` of a part says that it is asked by that field and not by what changed: a comparison concludes about its rows (those with what its `map` holds as `is`) only where that moment was asked for. `'keeps' => true` stands at a part without time in a list by `day`, with a word `under` its key: it tells what stands today, so what it no longer names was there all the same and stays |
| `beside` | another question that tells of the same rows: `'beside' => ['claims' => [question, 'pages', 'rows', 'on' => ['segments.date' => 'segments.date', 'campaign.id' => 'campaign.id']]]`. It knows `{since}` and `{until}`, is asked once for each span and to its end, and what it tells stands in the row at `@claims` as a list, empty where nothing was told. Refused, it stops the page: a row is not taken without it |
| `costs` | as in §1, where only this dataset costs money to ask: the others do not wait for its budget |
| `with.<child>.each` | rows of a child told next to each other in the columns of the row: a list of maps in place of `rows` and `map`. One of which no place holds anything is no row; a nought is one |

`by.as` is how a moment is written: `iso`, `unix`, `ms`, `day` or a form of PHP. `by.until` says whether `{until}` belongs to the span (`inside`, as usual, or `after`). `by.settles_minutes` keeps the end of the question so many minutes before now, for a provider that answers about the last minutes with nothing. For `day`, `overlap_days` reads the last days again. For `cursor`, `by.next` is where the mark for the next time stands. `days.at_once` cuts a long span into questions for any kind of page; `month` asks once for each month of the calendar, where a provider keeps one file a month. A day before `days.back` is refused, not quietly cut.

**`numbers`: a provider that hands out nothing by itself.** A carrier tells of a parcel only to whoever names it. Only for `parcels`, only with pages of kind `none`:

`'by' => ['kind' => 'numbers', 'at_once' => 30, 'carriers' => ['fedex', 'fedex express'], 'like' => '/^[0-9]{12}$/', 'proves' => false, 'after_its_end' => 3, 'together' => false]`

- Asked about are the parcels the company knows from elsewhere (`Contracts\KnowsTheNumbers`), no older than `days.back`, open or over for `after_its_end` days at most. Never those of another company, and never one that bears the name of another carrier: `carriers` are his names in small letters and may hold a setting (`{carrier}`); the first of them stands in the row at `@carrier`. What another account at the same provider was told is no reason to ask this one. Of a system many carriers work with, only the name of the carrier belongs here, never that of the system.
- `like` is the form of his numbers. With `proves` nobody else has numbers of this form, and then a parcel without a name and the number an order names (`refs.parcel`) are his too.
- One at a time the number is `{key}`, in the path or the query. Several go into a list of the body whose one thing is written under `*` and repeated for each: `'trackingInfo' => ['*' => ['trackingNumber' => '{key}']]`, with `at_once` from 2 to 100.
- Where one is asked about at a time, the row holds the number at `@number`. With `together` all rows of the answer are one parcel and stand at `@rows`: some tell only what happened to it, one thing after the other.
- What was not asked about is laid aside (`another_number`), and so is a number that two parcels bear (`number_twice`). What the provider does not know is counted (`told.not_there`) and said at the reading (`numbers_not_there`). A shape lays one row aside with `Contracts\LaidAside`; `their_fault` beside every number ends the reading as a fault of the provider. Where one number is turned down (`not_allowed`) in a reading in which another was answered, and the `probe` still is, that one is laid aside and the reading goes on; otherwise the right does not reach and the reading ends. So a 403 never stands in `nothing`. Without a single number nobody is asked and the reading says `no_numbers_yet`.

## 2a. A question that is made first

Some providers write a report before they answer. The manifest says three steps, and the reader keeps to them:

```php
'made' => [
    'asks'    => ['number' => 'report.number', 'ask' => ['method' => 'POST', 'path' => '/v1/reports', 'reading' => 'why this changes nothing, and the page', 'body' => […]]],
    'waits'   => ['ask' => ['path' => '/v1/reports/{report}'], 'state' => 'report.state', 'ready' => ['done'], 'works' => ['queued'], 'failed' => ['broken'], 'again_after' => 60, 'most_minutes' => 240],
    'lies_at' => ['address' => 'report.address', 'may_be_none' => true, 'storage' => ['files.provider.example' => 'https://…'], 'family' => ['cloud.example' => 'https://…'],
                  'packed' => 'zip', 'as' => 'csv', 'columns' => ['Day', 'Campaign', …], 'day' => 'Day', 'below' => ['Total']],
]
```

**Ordered once.** `asks` is a post that only reads: its path ends in a word of the list of §2, or stands in `ManifestCheck::READING_POSTS` under the provider, with the page that says so (`ReadingPostsTest`). `number` is where the number of the report stands. It is kept in the place of the reading (`at.made` of its cursor) before anything else happens, so the next worker, or the next reading after one that broke off, waits for that report and orders none.

**Waited for by nobody.** The reading is let go (`report_not_ready`) and taken up again after `again_after` seconds (30 to 3600). `state` is one of `ready`, `works` and `failed`; any other word is no answer. After `most_minutes` (10 to 1440) it stands still with `report_never_ready`. One that failed, or that the provider no longer knows, is ordered once more; then the reading stands with `report_failed_twice`.

**Fetched from a place that was named.** `address` is asked only where it is `https`, without a port and without a user, and its host is exactly one of those in `storage`, each with the page that names it. No pattern, no redirect, and none of our headers, cookies or keys go along; the checks of the one way out hold for it as for any other. Everything else ends the reading with `storage_unfit` or `storage_not_named`. The address opens the report for whoever has it, so it stands in no line of a log, no run, no error and no trail. Where a provider hands the address out in a list, `alone_in` names the list: a report in several parts is refused, not read by half. `may_be_none` says that a report without an address had nothing to tell; a file with nothing in it is refused all the same.

**`family` opens nothing.** Where only the end of a name is documented (the storage of a big cloud), the reading stands still with `storage_not_approved`, and the page of the account shows the whole name the provider answered with. Somebody with `enterprise.connect` says yes to exactly this name for this one account, with their password. Until then the health of the account is `degraded`, `storage_not_approved`, with the step `decide_storage`. See [`reports.md`](reports.md).

**Taken whole or not at all.** `packed` is `gzip` or `zip` (one file in it). It is unpacked in steps, up to `most_bytes` and up to `most_times` of what came, and read line by line from a file of the moment: `as` is `csv` or `json` (a list, or one thing on each line). `columns` are those that were asked for: one missing refuses the report (`other_columns`), one more does not. With `day`, a row of a day that was not asked for refuses it (`other_days`); every row says its day as `2026-12-21`, and one that does not refuses the whole report (`other_shape`), for it may be a day in another form. Where a provider writes sums or a line of its own under the last day, `below` names how such a line begins in the place of the day; it is no row, and no day may follow it. One that is cut off, empty, or a page to sign in is refused (`cut_off`, `empty`, `other_shape`). Nothing is told before the end of the file was seen.

Its fixtures are `<dataset>.asks.json`, `<dataset>.waits.json` (`-1`, `-2` where it is not ready at first) and `<dataset>.lies_at.gz` or `.zip`; `@storages` in `expected.json` are the names somebody said yes to. `EveryConnectorKeepsTheContractTest` plays all of the above against each manifest with this word.

## 3. Pages

| kind | needs |
|---|---|
| `none` | the whole answer is one page |
| `number` | `param`, `from` (0 or 1), `of` (where the number of pages or rows stands), or it ends with a page that is not full |
| `offset` | `param`, `size`, `of` |
| `cursor` | `param`, `next` (where the next one stands), `more` (a flag, if there is one) |
| `link` | the `Link` header, `rel="next"`; one that says `results="false"` beside it leads nowhere |
| `address` | `next`: a whole address in the answer, taken only on the same host and path |
| `days` | one question for each span of days |

`link` and `address` need `words`: the names the address of the next page may bring into the query. What it brings under another name, at another host or path ends the reading. `size` names the parameter of the page size where it is not in the query; `of_is` is `rows` or `pages`; `number` and `offset` without `of` need `ask.size`, or the last page is never told apart.

**A list that moves.** While pages are turned by `number` or `offset`, a thing that changes leaves its place and everything behind it moves up by one. For `by.kind` `changed` the manifest therefore says how that is seen: `sorted_by`, the place of the moment the list is sorted by, oldest first (`'sorted_by' => ['date_modified', 'moment:unix']`), or `of`. With `sorted_by` the next question begins at the last moment of the page and not at the next number; only where more things than a page holds changed in one second is the number turned. A comparison whose question has an end (`{until}`) asks once more for what changed since. Without it, a list that has fewer things than its first page told is read again, three times at the most.

**How goods stand.** `stock` is told whole each time it is asked, or day by day: the last day of a source that was read to its end is how its stores stand, and an article it does not name there lies there no more. A manifest that would ask only for what moved since (`by.kind` `changed`) is refused.

A page that repeats the one before, a cursor that does not move, more pages than `Reader::MOST_PAGES` and an answer over the ceiling end the run as `partial` with the reason. A number told by the provider for the whole is compared with what came.
What a manifest names has to be told: an answer without the number at `of`, without a plain yes or no at `more`, or with `more` and no `next`, is another shape, and an empty page before the last of `of` pages does not fit. Name `more` and `of` only where they stand in every answer. The list of sources is read to its end or not at all: at most 50 questions and 1,000 sources.

## 4. A field

**Places.** `a.b`, `a[0].b`, `a[*].b`, `a[-1].b` for the last of a list; a name with a dot or a space in quotes: `"Order No.".x`; `^.x` in what the row stands in; `$.x` in the whole answer; `sums[code=vat].value` for the one of a list that bears a word (none is not told, two are not known). `key` is needed; `seen_at` (when it last changed there) and `is_gone` are the row's own; everything else is a field of `Fabric\Datasets\Datasets`. `@read_at` and `@read_on` are the moment and the day (of the source) its reading began, the same on every page, for what tells how it stands and not when that is: a balance has one of them in its key, or yesterday's would be written over. A place the answer does not have leaves the field out, so what was known stays, also inside a child row, and is told as missing; one that is there and empty makes it unknown. A field made of several places is left out where none of them is there, and one of `sum_of` or `join` where any is not. The list of a child that no row has is told as missing too. A key joined of several places that comes out longer than 191 signs is replaced by its digest, the same for the same text; one place alone that is longer is refused.

**Claims.** A connector that tells claims by a `window` or a `model` says with each whether figures are made of it (`is_counted`): one way of counting for each action, never two. Where nobody said so, only a claim told in a single way counts.

`'placed_at' => 'created_at'` takes a value where it stands. Otherwise a list, the first the place, the rest what is done to it, in this order: `['total_price', 'money']`, `['customer.email', 'person:customer']`, `['financial_status', 'one_of' => ['paid' => 'paid', 'pending' => 'unpaid'], 'else' => 'unknown']`.

| Word | Does |
|---|---|
| `text`, `code`, `flag`, `integer`, `decimal` | reads it strictly; what is not that is refused and not turned into a nought |
| `decimal:share` | a share of one told as a percentage: 0.15 is 15 |
| `money` · `money:minor` · `money:micro` · `money:100` | an amount as it stands · in the smallest unit of its currency · in millionths · in hundredths whatever the currency |
| `moment` · `moment:unix` · `moment:ms` · `moment:Y-m-d H:i:s` | a point in time; without a zone it is in the `zone` of the dataset. `moment:ms_of_clock` is for milliseconds counted from what the clock in that zone shows; `moment:zoned` reads a thing that holds `date` and `timezone` |
| `day` · `day:d/m/Y` | a day as told |
| `currency` | ISO 4217, upper case |
| `person:customer` | a digest for this company; what went in is forgotten |
| `last:4` | only the last characters |
| `minus` | the other sign |
| `one_of`, `else` | our word for theirs; a word nobody described is `unknown`, and told as a change of the source. A field of text may have it too, for words agreed with whoever writes them; anything else comes in as `else` |
| `first_of` | the first place that holds something |
| `any_of` | for a flag: yes where one of these places holds something other than no, nought and nothing. A place that is not there is a no and is not told as missing |
| `sum_of` | adds places of the same row; one that is empty makes the whole unknown. `['sum_of' => ['fees[*].total'], 'money']` adds every thing of a list; an empty list is a nought, a thing without its amount leaves it unknown. A place with `-` before it is taken off: `['sum_of' => ['row_total', '-discount'], 'money']` |
| `places` | beside `money:minor`: how many places behind the point this provider counts in, by currency, where that is not what ISO 4217 says: `['daily_budget', 'money:minor', 'places' => ['BHD' => 2]]` |
| `older_than` | for a flag, read from a day: `'is_final' => ['date', 'older_than' => 28]` says yes once so many days after it are over by the clock of the source. `overlap_days` has to be greater, or no day would ever be read as final. Where the day is not told as `2026-12-01`, a word says how: `['UsageDate', 'day:Ymd', 'older_than' => 28]` |
| `younger_than` | the opposite, by the same rules: `'is_estimate' => ['date', 'younger_than' => 34]` says yes for so many days and then no. Every map of `cost_lines` says whether a line is an estimate; where the provider does not, this does, for at least 32 days, so that the first day of a month is one until the month is over |
| `is` | a value that is the same for every row, with the reason in `gaps` or `says` |
| `join` | a key of several places: `['join' => ['day', 'campaign.id']]` |
| `under` | for a key: a word of ours before a number that is unique only among its own kind, `'key' => ['id', 'under' => 'volume']`, where several kinds stand in one list. Not where the key goes into a further question |
| `nth` | for a child without a number of its own: `['nth']` |
| `source_key` | the number of the source that was asked, where a row does not tell what it belongs to: `'project_key' => ['source_key']` |
| `of` | the field that holds the currency of this amount, where it is not `currency` |
| `country` | two letters |
| `list_of`, `map_of` | a list of codes; codes with amounts |

`currency` of a row comes from the row; where the provider gives none, from the source, and then the manifest says `'currency' => ['source']`. Where it names a place and nothing stands there, a row with an amount is laid aside (`currency_unknown`).

## 5. Signing in

| kind | |
|---|---|
| `header` | `name`, `before` (what stands before the value) |
| `bearer` | |
| `basic` | two secrets, or one with an empty other half |
| `query` | only where the provider knows nothing else; the address is never logged |
| `none` | nothing goes along |
| `refresh` | a lasting right exchanged for a short one: `ask` (`host`, `path`, `body`, `body_as` which is `form` unless told, `query`, `headers`, `basic` with two secrets), `gives` (`token`, `lasts`, `scopes`, `lasting`: where each stands), `rotates` (the secret whose place the new lasting one takes, in the same transaction) |
| `client` | a number and a secret of an application exchanged the same way, or an `assertion` (`kind` `jwt_es256` or `jwt_rs256`, `claims`, `head`, `key`, `lasts`) that goes into the body as `{assertion}` |
| `signed` | `by` a class of §7: `sigv4` (over every `x-amz-` header too; without `with` service and region are those of the host `service.region.amazonaws.com`), `jwt_es256`, `jwt_rs256`, `hmac`, and `with` what it needs; for `hmac`: `over` (a text with `{method} {path} {query} {body} {moment}`), `key`, `as`, `to`, `moment_to` |

`also` puts further headers with `{secret:name}` to any kind. `as` (`name`, `before`) says where the short right goes if not into `Authorization: Bearer`. Where the answer sets the cookies of a session instead of handing out a word, `gives.token` is `cookies` and `as` is `['name' => 'Cookie', 'before' => '']`. A claim may hold `{once}`, a number of its own for each. An exchange (`ask` here and in `consent`) is asked only at a path whose last word is one for a right (`token`, `access_token`, `refresh_token`, `oauth`, or `get`, `create`, `refresh`, `grant`, `exchange`, `bearer` behind one), or that is named with a reason in `ManifestCheck::EXCHANGES`. Its `body` and `query` hold single values under the usual names of such a question and no other (`ManifestCheck::EXCHANGED`), and its headers are held to the same rules as those of every question. A secret may be `optional`. `wide` says in both languages why a right is asked for that could also write; without it `ManifestCheck` refuses such a right.
Where the right is given on a page of the provider: `consent` with `address`, `client` (which secret is the application's number; `client_as` where its name there is not `client_id`), `words` (what else stands in the address), `between` (`,` where scopes are not parted by a space), `ask` and `gives` as above (`{code}`, `{back}`, `{verifier}`), and `harmless` (scopes that may come beside those of `reads`, such as `openid`).

A right is given by a person who pastes what the provider's own page shows, or by the provider's consent page (`consent`: address, scopes, `state` and PKCE kept here, the way back is one page of the platform). `reads` is all that is asked for. Where `granted` can be asked, a scope of `refuses` stops the account until somebody takes it away at the provider, and so does every other one outside `reads` whose own name says that it could change something, unless the manifest says `wide`. `refuses` is needed wherever `granted` or `gives.scopes` tells how far a right reaches; where it cannot, the account carries "how far this right reaches is not told by the provider".

## 6. Messages the provider sends

`messages` in the manifest. `ManifestCheck` refuses every word it does not know.

| Word | What it says |
|---|---|
| `signed.kind` | `hmac_sha256`, `hmac_sha512`, `hmac_sha1`, or `token`: the secret itself stands in the header |
| `signed.header`, `before`, `as` | where the signature stands, what stands before it there (`sha256=`), and `hex` or `base64` |
| `signed.over` | `body`, or `t.body`: the moment of sending is signed with it |
| `signed.moment` or `signed.parts` | the header with the moment, or the names in one header that is a list (`['moment' => 't', 'mark' => 'v1']`). Needed for `t.body` |
| `signed.within_minutes` | how old it may be, 5 where nothing is said |
| `once`, `kind`, `source` | where its own number, the kind of event and the number of the store stand: the name of a header (one with a stroke in it, `X-Shop-Topic`) or a place in the body. `source` is compared with the source the address belongs to: with its number, or, as `['X-…-Domain', '{shop}.example.com']`, with the one of `hosts` it is read at |
| `means` | by the provider's word: `['orders/updated' => ['orders', 'id']]`, the dataset that is asked again and the place of the key. A third place names the row in the body where the message brings it |
| `takes` | true only where the message is the whole row in the shape of the dataset, signed with its moment. Without it the row is read again at the source, which is always the safer way |
| `secrets` | `ours`: made here and entered at the provider. `theirs`: shown there and entered here, and the address waits until it is |
| `how` | in both languages, where a person enters the address. Nothing is ever registered from here |

A provider whose first message is a question to be answered (a challenge), or that signs a list of fields instead of the body, is not covered: its sources are read by rhythm.

## 7. The four contracts for what data cannot say

`Connect\Contracts\SignsARequest` (a signature over the request), `Connect\Contracts\MakesAReport` (ask for a report, look whether it is ready, take it), `Connect\Contracts\ReadsAFile` (a format that is no table), `Connect\Contracts\ShapesARow` (one row told in several places that no word of §4 puts together). `Connect\Adapters\OneOfEach` is ready for one case: each thing of a list that came with a `then` is a row, and finds what it stood in under `of`. None of them holds a way out: they hand back a `Call` or rows, and the gate asks. What signs is named in `Connect\Adapters\Known`; the others by the piece that needs them, in its own provider: `$this->app->bind(Known::REPORT.'amazon', AmazonReports::class)` (`Known::FORMAT`, `Known::SHAPE`).

## 8. What is proven

`tests/Fixtures/connect/<provider>/` holds invented answers in the shape of the documentation: `probe.json`, `<dataset>-1.json`, `<dataset>-2.json` (`.csv`, `.gz` where it is that), `<dataset>.one.json`, `<dataset>.<then>.json`, `<file>.head.json` for headers, and `expected.json`: the rows that must come out of each dataset, a person as `@person`, and where needed `@now`, `@since` (by dataset), `@settings`, `@key`, `@currency`, `@zone`. `_shape/` holds four invented providers to copy from. `EveryConnectorKeepsTheContractTest` plays for each: pages to the end, the same page twice, one row changed, an empty answer, 401, 403, 429 with and without a wait, 500 then well, a redirect to another host, a sign-in page with 200, an error inside 200, a body cut off, a field gone, a field new, a word nobody described, a number as text, a currency missing; and that nothing but the declared readings left the building, that no secret stands in what was written down, and that every row carries the company of its source.

`implemented` is a manifest that passes `ManifestCheck`; `fixture_tested` one whose fixtures pass: `CONNECT_PROOF=write` makes the test write `resources/connect/proof/<provider>.json`, which names this very manifest and these answers; `sandbox_verified` and `live_verified` are written by `connect_evidence` when an account of that kind read something and a person looked at it. `blocked_external` names what is missing (no public documentation, a contract with the provider, a country), and what can be brought in as a file instead.
