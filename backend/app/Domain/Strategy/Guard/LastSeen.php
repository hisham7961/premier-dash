<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Guard;

use App\Domain\Access\EntityClock;
use App\Domain\Strategy\Said;
use App\Domain\Support\ReadOnce;
use App\Models\LegalEntity;
use App\Models\StrategyGuardian;
use App\Models\StrategyGuardRun;
use App\Models\StrategyIncident;
use Carbon\CarbonImmutable;

/**
 * The sentence of a matter as it can be said today. One that its guardian did not see in its last look, because a
 * source was not read, the question is not asked any more or the guardian is off, is told as what was last known.
 */
final readonly class LastSeen
{
    /** @param  array<string, array{since: CarbonImmutable|null, causes: list<string>}>  $looks  by the guardian that is on: when its last whole look began, and what it asks about */
    private function __construct(private array $looks, private string $zone) {}

    public static function in(int $company): self
    {
        $questions = app(Questions::class);
        $runs = StrategyGuardRun::query()->whateverItNeeds()->where('legal_entity_id', $company)->whereIn('state', [StrategyGuardRun::DONE, StrategyGuardRun::HELD])
            ->orderBy('guardian_id')->orderByDesc('id')->distinct('guardian_id')->get(['guardian_id', 'id', 'started_at', 'legal_entity_id'])->pluck('started_at', 'guardian_id');
        $looks = [];

        foreach (StrategyGuardian::query()->where('legal_entity_id', $company)->where('is_on', true)->get() as $one) {
            $looks[$one->guardian] = ['since' => $runs[$one->id] ?? null, 'causes' => (new Watching($one, $questions))->causes()];
        }

        return new self($looks, app(EntityClock::class)->zoneOf(LegalEntity::query()->findOrFail($company))['zone']);
    }

    /** For whoever reads: what is there now, asked once for a page. */
    public static function forReaders(int $company): self
    {
        return ReadOnce::of('the last looks of company '.$company, static fn (): self => self::in($company));
    }

    /** @return array{en: string, ar: string} */
    public function said(StrategyIncident $incident): array
    {
        $teller = InPart::teller($incident);

        return $teller === null ? $this->asOf($incident, $incident->guardian, $incident->last_seen_at, $incident->told)
            : $this->partSaid($incident, $teller);
    }

    /** @return array{en: string, ar: string} */
    public function partSaid(StrategyIncident $incident, string $guardian): array
    {
        $part = $incident->parts[$guardian];

        return $this->asOf($incident, $guardian, CarbonImmutable::parse($part['at']), $part['told']);
    }

    public function isSeen(StrategyIncident $incident): bool
    {
        $teller = InPart::teller($incident);

        return $this->isOfNow($incident->cause, $teller ?? $incident->guardian, $teller === null ? $incident->last_seen_at : CarbonImmutable::parse($incident->parts[$teller]['at']));
    }

    /**
     * @param  array{en: string, ar: string}  $told
     * @return array{en: string, ar: string}
     */
    private function asOf(StrategyIncident $incident, string $guardian, CarbonImmutable $at, array $told): array
    {
        if (! in_array($incident->state, [...StrategyIncident::LIVE, ...StrategyIncident::PUT_OFF], true) || $this->isOfNow($incident->cause, $guardian, $at)) {
            return $told;
        }

        $said = Said::of('strategy_guard.last_known', ['day' => $at->setTimezone($this->zone)->toDateString(), 'said' => $told]);

        return ['en' => $said->in('en'), 'ar' => $said->in('ar')];
    }

    private function isOfNow(string $cause, string $guardian, CarbonImmutable $at): bool
    {
        $look = $this->looks[$guardian] ?? null;

        return $look !== null && in_array($cause, $look['causes'], true) && ($look['since'] === null || $look['since']->startOfSecond()->lessThanOrEqualTo($at));
    }
}
