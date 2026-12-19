# Migration and rollback — the isolation foundation

V3 §52 requires a migration plan, named backfills, a rollback procedure, and explicit
production instructions, because the owner already runs a working Odoo connection with live
imported data. This file covers the M1 schema change. Later milestones append their own
sections rather than replacing this one.

**Nothing here deletes a business record.** No step drops a mirrored row, resets the mirror,
regenerates demo data over live data, or touches the installed API key. The two migrations
change one unique key, widen one index, and rebuild one derived table.

---

## 1. What changes

| Migration | Object | Change | Reversible |
|---|---|---|---|
| `2026_12_16_230000_namespace_exchange_rates_by_account` | `currency_rates` | `currency_rates_unique` becomes `(odoo_connection_id, currency_code, company_key, rate_date)`; index `(currency_code, rate_date)` becomes `(odoo_connection_id, currency_code, rate_date)` | yes, conditionally — see §5 |
| `2026_12_16_234500_namespace_the_rate_calendar_by_account` | `currency_rate_days` | table dropped and recreated with a leading `connection_key` in the primary key; `currency_rate_calendar_state` emptied | yes, unconditionally |

No column is dropped from a table holding business records. No row in `currency_rates` moves,
and none is deleted.

## 2. Required backfills

**One, and it is a rebuild rather than a backfill:**

```bash
cd backend && php artisan premier:rate-calendar
```

`currency_rate_days` is derived entirely from `currency_rates`. Adding `connection_key` to its
primary key cannot be done row by row with any confidence — the old zero key means "whichever
account was rebuilt last", so there is no rule that assigns an existing row to an account. The
migration therefore truncates it and empties `currency_rate_calendar_state`.

**This is safe to defer, including indefinitely.** `RateCalendar::isFresh()` reports false
against an empty calendar, the analytics engine then converts in PHP instead of in SQL, and the
two paths are proven to agree (`Tests\Feature\Money\KeyedFoldEquivalenceTest`). The cost of
not running it is latency on multi-currency aggregates, not a wrong figure. Check the state at
any time with:

```bash
cd backend && php artisan premier:rate-calendar --status
```

`currency_rates` needs no backfill: every row already carries `odoo_connection_id`, which is
why adding it to the key was possible at all. Confirm before migrating:

```bash
cd backend && php artisan tinker --execute="echo DB::table('currency_rates')->whereNull('odoo_connection_id')->count();"
```

A non-zero count means stop and investigate; the migration's own guard (§4) will refuse anyway.

## 3. Conflicting source identities

The audit that produced this milestone looked for places where two Odoo accounts' records
could be taken for one. Four were found and are described in
`docs/v3/DATA_ISOLATION_ARCHITECTURE.md` §2. For migration purposes the relevant question is
which of them can already have corrupted stored data in a **single-connection** installation,
which is what the owner runs today:

| Defect | Can it have corrupted existing data? |
|---|---|
| Shared (null-company) rows readable across connections | No. One connection means one set of shared rows; the predicate returned the same rows either way. |
| `currency_rates_unique` missing the connection | No. With one connection the old key and the new key partition the table identically. |
| `CurrencyConverter::series()` mixing shared series | No, same reason. |
| `currency_rate_days` zero key | No. One connection, one rebuild, one owner of the zero key. |

**So no repair pass is required against the owner's live data.** All four defects are latent:
they become real the moment a second connection is installed, which is precisely what V3 asks
for, which is why they were fixed before the connection manager (M2) rather than after.

If a second connection has already been installed on some other installation before this
migration, the migration's duplicate check (§4) is the detector, and it refuses rather than
proceeding.

## 4. Pre-flight guards built into the migrations

The rate-key migration does not assume its premise. Before changing anything it counts the
groups that the account-scoped key would reject and throws with the count if any exist,
leaving the schema untouched. That condition is impossible under the previous key, so its
presence would mean the table had been written to outside the sync engine — worth stopping
for.

The calendar migration needs no guard: it discards a derived table and a freshness marker.

## 5. Rollback

Name the two migrations, and the batch they were recorded in. Read the batch from
`migrate:status` on the day — the two share one, because `migrate --force` stamps everything one
run applies with a single batch number:

```bash
cd backend
php artisan migrate:status | grep namespace_      # the number in brackets is the batch

php artisan migrate:rollback --force --batch=<n> \
  --path=database/migrations/2026_12_16_234500_namespace_the_rate_calendar_by_account.php
php artisan migrate:rollback --force --batch=<n> \
  --path=database/migrations/2026_12_16_230000_namespace_exchange_rates_by_account.php
```

The calendar first, then the rates: the calendar's key is derived from the rates' key, so
reversing them the other way round leaves the derived table narrower than the table it is derived
from for the length of one command.

**Not `--step=N`.** This section used to read `migrate:rollback --step=2`, and `--step` counts
backwards from the **head of the migration table**, not from the release. These two migrations are
numbers 42 and 43 of 70 today; 28 migrations have been added since this section was written, so
`--step=2` now reverts `2026_12_23_090000_let_the_owner_build_their_own_dashboards` and
`2026_12_24_090000_index_the_receipts_a_supplier_wait_is_measured_from` — two unrelated
migrations, and neither of the two this section is about. Any step count written here is wrong by
the next release. `--path` names the file and cannot drift.

