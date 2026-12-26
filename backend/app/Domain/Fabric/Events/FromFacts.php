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
 * of the way it came by, so a message, a reading and a replay of one change tell of one thing.
 */
final readonly class FromFacts implements TellsWhatHappened
{
    public function __construct(private Hub $hub, private SaysSinceWhenItIsRead $since, private Thread $thread) {}

    public function tell(array $changes): void
    {
        $drafts = [];
        $since = [];

        foreach ($changes as $change) {
            if ($change->isGone || ($change->now['is_test'] ?? false) === true) {
                continue;
            }

            foreach ($this->of($change) as [$type, $key, $at, $facts]) {
                $of = "{$change->source}:{$change->dataset}";
                $since[$of] ??= $this->since->since($change->source, $change->dataset)?->getTimestamp() ?? PHP_INT_MAX;

                if (self::isNews($type, $at, $since[$of])) {
                    $drafts[] = [$type, $key, $at, $facts, $change];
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
    private function of(FactChange $change): array
    {
        $now = $change->now;
        $became = static fn (string $field, string ...$states): bool => in_array($now[$field] ?? null, $states, true) && ($change->isNew() || $change->wasGone || ! in_array($change->before[$field] ?? null, $states, true));
        $money = static fn (?string $amount, ?string $currency): array => $amount === null || $currency === null ? [] : ['amount' => self::amount($amount), 'currency' => $currency];

        return match ($change->dataset) {
            'orders' => [
                ...($change->isNew() && isset($now['placed_at']) ? [[EventType::ORDER_PLACED, $change->key, self::at($now['placed_at']), $money($now['total'] ?? null, $now['currency'] ?? null) + ['way' => $now['pay_way'] ?? null]]] : []),
                ...($became('state', 'cancelled') ? [[EventType::ORDER_CANCELLED, $change->key, self::at($now['cancelled_at'] ?? $change->seenAt), $money($now['total'] ?? null, $now['currency'] ?? null) + ['way' => $now['pay_way'] ?? null]]] : []),
            ],
            'charges' => $became('state', 'failed') ? [[EventType::PAYMENT_FAILED, $change->key, self::at($now['made_at'] ?? $change->seenAt), $money($now['amount'] ?? null, $now['currency'] ?? null) + ['way' => $now['way'] ?? null]]] : [],
            'disputes' => $became('state', 'open', 'in_review') ? [[EventType::CHARGEBACK_OPENED, $change->key, self::at($now['opened_at'] ?? $change->seenAt), $money($now['amount'] ?? null, $now['currency'] ?? null) + ['answer_by' => isset($now['answer_by']) ? self::moment($now['answer_by']) : null]]] : [],
            'parcels' => $became('state', 'failed', 'lost') ? [[EventType::PARCEL_FAILED, $change->key, self::at($now['closed_at'] ?? $change->seenAt), ['tries' => $now['tries'] ?? null, 'state' => $now['state']]]] : [],
            'campaigns' => $this->budget($change),
            'subscriptions' => $became('state', 'ended') ? [[EventType::SUBSCRIPTION_ENDED, $change->key, self::at($now['ended_at'] ?? $change->seenAt), $money($now['price'] ?? null, $now['currency'] ?? null) + ['every' => $now['every'] ?? null]]] : [],
            'incidents' => $became('state', 'open') ? [[($now['kind'] ?? null) === 'outage' ? EventType::SERVICE_DOWN : EventType::ALERT_OPENED, $change->key, self::at($now['opened_at'] ?? $change->seenAt), ['kind' => $now['kind'] ?? null] + (($now['kind'] ?? null) === 'outage' ? [] : ['count' => $now['count'] ?? null])]] : [],
            default => [],
        };
    }

    /** @return list<array{0: string, 1: string, 2: CarbonImmutable, 3: array<string, mixed>}> */
    private function budget(FactChange $change): array
    {
        [$before, $after] = [$change->before['budget_day'] ?? null, $change->now['budget_day'] ?? null];

        // Without both there is no change to tell of, and an amount in another currency is another amount.
        if ($before === null || $after === null || ($change->before['currency'] ?? null) !== ($change->now['currency'] ?? null) || self::amount($before) === self::amount($after)) {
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
