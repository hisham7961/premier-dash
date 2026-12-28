# What stands of V7, and how it is called

One page for whoever builds the next piece, in place of the pieces before it. The design is `../ARCHITECTURE_AND_REUSE.md`; a signature is one `python3 $S/tools/sig.py FILE` away, an address one look into `docs/openapi.json`.
What V1 to V6 have is in `docs/v6/handoff/STANDS.md` (the workforce, the shared parts of the pages) and in the sheets of `docs/v5/handoff/reuse/` (Odoo, figures, law, AI, phone): look there before you build something that could exist.
Whoever finishes a piece adds at most twelve lines here: what others call, and what surprised.

## Whose a source is
- An account at a provider is `ConnectAccount`, held by one company. What is found in it is `ConnectSource`: `legal_entity_id` is whose the facts are, `held_by` the company of the account. Only a person gives a source to a company. Given to another one, the row ends and a new one begins: once facts point at a row, its company never changes.
- `$source->asScope($provider)` is the `SourceScope` everything is taken in with. It throws where nobody gave the source, or it ended.
- Facts, records and children point at the pair (`connect_source_id`, `legal_entity_id`) with one foreign key over both.
- The words of their states are in `lang/{en,ar}/enterprise_connect.php`.

## Facts (`../data/facts.md`)
- In: `app(TakesFactsIn::class)->take($source->asScope($provider), 'orders', $rows, new Taking(...))`, inside your transaction or none; 1,000 rows are one transaction. `whole` in it means these rows are everything of the span. Whoever brings pages one by one collects the keys and calls `Fabric\Intake\Intake::missing()` once, at the true end.
- Out: `Fabric\Datasets\Read::of('orders', $companies, $days)`; gone and test ones only when asked. The words of a bank: `Read::wordsOfTheBank()` with its right. Models are named after the dataset (`FabricOrder`, `->lines`), read only.
- What a field was: `Fabric\History\Changes::of(Reference::toSource($source, 'campaigns', $key), 'budget_day', $days)`; `atStart` null is not known.
- A person: `Fabric\Intake\Persons::digest($company, 'customer', $value)` finds out by itself what it was given. The first letter of a digest says how much it proves: only `e`, `t` and `a` join two sources.
- `TellsWhatHappened` hears each change once in its transaction, `NotesAConflict` two states of one moment: bind yours, `NobodyHears` gives way. `$change->mode` tells news from history that was brought in.
- Rests something of yours on facts: a class with the tag `fabric.holds`. Holds a table of yours a digest of a person: one with `fabric.forgets`. Another rule for keeping: `fabric.keeps`.
- `GET companies/{entity}/keeping`, `PUT …/keeping/{dataset}`, `POST …/forget` with `enterprise.administer` answer for how long is kept and forget a person (`Fabric\Keep\Retention`, `Forget`). No page asks them yet.
- In a test: `Tests\Support\FabricWorld` (`takeIn`, `order`, `gone`, `fact`, `states`). Surprise: facts cannot be made with a factory or saved, on purpose.

## Which things are one (`links`, `../data/links.md`)
- `Fabric\Identity\Things::linkedTo(new Reference('order', 'source:12', $key))` gives the `FabricEntity` a key means, for the companies in scope; `Things::of(kind, company)` those that stand; `$thing->links` what hangs on it. What a row calls its thing is `Keys::sql(kind, dataset, row)`: an article is `v:`, `p:`, `s:` or `b:` and its number, a campaign `c:`, a project `k:`; an order and a customer go by the key and the digest alone, the mirror by the Odoo number.
- Figures by thing: `Joined::to($query, 'product', 'order_lines', 'f')` puts `of_thing.fabric_entity_id` beside each row, `Joined::covered(companies, kind, dataset, amount, days)` says how much of the money has none.
- Everything a source tells has a thing once `Matcher::propose(company, kind)` ran (each night, new orders and customers each hour). An article that stands in the mirror only has none.
- Two orders of two stores with one number are two things and are never even asked about.
- `IdentityChanged` (`identity.changed`) is told after every change. Whoever keeps something by thing answers `RestsOnAThing` (tag `RestsOnAThing::TAG`), and is told of before a decision is confirmed.
- Views `commerce.product_360`, `commerce.customer_360`, `commerce.order_360` (filter: the number of the thing) and `treasury.payment_360` (filter: the id of the `FabricCharge`). `/enterprise/things/:thing` and `/enterprise/matches?kind=order` can be led to on web and phone. A filter whose choices are too many to list implements `FindsAChoice`.
- In a test: `Tests\Support\ThingsOfTheWorld` over `EnterpriseWorld` (`offers`, `sells`, `look`, `thingOf`, `questions`).

## The center, its doors and the invented world (`base`)
- `Enterprise\Center\EnterpriseSwitch`: `isOnFor` (may be opened), `worksFor` and `whyNot(company)`: `off|stopped|null` (may work; bound as `SaysWhetherToRead`). `OpenCompanies::whyNot(User, company, permission)` and `::of(User, permission)` are what a job, a file, a kept answer and a tool ask again before they hand anything over.
- Doors: a file `routes/enterprise/<piece>.php` with `company` (`EnterpriseScope::company()`), `views` (`?companies=3,5|all`; `EnterpriseScope::$companies`, `ids()`, `told()` names who was left out) and `center`. The answer behind `views` carries `told()`. `Isolation\TheDoorOfEveryCompanyTest` knocks on every address by itself.
- `App\Providers\Enterprise\<Piece>Provider` is found by its name. A view is a class with the tag `Areas::VIEWS`; its `area` is one of `tower, integrations, data, marketing, commerce, treasury, supply, technology, excellence` (nine as in §3.1; the workforce is led to). `Strategy\Said` takes keys of `enterprise_<piece>` too.
- An approval `enterprise.…`, a task whose kind asks for `enterprise.…` and a notice of such a permission are shown only while the center is open to their reader: name them so and nothing else is needed.
- Tests: `use EnterpriseWorld;` then `openTheEnterprise([permissions])`. On: `$ours` (Odoo), `$ownBooks` (none), `$theirs` (another owner). People: `$owner, $insider, $ofOne, $half, $stranger, $adviser`.
  - open or close: `turnTheEnterprise(bool, ?LegalEntity)`; accounts and sources: `sources($company)` (nine with the same keys in each: `store, storeTwo, ads, adsTwo, gateway, bank, carrier, project, table`), `accountOf($company, 'invented_shop', [...])`, `giveSource($account, $company, 'store', 'store-1', [...])`.
  - rows by the contract: `takeIn($source, 'orders', [['key' => '1', 'seen_at' => '…Z', 'number' => self::SAME_ORDER, …, 'children' => […]]], ?Taking)` (asks for `TakesFactsIn`, which `facts` answers); be somebody: `inCompany($company, $user, fn () => …)`, be nobody: `unattended($company, fn)`.
  - Everybody made with `userWith()` shares one role: make whoever lacks a right last.

## A page of the center on the web (`base`)
- Pages: `resources/js/lib/enterprise/pages/<piece>.js`, a list by default (`id, to, key, within, of, takes, component`; how, stands in `lib/enterprise/center.js`). Words: `resources/js/i18n/enterprise/<piece>.en.js` and `.ar.js`, read as `enterprise.<piece>.…`; the name of a page is `enterprise.<piece>.pages.<key>`. Both are found by their names: there is no list to add to.
- A page is an `EnterprisePage` (title, and that work was stopped). It reads with `useEnterpriseResource((ask) => ask('/views/<key>', {…}))`: companies and filters go with it. What belongs to one company, `ask('/sources')`, is asked at `/enterprise/companies/{entity}/…` and throws while several are in view: such a page is `of: 'company'`. It acts through `useEnterpriseApi()`.
- `pages/enterprise/AreaPage.vue` is the page of all nine areas and draws their views (next section).
- Tests: `testing/enterprise.mjs` (`enterpriseCenter({ on, may, states, sources, areas })`) as the answer of `/enterprise/center`, then `openPage`. An address the lead has not yet written into `docs/openapi.json` fails there on purpose.

