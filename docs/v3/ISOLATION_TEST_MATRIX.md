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
| 9 | Cached results cannot cross scopes | `IsolationGateTest::a_cache_key_separates_two_scopes_that_name_the_same_company_numbers`, `::one_reader_looking_at_two_companies_does_not_share_one_cache_key`; `KpiCacheKeyTest` (the key that addresses a live cached figure) | **proven** |
| 10 | AI tools cannot query unauthorised companies | `ToolRegistryTest::a_model_supplied_company_never_reaches_a_tool`, `::no_tool_declares_a_company_or_a_user_argument`, `::a_reader_with_no_company_in_scope_reads_nothing` | **proven** |
| 11 | AI memory cannot expose revoked data | `AiConversationTest::a_turn_covering_a_company_the_reader_has_lost_is_withheld_not_replayed` | **proven** |
| 12 | Notifications cannot leak another company's figures | `NotificationRevocationTest::the_feed_drops_a_notification_for_a_company_the_reader_has_lost`, `::marking_all_read_clears_only_what_the_reader_can_see` | **proven** |
| 13 | Switching companies cannot display stale responses | — | **NOT PROVEN.** This is a client property: the server cannot stop a browser rendering a reply to a request issued under the previous scope. What *is* proven is that every reply was computed for the scope its own request named. Cancelling in-flight requests on a switch is M8. |
| 14 | Synchronising one connection cannot alter another | `IsolationGateTest::synchronising_one_account_leaves_the_others_checkpoint_alone` | **proven** |
| 15 | Related-record drilldowns stay in scope | `IsolationGateTest::a_record_in_another_account_is_not_found_by_its_own_id`, `::withdrawing_a_company_closes_the_detail_route_too` | **proven** |
| 16 | Combined reports require explicit permission | `ScopeSelectionTest::naming_several_companies_without_the_permission_is_refused`, `::asking_for_all_companies_without_the_permission_is_refused`, `::a_remembered_combination_stops_working_when_the_permission_is_revoked` | **proven** |
| 17 | Cross-connection identity collisions stay isolated | `ConnectionIsolationTest` — all seven | **proven** |
| 18 | Failed sync cannot corrupt another company's checkpoint | `IsolationGateTest::a_failure_in_one_account_does_not_touch_the_others_checkpoint`; `SyncEngineTest::a_permission_failure_leaves_the_checkpoint_where_it_was` | **proven** |
| 19 | Permission changes affect all access paths | `IsolationGateTest::withdrawing_a_company_closes_the_detail_route_too`; `ExportRevocationTest`; `NotificationRevocationTest`; `AiConversationTest` | **proven** |
| 20 | Business profiles cannot expose unrelated company metrics | — | **NOT PROVEN — nothing to prove yet.** Business profiles are M3. The property is recorded so the milestone cannot close without it. |

Eighteen of twenty proven. The two that are not are honest gaps rather than
failures: #13 is a client-side property whose server half is proven, and #20 concerns a feature
that does not exist.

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
