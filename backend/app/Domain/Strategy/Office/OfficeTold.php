<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Office;

use App\Domain\Access\EntityClock;
use App\Domain\Strategy\Contracts\Found;
use App\Domain\Strategy\Contracts\IsFoundBySearch;
use App\Domain\Strategy\Contracts\TellsTheTower;
use App\Domain\Strategy\Contracts\TowerAsk;
use App\Domain\Strategy\Contracts\TowerCard;
use App\Domain\Strategy\Said;
use App\Models\LegalEntity;
use App\Models\StrategyBrief;
use App\Models\User;

/** What the executive office adds to the tower and the search: how the business did, how fresh the books are, and its briefs. */
final readonly class OfficeTold implements IsFoundBySearch, TellsTheTower
{
    /** The books are read every few minutes. A day without them is worth a look. */
    private const FRESH_FOR_HOURS = 24;

    private const SEARCHED = 400;

    public function __construct(private BriefReader $briefs, private EntityClock $clock) {}

    public function cards(TowerAsk $ask): array
    {
        $company = (int) $ask->who->company->id;
        $last = StrategyBrief::query()->where('legal_entity_id', $company)->where('kind', BriefKinds::DAILY)->orderByDesc('days_to')->orderByDesc('edition')->first();

        $read = $last === null ? null : $this->briefs->read($last, $ask->reader);

        return [$this->ofTheBrief($ask, $read), ...$read === null ? [] : [...self::ofTheFigures($read), ...self::ofTheSources($read->brief)]];
    }

    public function find(LegalEntity $company, User $reader, string $words, int $limit): array
    {
        $words = mb_strtolower(trim($words));

        if ($words === '') {
            return [];
        }

        return StrategyBrief::query()->where('legal_entity_id', $company->id)->orderByDesc('days_to')->orderByDesc('id')->limit(self::SEARCHED)->get()
            ->unique(static fn (StrategyBrief $one): string => $one->kind.$one->slot)
            ->filter(static function (StrategyBrief $one) use ($words): bool {
                $title = self::titleOf($one);

                return array_all(preg_split('/\s+/u', $words) ?: [], static fn (string $word): bool => str_contains(mb_strtolower($title->in('en').' '.$title->in('ar').' '.$one->slot), $word));
            })->take($limit)
            ->map(static fn (StrategyBrief $one): Found => new Found('brief', (int) $one->id, self::titleOf($one)->in(app()->getLocale()), OfficePages::brief($one)))->values()->all();
    }

    public static function titleOf(StrategyBrief $brief): Said
    {
        return Said::of('strategy_office.titled', ['kind' => BriefKinds::named($brief->kind), 'days' => BriefTelling::daysOf($brief)]);
    }

    private function ofTheBrief(TowerAsk $ask, ?BriefRead $read): TowerCard
    {
        $last = $read?->brief;
        $title = Said::of('strategy_office.tower.brief');
        $link = OfficePages::of(OfficePages::TODAY, (int) $ask->who->company->id);

        if ($last === null) {
            return new TowerCard('office.brief', $title, TowerCard::UNKNOWN, Said::of('strategy_office.tower.no_brief'), link: $link);
        }

        $isOld = $last->days_to->toDateString() < $this->clock->today($ask->who->company)->subDays(2)->toDateString();

        return new TowerCard(
            'office.brief', $title, $isOld ? TowerCard::WATCH : TowerCard::PLAIN,
            $isOld ? Said::of('strategy_office.tower.old_brief', ['days' => BriefTelling::daysOf($last)]) : $read->inOneSentence(),
            asOf: $last->days_to->toDateString(), link: $link,
        );
    }

    /** @return list<TowerCard> as the last brief told them: nothing is worked out while somebody waits */
    private static function ofTheFigures(BriefRead $read): array
    {
        $its = array_values(array_filter($read->facts(), static fn (array $fact): bool => $fact['section'] === FiguresOfTheDays::SECTION));

        return array_map(static fn (array $fact, int $at): TowerCard => new TowerCard(
            'office.figure_'.($at + 1), Said::of('strategy_office.tower.figure'), $fact['figure'] === null ? TowerCard::UNKNOWN : TowerCard::PLAIN, $fact['said'],
            asOf: $fact['on'], link: $fact['link'],
        ), $its, array_keys($its));
    }

    /** @return list<TowerCard> */
    private static function ofTheSources(StrategyBrief $last): array
    {
        $sources = $last->coverage['sources'];

        if ($sources === []) {
            return [];
        }

        $read = array_filter(array_column($sources, 'last_read'));
        $isWhole = count($read) === count($sources);
        $oldest = $read === [] ? null : min($read);
        $isFresh = $isWhole && now()->diffInHours($last->made_at, true) < self::FRESH_FOR_HOURS * 2 && $last->made_at->diffInHours($oldest, true) < self::FRESH_FOR_HOURS;

        return [new TowerCard(
            'office.sources', Said::of('strategy_office.tower.sources'),
            match (true) {
                ! $isWhole => TowerCard::UNKNOWN,
                $isFresh => TowerCard::GOOD,
                default => TowerCard::WATCH,
            },
            Said::of('strategy_office.tower.'.($isWhole ? ($isFresh ? 'sources_fresh' : 'sources_old') : 'sources_missing')), asOf: $oldest,
        )];
    }
}
