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
    /** The same thing, no graver than before, is no news within these days. */
    private const QUIET_DAYS = 14;

    /** Telling is done again for this long, and reaches only who was not told: a worker may have died in between. */
    private const TOLD_AGAIN_HOURS = 48;

    private const ASKED_AFTER_DAYS = 7;

    public function __construct(private BriefMaker $maker, private BriefTelling $telling, private CompanyKnowledge $knowledge, private EntityClock $clock) {}

    public function name(): string
    {
        return 'strategy.office.events';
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
        $counts = ['found' => 0, 'failed' => 0];

        $from = StrategyBriefSetting::query()->where('legal_entity_id', $company->id)->where('tells_from', Severity::HIGH)->exists() ? Severity::HIGH : Severity::CRITICAL;
        [$sections, $quiet] = $this->maker->heard($who, $days);
        $counts['failed'] = count($quiet['failed']);

        foreach ($sections as $section) {
            foreach ($section['facts'] as $fact) {
                if (BriefMaker::rank($fact['severity']) > BriefMaker::rank($from) || $this->isKnown($company, $about = self::about($section, $fact), $fact['severity'], $now)) {
                    continue;
                }

                $this->maker->makeOfAnEvent($who, $days, [...$section, 'facts' => [$fact]], $fact['severity'], $about.':'.$today->toDateString().':'.substr($fact['severity'], 0, 1));
                $counts['found']++;
            }
        }

        foreach (StrategyBrief::query()->whateverItNeeds()->where('legal_entity_id', $company->id)->where('kind', BriefKinds::EVENT)
            ->where('made_at', '>=', $now->subDays(self::ASKED_AFTER_DAYS)->utc())->orderBy('id')->get() as $brief) {
            try {
                if ($brief->made_at->greaterThanOrEqualTo($now->subHours(self::TOLD_AGAIN_HOURS))) {
                    $this->telling->event($company, $brief);
                }

                $this->telling->unanswered($company, $brief, $now);
            } catch (Throwable $e) {
                report($e);
                $counts['failed']++;
            }
        }

        return new TurnTold(
            match (true) {
                $counts['failed'] > 0 => TurnTold::PARTLY,
                $counts['found'] > 0 => TurnTold::DONE,
                default => TurnTold::NOTHING,
            },
            couldNot: $counts['failed'] === 0 ? [] : [Said::of('strategy_office.could_not', ['count' => (string) $counts['failed']])],
            counts: $counts,
        );
    }

    private function isKnown(LegalEntity $company, string $about, string $severity, CarbonImmutable $now): bool
    {
        $before = StrategyBrief::query()->whateverItNeeds()->where('legal_entity_id', $company->id)->where('kind', BriefKinds::EVENT)
            ->where('slot', 'like', $about.':%')->where('made_at', '>=', $now->subDays(self::QUIET_DAYS)->utc())->pluck('severity');

        return $before->contains(static fn (string $one): bool => BriefMaker::rank($one) <= BriefMaker::rank($severity));
    }

    /**
     * What a fact is about, without how it stands today: a figure in the sentence moves and the thing is the same.
     *
     * @param  array<string, mixed>  $section
     * @param  array<string, mixed>  $fact
     */
    private static function about(array $section, array $fact): string
    {
        $isOneRecord = preg_match('#/\d+(\?|$)#', (string) $fact['link']) === 1;
        $shape = $isOneRecord ? null : preg_replace('/\p{Nd}[\p{Nd}.,:%\/-]*/u', '#', json_encode($fact['said'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        return substr(hash('sha256', json_encode([$section['section'], $fact['link'], $shape], JSON_THROW_ON_ERROR)), 0, 40);
    }
}