## A page of the center on the phone (`base`)
- `mobile/lib/ui/screens/enterprise/README.md` says it in four steps. Dart finds no files by itself: a piece adds one line to `_pages` in `enterprise_modules.dart` and one to each table of `l10n/enterprise/words.dart`; `enterprise_frame_test.dart` fails where one is missing. The words of the web come over with `node tools/v6/phone_words.mjs enterprise/<piece>`, those of the trail with `enterprise/acts`.
- `EnterprisePage` hands its regions an `EnterpriseSubject` with the desk to ask through. `test/enterprise_screen.dart` opens one.

## A view: what a page of an area is made of (`ground`)
- A page is a class: `Enterprise\Views\View`, tagged `Areas::VIEWS` in your provider. Written as `Enterprise\Views\Own\SourcesToday` is: `definition()` and `answer(Ask)`. Web, files, planned files, dashboards and the phone draw it without a line of yours. `Building::for($ask)->add($title, fn () => new Table(…), 'finance.view_profit')->answer($coverage, $gaps, $method)` lets a block that throws harm only itself and leaves out one its reader may not see, by name. The state follows from the coverage (`Standing`).
- A block is known by its key where it is closed or failed too: `add` takes it from the end of the title, `block('order', $title, …)` is for one that is called otherwise. State the page yourself only where the coverage would say it wrongly. Whatever page is asked for, slice by `$ask->page` and say `page`, `pages` and `all`: past the end the last page is asked for you.
- Ask it as `Views::ask(key, reader, companies, given)`, then `::of()` or `::told()`: every right and company is asked again there. `$ask->only['brand']`, `->days`, `->against`, `->currency`, `->withTax`, `->page`, `->size`, `->sort` (a bare key is the usual way of its column, `-key` the other).
- A filter gets its choices from whoever carries `OffersAChoice::TAG` (source, provider, brand, project and channel stand; add country, product, campaign, carrier, place, supplier or process once), or from the view itself with `OffersItsOwn`. What is not among them is 404 as a record and 422 as a word.
- An answer is kept until a fact of its `datasets`, a source, a line on the trail, Odoo, the day or the rights move. What moves otherwise in your tables says so with `SaysWhatMoved::TAG`. A mark is of what stands and not of the last hour alone: a moment is kept to the second, and two things move within one. A class of your own inside a block goes into `Kept\AsKept::MADE_OF`, or the answer is worked out each time.
- The sixteen: `Figures` tiles with before and range; `Course` lines over time with a forecast and events; `Bars`; `Shares` of one whole; `Steps` from a sum to a sum; `Funnel`; `Table` pages by itself; `Cohorts`; `Points` in two measures; `Paths` activities and the ways between; `Beside` things next to each other; `Timeline`; `Found` findings; `Said` sentences with their evidence; `Trust` sources; `Leads` the ways on.
- In all of them money is `Money`, a percentage and a share are out of 100 (`4.95` is 4.95 %), what is not known is null with its reason and never 0, a tone is one of `Block::GOOD|WATCH|ACT|UNKNOWN`. An invented answer of each stands in `backend/tests/Fixtures/enterprise/blocks/` (written by `WRITE_BLOCKS=1 … --filter=EveryBlockIsWrittenDown`): draw the phone from these.
- On the web `<ViewPage view="commerce.sales" companies="3,5" />` is the whole page, `<ViewBlock :block>` one part. Words of your own go into `lang/{en,ar}/enterprise_<piece>.php`, never into the client.
- A file has every row up to 5,000, is made in the request, and is judged again when it is taken (`relies_on`). A planned one keeps the question and not the answer: `report_schedules.definition` with report `enterprise_view`.
- `EveryViewKeepsTheContractTest` walks your view by itself. Put into its `everything()` the facts it needs to say something.
- A view is kept ten minutes by what it says it rests on. Where the engine behind it keeps its own answer by more than a view can name (the forecast of cash), the view says `isKept: false` and is as new as that engine.
- The companies a page is about are read with `Center\NamedCompanies::of(ids)`, once within a page. A question that would be asked once for each fact, dataset or company is asked for all of them at once: 90 for a page are few when every module adds its mark.

## The way out and the desk of an account (`wire`, `../data/{MANIFEST,wire}.md`)
- A connector is `resources/connect/<provider>.php` plus `tests/Fixtures/connect/<provider>/`. Copy one of the four of `_shape/`. `EveryConnectorKeepsTheContractTest` finds it by its file; `CONNECT_PROOF=write` with that test writes its proof. Its line in `resources/connect/catalogue.php` may go.
- Read a source: `app(ReadsASource::class)->pages($source, $dataset, new Wanted('incremental', since:, cursor:, key:, mostRows:))`, pages with rows, what was laid aside, unknown words and the cursor to go on with. It throws `Refused` (`mayPass()`, `againAfter`). Never ask a provider inside a transaction: `Signing` throws.
- What no manifest can say is a class bound in your own provider: `$this->app->bind(Known::REPORT.'amazon', …)` (`FORMAT`, `SHAPE`). Manifests from elsewhere (the builder): a `GivesManifests` with the tag `Manifests::TAG`.
- What costs is asked only where `SaysWhetherItMayCost` answers: `Connect\Life\Spending`, within a sum a second person approved.
- `Connect\Life\AccountDesk`: `draft, change, giveSecrets, consentPage, consented, takeBackSecrets, findSources, rightEnded`; `move($account, $seen, fn)` is for the moves of `life` and `runs` (row held, version compared). `SourceDesk::give/takeBack`, `HostDesk`. They throw `NotSo` (`problems`, sentences in `enterprise_wire.problems`; `NotSo::word($why, $detail)` finds the one for a `Refused`).
- Addresses `enterprise/companies/{entity}/{connectors,accounts,sources,hosts}`. Every provider's consent page leads back to the page `/enterprise/connect/back` (`Consent::WAY_BACK`), which `center` builds: `state` begins with `<company>.<account>.`, and it puts `state` and `code` to `accounts/<account>/consent`.
- `connect_evidence` is written by `Connect\Life\Proof::confirm` alone. `Support\Breaker` is a breaker for anything.
- Tests: `use PlaysAProvider;` after `EnterpriseWorld`: `openTheWire()`, `connected($manifest, $company, to:)`, `provider($manifest, ['orders' => [Http::response(…)]])`, `readOut($source, 'orders')`, `$this->sent`.

## Reading as work (`runs`, `../data/runs.md`)
- `Fabric\Contracts\TellsHowFarASourceGoes::of($source, $dataset): Covered` and `among($companies, ?$dataset)` are the one answer to how complete something is: `state` (not_read, never, whole, holes, late, partial, halted), `from` (null is "from the beginning"), `to`, `holes`, `lag` in seconds, `keptAside`, `why`, `has($from, $to)`. Files brought by hand are in it. A figure over a hole says so.
- `Connect\Runs\RunDesk`: `ask($stream, $mode, ?Span, ?User, isBelieved)`, `askForThese($stream, $keys, $by)`, `stop`, `goOn`. `StreamDesk::choose($source, $dataset, $isOn, ?$everyMinutes, ?$from, $by)` turns a dataset on; the first time it asks for the history itself. They throw `RunRefused` (`problem`, sentences in `enterprise_runs.problems`).
- `Stops::stop($company, account|provider|null, $why, ?$until, $by)`, `lift`, `stopEverywhere`, `liftEverywhere`. `SaysWhatIsStopped` knows the stop of a whole company, so your work halts with it.
- `Health::of($account): AccountState` (unknown, healthy, degraded, failing, halted; `why`, `next`, `evidence`). `InWords::why($why, $detail)` is the sentence of any reason in both languages: put yours into `enterprise_runs.why`.
- To hear of a source (right ended, late, rows refused, another shape, stands still, well again): a class `HearsOfASource` with its `TAG`. It is called inside the transaction: do no more than put work into the line.
- Addresses below `enterprise/companies/{entity}`: `sources/{source}/streams[/{dataset}[/runs|/replay]]`, `runs[/{run}[/stop]]`, `refused-rows[/play|/{id}/give-up]`, `reading-stops[/{id}/end]`, `accounts/{account}/health`; for every company `enterprise/center/reading-stops`. Each answer has `may`.
- Tests: `use PlaysReadings;` after `PlaysAProvider`: `openTheReadings([perms])`, `readFrom($company, $shape, $dataset, $as)`, `theProviderGives(fn (Wanted) => [self::page([self::order(…)])])`, `slice($run)`, `carry($run)`.

