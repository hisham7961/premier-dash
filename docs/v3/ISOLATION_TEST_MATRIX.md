# Isolation test matrix

V3 §49 lists twenty properties and calls the suite that proves them a release gate. This is
the map from each property to the test that proves it, so that a later session can check the
gate by running named tests rather than by reading code.

**Rule: a row names a test that exists and passes.** A property with no test says
`NOT PROVEN` and what is missing. Nothing here is marked proven by inspection.

Last run: 2026-12-16, PHP 8.3.6, PostgreSQL 16.15. The whole suite stood at **1739 passed,
1 skipped, 0 failed** (24,767 assertions); `tests/Feature/Access` on its own at **150 passed**
(583 assertions).

Every test named below runs green when its own file is run alone, not only inside a whole-suite
run. That distinction cost something to learn: `IsolationGateTest` reached for a helper class
declared inside `SyncEngineTest.php`, which PHP only has once PHPUnit has loaded that file, so
the test passed in the full suite and failed on its own. The helper now lives in
`tests/Support/RecordingProvider.php`. A gate that only passes when everything else passes
first is not a gate.

---

## The fixtures

`Tests\TestCase::seedTwoConnections()` builds two independent Odoo accounts whose ids
deliberately clash — both hold companies with `odoo_id` 1 and 2, and the tests go on to create
partners, products and orders with the same `odoo_id` in both. The collision is the point: a
suite whose two accounts use different numbers proves nothing about a schema that keys on
numbers.

Covered by the fixtures, per §49: two connections; several companies in each; identical company,
customer, product, invoice and order ids across connections; identical SKUs; identical account
codes (via the same `odoo_id` on `accounting_accounts`); contacts shared inside one connection;
different currencies (KWD/AED in one account, SAR/USD in the other); users with varying
permissions. **Different tax configurations** and **different business profiles** are not in
these fixtures — tax configuration is exercised by `tests/Feature/Tax`, and business profiles
do not exist yet (M3).

## The twenty

