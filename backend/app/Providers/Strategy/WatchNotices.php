<?php

declare(strict_types=1);

namespace App\Providers\Strategy;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Notifications\Candidate;
use App\Domain\Notifications\DetectionWindow;
use App\Domain\Notifications\NotificationTypes;
use App\Domain\Strategy\Center\Turns;
use App\Domain\Strategy\Watching\ChangeInASentence;
use App\Domain\Strategy\Watching\LookInTheCenter;
use App\Models\LegalEntity;
use App\Models\StrategyWatchChange;
use App\Models\StrategyWatchItem;
use App\Models\StrategyWatchlist;
use Illuminate\Support\Collection;

/** A change on something a company follows, as a notice: one for each look, from the weight on that the list asks for. */
final readonly class WatchNotices
{
    /** What is older than this is read on the page and no longer told. */
    private const DAYS = 3;

    private const SEVERITY = [StrategyWatchChange::MINOR => 'info', StrategyWatchChange::NOTABLE => 'info', StrategyWatchChange::MAJOR => 'warning'];

    public function __construct(private Turns $turns, private LegalEntityContext $entities) {}

    /** @return iterable<Candidate> */
    public function candidates(DetectionWindow $window): iterable
    {
        foreach ($this->turns->companies() as $company) {
            yield from $this->entities->runOnly((int) $company->id, fn (): array => $this->of($company, $window));
        }
    }

    /** @return list<Candidate> */
    private function of(LegalEntity $company, DetectionWindow $window): array
    {
        return StrategyWatchChange::query()->whateverItNeeds()->where('legal_entity_id', $company->id)->where('observed_at', '>=', $window->now->subDays(self::DAYS))
            ->with(['item' => static fn ($its) => $its->whateverItNeeds()->with(['watchlist' => static fn ($list) => $list->whateverItNeeds()])])->orderBy('id')->get()
            ->filter(static fn (StrategyWatchChange $one): bool => self::isAskedFor($one))
            ->groupBy(static fn (StrategyWatchChange $one): string => $one->strategy_watch_item_id.' '.$one->observed_at->toIso8601String())
            ->map(fn (Collection $changes): Candidate => $this->notice($company, $changes))->values()->all();
    }

    private static function isAskedFor(StrategyWatchChange $one): bool
    {
        $list = $one->item->watchlist;

        return $list->tells_from !== 'none' && $list->state === StrategyWatchlist::WATCHED && $one->item->state === StrategyWatchItem::WATCHED
            && array_search($one->weight, StrategyWatchChange::WEIGHTS, true) >= array_search($list->tells_from, StrategyWatchChange::WEIGHTS, true);
    }

    /** @param  Collection<int, StrategyWatchChange>  $changes  of one look at one thing */
    private function notice(LegalEntity $company, Collection $changes): Candidate
    {
        /** @var StrategyWatchChange $heaviest */
        $heaviest = $changes->sortByDesc(static fn (StrategyWatchChange $one): int => (int) array_search($one->weight, StrategyWatchChange::WEIGHTS, true))->first();
        $item = $heaviest->item;
        $title = static fn (string $language): string => (string) __('strategy_look.notice.title', ['name' => $item->name], $language);
        $body = static fn (string $language): string => ChangeInASentence::of($heaviest)->in($language)
            .($changes->count() === 1 ? '' : ' '.__('strategy_look.notice.and_more', ['count' => $changes->count() - 1], $language));

        return new Candidate(
            type: NotificationTypes::STRATEGY_WATCH_CHANGE, companyId: null, dedupeKey: 'strategy_watch:'.$changes->min('id'), severity: self::SEVERITY[$heaviest->weight],
            title: $title('en'), titleAr: $title('ar'), body: $body('en'), bodyAr: $body('ar'),
            data: ['change_id' => (int) $heaviest->id, 'item_id' => (int) $item->id, 'kind' => $heaviest->kind], deepLink: LookInTheCenter::WATCHED.'/'.$item->id,
            occurredAt: $heaviest->observed_at, legalEntityId: (int) $company->id, alsoRequires: $heaviest->needs ?? [], firstTo: array_values(array_filter([$item->owner_id ?? $item->watchlist->owner_id])),
        );
    }
}
