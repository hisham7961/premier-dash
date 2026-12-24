<?php

declare(strict_types=1);

namespace Tests\Support\StrategyRecords;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Strategy\Confidence;
use App\Domain\Strategy\Evidence\EvidenceDesk;
use App\Domain\Strategy\Evidence\EvidenceDraft;
use App\Domain\Strategy\Evidence\EvidenceKind;
use App\Domain\Strategy\Parties\PartyRole;
use App\Domain\Strategy\Said;
use App\Domain\Strategy\Standing;
use App\Models\LegalEntity;
use App\Models\StrategyMarket;
use App\Models\StrategyMarketEntry;
use App\Models\StrategyMarketEntryVersion;
use App\Models\StrategyMarketFact;
use App\Models\StrategyMarketGap;
use App\Models\StrategyPartner;
use App\Models\StrategyPartnerCheck;
use App\Models\StrategyParty;
use App\Models\StrategyPartyRole;
use App\Models\User;

/** One of each record of a market. */
final class Markets implements OneOfEach
{
    public function models(): array
    {
        return [
            'market' => StrategyMarket::class,
            'fact about a market' => StrategyMarketFact::class,
            'paper on going into a market' => StrategyMarketEntry::class,
            'version of a paper on going into a market' => StrategyMarketEntryVersion::class,
            'gap in a market' => StrategyMarketGap::class,
            'sheet of a possible partner' => StrategyPartner::class,
            'point about a possible partner' => StrategyPartnerCheck::class,
        ];
    }

    public function makeFor(LegalEntity $company, User $by): void
    {
        app(LegalEntityContext::class)->runOnly((int) $company->id, static function () use ($company, $by): void {
            $its = ['legal_entity_id' => $company->id];
            $said = Said::of('strategy_markets.in_words', ['words' => 'Invented']);
            $sure = Confidence::of(Confidence::LOW, $said)->toKept();
            $evidence = app(EvidenceDesk::class)->keep($company, new EvidenceDraft(EvidenceKind::STATEMENT, ['text' => 'Invented', 'by' => (int) $by->id], Standing::OWNER_STATED, $said));
            $market = StrategyMarket::query()->create($its + ['kind' => 'niche', 'name' => 'Invented niche', 'about' => 'Invented', 'state' => 'followed', 'found_by' => 'person', 'identity' => str_repeat('a', 64)]);
            $of = $its + ['strategy_market_id' => $market->id];
            StrategyMarketFact::query()->create($of + ['topic' => 'demand', 'text' => 'Invented', 'basis' => 'stated', 'nature' => 'statement', 'seen_on' => '2027-01-31', 'strategy_evidence_id' => $evidence->id, 'digest' => str_repeat('a', 64), 'created_at' => now()]);
            $entry = StrategyMarketEntry::query()->create($of + ['name' => 'Invented paper', 'started_by' => $by->id]);
            StrategyMarketEntryVersion::query()->create($its + ['strategy_market_entry_id' => $entry->id, 'version' => 1, 'plan' => [], 'plan_digest' => str_repeat('a', 64), 'figures' => [
                'currency' => 'KWD', 'months' => 1, 'starts_on' => '2027-02-01', 'cases' => ['base' => ['figures' => []], 'worst' => null, 'best' => null],
            ], 'engine_version' => '2', 'made_by' => $by->id]);
            StrategyMarketGap::query()->create($of + ['kind' => 'service', 'subject' => 'Invented need', 'found_by' => 'person', 'confidence' => $sure, 'identity' => str_repeat('a', 64), 'first_seen_on' => '2027-01-31', 'last_seen_on' => '2027-01-31']);
            $party = StrategyParty::query()->create($its + ['name' => 'Pier Supply', 'state' => StrategyParty::CONFIRMED, 'found_by' => 'person', 'confidence' => $sure, 'decided_by' => $by->id, 'decided_at' => now()]);
            StrategyPartyRole::query()->create($its + ['strategy_party_id' => $party->id, 'role' => PartyRole::SUPPLIER, 'why' => [$said->toKept()]]);
            StrategyPartner::query()->create($its + ['strategy_party_id' => $party->id]);
            StrategyPartnerCheck::query()->create($its + ['strategy_party_id' => $party->id, 'point' => 'quality', 'answer' => 'yes', 'answered_by' => $by->id]);
        });
    }
}
