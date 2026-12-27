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
     * What whoever asks may know of it.
     *
     * @return array{judged: int, right: int, false_alarms: int, known: int, not_worth_it: int, right_percent: string|null, remedies: array<string, int>, questions: list<array<string, mixed>>}
     */
    public function scoreOf(StrategyGuardian $guardian): array
    {
        $judged = $this->judged($guardian, true);
        $remedies = StrategyRemedy::query()->where('legal_entity_id', $guardian->legal_entity_id)->where('state', StrategyRemedy::MEASURED)
            ->whereHas('incident', static fn ($incidents) => $incidents->where('guardian_id', $guardian->id))->pluck('outcome')->countBy()->all();

        return [
            ...self::rate($judged), 'remedies' => $remedies + array_fill_keys([HowItTurnedOut::REACHED, HowItTurnedOut::PARTLY, HowItTurnedOut::MISSED, HowItTurnedOut::WORSE, HowItTurnedOut::UNKNOWN], 0),
            'questions' => array_values(array_filter(array_map(static fn (string $key): array => ['question' => $key] + self::rate($judged->filter(static fn (array $one): bool => in_array($key, $one['detectors'], true))),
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
                $its = self::rate($judged->filter(static fn (array $one): bool => in_array($question->key, $one['detectors'], true)));
                $scales = $this->questions->detector($question->key)?->scales() ?? [];

                if ($its['judged'] < self::JUDGED_AT_LEAST || $scales === [] || bccomp(bcdiv(bcmul((string) ($its['false_alarms'] + $its['not_worth_it']), '100'), (string) $its['judged'], 2), self::FALSE_FROM_PERCENT, 2) < 0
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

    /**
     * Each judgement of the last half year, those of an incident that was opened again since among them.
     *
     * @param  bool  $forReader  only of the incidents whoever asks may see
     * @return Collection<int, array{verdict: string, detectors: list<string>}>
     */
    private function judged(StrategyGuardian $guardian, bool $forReader = false): Collection
    {
        $since = now()->toImmutable()->subDays(self::DAYS);

        return StrategyIncident::query()->when(! $forReader, static fn ($all) => $all->whateverItNeeds())->where('legal_entity_id', $guardian->legal_entity_id)->seenBy($guardian)
            ->where(static fn ($either) => $either->whereNotNull('verdict')->orWhereJsonLength('judged_before', '>', 0))
            ->get(['id', 'detectors', 'verdict', 'verdict_at', 'judged_before', 'legal_entity_id'])->toBase()
            ->flatMap(static fn (StrategyIncident $one): array => [
                ...$one->judged_before, ...$one->verdict === null ? [] : [['verdict' => $one->verdict, 'at' => $one->verdict_at?->toIso8601String(), 'detectors' => $one->detectors]],
            ])->filter(static fn (array $one): bool => $one['at'] !== null && $since->lessThanOrEqualTo($one['at']))->values();
    }

    /**
     * @param  Collection<int, array{verdict: string, detectors: list<string>}>  $judged
     * @return array{judged: int, right: int, false_alarms: int, known: int, not_worth_it: int, right_percent: string|null}
     */
    private static function rate(Collection $judged): array
    {
        $count = static fn (string $verdict): int => $judged->where('verdict', $verdict)->count();
        $all = $judged->count();
        $right = $count(StrategyIncident::RIGHT) + $count(StrategyIncident::KNOWN);
        // It was so, and nobody wanted to hear it. For a limit that is as good as wrong, and it is told apart.
        $notWorth = $count(StrategyIncident::NOT_WORTH_IT);

        return [
            'judged' => $all, 'right' => $count(StrategyIncident::RIGHT), 'false_alarms' => $count(StrategyIncident::FALSE_ALARM), 'known' => $count(StrategyIncident::KNOWN), 'not_worth_it' => $notWorth,
            'right_percent' => $all < self::JUDGED_AT_LEAST ? null : bcdiv(bcmul((string) $right, '100'), (string) $all, 1),
        ];
    }
}
