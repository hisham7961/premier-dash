# accounts: several Odoo accounts side by side, each on its own feet (first half of the owner's P2)

All 13 gaps are closed on the server, the web and the phone, and R31.14 is `implemented`. **No test was run and nobody has looked at a rendered page.** Last commit `b33eac17`, tree clean, shared branch taken in up to `f28e6fc6`.
Checked: both migrations on `pd_accounts`; `php -l` and pint on my PHP files; `vuecheck` (755 files); `dart analyze lib test`; words in both languages for every key asked for; both hand-in files. With two invented accounts through `artisan tinker`, rolled back: the main pages, status, a refused start, hosts, diagnostics, `odoo:status`, the comparison, who is told of an alert, the assistant's answer. A guard held by one process followed a host given and withdrawn by another. Not checked: a live Odoo, Horizon, a browser, a phone.

## What was built
- **An account that worked goes on (P2.3, P2.4).** A host on the server's own list counts as before; each is recorded with the server as its origin. What an upgrade newly asks of an account that was being read, the platform asks Odoo with the next reading. Both lists of hosts are read before every request.
- **A first reading holds up only its own companies (P2.1).** The schedule ends it by itself, also where Odoo refuses a dataset. Both clients say which alerts wait, for whom and why. No alert about the law waits.
- **Age of figures (P2.2, P2.14).** As old as the oldest account in view, and each account with trouble is named: main pages, assistant, date of a check.
- **Health (P2.6, P2.9).** Every reading writes it: refused key, server down, pause, recovery. Demonstration data makes nothing healthy.
- **Alerts and pages (P2.10, P2.11, P2.13, P2.17 to P2.19).** One alert an account, which opens it; a start that is refused says why; any account can be compared with its Odoo (web, phone, `odoo:compare-figures`); version, date of a test and reminders on the phone.

## Decided where the brief left it open
- What the Odoo user of a carried-over account may change stays open in its guide and stops nothing. A permanent refusal, a passed check of rights, or another key, address or protocol ends the exception.
- An alert about an account goes to the owner, to those who manage accounts, and to those with a company of it who may open its page.
- A dataset that fails three times while others are read no longer holds the first reading open. What was there when it ended is not announced as news.
- An account switched off is neither late nor failing; it is said that its figures stand still. It is refused a comparison and a synchronisation with that reason.
- Reading everything again, the cadence and setting up an account stay on the web; the parity matrix says so.

## Not built
Nothing of the brief is open.

## Tests changed because the owner's words contradict them
- `HostApprovalTest::an_added_account_is_told_to_approve_its_host_first`: "Preserve the existing working account".
- `MultiConnectionScheduleTest::one_connection_is_answer_enough_on_its_own` and `::all_works_through_every_active_account`: "Never call a connection healthy before an authenticated read has worked".

## Written or changed and never run
- New: `Odoo/AccountCarriedOverTest`, `Sync/AccountHealthTest`, `Notifications/FirstReadingOfASecondAccountTest`. A second account added: `Odoo/{AuthorizedHost,OdooSetupGuide}Test`, `Sync/{DashboardFreshness,SyncHealthAccountIsolation}Test`, `Notifications/DetectorTest`, `Ai/{ToolRegistry,SpecialistTools}Test`, `Reconciliation/FinancialReconciliationTest`, `freshness.test.mjs`, `freshness_banner_test.dart`.
- Wording or a line that is gone: `odoo_accounts_test.dart`, `compile_test.dart`, `NoLiveOdooHostTest`, `SecondAccountSynchronisationTest`, `AccountSetupJourneyTest`, `TestCase.php`.

## Shared files touched
- Server: the notification engine, dispatcher, `NoticeAccess`, `NotificationTypes` and its business detectors; `KpiService`, `ProvenanceLine`, `StaleData`, `MirrorCheck`, `StaleRecords`, `CompanyContext`, `EntityBooks`, `AuditBooks`, `WorkWatch`, `UpgradeInstallation`, `GenerateOpenApi`, `Answerer`, `SyncStatusTool`, `DataQualityTool` (a company's name went to a model in plain text; it is a token now), three controllers of account categories (one Arabic spelling of the platform's name).
- Clients: `i18n/{en,ar}.js`, `FreshnessBanners.vue`, `NotificationsPage.vue`; `strings.dart`, `metrics.dart`, `notice_pieces.dart` (a notice about legal work in trouble opens its page too), `list_screens.dart`, `{dashboard,insights,notifications,shell}_screen.dart`. Documents: `docs/{UPGRADE,ODOO_INTEGRATION}.md`, `docs/v3/FEATURE_PARITY_MATRIX.md`.

## Seen outside my piece (read, not run)
- `FinanceMetrics::neverSynced` and `Freshness::hasEverSynced`: over two accounts a figure counts as measured as soon as one of them was read. The banner names the other, the figure itself does not.
- The phone's findings open no page except those about an account; on the web each opens its own.
