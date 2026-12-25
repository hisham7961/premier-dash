<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Officer;

use App\Domain\Access\EntityClock;
use App\Models\LegalEntity;
use App\Models\StrategyCompany;
use App\Models\StrategyOfficerRun;
use App\Models\StrategyOfficerStep;
use Carbon\CarbonImmutable;

/** Whether the adviser of a company works now, and by what terms. The page and the assistant both tell it from here. */
final readonly class HowItStands
{
    public const STOPPED = 'stopped';

    public const PAUSED = 'paused';

    public const MANDATE_ENDED = 'mandate_ended';

    public const NEVER_WORKED = 'never_worked';

    public const AT_WORK = 'at_work';

    public const RESTS = 'rests_until_due';

    /** @param  Terms|null  $terms  what it goes by, or null where nothing lets it do anything now */
    private function __construct(public string $state, public ?StrategyCompany $row, public MandateToday $mandate, public ?Terms $terms, public ?string $pausedUntil) {}

    public static function of(int $id, Mandates $mandates, EntityClock $clock): self
    {
        $row = StrategyCompany::query()->where('legal_entity_id', $id)->with('pausedBy')->first();
        $mandate = $mandates->of($id);
        $state = match (true) {
            $row?->is_stopped === true => self::STOPPED,
            $row?->rests() === true => self::PAUSED,
            $mandate->hasEnded => self::MANDATE_ENDED,
            StrategyOfficerRun::query()->where('legal_entity_id', $id)->doesntExist() => self::NEVER_WORKED,
            StrategyOfficerStep::query()->where('legal_entity_id', $id)->where('state', StrategyOfficerStep::AT_WORK)->exists() => self::AT_WORK,
            default => self::RESTS,
        };

        return new self(
            // Stopped, it has no mandate at all: nothing of the usual one is said to be done.
            $state, $row, $mandate, $state === self::STOPPED || $mandate->hasEnded ? null : $mandate->terms,
            $state === self::PAUSED && $row->paused_until !== null ? self::lastDay(LegalEntity::query()->findOrFail($id), $row->paused_until, $clock) : null,
        );
    }

    /** Whether a yes or a no to a piece of work is taken up now. While it rests, what waits is answered afterwards. */
    public function takesAnswers(): bool
    {
        return ! in_array($this->state, [self::STOPPED, self::PAUSED, self::MANDATE_ENDED], true);
    }

    /** A pause ends with the beginning of a day, so its last day is the one before. */
    private static function lastDay(LegalEntity $company, CarbonImmutable $ends, EntityClock $clock): string
    {
        return $ends->setTimezone($clock->zoneOf($company)['zone'])->subDay()->toDateString();
    }
}
