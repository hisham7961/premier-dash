<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Skills\Ways;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\EntityClock;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Strategy\Center\StrategySwitch;
use App\Domain\Strategy\Contracts\BriefAsk;
use App\Domain\Strategy\Contracts\BriefFact;
use App\Domain\Strategy\Contracts\SpeaksInABrief;
use App\Domain\Strategy\Contracts\TellsTheTower;
use App\Domain\Strategy\Contracts\TowerAsk;
use App\Domain\Strategy\Contracts\TowerCard;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Said;
use App\Domain\Workforce\Skills\HowFarRead;
use App\Domain\Workforce\Skills\Part;
use App\Domain\Workforce\Skills\Parts;
use App\Domain\Workforce\Skills\Reading;
use App\Domain\Workforce\Skills\SkillCall;
use App\Domain\Workforce\Skills\SkillResult;
use App\Models\User;

/**
 * What one part of the strategic center has to say about a company: how it stands now, as its card on the tower says it,
 * and what happened in some days, as it is told in a brief. The part itself decides what is worth telling.
 */
final readonly class HearsTheCenter implements Way
{
    /** @param  string|null  $matter  only the facts about this sort of thing, by the beginning of their matter */
    public function __construct(private string $section, private ?string $matter = null, private string $usual = 'last_30_days') {}

    public function takes(): array
    {
        return Fields::days();
    }

    public function requires(): array
    {
        return [];
    }

    public function gives(): array
    {
        return ['figures' => null, 'tables' => []];
    }

    public function named(): string
    {
        return 'center '.$this->section.' '.$this->matter;
    }

    public function take(SkillCall $call, Reading $reading): int
    {
        $reach = app(HowFarRead::class);

        return app(Parts::class)->eachCompany($call, $reading, function (Part $part) use ($call, $reading, $reach): void {
            if (! app(StrategySwitch::class)->isOnFor($part->company)) {
                $reading->without(SkillResult::REFUSED, 'strategy_is_off');

                return;
            }

            $user = $call->for->user;
            $who = app(CompanyKnowledge::class)->of($part->company);
            $today = app(EntityClock::class)->today($part->company);
            $days = isset($call->input['from'], $call->input['to']) ? DateRange::of($call->input['from'], $call->input['to']) : DateRange::preset($call->input['range'] ?? $this->usual, $today);

            foreach (app()->tagged(TellsTheTower::class) as $one) {
                foreach ($one->cards(new TowerAsk($who, $user, $days)) as $card) {
                    if (str_starts_with($card->key, $this->section.'.')) {
                        $this->card($card, $reading, $reach, $part, $today->toDateString());
                    }
                }
            }

            foreach (app()->tagged(SpeaksInABrief::class) as $one) {
                $told = $one->part(new BriefAsk($who, $days, $user));

                foreach ($told?->section === $this->section ? $told->facts : [] as $fact) {
                    if ($this->matter === null || str_starts_with((string) $fact->matter, $this->matter)) {
                        $this->fact($fact, $reading, $part, $user, $days);
                    }
                }
            }
        });
    }

    private function card(TowerCard $card, Reading $reading, HowFarRead $reach, Part $part, string $today): void
    {
        $key = str_replace('.', '_', $card->key);

        if ($card->count !== null || $card->state === TowerCard::UNKNOWN) {
            $reading->metric($key, self::both($card->title), $card->count === null ? ['state' => 'unavailable', 'value' => null, 'reason' => 'nobody_looked_yet'] : $card->count, $part, 'strategy', substr($card->asOf ?? $today, 0, 10), unit: 'count');
        }

        if ($card->figure !== null) {
            $far = $reach->ofFigure($part, $card->figure->id, $card->figure->days);
            $isUnread = $far->isNothing && $card->figure->metric->isAvailable();
            $card->figure->metric->isAvailable() && $reading->reachedOnly($far);
            $reading->metric($key.'_figure', self::both($card->title), $isUnread ? ['state' => 'unavailable', 'value' => null, 'reason' => $far->why] : json_decode((string) json_encode($card->figure->metric), true), $part, 'strategy', $far->until);
            $reading->restsOn($card->figure->needs);
        }

        // Where nobody looked yet the card says so, and that is no result.
        $tell = $card->state === TowerCard::UNKNOWN ? $reading->aside(...) : $reading->finding(...);
        $tell('stands.'.$key, self::both($card->said), $card->state === TowerCard::ACT ? 'urgent' : ($card->state === TowerCard::WATCH ? 'notable' : 'informational'), $part);
    }

    private function fact(BriefFact $fact, Reading $reading, Part $part, User $user, DateRange $days): void
    {
        foreach ($fact->needs as $right) {
            if (! CompanyAuthority::holdsForEntity($user, $right, (int) $part->company->id)) {
                $reading->unknown('held_back');

                return;
            }
        }

        $reading->restsOn($fact->needs);
        $reading->finding('told', self::both($fact->said), match ($fact->severity) {
            'critical', 'high' => 'urgent', 'medium' => 'notable', default => 'informational'
        }, $part, $fact->needs);

        if ($fact->link !== null) {
            $reading->source('strategy_'.$this->section, $fact->matter ?? $fact->link, null, $fact->on ?? $days->endDate());
        }
    }

    /** @return array{en: string, ar: string} */
    private static function both(Said $said): array
    {
        return ['en' => $said->in('en'), 'ar' => $said->in('ar')];
    }
}
