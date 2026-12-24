<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Presence\Advice;

use App\Domain\Access\AuditLogger;
use App\Domain\Strategy\Ports\NotToBeSaid;
use App\Domain\Strategy\Ports\PutsIntoWords;
use App\Domain\Strategy\Ports\StrategyTasks;
use App\Domain\Strategy\Ports\TaskAsk;
use App\Domain\Strategy\Presence\Sites\SiteWords;
use App\Domain\Strategy\Said;
use App\Models\StrategyPresenceAdvice;
use App\Models\User;

/** What people make of an advice: take it up, give it to somebody, write the draft on, say that it was done or dropped. */
final readonly class AdviceDesk
{
    public const TASK = 'strategy.presence.advice';

    private const NEXT = [
        StrategyPresenceAdvice::PROPOSED => [StrategyPresenceAdvice::TAKEN, StrategyPresenceAdvice::DROPPED],
        StrategyPresenceAdvice::TAKEN => [StrategyPresenceAdvice::DONE, StrategyPresenceAdvice::DROPPED],
        StrategyPresenceAdvice::DROPPED => [StrategyPresenceAdvice::TAKEN],
        StrategyPresenceAdvice::DONE => [StrategyPresenceAdvice::TAKEN],
        StrategyPresenceAdvice::PAST => [],
    ];

    public function __construct(private AuditLogger $audit, private StrategyTasks $tasks, private PutsIntoWords $words) {}

    /** @return list<string> */
    public function move(StrategyPresenceAdvice $advice, string $state, ?string $because, User $by): array
    {
        if (! in_array($state, self::NEXT[$advice->state], true)) {
            return ['not_from_here'];
        }

        $advice->update(['state' => $state, 'because' => $because, 'decided_by' => $by->id, 'decided_at' => now()]);
        $this->audit->log('strategy.presence_advice.'.$state, $advice, context: $this->of($advice), actor: $by);

        return [];
    }

    /** What somebody wrote. It stays here as a draft, and whoever publishes it does so outside. */
    public function write(StrategyPresenceAdvice $advice, string $text, string $language, User $by): void
    {
        $this->keep($advice, $text, $language, 'person', $by);
    }

    /** @return list<string> what stands in the way */
    public function haveItWorded(StrategyPresenceAdvice $advice, string $language, User $by): array
    {
        $words = $this->words->about($advice, $by, $language);

        if ($words === null) {
            return ['nobody_to_word_it'];
        }

        $this->keep($advice, $words->text, $language, 'model', $by);

        return [];
    }

    /** @return array{0: int|null, 1: list<string>} */
    public function give(StrategyPresenceAdvice $advice, ?string $until, User $by, ?User $for): array
    {
        [$task, $problems] = $this->tasks->open($advice, self::TASK, new TaskAsk(
            mb_substr(Said::fromKept($advice->said)->in(app()->getLocale()), 0, 200),
            implode("\n", array_map(static fn (Said $one): string => $one->in(app()->getLocale()), Said::allFromKept($advice->steps))),
            $until,
        ), $by, $for);

        if ($task !== null && $advice->state === StrategyPresenceAdvice::PROPOSED) {
            $this->move($advice, StrategyPresenceAdvice::TAKEN, null, $by);
        }

        return [$task, $problems];
    }

    /** Where the compliance center took the question up. */
    public function linkTheLaw(StrategyPresenceAdvice $advice, ?string $link, User $by): void
    {
        $advice->update(['law_link' => $link]);
        $this->audit->log('strategy.presence_advice.law_linked', $advice, context: [...$this->of($advice), 'link' => $link], actor: $by);
    }

    private function keep(StrategyPresenceAdvice $advice, string $text, string $language, string $who, User $by): void
    {
        $advice->update([
            'draft' => $text, 'draft_language' => $language, 'draft_by' => $who, 'drafted_by' => $by->id,
            // Whoever wrote it, a sentence that may need the law is marked and never taken off by the text itself.
            'asks_the_law' => $advice->asks_the_law || SiteWords::claims($text) !== [] || NotToBeSaid::in($text) !== [],
        ]);
        $this->audit->log('strategy.presence_advice.drafted', $advice, context: [...$this->of($advice), 'by' => $who, 'language' => $language], actor: $by);
    }

    /** @return array<string, mixed> */
    private function of(StrategyPresenceAdvice $advice): array
    {
        return ['legal_entity_id' => (int) $advice->legal_entity_id, 'kind' => $advice->kind];
    }
}
