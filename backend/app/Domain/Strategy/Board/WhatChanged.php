<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Board;

use App\Domain\Access\EntityClock;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Strategy\Evidence\EvidenceDesk;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Profile\Statement;
use App\Domain\Strategy\Said;
use App\Domain\Strategy\Scoring\ScoreDesk;
use App\Models\StrategyBoardSession;
use App\Models\StrategyDecision;
use App\Models\StrategyDecisionVersion;
use App\Models\User;

/**
 * What a version of a decision rested on and says something else today: the same figures over the same days,
 * the goals and limits, the law of its countries, its evidence, the weights, who answers for it, the days it is
 * judged over, and its own day.
 */
final readonly class WhatChanged
{
    /** Asked again. What the options themselves say cannot change without another version. */
    private const ASKED_AGAIN = ['goal', 'limit', 'figure', 'whatif', 'law'];

    public function __construct(private PacketMaker $maker, private EvidenceDesk $evidence, private EntityClock $clock, private ScoreDesk $scores) {}

    /**
     * What somebody may be told of it.
     *
     * Whether a part of it is not shown to them hangs on what it rests on and never on what has moved, so
     * that the word "withheld" does not tell anybody that something they may not read has changed. With a
     * part that is not shown nobody can say that all of it is the same: that is not known to them.
     *
     * @param  array{changed: list<Said>, unanswered: list<Said>, of_changed: list<list<string>>, of_unanswered: list<list<string>>, needs: list<string>}  $told
     * @return array{is_the_same: bool|null, changed: list<Said>, cannot_be_checked: list<Said>, withheld: bool}
     */
    public static function toldTo(User $reader, int $company, array $told): array
    {
        $open = static fn (string $which): array => array_values(array_filter($told[$which], static fn (int $at): bool => Packet::mayRead($reader, $company, $told['of_'.$which][$at]), ARRAY_FILTER_USE_KEY));
        [$changed, $unanswered, $withheld] = [$open('changed'), $open('unanswered'), ! Packet::mayRead($reader, $company, $told['needs'])];

        return ['is_the_same' => $changed !== [] || $unanswered !== [] ? false : ($withheld ? null : true), 'changed' => $changed, 'cannot_be_checked' => $unanswered, 'withheld' => $withheld];
    }

    /**
     * Everything that has moved, for whoever decides on it here. Beside each what its reader has to hold, and
     * in `needs` what all of it takes that the version rests on, moved or not.
     *
     * @return array{changed: list<Said>, unanswered: list<Said>, of_changed: list<list<string>>, of_unanswered: list<list<string>>, needs: list<string>}
     */
    public function since(Knowledge $who, StrategyDecisionVersion $version): array
    {
        $session = $version->session()->whateverItNeeds()->first();
        $changed = $unanswered = [];
        // What is said of the version itself takes nothing beside it.
        $ofChanged = $ofUnanswered = [];
        $today = $this->clock->today($who->company)->toDateString();

        if ($version->holds_until !== null && $version->holds_until->toDateString() < $today) {
            $changed[] = Said::of('strategy_board.changed.its_day_has_gone', ['day' => $version->holds_until->toDateString()]);
        }

        $decision = $version->decision()->whateverItNeeds()->firstOrFail();

        if ($version->responsible_id !== null && ! Holder::may($version->responsible()->first(), $decision)) {
            $changed[] = Said::of('strategy_board.changed.who_answers_for_it_may_not_open_it', ['name' => (string) $version->responsible?->name]);
        }

        // Once it is being carried out, its days pass as they should.
        if ($decision->state !== StrategyDecision::IN_PROGRESS && $version->measure !== null && $version->measure['to'] < $today) {
            $changed[] = Said::of('strategy_board.changed.its_days_have_gone', ['day' => $version->measure['to']]);
        }

        if ($session === null) {
            return ['changed' => $changed, 'unanswered' => [], 'of_changed' => array_fill(0, count($changed), []), 'of_unanswered' => [], 'needs' => []];
        }

        $packet = Packet::fromKept($session->packet);
        $keys = self::restsOn($session, $packet);
        $days = array_values(array_filter($packet->facts, static fn (Fact $one): bool => $one->section === 'figures'))[0] ?? null;
        [$now, $silent] = $this->maker->again($who, $version, $days === null ? $this->maker->days($who) : DateRange::of($days->from, $days->to), $keys);

        foreach ($keys as $key) {
            $then = $packet->get($key);

            if (in_array($key, $silent, true)) {
                // What could not be answered then either says nothing about now.
                if ($then->isKnown()) {
                    $unanswered[] = Said::of('strategy_board.changed.cannot_be_read', ['what' => $then->said]);
                    $ofUnanswered[count($unanswered) - 1] = $then->needs;
                }
            } elseif (($now[$key] ?? null)?->mark !== $then->mark) {
                $changed[] = Said::of(isset($now[$key]) ? 'strategy_board.changed.says_something_else' : 'strategy_board.changed.is_gone', ['what' => $then->said]);
                $ofChanged[count($changed) - 1] = Packet::together([$then->needs, ($now[$key] ?? null)->needs ?? []]);
            }
        }

        $knew = array_map(static fn (Fact $one): string => $one->key, $packet->in(['profile']));

        foreach (['goal' => $who->goals(), 'limit' => $who->limits()] as $kind => $statements) {
            $new = array_filter($statements, static fn (Statement $one): bool => $one->saysSomething() && ! in_array($kind.'.'.$one->key, $knew, true));

            if ($new !== []) {
                $changed[] = Said::of('strategy_board.changed.another_'.$kind, ['count' => count($new)]);
            }
        }

        if ($this->isWeighedOtherwise($who, $version, $session)) {
            $changed[] = Said::of('strategy_board.changed.weights');
        }

        $stale = $this->evidence->staleUnder($version);

        if ($stale !== []) {
            $changed[] = Said::of('strategy_board.changed.evidence', ['count' => count($stale)]);
        }

        return [
            'changed' => $changed, 'unanswered' => $unanswered,
            'of_changed' => array_map(static fn (int $at): array => $ofChanged[$at] ?? [], array_keys($changed)), 'of_unanswered' => array_map(static fn (int $at): array => $ofUnanswered[$at] ?? [], array_keys($unanswered)),
            'needs' => Packet::together([[], ...array_map(static fn (string $key): array => $packet->get($key)->needs, $keys)]),
        ];
    }

    /** Whether the board would weigh by something else today than it did. */
    private function isWeighedOtherwise(Knowledge $who, StrategyDecisionVersion $version, StrategyBoardSession $session): bool
    {
        $then = $session->result()->whateverItNeeds()->first()?->weights;

        if ($then === null) {
            return false;
        }

        $now = Criteria::by($version, $this->scores->inForce(Criteria::MODEL, $who->company)[0]);
        $least = $session->versions['least_coverage'] ?? $now->leastCoverage;

        return bccomp((string) $least, $now->leastCoverage, 6) !== 0
            || array_any([...$then, ...$now->weights], static fn (mixed $weight, string $key): bool => bccomp((string) ($then[$key] ?? '0'), $now->weights[$key] ?? '0', 6) !== 0);
    }

    /** @return list<string> */
    private static function restsOn(StrategyBoardSession $session, Packet $packet): array
    {
        $rests = $session->result()->whateverItNeeds()->first()->rests_on ?? [];
        $limits = array_map(static fn (Fact $one): string => $one->key, array_filter($packet->in(['profile']), static fn (Fact $one): bool => str_starts_with($one->key, 'limit.')));

        return array_values(array_unique(array_filter([...$rests, ...$limits], static fn (string $key): bool => $packet->get($key) !== null && in_array(explode('.', $key)[0], self::ASKED_AGAIN, true))));
    }
}