## Rights
- The 26 permissions `enterprise.*` stand, in no role, each in its half of `Workforce\Staff\RightsOfEmployees`. `PermissionCatalogueTest::ITS_PIECE_COMES` names the piece that asks for each first: ask for yours and take it out.
- A figure keeps the permission of what it rests on besides (`finance.view_profit`, `finance.view_bank_balances`, `sales.view_customers`).

## Contracts
- `Fabric\Datasets\Datasets` is the one definition of what a source can tell; `Fabric\Contracts\TakesFactsIn` the one way in; `Connect\Contracts\AsksAProvider` the one way out; `Connect\Contracts\ReadsASource` reads by manifest; `Enterprise\Views\View` with the sixteen kinds of `Enterprise\Views\Blocks` is what a page is made of.
- A contract nobody answers yet is not bound: ask with `app()->bound()` in a test only, never in the product. The lead joins the pieces that need each other.

## The way back
- What you put into `approvals`, `notifications`, `report_exports`, `tasks` or a talk begins with `enterprise.` (a key), `enterprise_` (a code) or `/enterprise` (a link). Then `premier:before-older-release` finds it by itself. Whoever puts the first such word into one of those tables takes it out of `WhatTheOlderReleaseIsNotShownTest::NOTHING_NEW_YET`.
- No migration of V7 changes a table of V6 so that V6 could not write into it: a new column is nullable or has a value of its own.

## The two bars above a page (the lead)
- The frame (`base`) says for whom a page is: the companies. What a page told by the server is asked beside that, its days, currency, tax and filters, stands in the page itself (`ViewPage` of `ground`, `lib/enterprise/filters.js`). So a page that shows a `ViewPage` has `takes: []` in its list; one of its own that follows only the days has `takes: ['days']` and gets them from the frame (`lib/enterprise/inView.js`).

## Guards that a new thing meets
- A table: its page in `docs/v7/data/<piece>.md` (`| What | Tables |`), a model with `LegalEntityScoped`, `EnterpriseBoundaryTest`, `EveryTableIsIsolatedTest`, a word in both languages for every state, every column named outside the migrations.
- A model with `LegalEntityScoped` is read as another company by `LegalEntityIsolationTest` at once: `tests/Support/EnterpriseRecords.php` writes a row out of what the database says of its table. Where two columns go together it cannot guess, so say it in `says()` there. Run it with `--filter 'reads_nothing|only_filter|in_this_data_set'`: every kind is asked by itself, forty of them over rows written once.
- A relation has one name for one thing in the whole application: to a source it is `connectSource()`, never `source()`, to a company `legalEntity()`.
- An address: a line in `backend/resources/openapi/<piece>.php`, by its name behind `api.v1.enterprise.`: a sentence, or `says` with `answers` (`[201 => 'Envelope']`, a file is `Binary`) and `refuses` (409, and 422 of a DELETE) where the record itself can refuse. Then `php artisan premier:openapi` in your tree, so that your tests of the web and of the document see it; the lead writes `docs/openapi.json` again when the pieces are joined.
- A module used for the first time: `EnterpriseBoundaryTest::MAY_USE` says whether it may be; the lead writes it into the two maps.
- A test of the release before that is renamed: `tools/release/tests_renamed.json`, with a reason.
- What a second person says yes to: the operation in `ApprovalOperation`, its words in `lang/*/legal.php`, a class in `Http/Support/Requests` that says it in words and its place in `RequestInWords::SAID_BY`, a line in `RequestsInAList::TURNS_ON`, its page in `LegalApprovalController::ASKED_ELSEWHERE`. Then run `Workforce/Governance/WhatWaitsForAnApprovalTest`, `Workforce/Isolation/NobodySaysYesToTheirOwnTest` and `Legal/RequestsSaidInWordsTest`: no other test looks there.
- A page in `docs/v7/data` names at least one test that proves isolation, as `` `SomethingTest::method_name` `` with the class each time, and no other `::` stands in it (`SecurityTestMatrixTest`). A pattern in an address wants a value in `AdviserDoorsBoundaryTest::FITS`. A constant that limits something wants its row in `docs/LIMITS.md` (`LimitsTableTest`).
- A number out of the words of a provider or a file is made in one place, `Connect\Adapters\Shapes\Amounts::number`, within bounds; never `BigDecimal::of` over a text from outside.
- Our connection tells PostgreSQL to make no programs out of questions (`server_options`, `jit` off), whatever the server is set to. Whoever measures by `psql` says `set jit = off` first.
- A question whether a source tells of something at all is `Support\TellsAny::of(table, source)`; an ordinary `exists` reads the whole table for a source that has none.

## Statements and tables brought by hand (`files`)
- `Connect\Files\Imports` is the way a file goes: `bring`, `lookAgain`, `readBy`, `take`, `undo`, `letGo`. Its source is a `ConnectSource` of origin `file`; its rows pass `TakesFactsIn` as `Taking::FILE` and are facts like any other.
- A fact that something was built on (a match, a payment told to a book) keeps its file from being taken back: write a class with `HoldsFacts` (`among`, `why`) and tag it `fabric.holds`.
- A new kind of table is one entry in `resources/connect/files.php` and its headings in `headings.php`: proposal, sample, template and page follow. A new format is a `ReadsAFile` named in `Format`.
- A movement keeps the number of the bank where the file gives it once. An intake of a file finds it by either form, so ask for a movement by its record and not by building its key.
- The books of another program are `ledger_balances`, `ledger_entries` and `ledger_lines`, with `enterprise.view_treasury`. They are never added to the books in Odoo.
- A file as large as it may be has to be tested outside a transaction (`WorkersOfTheirOwn`): inside one, the row that counts its progress grows a version for every page and every key that points at it walks all of them.

## Figures (metrics)
- A figure over connected sources is one line in `Intelligence\Metrics\Of<Area>` (found by its name) over a source of `Told\ToldSources`. Then every older door has it. Words in `lang/{en,ar}/enterprise_metrics.php`; afterwards `premier:metrics-doc`, `premier:metrics-fixture` (also `--dimensions`) and the word of a new dimension or group in web and phone.
- Ask through `QueryEngine` with a `MetricContext` that has `entityIds`; in a job over one company `CompanyFigures::metric($company, $id, $days)`. Never a sum of your own over `fabric_*` where a figure has that name.
- How far a figure is known comes from the readings, one sale once and `product`/`customer` from the ties: all three are bound in `MetricsProvider`.
- A figure of your own beside the registry: implement `Enterprise\Metrics\TellsItsFigures`, tag it `TellsItsFigures::TAG`. Two figures with one name fail at once.
- Engines (`Intelligence\Economics`) take figures and give figures. Do not work a contribution, a share or a difference out anywhere else.
- Tests: `Tests\Support\AsksForFigures` (`told`, `said`, `everythingIsReadSince`). Without the last, figures of the first told day are estimated.

## What belongs together and where it does not agree (`ties`)
- `Fabric\Reconcile\Tying::work(company, Span)` alone writes `fabric_ties`; ask it, or dispatch `Jobs\Enterprise\TieWhatFollows`, and never write a tie yourself. A tie names its two ends as `kind`, `origin` (`source:4`, `odoo:1`) and `key`, and only one with `valid_to` null and state `tied` counts.
- `Fabric\Reconcile\OneSale::of(company, order)` is one sale with five words (agreed, invoiced, paid, settled, claimed). They are names for the same money: show one, never add two. Of several orders that are one sale it counts the one the figures count (`OneSaleIsLinked`).
- `Agreed::of(company, Span)` says how much of each kind is tied, and what cannot be with the reason. A figure over money that is not tied says so with it.
- A case is one thing that does not agree (`fabric_cases`), with a reason: `timing` is told as explained and never as a fault. `CaseMoved` (`case.opened`, `case.settled`) is the event to listen to; it is told after the commit.
- A page leads to a record by `wayOf(side)` (`lib/enterprise/money.js`, on the phone `money_parts.dart`), `/enterprise/money/<kind>/<origin>/<key>`, and to a case by `/enterprise/cases/<id>`.
- A decision above the company's limit, or without one, is a request (`enterprise.case.accept`, `enterprise.tie.decide`, `enterprise.tolerance.change`) for a second person. Without an approved limit it is always two people.
- Tests: `Tests\Support\MoneyOnItsWay` (`ordered`, `charged`, `paidOut`, `moved`, `reconciled`, `ties`, `cases`). Without `allWasRead()` nothing is missing, only not read yet.

