<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Chances;

use App\Domain\Strategy\Chances\Finders\Answer;
use App\Domain\Strategy\Chances\Finders\Finder;
use App\Domain\Strategy\Profile\Knowledge;
use App\Models\StrategyOpportunity;
use App\Models\StrategyOpportunityLook;
use Carbon\CarbonImmutable;
use Closure;
use Throwable;

/**
 * Asks every finder every question once in a look, and keeps what came of each.
 *
 * What a question found is kept before the question is ticked off, so a look that is cut off asks one question twice
 * and loses none. One that fails is told as such and the others are asked.
 */
final readonly class LookForChances
{
    /** @param  iterable<Finder>  $finders */
    public function __construct(private iterable $finders, private ChanceBook $book, private ChanceScore $score) {}

    /**
     * @param  Closure(): bool  $hasTimeLeft
     * @return bool whether everything was asked
     */
    public function look(Knowledge $who, StrategyOpportunityLook $look, CarbonImmutable $today, Closure $hasTimeLeft): bool
    {
        $checks = array_column($look->checks, null, 'question');
        $since = $this->answeredUntil($look);

        foreach ($this->finders as $finder) {
            try {
                $questions = $finder->questions($who);
            } catch (Throwable $e) {
                report($e);
                $checks[class_basename($finder)] = self::told(class_basename($finder), Answer::none(Answer::FAILED), []);

                continue;
            }

            foreach ($questions as $question => $needs) {
                if (isset($checks[$question])) {
                    continue;
                }

                if (! $hasTimeLeft()) {
                    $look->forceFill(['state' => StrategyOpportunityLook::PARTLY, 'parts' => $look->parts + 1])->save();

                    return false;
                }

                $checks[$question] = $this->ask($finder, $question, $needs, $who, $today, $since[$question] ?? null);
                $look->forceFill(['checks' => array_values($checks)])->save();
            }
        }

        foreach ($this->notWorkedOutSince($who, $look->started_at) as $one) {
            if (! $hasTimeLeft()) {
                $look->forceFill(['state' => StrategyOpportunityLook::PARTLY, 'parts' => $look->parts + 1])->save();

                return false;
            }

            try {
                $this->score->assess($one, $who, $today);
            } catch (Throwable $e) {
                report($e);
                // It has its turn again tomorrow, behind the others.
                $one->newQueryWithoutScopes()->whereKey($one->id)->update(['worked_at' => now()]);
            }
        }

        $look->forceFill(['state' => StrategyOpportunityLook::DONE, 'done_at' => now(), 'checks' => array_values($checks)])->save();

        return true;
    }

    /**
     * @param  list<string>  $needs
     * @return array<string, mixed>
     */
    private function ask(Finder $finder, string $question, array $needs, Knowledge $who, CarbonImmutable $today, ?string $since): array
    {
        try {
            $answer = $finder->ask($question, $who, $today, $since);
            $came = ['new' => 0, 'more' => 0, 'reopened' => 0, 'same' => 0, 'left_out' => 0];

            foreach ($answer->signs as $sign) {
                $came[$this->book->record($who, $sign, $today)[0]]++;
            }

            return self::told($question, $answer, array_values(array_unique([...$needs, ...array_merge([], ...array_map(static fn ($sign): array => $sign->needs, $answer->signs))])), $came);
        } catch (Throwable $e) {
            report($e);

            return self::told($question, Answer::none(Answer::FAILED), $needs);
        }
    }

    /**
     * @param  list<string>  $needs
     * @param  array<string, int>  $came
     * @return array<string, mixed>
     */
    private static function told(string $question, Answer $answer, array $needs, array $came = []): array
    {
        return ['question' => $question, 'state' => $answer->state, 'why' => $answer->why?->toKept(), 'until' => $answer->until, 'came' => $came, 'needs' => $needs, 'at' => now()->toIso8601String()];
    }

    /** @return array<string, string> the last day until which each question was ever answered */
    private function answeredUntil(StrategyOpportunityLook $look): array
    {
        $until = [];

        foreach (StrategyOpportunityLook::query()->where('legal_entity_id', $look->legal_entity_id)->whereKeyNot($look->id)->orderByDesc('id')->limit(40)->pluck('checks') as $checks) {
            foreach ($checks as $one) {
                if (in_array($one['state'], Answer::ANSWERED, true) && $one['until'] !== null) {
                    $until[$one['question']] ??= $one['until'];
                }
            }
        }

        return $until;
    }

    /** @return iterable<StrategyOpportunity> */
    private function notWorkedOutSince(Knowledge $who, CarbonImmutable $since): iterable
    {
        return StrategyOpportunity::query()->whateverItNeeds()->with('legalEntity')->where('legal_entity_id', $who->company->id)->whereIn('stage', StrategyOpportunity::OPEN)
            ->where(static fn ($either) => $either->whereNull('worked_at')->orWhere('worked_at', '<', $since))->lazyById(100);
    }
}
