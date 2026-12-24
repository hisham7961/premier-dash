<?php

declare(strict_types=1);

namespace Tests\Support\StrategyRecords;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Strategy\Confidence;
use App\Domain\Strategy\Evidence\EvidenceDesk;
use App\Domain\Strategy\Evidence\EvidenceDraft;
use App\Domain\Strategy\Evidence\EvidenceKind;
use App\Domain\Strategy\Parties\PartyBook;
use App\Domain\Strategy\Parties\PartyDraft;
use App\Domain\Strategy\Parties\PartyRole;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Said;
use App\Domain\Strategy\Standing;
use App\Models\LegalEntity;
use App\Models\StrategyCompany;
use App\Models\StrategyEvidence;
use App\Models\StrategyEvidenceLink;
use App\Models\StrategyEvidenceSighting;
use App\Models\StrategyParty;
use App\Models\StrategyPartyRole;
use App\Models\StrategyProfileVersion;
use App\Models\StrategyScore;
use App\Models\StrategyScoreModel;
use App\Models\StrategyScoreProposal;
use App\Models\User;

final class Core implements OneOfEach
{
    public function models(): array
    {
        return [
            'strategic center turned on' => StrategyCompany::class,
            'version of a strategic profile' => StrategyProfileVersion::class,
            'evidence of the strategic center' => StrategyEvidence::class,
            'what that evidence is to a record' => StrategyEvidenceLink::class,
            'a later day it was seen on' => StrategyEvidenceSighting::class,
            'weights of a score' => StrategyScoreModel::class,
            'weights somebody proposed' => StrategyScoreProposal::class,
            'score' => StrategyScore::class,
            'party outside a company' => StrategyParty::class,
            'what that party is' => StrategyPartyRole::class,
        ];
    }

    public function makeFor(LegalEntity $company, User $by): void
    {
        app(LegalEntityContext::class)->runOnly((int) $company->id, static function () use ($company, $by): void {
            $its = ['legal_entity_id' => $company->id];
            StrategyCompany::query()->create($its + ['is_on' => true, 'turned_at' => now(), 'turned_by' => $by->id]);
            $version = StrategyProfileVersion::make($company, [], $by);

            $desk = app(EvidenceDesk::class);
            $said = static fn (string $day): EvidenceDraft => new EvidenceDraft(
                EvidenceKind::STATEMENT, ['text' => 'Invented', 'by' => $by->id], Standing::OWNER_STATED, observedAt: new \DateTimeImmutable($day),
            );
            $desk->attach($version, $desk->keep($company, $said('2026-01-01')), EvidenceKind::SUPPORTS);
            $desk->keep($company, $said('2026-01-02'));

            StrategyScoreModel::query()->create($its + [
                'model' => 'invented.score', 'version' => 2, 'weights' => ['part' => '1'], 'least_coverage' => '50', 'because' => 'Invented', 'changed_by' => $by->id,
            ]);
            StrategyScoreProposal::query()->create($its + [
                'model' => 'invented.score', 'instead_of' => 2, 'weights' => ['part' => '2'], 'least_coverage' => '50', 'title' => 'Invented', 'changes' => [], 'because' => 'Invented', 'proposed_by' => $by->id,
            ]);
            StrategyScore::query()->create($its + [
                'model' => 'invented.score', 'model_version' => 2, 'coverage' => '0', 'parts' => [], 'blockers' => [], 'digest' => str_repeat('a', 64), 'worked_on' => '2027-01-31',
            ]);

            app(PartyBook::class)->suggest(app(CompanyKnowledge::class)->of($company), new PartyDraft(
                'Harbour Goods', 'look', [PartyRole::COMPETITOR => [Said::of('strategy_core.because.one_source')]], Confidence::of('low', Said::of('strategy_core.because.one_source')),
            ));
        });
    }
}
