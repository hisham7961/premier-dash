<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Guard;

use App\Domain\Strategy\Profile\Knowledge;
use App\Models\StrategyGuardian;
use App\Models\StrategyIncident;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * What the guardian over all others does: it lays beside each other what they found, says what to begin with and
 * why, and tells somebody else inside the house when nobody took it. It asks nothing of any figure, so it never
 * has a finding of its own, and that two matters are open at once is told as that and never as a cause.
 */
final readonly class Together
{
    public const HANGS_TOGETHER = 'what_hangs_together';

    public const NOBODY_TOOK_IT = 'nobody_took_it';

    /** So long something may stand before somebody else hears of it, and where it is critical. */
    private const HOURS = '48';

    private const HOURS_WHERE_CRITICAL = '12';

    public const USUAL = [self::NOBODY_TOOK_IT => ['hours' => self::HOURS, 'urgent_hours' => self::HOURS_WHERE_CRITICAL]];

    /** Two matters that began further apart than this are not laid beside each other. */
    private const DAYS_APART = 35;

    public function __construct(private Telling $telling, private Questions $questions) {}

    /** @return list<Question> */
    public static function questions(): array
    {
        return array_map(static fn (string $key): Question => new Question($key, Guardians::ENTERPRISE, $key, 'look', isConnected: true), [self::HANGS_TOGETHER, self::NOBODY_TOOK_IT]);
    }

    /** @return list<array<string, mixed>> what came of its two questions */
    public function look(Knowledge $who, StrategyGuardian $guardian): array
    {
        $open = StrategyIncident::query()->whateverItNeeds()->where('legal_entity_id', $who->company->id)->whereIn('state', StrategyIncident::LIVE)->with('watcher')->orderBy('id')->get();
        $asked = (new Watching($guardian, $this->questions))->questions();
        $matters = self::of($open);
        $check = static fn (string $key, int $count): array => ['question' => $key, 'state' => $count > 0 ? 'found' : 'nothing', 'count' => $count, 'why' => null, 'open' => [], 'needs' => []];
        $checks = [];

        if (isset($asked[self::HANGS_TOGETHER])) {
            $checks[] = $check(self::HANGS_TOGETHER, count(array_filter($matters, static fn (array $one): bool => $one['with'] !== [])));
        }

        if (isset($asked[self::NOBODY_TOOK_IT])) {
            $checks[] = $check(self::NOBODY_TOOK_IT, $this->tellSomebodyElse($who, $guardian, $matters));
        }

        return $checks;
    }

    /**
     * What to begin with, each with what may belong to it. One incident stands in one place.
     *
     * @param  Collection<int, StrategyIncident>  $incidents
     * @return list<array{lead: StrategyIncident, with: list<StrategyIncident>, because: string, guardians: int}>
     */
    public static function of(Collection $incidents): array
    {
        $all = $incidents->keyBy('id')->all();
        $group = array_combine(array_keys($all), array_keys($all));
        $end = static function (int $id) use (&$group): int {
            while ($group[$id] !== $id) {
                $id = $group[$id];
            }

            return $id;
        };

        foreach ($all as $id => $one) {
            foreach ($all as $other => $its) {
                if ($id < $other && self::mayBelongTogether($one, $its)) {
                    $group[max($end($id), $end($other))] = min($end($id), $end($other));
                }
            }
        }

        $matters = [];

        foreach (array_keys($all) as $id) {
            $matters[$end($id)][] = $all[$id];
        }

        $told = array_map(static function (array $its): array {
            $seen = static fn (StrategyIncident $one): int => max(1, count($one->parts ?? []));
            $leads = static fn (StrategyIncident $one): int => count(array_filter($its, static fn (StrategyIncident $other): bool => Connected::leads($one->cause, $other->cause)));
            // What others may follow from comes first: whoever begins at the end mends it twice.
            usort($its, static fn (StrategyIncident $one, StrategyIncident $other): int => [$leads($other), Watching::rank($one->severity), $seen($other), $one->id] <=> [$leads($one), Watching::rank($other->severity), $seen($one), $other->id]);

            return [
                'lead' => $its[0], 'with' => array_slice($its, 1), 'guardians' => count(array_unique(array_merge(...array_map(static fn (StrategyIncident $one): array => array_keys($one->parts ?? [$one->guardian => true]), $its)))),
                'because' => match (true) {
                    $leads($its[0]) > 0 => 'others_may_follow',
                    $seen($its[0]) > 1 => 'several_see_it',
                    Watching::rank($its[0]->severity) <= 1 => 'it_is_grave',
                    default => 'it_stands_longest',
                },
            ];
        }, array_values($matters));
        $worst = static fn (array $one): int => min(array_map(static fn (StrategyIncident $its): int => Watching::rank($its->severity), [$one['lead'], ...$one['with']]));
        usort($told, static fn (array $one, array $other): int => [$worst($one), -count($one['with']), -$one['guardians'], $one['lead']->opened_at, $one['lead']->id] <=> [$worst($other), -count($other['with']), -$other['guardians'], $other['lead']->opened_at, $other['lead']->id]);

        return $told;
    }

    private static function mayBelongTogether(StrategyIncident $one, StrategyIncident $other): bool
    {
        // Of two things that are named, only the same one is meant. Two books are two businesses.
        if ($one->book_id !== $other->book_id || abs($one->opened_at->diffInDays($other->opened_at)) > self::DAYS_APART) {
            return false;
        }

        if ($one->subject !== null && $other->subject !== null) {
            return $one->subject === $other->subject && $one->cause !== $other->cause;
        }

        return Connected::leads($one->cause, $other->cause) || Connected::leads($other->cause, $one->cause);
    }

    /** @param  list<array{lead: StrategyIncident, with: list<StrategyIncident>, because: string, guardians: int}>  $matters */
    private function tellSomebodyElse(Knowledge $who, StrategyGuardian $guardian, array $matters): int
    {
        $limits = (new Watching($guardian, $this->questions))->limits($this->questions->get(self::NOBODY_TOOK_IT), []);
        $now = CarbonImmutable::now();
        $told = 0;

        foreach ($matters as $matter) {
            $its = [$matter['lead'], ...$matter['with']];
            $waits = array_values(array_filter($its, static fn (StrategyIncident $one): bool => $one->state === StrategyIncident::OPEN && $one->escalated_at === null && Watching::rank($one->severity) <= Watching::rank($guardian->tells_from)
                && ($one->told_at ?? $one->opened_at)->addHours((int) $limits[$one->severity === 'critical' ? 'urgent_hours' : 'hours'])->lessThanOrEqualTo($now)));

            // Somebody who is at work on one of them is at work on the matter.
            if ($waits === [] || array_any($its, static fn (StrategyIncident $one): bool => $one->state === StrategyIncident::TAKEN) || $this->telling->nobodyTookIt($who, $waits[0], $guardian->told_to, count($its) - 1) === 0) {
                continue;
            }

            foreach ($waits as $one) {
                $one->forceFill(['escalated_at' => $now, 'urgency' => 'now'])->save();
                IncidentBook::step($one, 'told_somebody_else', ['hours' => (string) (int) ($one->told_at ?? $one->opened_at)->diffInHours($now)]);
            }

            $told++;
        }

        return $told;
    }
}
