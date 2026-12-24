<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Guard;

use App\Domain\Intelligence\Insights\Watch\HowItTurnedOut;
use App\Domain\Strategy\Profile\Knowledge;
use App\Models\StrategyGuardian;
use App\Models\StrategyGuardianProposal;
use App\Models\StrategyIncident;
use App\Models\StrategyRemedy;
use Illuminate\Support\Collection;

/**
 * What people said of the alarms, counted, and a limit suggested out of it.
 *
 * A suggestion changes nothing. It names how many alarms were judged and how many were false, and waits for
 * a person to ask for it and for the approval of that.
 */
final readonly class Learning
{
    /** Fewer judgements than this are an opinion and no rate. */
    public const JUDGED_AT_LEAST = 5;

    private const DAYS = 180;

    /** Half of them false is a guardian nobody will read in a month. */
    private const FALSE_FROM_PERCENT = '50';

    private const RAISED_BY = '1.25';

    public function __construct(private Questions $questions) {}

    /**
     * @return array{judged: int, right: int, false_alarms: int, known: int, right_percent: string|null, remedies: array<string, int>, questions: list<array<string, mixed>>}
     */
    public function scoreOf(StrategyGuardian $guardian): array
    {
        $judged = $this->judged($guardian);
        $remedies = StrategyRemedy::query()->where('legal_entity_id', $guardian->legal_entity_id)->where('state', StrategyRemedy::MEASURED)
            ->whereHas('incident', static fn ($incidents) => $incidents->where('guardian_id', $guardian->id))->pluck('outcome')->countBy()->all();

        return [
            ...self::rate($judged), 'remedies' => $remedies + array_fill_keys([HowItTurnedOut::REACHED, HowItTurnedOut::PARTLY, HowItTurnedOut::MISSED, HowItTurnedOut::WORSE, HowItTurnedOut::UNKNOWN], 0),
            'questions' => array_values(array_filter(array_map(static fn (string $key): array => ['question' => $key] + self::rate($judged->filter(static fn (StrategyIncident $one): bool => in_array($key, $one->detectors, true))),
                array_keys($this->questions->of($guardian->guardian))), static fn (array $one): bool => $one['judged'] > 0)),
        ];
    }

    /** Suggests higher limits for a question whose alarms were mostly false, unless a proposal waits already. */
    public function suggest(Knowledge $who): int
    {
        $made = 0;

        foreach (StrategyGuardian::query()->where('legal_entity_id', $who->company->id)->where('is_on', true)->get() as $guardian) {
            if (StrategyGuardianProposal::query()->where('guardian_id', $guardian->id)->whereIn('state', [StrategyGuardianProposal::SUGGESTED, StrategyGuardianProposal::PROPOSED])->exists()) {
                continue;
            }

            $judged = $this->judged($guardian);
            $watching = new Watching($guardian, $this->questions);

            foreach ($watching->questions() as $question) {
                $its = self::rate($judged->filter(static fn (StrategyIncident $one): bool => in_array($question->key, $one->detectors, true)));
                $scales = $this->questions->detector($question->key)?->scales() ?? [];

                if ($its['judged'] < self::JUDGED_AT_LEAST || $scales === [] || bccomp(bcdiv(bcmul((string) $its['false_alarms'], '100'), (string) $its['judged'], 2), self::FALSE_FROM_PERCENT, 2) < 0
                    || $this->wasAnswered($guardian, $question->key, $its['judged'])) {
                    continue;
                }

                $now = $watching->limits($question, $scales);
                $raised = array_map(static fn (string $limit): string => Watching::plain(bcmul($limit, self::RAISED_BY, 1)), array_intersect_key($now, array_flip($scales)));
                $limits = $guardian->limits;
                $limits[$question->key] = [...$limits[$question->key] ?? [], ...$raised];
                StrategyGuardianProposal::query()->create([
                    'legal_entity_id' => $guardian->legal_entity_id, 'guardian_id' => $guardian->id, 'instead_of' => $guardian->version,
                    'title' => GuardWords::guardian($guardian->guardian)->in('en'), 'settings' => ['limits' => $limits],
                    'changes' => ChangeOfAGuardian::whatChanges(Watching::settings($guardian), ['limits' => $limits]),
                    'learned' => ['question' => $question->key, 'was' => array_intersect_key($now, $raised), 'instead' => $raised] + $its, 'state' => StrategyGuardianProposal::SUGGESTED,
                ]);
                $made++;

                break;
            }
        }

        return $made;
    }

    /** What was suggested and turned down is not suggested again on the same judgements. */
    private function wasAnswered(StrategyGuardian $guardian, string $question, int $judged): bool
    {
        return StrategyGuardianProposal::query()->where('guardian_id', $guardian->id)->whereNotNull('learned')->orderByDesc('id')->limit(20)->get()
            ->contains(static fn (StrategyGuardianProposal $one): bool => $one->learned['question'] === $question && $judged < $one->learned['judged'] + self::JUDGED_AT_LEAST);
    }

    /** @return Collection<int, StrategyIncident> */
    private function judged(StrategyGuardian $guardian): Collection
    {
        return StrategyIncident::query()->whateverItNeeds()->where('guardian_id', $guardian->id)->whereNotNull('verdict')
            ->where('verdict_at', '>=', now()->subDays(self::DAYS))->get(['id', 'detectors', 'verdict', 'legal_entity_id'])->toBase();
    }

    /**
     * @param  Collection<int, StrategyIncident>  $judged
     * @return array{judged: int, right: int, false_alarms: int, known: int, right_percent: string|null}
     */
    private static function rate(Collection $judged): array
    {
        $count = static fn (string $verdict): int => $judged->where('verdict', $verdict)->count();
        $all = $judged->count();
        $right = $count(StrategyIncident::RIGHT) + $count(StrategyIncident::KNOWN);

        return [
            'judged' => $all, 'right' => $count(StrategyIncident::RIGHT), 'false_alarms' => $count(StrategyIncident::FALSE_ALARM), 'known' => $count(StrategyIncident::KNOWN),
            'right_percent' => $all < self::JUDGED_AT_LEAST ? null : bcdiv(bcmul((string) $right, '100'), (string) $all, 1),
        ];
    }
}
