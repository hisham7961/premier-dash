<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Office;

use App\Domain\Access\EntityClock;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Strategy\Contracts\Severity;
use App\Domain\Strategy\Contracts\TakesATurn;
use App\Domain\Strategy\Contracts\Turn;
use App\Domain\Strategy\Contracts\TurnTold;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Said;
use App\Models\LegalEntity;
use App\Models\StrategyBrief;
use App\Models\StrategyBriefSetting;
use Carbon\CarbonImmutable;
use Throwable;

/**
 * Looks every hour whether any part has something grave to tell of yesterday or today, makes a brief of each and
 * tells whoever may read of it. What nobody answers goes on to somebody else.
 */
final readonly class TellsWhatIsGrave implements TakesATurn
{
    public const NAME = 'strategy.office.events';

    /** The same thing, no graver than before, is no news within these days. One that was over and came back is another one. */
    private const QUIET_DAYS = 14;

    /** Telling is done again for this long, and reaches only who was not told: a worker may have died in between. */
    private const TOLD_AGAIN_HOURS = 48;

    private const ASKED_AFTER_DAYS = 7;

    public function __construct(private BriefMaker $maker, private BriefTelling $telling, private CompanyKnowledge $knowledge, private EntityClock $clock) {}

    public function name(): string
    {
        return self::NAME;
    }

    public function queue(): string
    {
        return 'strategy';
    }

    public function dueSlot(LegalEntity $company, CarbonImmutable $now): string
    {
        return $now->utc()->format('Y-m-d\TH');
    }

    public function take(Turn $turn): TurnTold
    {
        $company = $turn->company;
        $now = CarbonImmutable::now();
        $today = $this->clock->today($company);
        $days = DateRange::of($today->subDay()->toDateString(), $today->toDateString());
        $who = $this->knowledge->of($company);
        $counts = ['asked' => 0, 'found' => 0, 'failed' => 0, 'silent' => 0, 'not_told' => 0];

        $from = StrategyBriefSetting::query()->where('legal_entity_id', $company->id)->where('tells_from', Severity::HIGH)->exists() ? Severity::HIGH : Severity::CRITICAL;
        [$sections, $quiet] = $this->maker->heard($who, $days, graveOnly: true);
        $counts = [...$counts, 'asked' => $quiet['asked'], 'failed' => count($quiet['failed']), 'silent' => count($quiet['silent'])];

        $isWhole = true;

        foreach ($sections as $section) {
            foreach ($section['facts'] as $fact) {
                if (! $turn->hasTimeLeft()) {
                    $isWhole = false;

                    break 2;
                }

                if (BriefMaker::rank($fact['severity']) > BriefMaker::rank($from) || $this->isKnown($company, $fact['about'], $fact['severity'], $now)) {
                    continue;
                }

                $this->maker->makeOfAnEvent($who, $days, [...$section, 'facts' => [$fact], 'more' => []], $fact['severity'], $fact['about'].':'.$today->toDateString().':'.substr($fact['severity'], 0, 1));
                $counts['found']++;
            }
        }

        foreach (StrategyBrief::query()->whateverItNeeds()->with('legalEntity')->where('legal_entity_id', $company->id)->where('kind', BriefKinds::EVENT)
            ->where('made_at', '>=', $now->subDays(self::ASKED_AFTER_DAYS)->utc())->orderBy('id')->get() as $brief) {
            if (! $turn->hasTimeLeft()) {
                $isWhole = false;

                break;
            }

            try {
                if ($brief->made_at->greaterThanOrEqualTo($now->subHours(self::TOLD_AGAIN_HOURS))) {
                    $this->telling->event($brief);
                }

                $this->telling->unanswered($brief, $now);
            } catch (Throwable $e) {
                report($e);
                $counts['not_told']++;
            }
        }

        $failed = $counts['failed'] + $counts['not_told'];

        return new TurnTold(
            match (true) {
                $failed > 0 || ! $isWhole => TurnTold::PARTLY,
                $counts['found'] > 0 => TurnTold::DONE,
                default => TurnTold::NOTHING,
            },
            couldNot: [
                ...($failed === 0 ? [] : [Said::of('strategy_office.could_not', ['count' => (string) $failed])]), ...($isWhole ? [] : [Said::of('strategy_cso.turn.left')]),
            ],
            counts: $counts,
        );
    }

    private function isKnown(LegalEntity $company, string $about, string $severity, CarbonImmutable $now): bool
    {
        $before = StrategyBrief::query()->whateverItNeeds()->where('legal_entity_id', $company->id)->where('kind', BriefKinds::EVENT)
            ->where('slot', 'like', $about.':%')->where('made_at', '>=', $now->subDays(self::QUIET_DAYS)->utc())->pluck('severity');

        return $before->contains(static fn (string $one): bool => BriefMaker::rank($one) <= BriefMaker::rank($severity));
    }
}
