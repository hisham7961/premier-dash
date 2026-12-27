<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Events;

use App\Domain\Access\AuditLogger;
use App\Models\FabricEvent;
use App\Models\FabricEventFollow;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * What an event sets off, by its type, how grave it is and what the company chose. Never by anything that stands in the
 * event or in the message behind it: whoever writes to us cannot order work here.
 */
final readonly class WhatFollows
{
    /** The guardians look whether there is something to it. */
    public const FINDING = 'finding';

    /** It stands in the brief of the day. */
    public const BRIEF = 'brief';

    /** An employee who is set to hear of it gets work, within what the office may spend. */
    public const WORK = 'work';

    public const ALL = [self::FINDING, self::BRIEF, self::WORK];

    /** @var array<string, list<string>> what usually follows; what is not named is only written down */
    private const USUAL = [
        EventType::PAYMENT_FAILED => [self::FINDING],
        EventType::PAYOUT_SHORT => [self::FINDING, self::BRIEF, self::WORK],
        EventType::PAYOUT_LATE => [self::FINDING, self::BRIEF],
        EventType::CHARGEBACK_OPENED => [self::FINDING, self::BRIEF, self::WORK],
        EventType::PARCEL_FAILED => [self::FINDING],
        EventType::COD_LATE => [self::FINDING, self::BRIEF],
        EventType::STOCK_EXPIRING => [self::FINDING, self::BRIEF],
        EventType::BUDGET_CHANGED => [self::FINDING],
        EventType::SPEND_JUMPED => [self::FINDING, self::BRIEF],
        EventType::SUBSCRIPTION_ENDED => [self::FINDING],
        EventType::SERVICE_DOWN => [self::FINDING, self::BRIEF, self::WORK],
        EventType::SERVICE_UNKNOWN => [self::FINDING],
        EventType::COST_JUMPED => [self::FINDING, self::BRIEF],
        EventType::ALERT_OPENED => [self::FINDING],
        EventType::SOURCE_STALE => [self::FINDING],
        EventType::SOURCE_REFUSED => [self::FINDING],
        EventType::AUTHORITY_ENDED => [self::FINDING, self::BRIEF],
        EventType::SHAPE_CHANGED => [self::FINDING],
        EventType::MESSAGES_QUIET => [self::FINDING],
        EventType::CASE_OPENED => [self::FINDING],
    ];

    public function __construct(private AuditLogger $audit) {}

    /** @return list<string> asked inside the company of the event */
    public function of(FabricEvent $event): array
    {
        $its = $this->rules()[$event->type];

        return $event->isFrom($its['from']) ? $its['follows'] : [];
    }

    /** @return list<string> the types of which this follows in the company in scope, whatever their severity */
    public function kindsWith(string $what): array
    {
        return array_keys(array_filter($this->rules(), static fn (array $its): bool => in_array($what, $its['follows'], true)));
    }

    /** @return array<string, array{follows: list<string>, from: string, usual: list<string>, chosen: ?FabricEventFollow}> of the company in scope */
    public function rules(): array
    {
        $chosen = FabricEventFollow::query()->get()->keyBy('type');
        $rules = [];

        foreach (EventType::all() as $type) {
            $its = $chosen->get($type);
            $rules[$type] = ['follows' => $its instanceof FabricEventFollow ? $its->follows : self::USUAL[$type] ?? [], 'from' => $its->from_severity ?? FabricEvent::INFO, 'usual' => self::USUAL[$type] ?? [], 'chosen' => $its];
        }

        return $rules;
    }

    /** @param  ?list<string>  $follows  null for the usual again */
    public function choose(int $company, string $type, ?array $follows, string $from, User $by): void
    {
        if (! EventType::isKnown($type) || ! in_array($from, FabricEvent::SEVERITIES, true) || array_diff($follows ?? [], self::ALL) !== []) {
            throw new InvalidArgumentException('That cannot follow.');
        }

        DB::transaction(function () use ($company, $type, $follows, $from, $by): void {
            $follows === null ? FabricEventFollow::query()->where('type', $type)->delete()
                : FabricEventFollow::query()->updateOrCreate(['legal_entity_id' => $company, 'type' => $type], ['follows' => array_values(array_intersect(self::ALL, $follows)), 'from_severity' => $from, 'set_by' => $by->id, 'set_at' => now()]);
            $this->audit->log('enterprise.hub.follows_chosen', null, context: ['legal_entity_id' => $company, 'type' => $type, 'follows' => $follows === null ? 'usual' : implode(',', $follows), 'from' => $from], actor: $by);
        });
    }
}
