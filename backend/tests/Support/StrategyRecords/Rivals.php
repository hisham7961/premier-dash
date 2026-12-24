<?php

declare(strict_types=1);

namespace Tests\Support\StrategyRecords;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Strategy\Confidence;
use App\Domain\Strategy\Parties\PartyRole;
use App\Domain\Strategy\Said;
use App\Models\LegalEntity;
use App\Models\StrategyItemMatch;
use App\Models\StrategyParty;
use App\Models\StrategyPartyRole;
use App\Models\StrategyRival;
use App\Models\StrategyRivalChange;
use App\Models\StrategyRivalItem;
use App\Models\StrategyRivalOutlook;
use App\Models\StrategyRivalPage;
use App\Models\StrategyRivalPrice;
use App\Models\StrategyRivalResponse;
use App\Models\StrategyRivalSighting;
use App\Models\User;

final class Rivals implements OneOfEach
{
    public function models(): array
    {
        return [
            'what a competitor is to a company' => StrategyRival::class,
            'page of a competitor' => StrategyRivalPage::class,
            'item of a competitor' => StrategyRivalItem::class,
            'price of a competitor' => StrategyRivalPrice::class,
            'sighting of a competitor' => StrategyRivalSighting::class,
            'match with an item of a competitor' => StrategyItemMatch::class,
            'change at a competitor' => StrategyRivalChange::class,
            'outlook on a competitor' => StrategyRivalOutlook::class,
            'answer to a competitor' => StrategyRivalResponse::class,
        ];
    }

    public function makeFor(LegalEntity $company, User $by): void
    {
        app(LegalEntityContext::class)->runOnly((int) $company->id, static function () use ($company, $by): void {
            $its = ['legal_entity_id' => $company->id];
            $said = Said::of('strategy_rivals.entered_by_a_person');
            $sure = Confidence::of(Confidence::LOW, $said)->toKept();
            $party = StrategyParty::query()->create($its + ['name' => 'Quay Goods', 'state' => StrategyParty::CONFIRMED, 'found_by' => 'person', 'confidence' => $sure, 'decided_by' => $by->id, 'decided_at' => now()]);
            StrategyPartyRole::query()->create($its + ['strategy_party_id' => $party->id, 'role' => PartyRole::COMPETITOR, 'why' => [$said->toKept()]]);
            $of = $its + ['strategy_party_id' => $party->id];
            StrategyRival::query()->create($of);
            StrategyRivalPage::query()->create($of + ['address' => 'https://quay.example.test/', 'address_digest' => str_repeat('a', 64), 'kind' => 'site', 'found_by' => 'person']);
            $item = StrategyRivalItem::query()->create($of + ['kind' => 'product', 'name' => 'Invented soap', 'folded' => 'invented soap', 'first_seen_on' => '2027-01-31', 'last_seen_on' => '2027-01-31', 'entered_by' => $by->id]);
            StrategyRivalPrice::query()->create($its + ['strategy_rival_item_id' => $item->id, 'kind' => 'list', 'amount' => '1', 'currency' => 'OMR', 'seen_on' => '2027-01-31', 'entered_by' => $by->id]);
            StrategyRivalSighting::query()->create($of + ['kind' => 'announcement', 'dimension' => 'marketing', 'value' => 'Invented', 'nature' => 'statement', 'seen_on' => '2027-01-31', 'last_seen_on' => '2027-01-31', 'entered_by' => $by->id]);
            StrategyItemMatch::query()->create($its + ['strategy_rival_item_id' => $item->id, 'offer_key' => 'offer.invented', 'offer_name' => 'Invented', 'verdict' => 'exact', 'basis' => [], 'against' => [], 'confidence' => $sure]);
            $change = StrategyRivalChange::query()->create($of + ['strategy_rival_item_id' => $item->id, 'dimension' => 'price', 'kind' => 'price_up', 'nature' => 'observed_change', 'weight' => 'minor', 'because' => [], 'said' => $said->toKept(), 'seen_on' => '2027-01-31', 'digest' => str_repeat('a', 64)]);
            StrategyRivalOutlook::query()->create($of + ['kind' => 'to_watch', 'subject' => 'price', 'said' => $said->toKept(), 'basis' => [], 'limits' => [], 'instead' => [], 'confidence' => $sure, 'worked_on' => '2027-01-31', 'digest' => str_repeat('a', 64)]);
            StrategyRivalResponse::query()->create($of + ['strategy_rival_change_id' => $change->id, 'effect' => [], 'effect_digest' => str_repeat('a', 64), 'chosen' => 'do_nothing', 'because' => 'Invented', 'review_on' => '2027-03-01', 'chosen_by' => $by->id]);
        });
    }
}
