<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Events;

use App\Domain\Fabric\Contracts\FactChange;
use App\Domain\Fabric\Contracts\SaysSinceWhenItIsRead;
use App\Domain\Fabric\Contracts\TellsWhatHappened;
use App\Models\FabricRecord;
use Carbon\CarbonImmutable;

/**
 * Makes events of changed facts, in their transaction. What happened is read out of the fact as it stands and never out
 * of the way it came by, so a message, a reading and a replay of one change tell of one thing. What comes back is told
 * each time it does, and what has no moment of its own is only told by whoever saw it change.
 */
final readonly class FromFacts implements TellsWhatHappened
{
    /** @var array<string, array{0: list<string>, 1: string}> by dataset, the states that are told of when something comes into them, and the moment the source has for it */
    private const TURNS = [
        'orders' => [['cancelled'], 'cancelled_at'],
        'charges' => [['failed'], 'made_at'],
        'disputes' => [['open', 'in_review'], 'opened_at'],
        'parcels' => [['failed', 'lost'], 'closed_at'],
        'subscriptions' => [['ended'], 'ended_at'],
        'incidents' => [['open'], 'opened_at'],
    ];

    public function __construct(private Hub $hub, private SaysSinceWhenItIsRead $since, private StoodBefore $stood, private Thread $thread) {}

    public function tell(array $changes): void
    {
        $drafts = [];
        $may = array_filter($changes, static fn (FactChange $one): bool => ! $one->isGone && ($one->now['is_test'] ?? false) !== true
            && ($one->dataset === 'campaigns' || ($one->dataset === 'orders' && $one->isNew()) || self::isInto($one, $one->isNew() || $one->wasGone ? null : ($one->before['state'] ?? null))));

        foreach (collect($may)->groupBy(static fn (FactChange $one): string => "{$one->source}:{$one->dataset}") as $its) {
            $since = $this->since->since($its[0]->source, $its[0]->dataset)?->getTimestamp() ?? PHP_INT_MAX;
            $before = $its[0]->dataset === 'campaigns' ? [] : $this->stood->before(array_values($its->all()));

            foreach ($its as $change) {
                foreach ($this->of($change, $before[$change->record] ?? null) as [$type, $key, $at, $facts]) {
                    if (self::isNews($type, $at, $since)) {
                        $drafts[] = [$type, $key, $at, $facts, $change];
                    }
                }
            }
        }

        if ($drafts === []) {
            return;
        }

        // Everything one reading brought has its number, where no message has one of its own.
        $runs = $this->thread->isRunning() ? [] : FabricRecord::query()->whereKey(array_map(static fn (array $one): int => $one[4]->record, $drafts))->whereNotNull('run')->pluck('run', 'id')->all();
        $this->hub->tellAll(array_map(static fn (array $one): EventDraft => new EventDraft(
            $one[4]->company, $one[0], "{$one[4]->source}:{$one[1]}", $one[2], $one[3], $one[4]->source, $one[4]->dataset, $one[4]->key, $one[4]->record,
            correlation: isset($runs[$one[4]->record]) ? 'run:'.$runs[$one[4]->record] : null,
        ), $drafts));
    }

    private static function isNews(string $type, CarbonImmutable $at, int $since): bool
    {
        $now = CarbonImmutable::now();

        // A moment that has not come yet by more than a day is a mistake of the source and no news.
        return $at->lessThan($now->addDay()) && ($at->getTimestamp() >= $since || $at->greaterThanOrEqualTo($now->subDays(EventType::of($type)->days)->subSecond()));
    }

    /** @return list<array{0: string, 1: string, 2: CarbonImmutable, 3: array<string, mixed>}> type, key, when it happened, facts */
    private function of(FactChange $change, ?Stood $before): array
    {
        if ($change->dataset === 'campaigns') {
            return $this->budget($change);
        }

        $now = $change->now;
        $money = static fn (string $amount): array => ($now[$amount] ?? null) === null || ($now['currency'] ?? null) === null ? [] : ['amount' => self::amount($now[$amount]), 'currency' => $now['currency']];
        // What an earlier connection of the same source had told is not new with the next one.
        $placed = $change->dataset === 'orders' && $change->isNew() && $before === null && isset($now['placed_at'])
            ? [[EventType::ORDER_PLACED, $change->key, self::at($now['placed_at']), $money('total') + ['way' => $now['pay_way'] ?? null]]] : [];
        $at = $this->turned($change, $before);

        if ($at === null) {
            return $placed;
        }

        $isDown = ($now['kind'] ?? null) === 'outage';
        [$type, $facts] = match ($change->dataset) {
            'orders' => [EventType::ORDER_CANCELLED, $money('total') + ['way' => $now['pay_way'] ?? null]],
            'charges' => [EventType::PAYMENT_FAILED, $money('amount') + ['way' => $now['way'] ?? null]],
            'disputes' => [EventType::CHARGEBACK_OPENED, $money('amount') + ['answer_by' => isset($now['answer_by']) ? self::moment($now['answer_by']) : null]],
            'parcels' => [EventType::PARCEL_FAILED, ['tries' => $now['tries'] ?? null, 'state' => $now['state']]],
            'subscriptions' => [EventType::SUBSCRIPTION_ENDED, $money('price') + ['every' => $now['every'] ?? null]],
            'incidents' => $isDown ? [EventType::SERVICE_DOWN, ['kind' => $now['kind']]] : [EventType::ALERT_OPENED, ['kind' => $now['kind'] ?? null, 'count' => $now['count'] ?? null]],
        };

        // It may come back, so that it did so then belongs to what it is known by.
        return [...$placed, [$type, "{$change->key}:".$at->utc()->format('U.u'), $at, $facts]];
    }

    private static function isInto(FactChange $change, ?string $before): bool
    {
        [$states] = self::TURNS[$change->dataset] ?? [[]];

        return in_array($change->now['state'] ?? null, $states, true) && ! in_array($before, $states, true);
    }

    /** When it came into a state that is told of, or null where it did not, or where nobody can say when. */
    private function turned(FactChange $change, ?Stood $before): ?CarbonImmutable
    {
        $was = $change->isNew() || $change->wasGone ? $before?->state : ($change->before['state'] ?? null);

        if (! self::isInto($change, $was)) {
            return null;
        }

        $given = $change->now[self::TURNS[$change->dataset][1]] ?? null;
        $given = $given === null ? null : self::at($given);
        // Out of a state nobody could read it only came where the source has another word for it now.
        $isSeen = ! $change->isReadAgain && $was !== null && ($was !== 'unknown' || $before?->said !== ($change->now['said_state'] ?? null));

        if (! $isSeen) {
            return $given ?? ($change->isSaid ? $change->seenAt : null);
        }

        // A moment from before it was last otherwise is that of an earlier time, or of its beginning.
        return $given !== null && ($before === null || $given->greaterThan($before->at)) ? $given : $change->seenAt;
    }

    /** @return list<array{0: string, 1: string, 2: CarbonImmutable, 3: array<string, mixed>}> */
    private function budget(FactChange $change): array
    {
        [$before, $after] = [$change->before['budget_day'] ?? null, $change->now['budget_day'] ?? null];

        // Without both there is no change to tell of, nor where only the reading of it changed, and an amount in another currency is another amount.
        if ($change->isReadAgain || $before === null || $after === null || ($change->before['currency'] ?? null) !== ($change->now['currency'] ?? null) || self::amount($before) === self::amount($after)) {
            return [];
        }

        return [[EventType::BUDGET_CHANGED, "{$change->key}:".self::amount($after).':'.$change->seenAt->utc()->format('U.u'), $change->seenAt, ['before' => self::amount($before), 'after' => self::amount($after), 'currency' => $change->now['currency'] ?? null, 'level' => $change->now['level'] ?? null]]];
    }

    private static function at(mixed $given): CarbonImmutable
    {
        return $given instanceof CarbonImmutable ? $given : CarbonImmutable::parse((string) $given, 'UTC');
    }

    private static function moment(mixed $given): string
    {
        return self::at($given)->utc()->format('Y-m-d\TH:i:s\Z');
    }

    /** An amount without the noughts behind it, so that the same one is written alike whichever way it came. */
    private static function amount(mixed $given): string
    {
        $written = (string) $given;

        return str_contains($written, '.') ? rtrim(rtrim($written, '0'), '.') : $written;
    }
}