## Payment providers and banks (`pay`)
- Built: `stripe`, `paypal`, `myfatoorah`, `tabby`, `tamara` (claims only), `wise`, `mercury`. Blocked with whom to ask: `relay`, `payoneer`, `mashreq`, `wio`, `local_banks`. Rules and gaps: `docs/v7/data/pay.md`.
- A payout names its payments in `payout_items` (`for_kind` `charge`, `for_key`, same source). `charges.payout_key` is mostly empty: never take it alone for "settled".
- From a settlement file `for_kind` is `order` and `for_key` the number of the order, in a source of its own.
- For a new payment provider: `Connect\Adapters\Shapes\Amounts` (smallest unit, sums that refuse a missing part), `PayoutSums`, `Holdings` (kinds of balance side by side), bound in `PayProvider`.
- A provider with a whole name in each region: host `{region}` and a setting with `one_of` of the names. `{currency}` in a question is that of the source. A question under `then` may have `pages`.
- A key that could also write needs `wide` in both languages; the owner reads it before giving it.

## Shops and marketplaces (shops)
- Read today, by fixture: Zid, Salla, Shopify, WooCommerce, Magento, BigCommerce, Amazon (seller), noon (own store only), Trendyol, and `own_shop` for a shop that has none (`docs/v7/data/OWN_SHOP.md`). What each gives and leaves out: `docs/v7/data/shops.md`.
- Words that came with them, all in `MANIFEST.md`: `list[name=word].x`, `sum_of` over a list and with `-place`, `decimal:share`, `moment:zoned`, `moment:ms_of_clock`, `then.<name>.pages`, `keep_if` with `{currency}`, `gives.token` = `cookies`, `{once}` in a claim. Look there before you write an adapter.
- `Adapters\OneOfEach('@refunds')` makes a row of each thing a further question brought; the thing it came with stands under `of`.
- A key of Trendyol is a package and not an order; `number` is the order. A return names the package.
- The fixture player tells questions on one path apart by the fixed words of their query: give two questions one word that differs.

## What happened (`hub`)
- Tell of something with `Fabric\Events\Hub::tell(new EventDraft(…))` inside the transaction that writes it. The key is what makes it one: the same key from anywhere is the same event. Types stand in `EventType`; a new one needs its words in `lang/{en,ar}/enterprise_hub.php`.
- What a dataset tells by itself is a line in `Fabric\Events\FromFacts`: it is called for every row that is new or changed, whichever way it came.
- To act on an event implement `Fabric\Events\Hears` and tag it as in `Providers/Enterprise/HubProvider`. Everything you write goes with your turn, so throw where it did not work. Answer `Heard::nothing()` where there was nothing to do.
- An event holds numbers, codes and days. A name or a text from outside is refused by `EventDraft`; keep the number of the record and read it where you need it.
- A connector whose provider signs messages gets a `messages` block (`docs/v7/data/MANIFEST.md`, 6) and tests with `Tests\Support\KnocksWithMessages`. It never registers itself at the provider.
- A message that is not the whole row needs `one` in its dataset, the question for one row by its key. `ManifestCheck` refuses `means` without it.
- New addresses without a session go into `WhoComesInTest` and `FederatedSignInBoundaryTest`, and into nginx where they take less than others.

## Advertising, web and search (`ads`)
- Read today, by fixture: Meta, Google Ads, Snapchat, GA4, Search Console, Apple Ads, and `own_marketing` for programmes that have no connector (`docs/v7/data/OWN_MARKETING.md`). Microsoft and Amazon Ads since `reports`. TikTok comes by file. What each gives and leaves out: `docs/v7/data/ads.md`.
- `ad_days.campaign_key` is `campaigns.key` of the same source. From a file it may be the name of the campaign: do not take a missing campaign for an error.
- `ad_claims` holds what a platform claims, one row for each action, window and model. Never add them over windows, models or platforms.
- Several questions for one dataset: `parts`; children told by a question of their own: `beside`; a day that is final after some time: `older_than`. All in `MANIFEST.md`.
- A kind of table whose lines nothing numbers and that has children says `'key' => 'together'` in `files.php`.

## How far the data can be trusted (trust)
- Who is believed: `Fabric\Authority\Authorities::for($company, $fact, $day)`; figures get it through `SaysWhoSpeaks` (`ApprovedVoices`) by themselves. A new fact is one line in `Authority\Facts` with its dataset and its usual kinds, and a word under `enterprise_trust.facts`.
- A dataset of yours can be measured at once: `Trust::of($company, 'orders')` or `Trust::over($companies)`. No share without a whole: ask `->percent()`, which is null then, and show what `->of` says.
- Found two that contradict? `NotesAConflict::note(new Contradiction(...))`. It is never settled by overwriting. Whether a figure is lowered follows from the field it uses.
- Consistency and "cases without evidence" are told by `Fabric\Contracts\SaysWhatAgrees`, which the ties answer. Null there is "not known", never nought.
- A figure lowered or unavailable says why itself (`Told\SaysWhatIsDoubted`), in every door. Do not ask `fabric_drifts` or `fabric_conflicts` for that.
- Where a figure comes from: link to `/enterprise/data?view=data.figure_origin&figure=…&start=…&end=…&entity=…`; as data `GET enterprise/views/figures/{figure}/trace`.
- A report that names figures keeps them by itself (`Told\Overheard` around `ReportRunner`); a view told into a file is worked out anew for that.
- Company settings that change figures go through `enterprise.authority.approve` and `Fabric\Contracts\AsksForApproval`; `Fabric` itself knows no approval.
- Tests: `Tests\Support\TrustWorld` (`openTheTrust`, `sold`, `readings`, `lookAround`).

## The invented business (world)
- `php tools/v7/world/Make.php small|usual|large` makes it over a copy of a world of `legal.php`; how, and how to add a part of your own, stands in `tools/screens/README.md`. Your part is `tools/screens/demo/sections/e_<piece>.php`: nobody else writes into that file.
- `tools/v7/world/STORIES.md` is the list of what a page or a guardian has to find in it, with days, keys and figures. `$center->business['trading']->stories->all()` gives the same to a section, and the file of tokens to a tour under `stories`.
- The business is pure: `(new Business(new Plan(…)))->told()` gives `[source, dataset, key, seen at, fields, parts]` to a unit test too. A story of yours that is missing belongs into it, with its sentence in `Stories::ALL` and `php tools/v7/world/Book.php > tools/v7/world/STORIES.md`; a test holds that each happens once.
- An invented provider is a line in `InventedProviders::ALL`. A dataset the business tells and no manifest reads is found by a test.
- `large` goes round the intake by COPY. Never take the time of it for the time of an intake.

## Carriers, stock and supplies (`ship`)
- Read today, by fixture: FedEx, DHL, UPS, LogesTechs (`parcels`), Amazon's stores (`stock` in `amazon_seller`), and `own_logistics`, `own_warehouse`, `supplier_portal` for systems without a connector (`docs/v7/data/OWN_SUPPLY.md`). What each gives and leaves out: `docs/v7/data/ship.md`.
- A provider that answers only about a number it is given: `by.kind` = `numbers` (`MANIFEST.md`). The numbers come from `Connect\Contracts\KnowsTheNumbers`, which reads `fabric_parcels` and `orders.refs.parcel`. In tests `theseNumbers([[…], […]])`, or `@numbers` in `expected.json`.
- One parcel can stand in two sources, that of the shop or file and that of the carrier, with the same `key`. The carrier knows its state, the other one its order.
- A new carrier: a shape that makes `at`, `word`, `country`, `city` of each event and gives them to `Adapters\Shapes\Parcels::of`; the states stay in the manifest, `Parcels::alsoBack` adds those of the way back.
- Of cash take `cod_amount` with `cod_currency`, `cod_collected_at` and `payout_items` (`kind` = `cod`, `for_kind` = `parcel`). An amount without `cod_collected_at` was not yet told as collected.
- Files: `carrier_parcels`, `stock_count`, `purchase_orders` stand beside `landed_costs` and `cod_statement`; their words for states are in `resources/connect/words.php`.

