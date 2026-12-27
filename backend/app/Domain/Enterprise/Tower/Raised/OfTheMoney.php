<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Tower\Raised;

use App\Domain\Access\EntityClock;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Enterprise\Assurance\LeakKinds;
use App\Domain\Enterprise\Assurance\LeakTold;
use App\Domain\Enterprise\Contracts\RaisesAlerts;
use App\Domain\Enterprise\Reconciled\MayRead;
use App\Domain\Enterprise\Tower\Heard;
use App\Domain\Enterprise\Tower\PutOffHere;
use App\Domain\Enterprise\Tower\Signal;
use App\Domain\Enterprise\Tower\TheseCompanies;
use App\Domain\Money\Money;
use App\Domain\Strategy\Contracts\Severity;
use App\Domain\Strategy\Said;
use App\Models\EnterpriseImprovement;
use App\Models\EnterpriseLeak;
use App\Models\FabricCase;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;

/**
 * Money that does not agree or seems to be missing: the cases of the money and what is looked for beside them. Both can
 * tell of one order, and then they are one line. What is explained is none, and nothing here presses more than high: who
 * is owed something is a question and no emergency.
 */
final readonly class OfTheMoney implements RaisesAlerts
{
    public const CASE = 'enterprise.case';

    public const LEAK = 'enterprise.leak';

    /** Of each kind so many of a company are told, the largest amounts first. The others are counted. */
    public const AT_MOST = 200;

    public function __construct(private EntityClock $clock) {}

    public function from(): string
    {
        return 'money';
    }

    public function heard(User $reader, array $companies): Heard
    {
        [$kinds, $leaks] = [MayRead::kinds($reader), LeakKinds::openTo($reader)];
        $gaps = $kinds === [] && $leaks === [] ? [Said::of('enterprise_tower.gaps.money')] : [];
        $off = PutOffHere::of($reader, $companies);
        [$signals, $behind] = [[], 0];

        foreach (TheseCompanies::of($companies) as $company) {
            $today = $this->clock->today($company)->toDateString();
            $asked = [
                self::CASE => $kinds === [] ? null : FabricCase::query()->where('legal_entity_id', $company->id)->whereIn('state', [FabricCase::OPEN, FabricCase::REOPENED])->where('reason', 'discrepancy')->whereIn('kind', $kinds),
                self::LEAK => $leaks === [] ? null : EnterpriseLeak::query()->where('legal_entity_id', $company->id)->where('state', EnterpriseLeak::OPEN)->whereIn('kind', $leaks),
            ];

            foreach (array_filter($asked) as $kind => $some) {
                [$table, $amount] = $kind === self::CASE ? ['fabric_cases', 'difference'] : ['enterprise_leaks', 'exposure'];
                $rows = $some->clone()->toBase()->leftJoinSub(self::followed((int) $company->id, $kind === self::CASE ? 'case' : 'leak'), 'followed', static fn (JoinClause $on): JoinClause => $on->on('followed.record_id', $table.'.id'))
                    ->orderByRaw("abs({$table}.{$amount}) desc nulls last")->orderBy($table.'.id')->limit(self::AT_MOST)
                    ->get([$table.'.id', $table.'.kind', $table.'.about_kind', $table.'.about_origin', $table.'.about_key', $table.'.currency', $table.'.'.$amount.' as amount', $table.'.opened_at', $table.'.due_on', $table.'.moved_at', 'followed.owner_id', 'followed.improvement']);
                $behind += count($rows) < self::AT_MOST ? 0 : $some->count() - self::AT_MOST;

                foreach ($rows as $one) {
                    $signals[] = self::signal($one, $kind, (int) $company->id, $today, $off);
                }
            }
        }

        return new Heard($signals, $gaps, $behind);
    }

    /** Whoever follows one as an improvement has it in hand. */
    private static function followed(int $company, string $kind): \Closure
    {
        return static fn (Builder $its): Builder => $its->from('enterprise_improvement_links as l')->join('enterprise_improvements as i', 'i.id', 'l.enterprise_improvement_id')
            ->where('l.legal_entity_id', $company)->where('l.kind', $kind)->where('l.holds', true)->whereNotIn('i.stage', [EnterpriseImprovement::DROPPED, EnterpriseImprovement::LEARNED])
            ->groupBy('l.record_id')->selectRaw('l.record_id, max(i.id) as improvement, max(i.owner_id) as owner_id');
    }

    private static function signal(object $one, string $kind, int $company, string $today, PutOffHere $off): Signal
    {
        $severity = $one->due_on !== null && $one->due_on < $today ? Severity::HIGH : Severity::MEDIUM;
        $amount = $one->amount === null || $one->currency === null ? null : Metric::ok(Money::fromDatabase(ltrim((string) $one->amount, '-'), trim($one->currency)));
        $until = $off->until($company, $kind, (int) $one->id, $severity);
        $word = Said::of(($kind === self::CASE ? 'enterprise_ties.kinds.' : 'enterprise_assure.kinds.').$one->kind);

        return new Signal(
            'money', $kind, (int) $one->id, $company, $severity, match (true) {
                $until !== null => Signal::PUT_OFF,
                $one->improvement !== null => Signal::TAKEN,
                default => Signal::OPEN,
            }, CarbonImmutable::parse($one->opened_at, 'UTC')->toDateString(),
            static fn (): array => ['title' => Said::of('enterprise_tower.money.'.($kind === self::CASE ? 'case' : 'leak'), ['kind' => $word, 'about' => (string) $one->about_key]), 'says' => null],
            $kind === self::CASE ? '/enterprise/cases/'.$one->id.'?entity='.$company : LeakTold::at((int) $one->id, $company),
            [self::aboutOf($one)], ['finance', ...in_array($one->about_kind, ['order', 'return'], true) ? ['commerce'] : []],
            due: $one->due_on, holder: $one->owner_id === null ? null : (int) $one->owner_id, worth: $amount, sure: 'medium',
            asOf: $one->moved_at === null ? null : CarbonImmutable::parse($one->moved_at, 'UTC')->toIso8601String(), until: $until,
        );
    }

    /** As a guardian names the same thing: `payout:12:po-7`. */
    private static function aboutOf(object $one): string
    {
        return $one->about_kind.':'.(str_starts_with((string) $one->about_origin, 'source:') ? substr($one->about_origin, strlen('source:')) : $one->about_origin).':'.$one->about_key;
    }
}
