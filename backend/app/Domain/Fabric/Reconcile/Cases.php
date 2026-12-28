<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Reconcile;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\EntityClock;
use App\Domain\Fabric\Contracts\Span;
use App\Domain\Fabric\Contracts\TellsHowFarASourceGoes;
use App\Domain\Fabric\Events\FromCases;
use App\Models\FabricCase;
use App\Models\LegalEntity;
use Illuminate\Support\Facades\DB;

/**
 * The cases of a company: one for each thing whose two sides do not say the same, and one for each day of a source whose
 * facts wait for the same.
 *
 * Looked at again, a case is the same one: it moves with what is known, closes by itself once both sides agree and says
 * so, and opens again where something new speaks against it. What a person let stand stays, until the amounts are others.
 */
final readonly class Cases
{
    private const AT_ONCE = 1000;

    public function __construct(private WhatDiffers $what, private TellsHowFarASourceGoes $runs, private EntityClock $clock, private FromCases $happened) {}

    /** Inside the company, after {@see Tying::work()} of the same days. */
    public function look(int $company, Span $days): Looked
    {
        return DB::transaction(function () use ($company, $days): Looked {
            OneAtATime::in($company);
            $entity = LegalEntity::query()->findOrFail($company);
            $today = $this->clock->today($entity);
            $this->what->find($company, $days, $today->toDateString(), CompanyAuthority::companiesBehind($company) !== []);
            $judge = new Judgement($this->runs, new Tolerances($company), $company, $today, $this->clock->zoneOf($entity)['zone']);
            $counts = ['opened' => 0, 'explained' => 0, 'moved' => 0, 'settled' => 0, 'reopened' => 0];
            $told = [CaseMoved::OPENED => [], CaseMoved::SETTLED => []];

            // What agrees and never was a case does not leave the database.
            $rows = DB::table('cases_found as f')->leftJoin('fabric_cases as x', static fn ($join) => $join->on('x.kind', 'f.kind')->on('x.about_origin', 'f.origin')->on('x.about_kind', 'f.about_kind')->on('x.about_key', 'f.about_key')->on('x.currency', 'f.currency')->where('x.legal_entity_id', $company))
                ->whereRaw("(x.id is not null or f.hint <> 'compared' or f.expected is distinct from f.observed)")
                ->select(['f.*', 'x.id as case_id', 'x.state as stood', 'x.mark as marked', 'x.expected as had_expected', 'x.observed as had_observed', 'x.due_on as had_due', 'x.evidence as had_evidence', 'x.counted as had_counted']);

            foreach ($rows->lazyById(self::AT_ONCE * 2, 'f.id', 'id')->chunk(self::AT_ONCE) as $some) {
                [$new, $changed, $steps] = [[], [], []];

                foreach ($some as $row) {
                    $this->follow($company, $row, $judge->of($row), $new, $changed, $steps);
                }

                $this->write($company, $new, $changed, $steps, $counts, $told);
            }

            $this->closeWhatIsNoMore($company, $counts, $told);

            foreach (array_filter($told) as $name => $cases) {
                CaseMoved::dispatch($company, $name, $cases);
            }

            return new Looked($counts['opened'] + $counts['reopened'], $counts['explained'], $counts['moved'], $counts['settled']);
        });
    }

    /**
     * Where one goes from where it stood.
     *
     * @param  array{state: ?string, reason: string, difference: string, tolerance: string, rule: ?int, limits: list<string>}  $said
     * @param  list<array<string, mixed>>  $new
     * @param  list<array<string, mixed>>  $changed
     * @param  list<array<string, mixed>>  $steps
     */
    private function follow(int $company, object $row, array $said, array &$new, array &$changed, array &$steps): void
    {
        $evidence = json_decode($row->evidence, true, 16, JSON_THROW_ON_ERROR) + ($said['limits'] === [] ? [] : ['limits' => $said['limits']]);
        $case = [
            'expected' => $row->expected, 'observed' => $row->observed, 'difference' => $said['difference'], 'tolerance' => $said['tolerance'], 'fabric_case_rule_id' => $said['rule'], 'reason' => $said['reason'],
            'parts' => $said['state'] === null ? [] : json_decode($row->parts, true, 8, JSON_THROW_ON_ERROR), 'evidence' => $evidence === [] ? new \stdClass : $evidence, 'counted' => max(1, (int) $row->counted), 'on_day' => $row->on_day, 'due_on' => $row->due_on,
            'mark' => md5(implode('|', [$row->expected ?? '-', $row->observed ?? '-', $said['state'] ?? 'agreed', $said['reason']])),
        ];

        if ($row->case_id === null) {
            if ($said['state'] !== null) {
                $new[] = ['legal_entity_id' => $company, 'kind' => $row->kind, 'about_kind' => $row->about_kind, 'about_origin' => $row->origin, 'connect_source_id' => $row->source_id, 'about_key' => $row->about_key, 'currency' => $row->currency, 'state' => $said['state'], ...$case];
            }

            return;
        }

        $isMoved = $row->marked !== $case['mark'];
        $isSame = $row->had_expected === $row->expected && $row->had_observed === $row->observed;

        if (! $isMoved || ($row->stood === FabricCase::ACCEPTED && $isSame && $said['state'] !== null)) {
            if ($row->stood === FabricCase::ACCEPTED || $row->stood === FabricCase::SETTLED || ($row->had_due === $row->due_on && (int) $row->had_counted === $case['counted'] && json_decode($row->had_evidence, true) == $evidence)) {
                return;
            }

            // A later day it may still come, another count: nothing somebody has to read again.
            $changed[] = ['id' => $row->case_id, 'state' => $row->stood, 'is_moved' => false, ...$case];

            return;
        }

        $wasClosed = in_array($row->stood, [FabricCase::SETTLED, FabricCase::ACCEPTED], true);
        [$state, $what] = match (true) {
            $said['state'] === null => [FabricCase::SETTLED, 'settled'],
            $said['state'] === FabricCase::EXPLAINED => [FabricCase::EXPLAINED, $row->stood === FabricCase::EXPLAINED ? 'moved' : 'explained'],
            $wasClosed => [FabricCase::REOPENED, 'reopened'],
            $row->stood === FabricCase::EXPLAINED => [FabricCase::OPEN, 'opened'],
            default => [$row->stood, 'moved'],
        };
        $what = $row->stood === $state && $state === FabricCase::SETTLED ? null : $what;
        $changed[] = ['id' => $row->case_id, 'state' => $state, 'is_moved' => true, ...$case];

        if ($what !== null) {
            $steps[] = ['fabric_case_id' => $row->case_id, 'what' => $what, 'state' => $state, 'reason' => $case['reason'], 'expected' => $row->expected, 'observed' => $row->observed];
        }
    }

    /**
     * @param  list<array<string, mixed>>  $new
     * @param  list<array<string, mixed>>  $changed
     * @param  list<array<string, mixed>>  $steps
     * @param  array<string, int>  $counts
     * @param  array<string, list<int>>  $told
     */
    private function write(int $company, array $new, array $changed, array $steps, array &$counts, array &$told): void
    {
        $columns = 'expected, observed, difference, tolerance, fabric_case_rule_id, reason, parts, evidence, counted, on_day, due_on, mark, state';

        if ($new !== []) {
            $named = "legal_entity_id, kind, about_kind, about_origin, connect_source_id, about_key, currency, {$columns}";
            $made = DB::select("insert into fabric_cases ({$named}) select {$named} from jsonb_populate_recordset(null::fabric_cases, ?::jsonb) returning id, state, reason, expected, observed", [json_encode($new, JSON_THROW_ON_ERROR)]);

            foreach ($made as $one) {
                $steps[] = ['fabric_case_id' => $one->id, 'what' => $one->state === FabricCase::EXPLAINED ? 'explained' : 'opened', 'state' => $one->state, 'reason' => $one->reason, 'expected' => $one->expected, 'observed' => $one->observed];
            }
        }

        if ($changed !== []) {
            DB::statement("update fabric_cases x set ({$columns}) = (n.".str_replace(', ', ', n.', $columns)."), lock_version = x.lock_version + w.is_moved::int, moved_at = case when w.is_moved then clock_timestamp() else x.moved_at end,
                    closed_at = case when n.state in ('settled', 'accepted') then coalesce(x.closed_at, clock_timestamp()) end, accepted_by = case when n.state = 'accepted' then x.accepted_by end, approval_id = case when n.state = 'accepted' then x.approval_id end, why = case when n.state = 'accepted' then x.why end
                from jsonb_populate_recordset(null::fabric_cases, ?::jsonb) n join jsonb_to_recordset(?::jsonb) w (id bigint, is_moved boolean) on w.id = n.id where x.id = n.id and x.legal_entity_id = ?",
                [json_encode($changed, JSON_THROW_ON_ERROR), json_encode(array_map(static fn (array $one): array => ['id' => $one['id'], 'is_moved' => $one['is_moved']], $changed), JSON_THROW_ON_ERROR), $company]);
        }

        if ($steps === []) {
            return;
        }

        DB::table('fabric_case_steps')->insert(array_map(static fn (array $one): array => ['legal_entity_id' => $company] + $one, $steps));
        $this->happened->tell($company, $steps);

        foreach ($steps as $one) {
            $counts[$one['what']]++;

            if (in_array($one['what'], ['opened', 'reopened', 'settled'], true)) {
                $told[$one['what'] === 'settled' ? CaseMoved::SETTLED : CaseMoved::OPENED][] = (int) $one['fabric_case_id'];
            }
        }
    }

    /**
     * Cases that are not closed and have nothing left to compare. Both sides agree only where the other side was found: the
     * last of a day has it, or money whose payout is known now. A fact its source took back, or an order that was
     * cancelled, is gone and agrees with nothing.
     *
     * @param  array<string, int>  $counts
     * @param  array<string, list<int>>  $told
     */
    private function closeWhatIsNoMore(int $company, array &$counts, array &$told): void
    {
        $again = AtTheBank::isToldAgain('m');
        $why = "case when x.about_key like 'day:%' and exists (select 1 from fabric_ties t where t.legal_entity_id = x.legal_entity_id and t.from_kind = x.about_kind and t.from_source_id = x.connect_source_id and t.from_day = x.on_day and t.state = 'tied' and t.valid_to is null
                and t.to_kind = case x.kind when 'order_invoice' then 'invoice' when 'invoice_payment' then 'charge' else 'payout' end) then 'agreed'
            when x.about_kind = 'movement' and exists (select 1 from fabric_movements m where m.legal_entity_id = x.legal_entity_id and m.connect_source_id = x.connect_source_id and m.key = x.about_key and m.gone_at is null
                and (exists (select 1 from fabric_ties t where t.legal_entity_id = m.legal_entity_id and t.to_kind = 'movement' and t.to_origin = 'source:' || m.connect_source_id and t.to_key = m.key and t.state = 'tied' and t.valid_to is null) or {$again})) then 'agreed' else 'gone' end";
        $closed = DB::select("update fabric_cases x set state = 'settled', reason = {$why}, expected = null, observed = null, difference = 0, parts = '[]', evidence = '{}', due_on = null,
                mark = md5('-|-|agreed|' || {$why}), lock_version = x.lock_version + 1, moved_at = clock_timestamp(), closed_at = clock_timestamp()
            where x.legal_entity_id = ? and x.state in ('open', 'reopened', 'explained') and not exists (select 1 from cases_found f where f.kind = x.kind and f.origin = x.about_origin and f.about_kind = x.about_kind and f.about_key = x.about_key and f.currency = x.currency) returning id, reason", [$company]);

        foreach (array_chunk($closed, self::AT_ONCE) as $some) {
            DB::table('fabric_case_steps')->insert(array_map(static fn (object $one): array => ['legal_entity_id' => $company, 'fabric_case_id' => $one->id, 'what' => 'settled', 'state' => FabricCase::SETTLED, 'reason' => $one->reason], $some));
        }

        $counts['settled'] += count($closed);
        $told[CaseMoved::SETTLED] = [...$told[CaseMoved::SETTLED], ...array_map(static fn (object $one): int => (int) $one->id, $closed)];
    }
}