| # | Property (V3 §49) | Proven by | Verdict |
|---|---|---|---|
| 1 | Importing connection B cannot overwrite connection A | `IsolationGateTest::importing_one_account_does_not_overwrite_the_others_rows` | **proven** |
| 2 | Viewing company A cannot reveal company B | `CompanyIsolationTest::a_user_granted_one_company_sees_only_that_company`, `::totals_are_scoped_too_not_just_the_rows` | **proven** |
| 3 | Users cannot access unauthorised records through direct URLs | `CompanyIsolationTest::fetching_another_companys_order_by_id_is_a_404_not_a_403`; `IsolationGateTest::a_record_in_another_account_is_not_found_by_its_own_id` | **proven** |
| 4 | Search returns only authorised results | `GlobalSearchTest::another_companys_records_are_not_found`, `::a_group_the_reader_cannot_open_is_not_searched_at_all` | **proven** |
| 5 | Sorting does not leak restricted financial values | `GlobalSearchTest::no_result_carries_an_amount`; `ReportCentreTest::a_report_leaves_out_the_figures_a_reader_may_not_see`, `::a_record_report_is_sorted_across_the_whole_set_and_not_the_page` | **proven** |
| 6 | Report totals include only selected authorised companies | `CompanyIsolationTest::asking_for_both_companies_still_yields_only_the_granted_one`; `ScopeSelectionTest::naming_several_companies_with_the_permission_combines_them` | **proven** |
| 7 | Exports cannot reveal another company's data | `ExportRevocationTest::a_file_covering_a_company_the_reader_has_lost_is_no_longer_downloadable`, `::losing_every_company_the_file_covered_is_refused_the_same_way` | **proven** |
| 8 | Saved dashboards cannot bypass permissions | `StatisticsApiTest::a_shared_question_answers_each_reader_within_their_own_access` | **proven** |
| 9 | Cached results cannot cross scopes | `KpiCacheKeyTest` — the key that addresses a live cached figure, moved component by component; then `IsolationGateTest::a_cache_key_separates_two_scopes_that_name_the_same_company_numbers`, `::one_reader_looking_at_two_companies_does_not_share_one_cache_key` | **proven.** Read the two in that order, because they cover two different keys. `KpiCacheKeyTest` is the property an owner depends on: it exercises the key that actually addresses a cached figure in production. The two `IsolationGateTest` cases exercise `CompanyContext::cacheFingerprint()`, which is **not presently the key of any production cache** — it is the forward key reserved for a cache keyed on an Odoo account rather than on a company list, and the connection dimension was added to it so that such a cache has a correct key to reach for when one is written (`DATA_ISOLATION_ARCHITECTURE.md`, "It is not presently the key of any production cache"). They are real tests of a real method and they fail when it breaks; what they are not is evidence about a cache that exists today, and this row used to name them first, which told a reader that §49.9 rested on two belts where it rests on one. |
| 10 | AI tools cannot query unauthorised companies | `ToolRegistryTest::a_model_supplied_company_never_reaches_a_tool`, `::no_tool_declares_a_company_or_a_user_argument`, `::a_reader_with_no_company_in_scope_reads_nothing` | **proven** |
| 11 | AI memory cannot expose revoked data | `AiConversationTest::a_turn_covering_a_company_the_reader_has_lost_is_withheld_not_replayed` | **proven** |
| 12 | Notifications cannot leak another company's figures | `NotificationRevocationTest::the_feed_drops_a_notification_for_a_company_the_reader_has_lost`, `::marking_all_read_clears_only_what_the_reader_can_see` | **proven** |
| 13 | Switching companies cannot display stale responses | `useResource.test.mjs::a_payload_that_arrives_after_its_own_request_was_abandoned_never_becomes_the_data`, `::a_newer_request_aborts_the_one_before_it`, `::an_abandoned_request_is_not_reported_to_the_reader_as_a_failure`; server half: every reply computed for the scope its own request named (rows 1–3) | **proven.** Half of this is a server property and half is not: the server cannot stop a browser rendering a reply to a request issued under the previous scope. What the client can do is abort the older request *and* refuse its payload if it lands anyway. That is `useResource`, and the coverage is the reason this row closes on it: 54 of the 58 web pages call it, and **every** page that reads the global filter store is among them, because the switch reaches a page only as a `watch` on `filters.query` that calls the composable's `load()` (`CustomersPage.vue:138` is the pattern). The four that do not call it do not depend on the company scope. Refusing the late payload is the half that is easy to leave out and matters anyway, because a `fetch` may already hold the bytes when `abort()` is called. Both halves are now tested, and the stale-payload test fails when the guard is removed. The irreducible remainder is a browser repainting between the switch and the abort, which no test on either side can reach. |
| 14 | Synchronising one connection cannot alter another | `IsolationGateTest::synchronising_one_account_leaves_the_others_checkpoint_alone` | **proven** |
| 15 | Related-record drilldowns stay in scope | `IsolationGateTest::a_record_in_another_account_is_not_found_by_its_own_id`, `::withdrawing_a_company_closes_the_detail_route_too` | **proven** |
| 16 | Combined reports require explicit permission | `ScopeSelectionTest::naming_several_companies_without_the_permission_is_refused`, `::asking_for_all_companies_without_the_permission_is_refused`, `::a_remembered_combination_stops_working_when_the_permission_is_revoked` | **proven** |
| 17 | Cross-connection identity collisions stay isolated | `ConnectionIsolationTest` — all seven | **proven** |
| 18 | Failed sync cannot corrupt another company's checkpoint | `IsolationGateTest::a_failure_in_one_account_does_not_touch_the_others_checkpoint`; `SyncEngineTest::a_permission_failure_leaves_the_checkpoint_where_it_was` | **proven** |
| 19 | Permission changes affect all access paths | `IsolationGateTest::withdrawing_a_company_closes_the_detail_route_too`; `ExportRevocationTest`; `NotificationRevocationTest`; `AiConversationTest` | **proven** |
| 20 | Business profiles cannot expose unrelated company metrics | `BusinessProfileTest::one_companys_profile_is_not_anothers` (and a scope over both resolves to the union, not to either one's view of the other), `::a_profile_cannot_offer_a_figure_the_reader_may_not_see`, `::narrowing_can_only_ever_return_a_subset`, `::the_catalogue_endpoint_narrows_and_says_what_it_set_aside` | **proven.** M3 built the feature the row was waiting for, and the property it names turns on two things: a profile is read per company rather than per session, and narrowing is a filter over what the reader could already see rather than a selector that could widen it. |

**Twenty of twenty proven.** The last two closed late, in the pre-review audit of this branch,
and both had gone stale for the same reason: each deferred to a milestone that has since
shipped. #13 waited on M8, which built request cancellation in `useResource`; #20 waited on M3,
which built business profiles. Neither deferral was re-read when its milestone closed, and an
audit of what the delivery documents claim is what found them — the §49 row in
`docs/v3/REQUIREMENTS.md` had been marked **Met** over this table's own two NOT PROVEN rows.

One caveat is kept rather than closed, because it is true: on #13 a browser can repaint between
a scope switch and the abort that follows it. That window is not reachable by a test on either
side of the wire, and it is the reason the row's note is longer than its proof.

## Running the gate

```bash
cd backend
php artisan test tests/Feature/Access/ConnectionIsolationTest.php \
                 tests/Feature/Access/IsolationGateTest.php \
                 tests/Feature/Access/ScopeSelectionTest.php \
                 tests/Feature/Access/CompanyIsolationTest.php
```

A confirmed critical isolation defect blocks the release gate (V3 §49, last line). None is
open at the SHA this file was last updated for; `docs/IMPLEMENTATION_TRACKER.md` carries the
SHA and the CI verdict.