## Pages of the center on the phone (`phone`)
- A view tagged on the server is on the phone at once, with its filters, states, file and links. You add nothing there: no page, no word. Its texts come from the answer (`text`, `text_ar`).
- Give a table two or three columns with `is_main`: they are what a row shows before it is opened. Without any, the first two are. A row is called by its first cell.
- A tile's first place is the large one, from three tiles on. A course, bars and a way are drawn only of what is known; the reason of a missing figure is written under the part.
- Links in an answer are addresses of the web. One the phone has no page for, or that is not the reader's, is not drawn as a link; a `leads` without any says so.
- A page of your own that only names views is not needed: `AreaScreen` takes `view`, every filter, `sort`, `page`, `against`, `currency` and `tax_basis` from the address.
- A picture elsewhere: `LengthBar`, `ViewFigure`, `ToneMark`, `whyMissing` in `mobile/lib/ui/screens/enterprise/views/figures.dart`, inside a `ViewScope` where links are needed.
- Tests: `openView(tester, viewTold('table'))` in `mobile/test/enterprise_views.dart` opens an area on a kept answer; `viewTold` gives a copy to change.

## Connectors written here (`builder`)
- A connector somebody writes in the center is a manifest like yours: `Manifests::all($company)` gives it beside the files, `originOf($key, $company)` says where it is from. Never read `resources/connect` yourself.
- A new word of the manifest needs a place in `Connect\Build\Steps` (`ALL`, `WORDS`), or among those that `docs/v7/data/builder.md` leaves to a file; `BeforeAnybodyIsAskedTest` fails otherwise.
- Accounts stay on the version they were connected with. Moving them is for `life`; `Builder::goBack` and `stop` do not move any.
- A new dataset or field is offered in the builder at once. Its name comes from the words of the datasets, in both languages.
- Another contract for a system of one's own: a file `resources/connect/own_<name>.php`; `OwnContracts` offers it by its name. Its answers go into `docs/v7/OWN_SYSTEMS_CONTRACT.md`.
- Orders by file: kind `shop_orders`, one line for each article, the amounts of the order on the first or on every line.
- To let a model propose from pages, bind `Connect\Ports\ProposesFromPages`. What it says without a passage of the page is thrown away, and nothing it proposes counts without a person.
- In tests `Tests\Support\WritesConnectors`: `written`, `handedIn`, `approved`, `answer`.

## Code, servers, models, apps and watching (`cloud`)
- Read today, by fixture: GitHub, GitLab, AWS, Cloudflare, Hetzner, DigitalOcean, Google Cloud, Azure, OpenAI, Anthropic, LiteLLM, Google Play, App Store Connect, Stripe subscriptions, Sentry, Grafana, and `own_telemetry` (Prometheus, with the monitors of an Uptime Kuma). What each gives and leaves out: `docs/v7/data/cloud.md`.
- `cost_lines` of LiteLLM and those of the model providers tell the same money. Add up only one of them; `gaps` of the manifest says it.
- `cost_lines` are an estimate until the month is closed. Compare them with `bills` and never add the two.
- `service_checks`: divide `up_seconds` by `watched_seconds`, never by the day. A day without a row was not watched.
- `work_items.key` bears its kind at GitLab (`issue:42`); at all of them take `project_key` with `number` to show it.
- AWS and Google Cloud costs need a released budget (`costs_without_a_budget` otherwise); what runs there is read without one.

## Selling (`commerce`)
- What an order left: `Intelligence\Commerce\LeftOfOrders`. For sums ask the registry (`store_sales_kept`, `store_contribution` and the rest of `CostsOfASale::FIGURES`); never add orders yourself. An order without a cost is in no sum.
- The audit: `Enterprise\Commerce\SellingAudit::over(...)` gives `Finding`s with verdict, reason and money. The guard asks it and keeps what it needs; the audit keeps nothing.
- Break-even: `BreakEvenPrice` with `SellingFee`; the same two serve a scenario of price, discount, cost or commission. It says nothing of how much will be sold.
- Approved floors and known differences: `Enterprise\Commerce\PriceRules`. Never read `enterprise_price_rules` yourself.
- A commission that was agreed is not known here. Once `terms` has it, `fee_rose` compares with it instead of with the days before.
- `Finder` is tagged: whatever finds opportunities in your piece is tagged with it in your provider, and the daily search asks it.
- A view of several companies with a comparison asks up to 90 questions. Leave out `totals` where you do not show them (`'totals' => false`).
- In tests `Tests\Support\SellsAndCosts`: `openTheShops`, `sold`, `feeOf`, `opens`, `rows`, `tiles`.

## Software, projects and what they cost (`tech`)
- What is subscribed: `Intelligence\Technology\Recurring` over `Enterprise\Technology\Subscriptions::of($company)`. A month as it stood: `PlansOfAMonth::model(...)` with break-even. Never divide a yearly price yourself: `Terms::monthly`.
- Costs of services: `Enterprise\Technology\Costs::of($company, $days, $currency)` gives parts with their project, or none. Sum them with `CostFigures::sum`. What several share: `SharedOut::among`. Never read `enterprise_cost_rules` yourself.
- A gateway of models and its provider tell the same money. `Heard::isToldAgain` leaves the gateway out where the bill is there, for every figure of `cost_lines`.
- What AI cost: `Contracts\TellsWhatAiCost`; ask `isOpenTo($reader)` first.
- A promise about a service (contract, plan of a provider): tag `Contracts\SaysWhatWasPromised` with `enterprise.promised` and give `Promised`; the page measures it. `terms` has none yet, so the part is empty.
- Progress of a project: `SoftwareWork::progress` against `ProjectPlans::holding`. Without an approved plan it is null, and must be told so.
- Idle and rented things, empty seats, warnings: `IdleResources`, `Rentals`, `Troubles`. A finder of savings takes them from there.
- In tests `Tests\Support\TechnologyWorld` (`teller`, `tells`, `subscribes`, `projectsOf`, `look`), and `ToldOfTechnology::everythingOfTechnology` gives one of each. A new block needs a row there or the contract test never runs it.

## What advertising brings (`marketing`, `../data/marketing.md`)
- Ask for a figure of an area as `Marketing\AdFigures` does (`for($ask)`, `within($context, $reader)`, `->during()`, `->in(currency)`, `totals, rows, course`): one currency for the page, totals without a filter read the orders once for all blocks.
- `Marketing\Pooled::{sum, ratio, moved}` puts `Metric`s together without losing how sure they are. A share over several comes from their sums.
- `Intelligence\Seasons\Seasons::between(from, to, countries)`: Ramadan, both feasts, national and sales days of any year. `Marketing\CountriesSoldTo::in(companies)` gives the countries.
- `Marketing\WhatElse` says what else went on in a span: season, promotion, stock, learning, audience, days without an order. Use it before you call two things that moved together a finding.
- `Marketing\Watch\Questions` holds the five detectors for the guardian of marketing; `guard` puts them behind its tag.
- `Tests\Support\AdvertisingOfTheWorld`: `advertised, campaign, sold, page, tiles` make days of an account and orders of a shop, and read a view.
- A page that reads 300,000 orders is quick only if they are read once: three totals in three blocks were three seconds.

## Money at the banks (`treasury`, `../data/treasury.md`)
- Ten views `treasury.*`: position, payouts, movements, gateways, cod, refunds, fees, currencies, working_capital, ahead. The page to act on is `/enterprise/treasury/accounts` (`?account=`, `&movement=`), web and phone.
- `Enterprise\Treasury\Holdings::of(companies)` gives every account with its `Position` (booked, on its way, held back, restricted, credit, free, missing). Never add `free` of two companies and call it money to use: `Intelligence\Liquidity::together` says who is short behind the sum.
- `Payouts::of(companies, from, to)` gives each payout with what should come, what came and its case; `Movements` each movement with what it settles; `WhatStandsOut::in` and `::atThePayers` the questions, with `said()` and `link()` for a guardian or a notice.
- The forecast of cash hears through `Intelligence\CashFlow\ToldMoneySource`. Other money that is to come, on no invoice, is a `ToldReceipt` there and no line of its own elsewhere.
- What a person said: `SaidOfMoney` (`restrict`, `release`, `movementWas`, `takeBack`, `isJournal`) alone writes it.
- Surprised: a bank that tells only what is booked has an *estimated* free amount (state `estimated`), and `LiquidityJournals::of()['journals']` names a journal by its number in Odoo under `journal`, null for what was posted outside every journal of money.
- Tests: `Tests\Support\TreasuryWorld` (`holds`, `restricted`, `look(view, companies)`, `tiles`, `rows`, `sentences`) over `EnterpriseWorld` and `MoneyOnItsWay`.

