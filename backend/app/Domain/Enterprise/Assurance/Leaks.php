<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Assurance;

use App\Domain\Access\EntityClock;
use App\Models\EnterpriseLeak;
use App\Models\LegalEntity;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Keeps what seems to be missing: one for one thing, the same one when it is found again. It is explained as soon as
 * something makes it right and settled once nothing is missing, and only what was paid after it was suspected came back.
 * What two people let go stays so until more is missing than they let go. No bill is written here and nobody is asked for money.
 */
final readonly class Leaks
{
    private const int LOOKS_BACK = 120;

    /** So far back one that is still open is asked about again. */
    private const int AT_MOST_BACK = 400;

    public function __construct(private WhatIsMissing $what, private WhatCameIn $came, private EntityClock $clock) {}

    /** @return array{new: int, moved: int, settled: int} */
    public function look(LegalEntity $company): array
    {
        $id = (int) $company->id;

        return DB::transaction(function () use ($company, $id): array {
            // Two looks at one company come after each other.
            DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ["enterprise-leaks-{$id}"]);
            $today = $this->clock->today($company);
            $oldest = EnterpriseLeak::query()->where('legal_entity_id', $id)->whereIn('state', [EnterpriseLeak::OPEN, EnterpriseLeak::EXPLAINED])->min('on_day');
            $from = max($today->subDays(self::AT_MOST_BACK)->toDateString(), min($today->subDays(self::LOOKS_BACK)->toDateString(), $oldest === null ? $today->toDateString() : CarbonImmutable::parse($oldest)->toDateString()));
            $this->what->find($id, $today->toDateString(), $from, $this->clock->zoneOf($company)['zone']);

            // The clock of the platform, which is also the one its days are told by.
            $now = DB::escape(now('UTC')->toIso8601ZuluString()).'::timestamptz';
            $same = 'k.legal_entity_id = '.$id.' and k.kind = f.kind and k.about_origin = f.about_origin and k.about_kind = f.about_kind and k.about_key = f.about_key and k.period = f.period and k.currency = f.currency';
            $moved = DB::affectingStatement("update enterprise_leaks k set expected = f.expected, observed = f.observed, exposure = f.exposure, reason = f.reason, evidence = f.evidence, on_day = f.on_day, due_on = f.due_on,
                    state = case when f.reason = 'suspected' then 'open' else 'explained' end, suspected_at = case when f.reason = 'suspected' then coalesce(k.suspected_at, {$now}) else k.suspected_at end, suspected = case when f.reason = 'suspected' then greatest(k.suspected, f.exposure) else k.suspected end,
                    was_there = case when f.reason = 'suspected' then coalesce(k.was_there, f.observed, 0) else k.was_there end,
                    closed_at = null, accepted_by = null, why = null, approval_id = case when k.state = 'accepted' then null else k.approval_id end, lock_version = k.lock_version + 1, moved_at = {$now}
                from leaks_found f where {$same} and (k.state <> 'accepted' or f.exposure > k.exposure) and (k.state in ('settled', 'accepted') or (k.expected, k.observed, k.exposure, k.reason, k.due_on) is distinct from (f.expected, f.observed, f.exposure, f.reason, f.due_on))");
            $new = DB::affectingStatement("insert into enterprise_leaks (legal_entity_id, kind, about_kind, about_origin, connect_source_id, about_key, period, currency, expected, observed, exposure, reason, evidence, on_day, due_on, state, opened_at, moved_at, suspected_at, suspected, was_there)
                select {$id}, f.kind, f.about_kind, f.about_origin, f.source_id, f.about_key, f.period, f.currency, f.expected, f.observed, f.exposure, f.reason, f.evidence, f.on_day, f.due_on, case when f.reason = 'suspected' then 'open' else 'explained' end, {$now}, {$now}, case when f.reason = 'suspected' then {$now} end, case when f.reason = 'suspected' then f.exposure end, case when f.reason = 'suspected' then coalesce(f.observed, 0) end
                from leaks_found f where not exists (select 1 from enterprise_leaks k where {$same})");

            $gone = "k.legal_entity_id = {$id} and k.on_day >= ".DB::escape($from)."::date and k.state in ('open', 'explained') and not exists (select 1 from leaks_found f where {$same})";
            // What was only on its way and has come was never missing. It is not kept, unless somebody follows it.
            DB::statement("delete from enterprise_leaks k where {$gone} and k.suspected_at is null and k.approval_id is null and not exists (select 1 from enterprise_improvement_links l where l.legal_entity_id = {$id} and l.kind = 'leak' and l.record_id = k.id)");
            $settled = DB::affectingStatement("update enterprise_leaks k set state = 'settled', closed_at = {$now}, moved_at = {$now}, lock_version = k.lock_version + 1 where {$gone}");
            // Billed late is not paid yet: what came of it is asked again for as long as somebody could pay.
            $this->came->find($id, $this->clock->zoneOf($company)['zone']);
            DB::statement("update enterprise_leaks k set recovered = c.amount, came_by = c.by, recovered_at = case when c.amount > coalesce(k.recovered, 0) then {$now} else k.recovered_at end, moved_at = {$now}, lock_version = k.lock_version + 1 from leaks_came c where c.id = k.id and c.amount <> coalesce(k.recovered, 0)");
            // Which sale it is of can be known better by now, and moves nothing.
            DB::statement('update enterprise_leaks k set came_by = c.by from leaks_came c where c.id = k.id and k.came_by <> c.by');
            // Of one too old to be asked about again it is known what was paid: as much is missing no more.
            $settled += DB::affectingStatement("update enterprise_leaks k set exposure = case when c.is_over or c.ever >= k.suspected then k.exposure else k.suspected - greatest(0, c.ever) end, state = case when c.is_over or c.ever >= k.suspected then 'settled' else k.state end, closed_at = case when c.is_over or c.ever >= k.suspected then {$now} end, moved_at = {$now}, lock_version = k.lock_version + 1
                from leaks_came c where c.id = k.id and k.on_day < ".DB::escape($from)."::date and k.state = 'open' and (c.is_over or c.ever >= k.suspected or k.exposure <> greatest(0, k.suspected - greatest(0, c.ever)))");

            return ['new' => $new, 'moved' => $moved, 'settled' => $settled];
        });
    }
}
