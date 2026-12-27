<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Value;

use App\Domain\Access\AuditLogger;
use App\Domain\Enterprise\Assurance\SalesBehind;
use App\Domain\Fabric\Identity\DecisionRefused;
use App\Models\EnterpriseImprovement;
use App\Models\EnterpriseImprovementOverlap;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Which improvements may speak of the same money. The center asks; how much of it is the same is said by a person. */
final readonly class Overlaps
{
    public const string SAME_THING = 'same_thing';

    public const string SAME_RECORD = 'same_record';

    public const string PERSON = 'person';

    public function __construct(private AuditLogger $audit) {}

    /** Asks about every two that are about one thing, or hang on one record, and of which nobody was asked yet. */
    public function lookFor(int $company): int
    {
        return $this->askAboutMoney($company) + DB::affectingStatement("insert into enterprise_improvement_overlaps (legal_entity_id, first_id, second_id, state, seen_by)
            select ?, least(a, b), greatest(a, b), 'asked', min(seen_by) from (
                select one.id as a, two.id as b, 'same_thing' as seen_by from enterprise_improvements one join enterprise_improvements two on two.legal_entity_id = one.legal_entity_id and two.about = one.about and two.id > one.id where one.legal_entity_id = ? and one.stage <> 'dropped' and two.stage <> 'dropped' and one.from_day <= two.until_day and two.from_day <= one.until_day
                union all
                select l.enterprise_improvement_id, m.enterprise_improvement_id, 'same_record' from enterprise_improvement_links l join enterprise_improvement_links m on m.legal_entity_id = l.legal_entity_id and m.kind = l.kind and m.record_id = l.record_id and m.enterprise_improvement_id > l.enterprise_improvement_id
                    where l.legal_entity_id = ? and l.holds and m.holds and l.kind in ('incident', 'opportunity', 'decision', 'hypothesis', 'scenario')
            ) found group by least(a, b), greatest(a, b) on conflict (first_id, second_id) do nothing", [$company, $company, $company]);
    }

    /** Asks about every two whose cases and leaks are of one sale, one bill, or one period of a subscription. */
    public function askAboutMoney(int $company): int
    {
        $held = static fn (string $kind): string => "select record_id from enterprise_improvement_links where legal_entity_id = {$company} and holds and kind = '{$kind}'";

        return DB::affectingStatement('insert into enterprise_improvement_overlaps (legal_entity_id, first_id, second_id, state, seen_by)
            with sales as materialized (select distinct l.enterprise_improvement_id as id, its.sale from ('.SalesBehind::sql($company, $held('case'), $held('leak')).") its join enterprise_improvement_links l on l.legal_entity_id = ? and l.holds and l.kind = its.what and l.record_id = its.id)
            select distinct ?::bigint, one.id, two.id, 'asked', 'same_record' from sales one join sales two on two.sale = one.sale and two.id > one.id on conflict (first_id, second_id) do nothing", [$company, $company]);
    }

    /**
     * How much of the later one is in the earlier one already, out of 100, or that they have nothing in common.
     *
     * @throws DecisionRefused
     */
    public function say(EnterpriseImprovement $one, EnterpriseImprovement $other, ?string $share, string $why, User $by): EnterpriseImprovementOverlap
    {
        $one->id !== $other->id && $one->legal_entity_id === $other->legal_entity_id || throw new DecisionRefused('not_with_itself');
        [$first, $second] = $one->id < $other->id ? [$one, $other] : [$other, $one];

        return DB::transaction(function () use ($first, $second, $share, $why, $by): EnterpriseImprovementOverlap {
            EnterpriseImprovement::query()->whereKey([$first->id, $second->id])->orderBy('id')->lockForUpdate()->get();
            $its = EnterpriseImprovementOverlap::query()->firstOrNew(['first_id' => $first->id, 'second_id' => $second->id], ['legal_entity_id' => $first->legal_entity_id, 'seen_by' => self::PERSON]);
            $its->forceFill(['state' => $share === null ? EnterpriseImprovementOverlap::APART : EnterpriseImprovementOverlap::SHARED, 'share' => $share, 'why' => $why, 'said_by' => $by->id, 'said_at' => now('UTC')])->save();

            foreach ([$first, $second] as $each) {
                Steps::write($each, 'overlap_said', $by, $why, ['with' => (int) ($each->id === $first->id ? $second->id : $first->id), 'share' => $share]);
            }

            $this->audit->log('enterprise.improvement.overlap_said', $second, [], ['with' => (int) $first->id, 'share' => $share], $by);

            return $its->refresh();
        });
    }

    /**
     * @param  list<int>  $companies
     * @return list<array{first: int, second: int, state: string, share: string|null}>
     */
    public static function among(array $companies): array
    {
        return EnterpriseImprovementOverlap::query()->whereIn('legal_entity_id', $companies)->get(['first_id', 'second_id', 'state', 'share'])
            ->map(static fn (EnterpriseImprovementOverlap $one): array => ['first' => (int) $one->first_id, 'second' => (int) $one->second_id, 'state' => $one->state, 'share' => $one->share])->values()->all();
    }
}