## The life of an account (`life`, `../data/life.md`)
- `Connect\Life\Moves`: `test, activate, pause, resume, rotate, renew, allow, disconnect, retire`; `Versions`: `newer, look, moveTo, back`; `Proof`: `contract, onePage, confirm`; `Budgets`: `propose, end`; `Diagnosis::of`; `BeforeItGoesOn::of($stop)`; `WordsNobodyDescribed::of, take`.
- `GET accounts/{account}/life` is what a page of an account is drawn from; `may` holds the moves open to whoever asks. The rest is below `accounts/{account}`: `test, proof, activate, pause, resume, right, rights, disconnect, retire, version, versions/{n}, words, budget, diagnosis`, and `reading-stops/{stop}/look`.
- `PUT sources/{source}/company` can answer 422 with `sources` beside `problems`: `read_already` (no way on), `looks_like_one` (`is_another`), and new: `was_read_before` (`goes_on_from` with the id shown, or `is_another`). A row of `sources` has `ended_at`. `center` has to offer both answers.
- A shop connected again after its account ended is the same `ConnectSource`, moved to the new account: `connect_account_id` of a source may change, its company never. Its datasets are off until a person turns them on.
- A manifest says `sources.is_one_everywhere`. Say true only where the documentation says that the key is one for all accounts.
- A move that can be raced takes `lock_version` and answers 409 `changed_meanwhile`; one that asks the provider answers `stopped` with the reason where the right was kept and the account waits.
- Tests: `Tests\Support\LivesWithAnAccount` (`openTheLife, shopThatIsRead, aNewerVersion, readNow, workOffReadings, say`).

## What we hang on, and how things are done (`keep`, `../data/keep.md`)
- `Enterprise\Continuity\Depends::of(companies)` gives the things of a company with their `Web` (`hangsOn(id)`, `single()`, `shared(id)`, `circles()`, `chains()`); `Weak::in($depends)` what is weak in it, `Outages` what is down or not known. Only what a person confirmed counts.
- An outage comes from `fabric_incidents` and from checks that go on. Watching that ended is `not_known` and never down: do not make an outage out of silence.
- `Enterprise\Procedures\InForce` is the one way to a procedure: `meeting(reader, companies, words, most, year)`, `on(reader, company, id, day)`, `version(...)`. It asks for the rights of the reader. A skill or an audit that quotes how something is done names `number` and `version` from there.
- An employee finds procedures as knowledge of the kind `procedure` (`Providers\Enterprise\Keep\ProceduresForEmployees`): `9` is what holds today, `9.3` is version 3 for a case of its time and is told as moved on.
- A source of cases for conformance implements `Contracts\TellsHowCasesWent` under the tag `enterprise.cases`. Facts of `case_events` are read already.
- Something of the center that the search of the platform should find implements `Contracts\CanBeFound` under the tag `enterprise.found`.
- Both kinds of versions share `Written\Versions` (ask, begin, end, one a day); the database holds that days do not overlap. Whoever wrote any of a version never says yes to it (`writers`).
- `premier:keep-look` runs at night: it asks about what was found, and takes away words that were kept long enough.
- Tests: `Tests\Support\KeepWorld` (`openTheKeep, on, seen, thing, tie, planFor, procedure, approve, isWatched, isReportedDown`), `WritesProcedures::holds` for one that holds since an earlier day.
## How work runs (`ops`, `../data/ops.md`)
- Ten views `excellence.*` in the area `excellence`: today, process, holdups, unused, recurring, twice, capacity, beside, targets, score. The page to act on is `/enterprise/excellence/processes` (`?process=`), web and phone.
- `Operations\WhatStandsOut::in(company, days, reader): list<Standing>` holds what a guardian or an improvement begins with: a target missed, an agreed time passed, what waits, what is done again, another way. `key` is one for one thing, `besides` is what else explains it. Never call any of it a cause.
- Money and things without use come from `PaidWithoutUse`, `ThereTwice`, `Rented` and `PaidAgain`, each once.
- `Looks->one(company, process, days): LookedAt` gives a process counted. `mined` is null while a long log is still read: say so, never wait. Ask `Processes->openTo(user, company)` first; the reader needs the right to the records a process is made of.
- A connector that tells steps gives `case_events` with `process, case_key, activity, at`, `is_end` on the last step only if it says so for every case, and the zone it wrote in. It becomes the process `told:<process>` by itself.
- A new process of our own records: a class beside `Operations\Cases\OrderToCash` and its line in `Processes`. A step nobody records is listed as `unseen`.
- `Intelligence\Process\Mining` is pure and can count any log with a `Template`. Nothing is late without an agreed time, nothing missed without an approved target.
- Surprised: `cases.all` counts every case that moved in the days, also those begun before. Only whole cases have a length.
- What outlives a request must not keep what it found: `ForOneRequest` makes such a service ask anew.
- Tests: `Tests\Support\WorkThatRuns` (`logged, lookedAt, ways, parcel, bought, doesBusiness, look, rows, tiles, sentences`).

## Supply (`supply`, `../data/supply.md`)
- Engines without a database in `Intelligence\Supply`: `CostOfTheWay` (landed cost, X9.1), `Expiry` (which lot first, what is left), `WhereToKeep`, `CarrierCompare`, `SupplierScore`, `Concentration`. Use them; no second landed cost.
- Read by company in `Enterprise\Supply`: `Consignments::of(companies)` (each with its `cost`), `Lots::of(companies, withBooks)`, `Purchases::of(companies, from, to, withBooks)`, `Suppliers::of`, `Stock::of`, `Deliveries::of`, `RunningOut::of`. `withBooks` is the right to purchases or to the stock and is asked by whoever calls.
- `Consignments::once()` leaves out what two sources told of one consignment. Whoever adds up needs it.
- What a company says: `SupplyRules::say(company, {kind, about, says, why}, person)`, answered after a second person with `ApprovalOperation::ENTERPRISE_SUPPLY_RULE_CHANGE`. `SupplyRules::dividing()` says whose word holds for a bill.
- `StockDifferences::of` and `look` alone write that a difference was looked at.
- For `guard`: `Enterprise\Supply\Watch\Questions::ALL` and `detector(key)`, six questions with `usual()` and `scales()`. For `keep`: `Concentration` over `Suppliers::of` is how much hangs on one supplier; the page of continuity is linked from `supply.suppliers` once it is there.
- `/legal/products/recalls?new=1&entity=&product=&batch=` opens the form of a new recall filled in; nothing is sent by it.
- Tests: `Tests\Support\GoodsOfTheWorld` (`shipped, ordered, counted, wentOut, page, cells, linked`) over `EnterpriseWorld`.

## Reports that are made first (`reports`, `../data/reports.md`)
- A provider that writes a report before it answers: `'made' => ['asks', 'waits', 'lies_at']` in place of `ask` (`MANIFEST.md`, 2a). `microsoft_ads` and `amazon_ads` are the two to copy from, `tests/Fixtures/connect/_shape/shape_reports.php` the smallest one. TikTok stays with the file.
- The number of the report stands in the place of the reading (`at.made`), so a worker that dies, a run that breaks off and somebody who tries an account all wait for the same one.
- A storage of which only the end of the name is known (`family`) stops the reading with `storage_not_approved` until somebody says yes: `PUT accounts/{account}/storages/{storage}`, told under `storages` in `GET accounts/{account}/life`.
- The page of an account shows it with one line: `<StorageOfAnAccount :account="account.id" :life="life" @decided="told.load" />` on the web, `StorageOfAccount(desk:, account:, life:, decided:)` on the phone. Both draw nothing where no storage was named.
- An address a provider hands out goes through `FetchesWhatWasMade` and nowhere else. It opens the file for whoever has it: never write it down.
- Headers of a question may hold `{source}` and a setting. `login-customer-id` of `google_ads` went out as the letters `{account}` before.
- `played` answers of a dataset with `made` are `<dataset>.asks`, `.waits-1`, `.waits-2`, `.lies_at.gz|zip`; `@storages` in `expected.json` are the names somebody said yes to.

