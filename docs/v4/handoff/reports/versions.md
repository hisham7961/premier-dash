# versions: Odoo releases, hosting forms and protocols (the rest of the owner's P2)

All 7 gaps are closed on the server, the web and the phone, and R31.26 is extended. **No test was run, no server of any release was asked, and nobody has looked at a rendered page.** Last commit `b761fc5b`, tree clean, shared branch taken in up to `ab046e00`.
Checked on the joined tree: migrations on `pd_versions`; `php -l` and pint on my 114 PHP files; every class, constant, method and argument they name is there (5,555 references, 4,313 calls); every sentence asked for stands in both languages (server 46, web 387, phone 263 keys); no test still expects a sentence I changed; `vuecheck` (800 files); `dart analyze` on my phone files; both generated documents; both hand-in files. With an invented server, by script: the first reading of each of the eight releases ends, an account on 17.0 moves from JSON-2 to JSON-RPC and is verified, the lines of an Odoo 15 are read again. Not checked: a live Odoo, Horizon, a browser, a phone.

## What was built
- **Names by release (P2.5, P2.8).** `ReleaseNames` says for 14.0 to 20.1 what each fact is called and which release lacks it, read in Odoo's published source; the server's own list of fields decides which name is asked for. Chart of accounts of 14 and 15, batches, tax groups, moved quantities, units of 20.0, rates and warehouses of 14, the kind of an entry and of an invoice line, payment states of 18 to 20.
- **Unknown is not nought.** A quantity, unit, kind of expense or order of bank statements that Odoo does not say is shown as unknown and the figure as an estimate with its number. No dataset a release lacks holds the first reading open. The account's page lists what its Odoo lacks or calls otherwise before anybody goes live.
- **The version (P2.7)** is asked where Odoo says it to everybody, with nothing of the account in the question. `saas~20.1` is understood.
- **Protocols (P2.12, P2.16).** The login has a field in automatic mode and with the key. Each protocol gets an answer with its reason on both clients. A test that finds no JSON-2 moves an automatic account to the newest protocol that answers; a chosen one stays. Odoo 20 can be asked over the older two what its user may do.
- **Keys and ports (P2.15, P2.20).** A key of 17.0 or older needs no day, later ones a day or the statement that there is none; the end can be put right without the key. A port is allowed on the page with its host and is open on that host alone.
- **Tables by release** in `docs/v3/ODOO_COMPATIBILITY_MATRIX.md`, written by `premier:odoo-releases-doc` and held by a test. They say that only 19.0 over JSON-2 was ever read from a server.

## Decided where the brief left it open
- What the server says of its version counts before what was typed, and the two stand side by side. A release in between, such as 17.4, is read by what its server says it has.
- An expense of unknown kind counts with the everyday operating expenses; net profit does not rest on it and is not doubted. Kinds of 14 and 15 are taken from Odoo's own account types, and one a business made itself stays without a kind.
- Silence about the end of a key is never taken for "never". Ports no browser opens are refused. An account's approval stays per host.

## Not built, and why
- No release and neither older protocol was tried against a server, nor Community, Odoo.sh or a server of one's own: forbidden here, and only an owner's installation can. The tables say so.
- Subscriptions of Odoo 16 and older stay unread, as before: their module is not in the published source, so no name could be verified.

## Tests changed because they held the opposite
`DepreciationSplitTest` (an expense without a kind was in no figure), `InvoiceLineRefreshTest` (Odoo 15 was held never to say what a line is), `AccountSetupJourneyTest` (the list of modules is refused, as Odoo does), `ServerIdentityTest` ('saas build' is no form Odoo sends), `odoo_accounts_test.dart` (what was typed stands beside the server's word).

## Written or changed and never run
New: `Sync/OlderReleasesTest`, `Odoo/KeyLifeTest`. Changed: `Sync/InvoiceLineRefreshTest`, `Odoo/{ProtocolAdapter,ReadOnlyGuarantee,ServerIdentity,ConnectionTestEndpoint,AccountSetupJourney,ProtocolSelection,AccessCheckFallback,AuthorizedHost}Test`, `Intelligence/{DepreciationSplit,CollectionsDefinition}Test`, `Intelligence/Audit/BankStatementAgreementTest`, `Architecture/{EveryTableIsIsolated,IntegrationDoc}Test`, `mobile/test/odoo_accounts_test.dart`. To be run again because their code changed: the tests of R11.3, R11.4 (`tested`), R13.4, R13.5 (`verified`), R11.7, R12.5.

## Shared files touched
Server: `AuditLogger`, `GenerateOpenApi`, `GenerateCapabilityDoc`, `SyncController`, `DeliveryController`, `InvoiceController`, `PurchaseOrderController`, `FactSource`, `MetricRegistry`, `FinanceMetrics`, the statements (`ProfitAndLoss`, `CashMovement`, `Accounts`, `LiquidityJournals`, `StatementLine`), `StockoutScanner`, `ReportAvailability`, `StatusLabels`, `OrderBook` and three checks of the audit, `TableOdooProvider`, `lang/*/{odoo,requests,consolidation}.php`, `lang/ar/validation.php`. Clients: both dictionaries, `strings.dart`, pages of deliveries, invoices, payments and products. Documents: `README`, `SECURITY`, `.env.example`, `docs/{LIMITS,UPGRADE,ODOO_INTEGRATION,KPI_DEFINITIONS,LEGAL_CAPABILITIES,V4_THREAT_MODEL}.md`, `docs/v2/BI_ENGINE.md`, four in `docs/v3`.

## Seen outside my piece (read, not run)
`docs/v4/DATA_MODEL_AND_MIGRATION.md` rests on a `DesignDocumentsTest` that is in no commit, and 47 tables of today's schema are not named in its sections 3 and 4. R2.23 is `partial` and does not say what is missing. `ARCHITECTURE.md` said that `odoo:verify-readonly` tries a write; it only asks (in my patch).