`--path` on its own is not enough either, and fails quietly: without `--step` or `--batch` the
rollback considers only the **last batch**, so on an installation where these two went out in an
earlier release it prints `Migration not found` for the last batch's files and reverts nothing.
Both flags are needed — `--batch` chooses the batch, `--path` narrows it to the one file. I
verified all four forms against a migrated database with `--pretend`.

Both `down()` methods are implemented. One of them can refuse:

- **`currency_rate_days`** rolls back unconditionally. The table is recreated with the old
  primary key and left empty; the engine falls back to PHP conversion until
  `premier:rate-calendar` is run again.
- **`currency_rates`** narrows its key back to `(currency_code, company_key, rate_date)`. If
  by then two connections have each published a rate for the same currency, company and day,
  that key cannot be restored without deleting one of them. The migration **refuses and
  reports the number of colliding groups** rather than choosing a rate to drop. A rollback
  that silently loses an exchange rate would restate history, which is the exact failure the
  forward migration exists to prevent.

To roll back past that point, the extra connections' rates must be removed deliberately, by a
person who knows which account should survive. There is no automatic resolution and there
should not be one.

**Rolling back the code without the schema is fine.** The account-scoped unique key is strictly
narrower than the old one, so code that writes without thinking about connections still
satisfies it in a single-connection installation. Rolling back the schema without the code is
not: `CurrencyRateMapper::uniqueBy()` names four columns and the restored key covers three.
Roll back code first, or together.

## 6. Production procedure

In order. Steps 2 and 3 are the only ones that change anything.

1. **Back up.** `pg_dump` of the Premier database. The migrations are reversible, but §5's
   refusal case is reversible only with a backup if the operator decides a rate must go.
2. **Deploy the code**, then `php artisan migrate --force`. Downtime is not required: adding a
   column to a unique key takes an index build on a table with one row per currency per day,
   which is small.
3. **Rebuild the calendar**: `php artisan premier:rate-calendar`. Optional (§2).
4. **Restart the workers**: `php artisan horizon:terminate`. Horizon's supervisor restarts
   them, and they then hold the new `CurrencyRateMapper`, `CurrencyConverter` and
   `CompanyScope`. A worker that keeps running holds the old code in memory and will keep
   writing rates under the three-column assumption — harmless under the narrower key, but it
   will not populate `connection_key` on anything.
5. **Clear the configuration and route caches** if the deployment process does not:
   `php artisan config:clear && php artisan route:clear`.
6. **Application caches need no clearing.** Cached figures are addressed by keys that include
   a KPI cache version, the metric registry version and the reader's permissions
   (`docs/v3/DATA_ISOLATION_ARCHITECTURE.md` §5), and they expire on a TTL bounded by the sync
   interval. Nothing cached before the migration is reachable under a key that now means
   something different; entries simply age out. Clearing is safe but unnecessary.
7. **Refresh capabilities** if Odoo itself was upgraded at the same time:
   `php artisan odoo:discover`. Not required by this migration — the schema change is
   Premier-side only and touches nothing Odoo reports about itself.
8. **Verify**:

   ```bash
   php artisan odoo:status
   php artisan premier:rate-calendar --status
   php artisan test tests/Feature/Access
   ```

## 7. Synchronisation recovery

If a sync cycle fails during or after the migration, nothing special is required: the engine
records a checkpoint at the start of a run rather than at its end, and a failed run leaves the
checkpoint where it was (`SyncEngineTest::the_checkpoint_lands_on_the_runs_start_not_its_end`,
`::a_permission_failure_leaves_the_checkpoint_where_it_was`). Re-run:

```bash
cd backend && php artisan odoo:sync
```

Do **not** reset the mirror to recover from a failed cycle. Resetting discards imported
business data to solve a problem that re-running solves.

## 8. What was tested, and against what

| | |
|---|---|
| Synthetic fixtures | `Tests\TestCase::seedTwoConnections()` — two accounts with deliberately colliding `odoo_id`s, different currencies (KWD/AED against SAR/USD) |
| Forward migration | Run against the development database: `php artisan migrate --force` → DONE for both |
| Isolation gate after migrating | `tests/Feature/Access` — 150 tests, 583 assertions, all pass |
| Whole suite after migrating | 1739 passed, 1 skipped, 0 failed, 24,767 assertions (2026-12-16) |
| Representative sanitised production fixtures | **Not available to this session.** No sanitised extract of the owner's live data exists in the repository, and §53 forbids connecting to the live installation from development without authorisation. The guard in §4 is what stands in for that test: it refuses on exactly the condition a production dataset could hold and development could not. |
| `down()` on a colliding dataset | **Not tested.** Refusing requires two connections to have published the same day, which no fixture builds. The branch is three lines and reads as written; it is recorded here as unproven rather than claimed. |