## The area of connected systems (`center`, `../data/center.md`)
- `Enterprise\Connecting\ConnectedSystems::of(array $companies): list<ConnectedSystem>` is everything that is connected, Odoo beside the others, those that need somebody first. Ask it and build no second list. The view is `integrations.connected`.
- `Connect\Runs\Health::ofAll($accounts, $sources)` and `Stops::holding($companies)` answer for many accounts at once; a page that shows a list asks these and not one account after the other.
- `GET accounts/{account}/life` has `steps` (`key, state, title, says`); a secret of an account has `ends_soon`; a hole of a stream has `first_day` and `last_day` as its source counts days; a list of accounts has `stands`; `GET sources/{source}` is one source; `GET holders` who holds which right.
- To lead to an account: `/enterprise/integrations/accounts/{id}`, with `?part=runs|refused|right|changes` on the web. To a source of an account of another company: `/enterprise/integrations/sources/{id}`.
- Web parts: `components/enterprise/connect/` (`DaysLine, StreamList, RunList, RefusedList, SourcesFound, RightAndLimits, WhatItAsks`); a form field of the type `secret` is covered and kept nowhere. Phone: `lib/ui/screens/enterprise/connect/` (`DaysLine, SecretField, StreamsOf, RunsOf, RefusedOf, SourcesFound, AccountActs`).
- `Connect\Way\Breakers::of($account)` asks whether an account rests without holding the way out; no view may reach `Gate`.
- Answers for tests: `resources/js/testing/enterpriseConnect.json`, read by web and phone.

## The guardians of the connected areas (`guard`, `../data/guard.md`)
- One autopilot, eight guardians more, all off: `sources, marketing, commerce, treasury, supply, technology, excellence, enterprise` (`Guardians::CONNECTED`, `::isConnected($key)`).
- `Tests\Support\AsksLikeAGuardian::ask(question)` asks one the way the guardian does, for the tests of any area.
- To bring questions: a class for `Strategy\Contracts\AsksForAGuardian` (`questions, detector, words, besides`), tagged `strategy.guard.questions`. Copy `Enterprise\Guard\Questions` and a class of `Enterprise\Guard\Ask`; `OverACompany` asks inside the company. Words of a question stand in `strategy_guard.questions.<key>` in both languages.
- Not known is `Unavailable` and never an empty list: an empty list closes the matter. Of single subjects nobody can say anything of now, `OverACompany::leftUnknown(...)`; what stood before the look is in `stands()`. What comes more than once in one matter goes into `Insight::happened`, so that a judgement of one is none of the next. `Question::tellsTheWhole`, `isHeldAgainstBefore` and `restsOnDays` say what they are called; `standing()` takes how many days at least. The sentence of a matter is read through `LastSeen`, never from `told` alone. `new Question(joins: [guardian, cause])` makes it a part of a matter of somebody else.
- A new cause wants a way out in `Ways::OF`, and `Connected::leads($cause, $other)` where another may follow from it. `WhatEachQuestionFindsTest` says what is missing.
- `StrategyIncident::parts` holds what each guardian saw; `InPart` gives a reader the parts that are theirs. An incident itself opens for whoever may read its gravest part.
- `Together::of($incidents): list<array{lead, with, because, guardians}>` says what to begin with. Ask it and lay nothing beside each other a second time.
- `GET strategy/companies/{company}/guard` has `begin_with`, `in_part`, `withheld`; `guard/guardians/{guardian}` has `costs`; its settings take `minutes_a_day` and `tasks_a_day`; a matter closes with `not_worth_it` too.
- What asks many figures belongs in `ReadOnce::during`: a look of five guardians went from 5,000 questions to the database to 740.
- Tests: `Tests\Support\WatchedByGuardians` (`watchFrom, only, look, incident, open, checks, sells, spends, keeps, reads`). Whoever changes a limit reads `HalfAYearOfAlertsTest`.
- A migration of a table the older release reads: its new words go into `WordsOfThisRelease`, as the new guardians did.

## What is improved, and money that seems to be missing (`assure`, `../data/assure.md`)
- To open an improvement out of your own page: a link to `/enterprise/excellence/improvements/new?entity=&cause=&about=&area=&title=` (`Value\Causes::ALL`, `::AREAS`), or on the server `Value\Improvements::open(LegalEntity, ImprovementDraft, User)`. The same cause of the same thing is one improvement whoever saw it: `open` answers with the one there is.
- `Value\Ledger::of(array $companies, string $from, string $until)` reads the ledger, `Value\Worth` adds what may be added: only one word at a time, what two share once (`CountedOnce`), a currency for itself. Never add the five words, and add no amounts of improvements yourself.
- `Value\Lessons::of(LegalEntity, string $cause)` is what a company learned; an employee finds it in the source `improvement` of the knowledge.
- Money of a case of `ties` or of a leak is followed by one improvement: `POST companies/{entity}/leaks/follow {kind: case|leak, id, area}`. `Assurance\Missing::sums` counts both and no money twice.
- `Contracts\WhatWasPromisedUs` is answered by `Terms\InMoney`: a fee by the payment that is one share and one amount, and a rebate or bonus of days that are over and told of whole. A privileged contract is left out. A `where` is turned into words only by `said($where, $reader)`.
- A finding of `guard` that is worth something becomes an improvement by the link above; begin nothing by itself: what was seen is a question.
- Nights: `premier:assure-look {--company=}` at 06:05 looks for missing money, for what overlaps, and reads what is due to be measured.
- Tests: the trait `Tests\Support\ImprovementsOfTheWorld` (`begin, on, carriedOut, measured, verified, shortPayout`).

## What contracts promise (`terms`, `../data/terms.md`)
- `Enterprise\Contracts\WhatWasAgreed` answers what is agreed: `rates(companies, reader, from, to): list<AgreedRate>` for fees and commissions of a source, `priceOf(company, supplier, article, pieces, on, reader): ?AgreedPrice`, `services(company, reader): list<Promised>`. Only what two people verified, only what the reader may open, each with its passage and a link. A draft is never in it.
- `Enterprise\Terms\Reckoning::of(term, Span, reader): Worked` is what a term came to, with every order it rests on and every one left out. `WhatStandsOut::in(company, context, reader, kinds)` is what happened beside the terms (`Aside`: `said()`, `worth`, `askUntil()`) with the gaps that keep it from being whole. Build no second comparison.
- The arithmetic alone is `Intelligence\Agreements\Reckon::of(Bargain, lines, credits, from, to, today)`; its table by hand is `WhatFollowsFromATermTest`.
- `CommercialAudit::over(..., agreed: list<AgreedRate>)` holds a fee against the contract and asks about a rise only where nothing is agreed. `Promised` says its `papers` and `windows`; whoever shows a promise asks first whether the reader may open them.
- A piece puts days into the one calendar by tagging a `DatedRecords` with `DatedRecords::TAG`.
- Tests: `Tests\Support\AgreementsOfTheWorld` (`contract`, `drafts`, `agreed`), or `InventedAgreements::inForce` where the way through the page is not what is tried.

## Budgets in versions, what is bound and where a year goes (`plan`, `../data/plan.md`)
- `Budgeting\Versions\PlansInForce::of([entity => books], from, to): list<HeldPlan>` is every plan that holds, versions and budgets set by hand alike. Ask it and never `budgets` by itself: a company without books has no row there.
- `Enterprise\Planning\PlanReading::of($companies, $from, $to, $holds, asOf:, isWanted:): {lines, hidden}`; a `PlanLine` has plan, actual, bound, free and difference, and `PlanReading::parts($line)` what the difference is made of.
- `Commitments::of($company, $until): list<Commitment>` is what is owed and not spent, each once, with paper and day; `Commitment::NEEDS` names the right of each kind.
- For `guard`: `Limits::passed($company, $holds): list<PassedLimit>`, `near` at 80, `full` at 100, `bound` with what is bound, `pace`. `PassedLimit::key()` is the same as long as the same limit is passed for the same period and version.
- For `tower`: `GroupPlans::of($lines, $currency, $mayReadTheGroup): list<GroupPlan>`, with rates and what stands between companies.
- Views `treasury.plan`, `treasury.committed`, `treasury.due`, `treasury.outlook`, `excellence.plans`. Pages `/enterprise/budgets` and `/enterprise/budgets/{id}?entity=`.
- An approved version is written onto `budgets` for what the release before knows. `premier:budgets-look` puts it right after that release has changed one; it runs in the upgrade and every night.
- Tests: `Tests\Support\PlansOfTheWorld` (`planned(...)`, `advertisesDaily(...)`).

