<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Office;

use App\Domain\Access\EntityClock;
use App\Domain\Intelligence\FactSource;
use App\Domain\Intelligence\Insights\Watch\SourcesStand;
use App\Domain\Intelligence\Insights\Watch\SourceStanding;
use App\Domain\Strategy\Contracts\Found;
use App\Domain\Strategy\Contracts\IsFoundBySearch;
use App\Domain\Strategy\Contracts\TellsTheTower;
use App\Domain\Strategy\Contracts\TowerAsk;
use App\Domain\Strategy\Contracts\TowerCard;
use App\Domain\Strategy\Ports\BooksOfACompany;
use App\Domain\Strategy\Said;
use App\Domain\Support\PeriodName;
use App\Domain\Support\ReadOnce;
use App\Models\LegalEntity;
use App\Models\StrategyBrief;
use App\Models\User;

/** What the executive office adds to the tower and the search: how the business did, how fresh the books are, and its briefs. */
final readonly class OfficeTold implements IsFoundBySearch, TellsTheTower
{
    /** What a list of briefs tells of each. What they hold is not read for it. */
    public const OF_A_LIST = ['id', 'legal_entity_id', 'kind', 'slot', 'edition', 'days_from', 'days_to', 'severity', 'because', 'made_at', 'needs'];

    /** How a source that is not read as it should be is told: the worst of them speaks for all. */
    private const NOT_READ = [
        SourceStanding::NEVER => [TowerCard::UNKNOWN, 'sources_missing'], SourceStanding::FAILED => [TowerCard::WATCH, 'sources_failed'],
        SourceStanding::STALE => [TowerCard::WATCH, 'sources_old'], SourceStanding::ARRIVING => [TowerCard::WATCH, 'sources_arriving'],
    ];

    public function __construct(private BriefReader $briefs, private EntityClock $clock, private LastLook $look, private BooksOfACompany $books, private SourcesStand $sources) {}

    public function cards(TowerAsk $ask): array
    {
        $company = (int) $ask->who->company->id;
        $last = StrategyBrief::query()->where('legal_entity_id', $company)->where('kind', BriefKinds::DAILY)->orderByDesc('days_to')->orderByDesc('edition')->first();

        $read = $last === null ? null : $this->briefs->read($last, $ask->reader);

        return [$this->ofTheBrief($ask, $read), $this->ofWhatIsCritical($ask), ...$read === null ? [] : self::ofTheFigures($read), ...$this->ofTheSources($ask)];
    }

    public function find(LegalEntity $company, User $reader, string $words, int $limit): array
    {
        $words = mb_strtolower(trim($words));

        if ($words === '') {
            return [];
        }

        $each = preg_split('/\s+/u', $words) ?: [];

        // A year of briefs is a thousand titles, and none of them holds anything but its kind and its days.
        return StrategyBrief::query()->where('legal_entity_id', $company->id)->orderByDesc('days_to')->orderByDesc('id')->toBase()->get(['id', 'legal_entity_id', 'kind', 'slot', 'days_from', 'days_to'])
            ->unique(static fn (object $one): string => $one->kind.$one->slot)
            ->filter(static fn (object $one): bool => array_all($each, static fn (string $word): bool => str_contains(self::sayable($one), $word)))->take($limit)
            ->map(static fn (object $one): StrategyBrief => StrategyBrief::query()->hydrate([$one])->sole())
            ->map(static fn (StrategyBrief $one): Found => new Found('brief', (int) $one->id, self::titleOf($one)->in(app()->getLocale()), OfficePages::brief($one)))->values()->all();
    }

    /** Its title in both languages, as {@see self::titleOf()} has it, and its slot. The sentence and each day are put into words once and not for each brief. */
    private static function sayable(object $brief): string
    {
        $isOneDay = $brief->days_from === $brief->days_to;
        $sentence = ReadOnce::of('the title of a brief of '.$brief->kind.' '.(int) $isOneDay, static function () use ($brief, $isOneDay): string {
            $day = static fn (string $which): array => ['en' => "[{$which} en]", 'ar' => "[{$which} ar]"];
            $title = Said::of('strategy_office.titled', ['kind' => BriefKinds::named($brief->kind), 'days' => $isOneDay
                ? Said::of('strategy_office.one_day', ['day' => $day('from')]) : Said::of('strategy_office.some_days', ['from' => $day('from'), 'to' => $day('to')])]);

            return mb_strtolower($title->in('en').' '.$title->in('ar'));
        });
        $named = static fn (string $on): array => ReadOnce::of('the names of '.$on, static fn (): array => [mb_strtolower(PeriodName::day($on, 'en')), mb_strtolower(PeriodName::day($on, 'ar'))]);
        [$from, $to] = [$named($brief->days_from), $named($brief->days_to)];

        return strtr($sentence, ['[from en]' => $from[0], '[from ar]' => $from[1], '[to en]' => $to[0], '[to ar]' => $to[1]]).' '.mb_strtolower($brief->slot);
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

        $said = $read->inOneSentence();

        return new TowerCard(
            'office.brief', $title, match (true) {
                $isOld, $read->isBroken() => TowerCard::WATCH,
                $said->key === 'strategy_office.came_to.not_known' => TowerCard::UNKNOWN,
                default => TowerCard::PLAIN,
            },
            $isOld ? Said::of('strategy_office.tower.old_brief', ['days' => BriefTelling::daysOf($last)]) : $said,
            asOf: $last->days_to->toDateString(), link: $link,
        );
    }

    /** @return list<TowerCard> as the last brief told them: nothing is worked out while somebody waits */
    private static function ofTheFigures(BriefRead $read): array
    {
        $its = array_values(array_filter($read->facts(), static fn (array $fact): bool => $fact['section'] === FiguresOfTheDays::SECTION));

        // Named after the figure, so that beside another company each stands in the line of the same one.
        return array_map(static fn (array $fact, int $at): TowerCard => new TowerCard(
            'office.figure_'.($fact['figure']['id'] ?? 'unknown').'_'.count(array_filter(array_slice($its, 0, $at), static fn (array $one): bool => ($one['figure']['id'] ?? null) === ($fact['figure']['id'] ?? null))),
            ($fact['said']->with['name'] ?? null) instanceof Said ? $fact['said']->with['name'] : Said::of('strategy_office.tower.figure'),
            $fact['is_unknown'] ? TowerCard::UNKNOWN : TowerCard::PLAIN, $fact['said'], asOf: $fact['on'], link: $fact['link'],
        ), $its, array_keys($its));
    }

    /** Whether anything critical is open, and where none is, whether that is known. */
    private function ofWhatIsCritical(TowerAsk $ask): TowerCard
    {
        $company = $ask->who->company;
        $events = LastLook::events((int) $company->id)->get(['id']);
        $free = $events->isEmpty() ? 0 : LastLook::free((int) $company->id);
        $look = $this->look->of((int) $company->id, $events->isNotEmpty());

        return new TowerCard(
            'office.critical', Said::of('strategy_office.tower.critical'), match (true) {
                $free > 0 => TowerCard::ACT,
                in_array($look['state'], LastLook::NOT_KNOWN, true) => TowerCard::UNKNOWN,
                $look['state'] === LastLook::WHOLE && $events->isEmpty() => TowerCard::GOOD,
                default => TowerCard::PLAIN,
            },
            $free > 0 ? Said::of('strategy_office.tower.critical_open', ['count' => (string) $free]) : $look['said'],
            count: $free > 0 ? $free : null, asOf: $look['at'], link: OfficePages::of(OfficePages::TODAY, (int) $company->id),
        );
    }

    /** @return list<TowerCard> how they are read at this moment, and not how they were when the last brief was written */
    private function ofTheSources(TowerAsk $ask): array
    {
        $books = $this->books->of($ask->who->company);

        if ($books->keptHere || $books->whyNotRead !== null) {
            return [];
        }

        $sources = $this->sources->of([FactSource::INVOICES, FactSource::RESULT_LINES], $books->companyIds());
        $states = array_map(static fn (SourceStanding $one): string => $one->state, $sources);
        $worst = array_key_first(array_intersect_key(self::NOT_READ, array_flip($states)));
        [$state, $said] = $worst === null ? [TowerCard::GOOD, 'sources_fresh'] : self::NOT_READ[$worst];
        $read = array_filter(array_map(static fn (SourceStanding $one): ?string => $one->lastRead?->utc()->toIso8601String(), $sources));

        return $sources === [] ? [] : [new TowerCard('office.sources', Said::of('strategy_office.tower.sources'), $state, Said::of('strategy_office.tower.'.$said), asOf: $read === [] ? null : min($read))];
    }
}
