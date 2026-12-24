<?php

declare(strict_types=1);

namespace Tests\Support\StrategyRecords;

use App\Domain\Strategy\Confidence;
use App\Domain\Strategy\Said;
use App\Models\LegalEntity;
use App\Models\StrategyFind;
use App\Models\StrategyResearchExclusion;
use App\Models\StrategyResearchRun;
use App\Models\StrategyResearchStep;
use App\Models\StrategySearch;
use App\Models\StrategyWatchChange;
use App\Models\StrategyWatchItem;
use App\Models\StrategyWatchlist;
use App\Models\User;

/** What was looked for, found and followed for a company. */
final class Look implements OneOfEach
{
    public function models(): array
    {
        return [
            'a run of research' => StrategyResearchRun::class,
            'a search that left' => StrategySearch::class,
            'a step of a run' => StrategyResearchStep::class,
            'something that was found' => StrategyFind::class,
            'something left out of research' => StrategyResearchExclusion::class,
            'a watchlist' => StrategyWatchlist::class,
            'something that is followed' => StrategyWatchItem::class,
            'a change that was seen' => StrategyWatchChange::class,
        ];
    }

    public function makeFor(LegalEntity $company, User $by): void
    {
        $its = ['legal_entity_id' => $company->id];
        $some = static fn (): string => hash('sha256', random_bytes(16));
        $run = StrategyResearchRun::query()->create([...$its, 'kind' => 'competitor', 'aim' => ['kind' => 'competitor'], 'aim_digest' => $some(), 'asked_on' => '2027-06-01', 'state' => StrategyResearchRun::WAITING, 'is_exploratory' => false, 'limits' => [], 'gaps' => [], 'asked_by' => $by->id]);
        $search = $run->searches()->create([...$its, 'words' => 'lamps', 'origin' => [['text' => 'lamps', 'from' => 'typed', 'key' => null]], 'kind' => 'pages', 'language' => 'en', 'state' => StrategySearch::WAITING]);
        $run->steps()->create([...$its, 'position' => 1, 'kind' => StrategyResearchStep::SEARCH, 'strategy_search_id' => $search->id, 'digest' => $some(), 'state' => StrategyResearchStep::WAITING]);
        StrategyFind::query()->create([
            ...$its, 'kind' => 'report', 'digest' => $some(), 'first_run_id' => $run->id, 'last_run_id' => $run->id, 'name' => 'A report', 'name_from' => 'title', 'address' => 'https://news.example.test/report', 'host' => 'news.example.test',
            'strength' => StrategyFind::WEAK, 'coverage' => '0', 'confidence' => Confidence::of(Confidence::LOW, Said::of('strategy_look.weak_lead'))->toKept(), 'found_on' => '2027-06-01', 'seen_on' => '2027-06-01',
        ]);
        StrategyResearchExclusion::query()->create([...$its, 'kind' => 'word', 'name' => 'lamps', 'compared' => 'lamps', 'because' => 'Of no use', 'added_by' => $by->id]);
        $list = StrategyWatchlist::query()->create([...$its, 'name' => 'Rivals', 'created_by' => $by->id, 'owner_id' => $by->id]);
        $item = $list->items()->create([...$its, 'kind' => 'word', 'way' => StrategyWatchItem::SEARCH, 'name' => 'Lamps', 'words' => 'lamps', 'digest' => $some(), 'origin' => StrategyWatchItem::SEED, 'state' => StrategyWatchItem::WATCHED, 'every_hours' => 48, 'next_at' => '2027-06-01 00:00:00', 'created_by' => $by->id]);
        $item->seenChanges()->create([...$its, 'kind' => 'wording', 'weight' => StrategyWatchChange::MINOR, 'names' => [], 'doubts' => [], 'observed_at' => '2027-06-01 08:00:00']);
    }
}