## What if and what may come (`whatif`, `../data/whatif.md`)
- Seven models in `Intelligence\WhatIf\Models`, listed in `ScenarioLibrary`; a new one is a pure class there and a ground in `Enterprise\WhatIf\Grounds` that reads its levers. V3 `margins` and `cash` are untouched.
- To lead to a question from a view: `ToAQuestion::of(model, $ask)` (null without `enterprise.simulate`), or `ToAQuestion::ahead(area, $ask)` for what may come. The address is `/what-if?model=&companies=` on web and phone.
- `Response::of($weeks)` tells an effect of money spent only when it foretells unseen weeks better than "no effect"; `ScalingAdvice` speaks of the next step and stops a quarter beyond what was ever spent.
- `Ahead::of` offers a forecast only when it beat the simple method on days it had not seen. A new figure is one line in `ForecastFigure::all()`; it is kept, looked at and calibrated by itself.
- What a group spends beside its advertising and services comes from its approved budgets: `Planning\WhatIsSpentBeside` behind `WhatIf\TellsTheOutlookOfBudgets`, "not known" where it cannot be told apart.
- `Strategy\Contracts\CountsWhatCame` lets another area count what came of its words: kinds with a colon (`forecast:orders`, `whatif:commerce`) go through it into `Calibrations`.
- A kept one can be laid before the board (`POST …/scenarios/{id}/board`): it becomes evidence of a decision and is shared by that.
- `premier:whatif-look` at 05:50 does the nightly part, on the queue `strategy`.

## The tower (`tower`, `../data/tower.md`)
- Does yours find something that wants a hand: answer `Enterprise\Contracts\RaisesAlerts` (tag `RaisesAlerts::TAG`) with `Signal`s. A cause two of them share makes one alert of them (`case:12`); name yours the way others do.
- `app(Alerts::class)->of($reader, [$ids])` is everything open, each once; `->standing()`, `->find($key)`. Do not count another way.
- `EnterpriseHealth::of(company, days, reader)` works a score out, the task `enterprise.tower.health` keeps one a day. Its parts are lines in `HealthParts`; weights are models of the score desk called `tower.*`.
- `GroupSum::of(...)` adds money of several companies with rates, what is left out, and what was between them.
- `TheseCompanies::of($ids)` and `ReadOnce` keep a view under its 90 questions; the first page is close to it.
- A page about one alert: `TowerPages::alert($key, $company)`. In an address the colon of a key is a hyphen.
- A view whose file holds more than its page implements `Views\Files\HoldsMore`.
- Every view of the tower begins its `datasets` with `TowerMoved::DATASETS`: that is how a kept page of it is recognised as old.
- In a test: `Tests\Support\TowerOfTheWorld` (`openTheTower`, `page`, `found`, `anotherEngine`, `signal`).

## The employees over the center (`crew`, `../data/crew.md`)

- Nine tools `enterprise_*`, all reading: `Ai\Tools\Enterprise\EnterpriseTools::ALL`. A new one extends `EnterpriseTool` (`needs`, `takes`, `read`) and tells through `EnterpriseLines`, which bounds, masks and leaves out what gives orders.
- Fourteen skills in `Workforce\Skills\Library\Connected`. An input is never called `model`. A right that opens a figure stands in `opens`, or the figure is told as not there.
- Parts of the roles: `resources/workforce/roles`, held by `WhoHasWhichPartOfTheCenterTest`. The part of a CTO is with `cdo`, that of a CISO with `risk_reviewer`.
- An employee at work gets a new skill of its role only through the proposal `renew` of the studio: `ProposalAnswers::renew`.
- A tool tells no person. `NobodyIsNamedToAModelTest` walks over every view and kind of thing out of their registers: a new view has nothing to register.
- Knowledge: `ViewsForEmployees` tells a page by its whole name; `ProceduresForEmployees` as before.
- In a test: `Tests\Support\CrewWorld` (`openTheCrew`, `asks`, `refuses`, `employeeAsOf`), `Tests\Support\TellsByFile` for a source that tells which days it covers.

## The walls (`walls`, `../data/walls.md`)
- Every address, view, figure, question of a guardian, tool, kind of work and connector is walked over out of its register. A piece that adds one has nothing to register, and tells the walk only what it cannot guess:
- a new word in an address (`{word}` that is no number): one line in `FillsTheCenter::WORDS_OF_WHAT_IS_CONNECTED`, or in `NUMBER_IN_A_WORD` where a number of a record stands in the word (`guard.incident-7`); without it the walk is red and names it.
- a table with a column that may hold only certain words: the row for it in `EnterpriseRecords::says()`. Facts a view needs to have something to say: a line in `EverythingOfACompany::everything()`, which stood in `EveryViewKeepsTheContractTest` before.
- a page that takes more than a row to open: `EveryWayInTest::MORE_THAN_A_ROW`, with the test that opens it.
- a kind of work with a new argument: `WhatWaitsInTheQueueTest::jobOf()`. One that is given a person has to ask again whether they may, with `is_active`, and be tried there.
- `PlaysAProvider` judges every request of its tests: what no manifest names as a reading makes the test red.
- `FollowsTheCode` answers which classes a class comes to in the end (`reachedFrom`, `way`).
- `Stops::stop(..., area: 'marketing')` stops one area; the areas are `ManifestCheck::AREAS`.

## The way there and back (`upgrade`, `../data/upgrade.md`)
- A new word in a table V6 has as well (a kind, a type, a subject, a measure): its rule stands in `Platform\Upgrade\WordsOfThisRelease::in()`. Without one V6 names it bare or breaks. A new figure goes into its `FIGURES`; a test is red until it does.
- A new guardian, a way out of a matter or a step of its history: `GUARDIANS`, `WAYS`, `STEPS` there. `MattersInOlderWords` tells a shared matter by the older guardian's part. What such a one last said stays in `as_before` when only a new one goes on with the matter; whoever writes `parts` keeps that right (`IncidentBook::asBefore`).
- `tools/upgrade/rehearse.sh` begins from `fe8ed395`; with `FROM` and `BUSINESS` it puts the invented business through before it goes back. The older release then has to answer word for word; a difference that is right goes into `tools/upgrade/older_again.json` with its reason. `tools/upgrade/holds.php DATABASE` says how long each migration holds which older table.
- `docs/v7/RUNBOOKS.md` §13 is left for `crew`. Each part of that page is done by a test in `tests/Feature/Enterprise/Runbooks`: change a button or a sentence there and change both.
- `Said` with a `count` says the form that fits (`{1} …|[2,*] …`), as `trans_choice` does.

## The scenarios (`scenes`)
- `Tests\Support\PlaysAScene` plays the world outside for a whole company: `openTheScene($now, $permissions)`, then `at($company, 'invented_shop', 'shop-1', $rows)` for what a provider holds, `connects($by, $company, 'invented_shop')` to connect it on the pages, `anHourGoesBy()` for the clock and the readings, `sees($who, 'treasury.payouts', $question)` with `tilesOf`, `rowsOf` and `plain` for what a person is told. A right ends or a provider is down with `ended` and `down`.
- `QueueWithAClock` is its queue: at once, and what is put off waits for its hour. The `sync` queue takes up at once what was put off.
- `anHourGoesBy()` analyses the tables of the fabric. Rows written inside the transaction of a test are not in the statistics of the database, and a figure over them then takes seconds.
- Where a test has a queue of its own (`TheOneWay`, for the employees), `theProvidersAnswer()` after `openTheWay()` is enough.
- `BooksOfAScene` holds what Odoo says of the two companies of scenario A.
