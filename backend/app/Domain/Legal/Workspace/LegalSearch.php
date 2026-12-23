<?php

declare(strict_types=1);

namespace App\Domain\Legal\Workspace;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Legal\Capabilities\CapabilityRegister;
use App\Domain\Legal\Documents\Correspondence\CorrespondenceSearch;
use App\Domain\Legal\Documents\DocumentDisclosure;
use App\Domain\Legal\Governance\GovernanceActKind;
use App\Domain\Legal\RecordPage;
use App\Domain\Legal\Workspace\Search\GroupKinds;
use App\Domain\Legal\Workspace\Search\LawKinds;
use App\Domain\Legal\Workspace\Search\OutsideKinds;
use App\Domain\Legal\Workspace\Search\PartsInSearch;
use App\Domain\Legal\Workspace\Search\RegisterKinds;
use App\Domain\Legal\Workspace\Search\SearchHit;
use App\Domain\Legal\Workspace\Search\WorkKinds;
use App\Models\Jurisdiction;
use App\Models\LegalCase;
use App\Models\LegalCorrespondence;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use App\Models\LegalFiling;
use App\Models\LegalFilingSubmission;
use App\Models\LegalFormDefinition;
use App\Models\LegalGovernanceAct;
use App\Models\LegalObligation;
use App\Models\LegalRisk;
use App\Models\LegalRule;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * The legal records the one search box finds, and for whom: every kind that has a page of its own and
 * something to call it by.
 *
 * Searching a word is reading it. A reader whose screen shows a case without its title could type
 * names until one answered, and a count alone would be the answer. So a kind whose words are kept
 * back is not searched for that reader at all, and where only some of a kind are, those are left out
 * of the hits and of the total. A kind whose very page is not theirs says so by `opens`, and is not
 * spoken of.
 *
 * Which legal persons are searched is not said here. Every model carries the scope that decides it.
 *
 * The shape is the one `App\Domain\Business\GlobalSearch` reads; this module may not name it. What was
 * found in the books joins it in `App\Providers\Legal\FindingsInSearch`, for the same reason.
 */
final class LegalSearch
{
    /** What a duty is called by: the rule it comes from, and the name somebody typed for one that comes from none. */
    private const DUTY = [
        '(select r.title from legal_rules r where r.id = legal_obligations.legal_rule_id)',
        '(select r.title_ar from legal_rules r where r.id = legal_obligations.legal_rule_id)',
        'manual_title',
        'manual_title_ar',
    ];

    /** The same of the duty a filing answers. */
    private const DUTY_OF_A_FILING = [
        '(select r.title from legal_rules r join legal_obligations o on o.legal_rule_id = r.id where o.id = legal_filings.legal_obligation_id)',
        '(select r.title_ar from legal_rules r join legal_obligations o on o.legal_rule_id = r.id where o.id = legal_filings.legal_obligation_id)',
        '(select o.manual_title from legal_obligations o where o.id = legal_filings.legal_obligation_id)',
        '(select o.manual_title_ar from legal_obligations o where o.id = legal_filings.legal_obligation_id)',
    ];

    public function __construct(
        private readonly CompanyContext $companies,
        private readonly PartsInSearch $parts,
        private readonly LawKinds $law,
        private readonly RegisterKinds $registers,
        private readonly GroupKinds $group,
        private readonly WorkKinds $work,
        private readonly OutsideKinds $outside,
        private readonly CorrespondenceSearch $letters = new CorrespondenceSearch,
    ) {}

    /**
     * @return array<string, array{permission: string, opens?: string, route: string, named?: list<string>, recency: string, order: string, query: callable(string): ?Builder, present: callable(mixed): list<array<string, mixed>>}>
     */
    public function definitions(User $reader): array
    {
        return array_filter(array_map($this->parts->searched(...), [
            ...$this->kinds($reader),
            ...$this->registers->kinds($reader),
            ...$this->group->kinds($reader),
            ...$this->work->kinds($reader),
            ...$this->outside->kinds($reader),
            ...$this->law->kinds(),
        ]));
    }

    /** @return array<string, array<string, mixed>> each kind of record, with the part of the centre it belongs to where that part can be turned off */
    private function kinds(User $reader): array
    {
        return [
            'legal_entity' => [
                'permission' => Permissions::LEGAL_VIEW,
                'route' => '/legal/entities',
                'named' => ['name', 'name_ar', 'short_name'],
                'recency' => 'name',
                'order' => 'asc',
                'query' => fn (string $like): Builder => LegalEntity::query()
                    ->where(fn (Builder $q) => $q
                        ->where('name', 'ilike', $like)
                        ->orWhere('name_ar', 'ilike', $like)
                        ->orWhere('short_name', 'ilike', $like)
                        ->orWhere('registration_number', 'ilike', $like)),
                'present' => fn ($rows): array => $rows->map(fn (LegalEntity $entity): array => [
                    'id' => (int) $entity->id,
                    'title' => $entity->displayName(app()->getLocale()),
                    'subtitle' => $entity->registration_number,
                    'date' => null,
                    'status' => $entity->status,
                    'company_id' => null,
                    'legal_entity_id' => (int) $entity->id,
                    'to' => RecordPage::about($entity),
                ])->all(),
            ],
            // Which places there are is public knowledge, and says nothing of who is registered in one.
            'legal_place' => [
                'permission' => Permissions::LEGAL_VIEW,
                'route' => '/legal/jurisdictions',
                'named' => ['name', 'name_ar'],
                'recency' => 'name',
                'order' => 'asc',
                'query' => fn (string $like): Builder => Jurisdiction::query()
                    ->with('parent:id,name,name_ar')
                    ->inUse()
                    ->where(fn (Builder $q) => $q
                        ->where('name', 'ilike', $like)
                        ->orWhere('name_ar', 'ilike', $like)),
                'present' => fn ($rows): array => $rows->map(fn (Jurisdiction $place): array => [
                    'id' => (int) $place->id,
                    'title' => SearchHit::inLanguage($place->name, $place->name_ar),
                    'subtitle' => $place->parent === null ? null : SearchHit::inLanguage($place->parent->name, $place->parent->name_ar),
                    'date' => null,
                    'status' => $place->level,
                    'company_id' => null,
                    'legal_entity_id' => null,
                    'to' => RecordPage::about($place),
                ])->all(),
            ],
            'legal_obligation' => [
                'permission' => Permissions::LEGAL_VIEW,
                'route' => '/legal/calendar',
                'named' => self::DUTY,
                // One rule makes a duty for every period, so the one whose day is nearest is meant.
                'recency' => 'abs(due_on - current_date)',
                'order' => 'asc',
                'query' => fn (string $like): Builder => $this->dutiesCalled($like)
                    ->with(['legalEntity:id,name,name_ar,short_name', 'rule:id,title,title_ar']),
                'present' => fn ($rows): array => $rows->map(fn (LegalObligation $row): array => $this->hit(
                    $row, $row->legalEntity, $row->called()['en'], $row->called()['ar'], $row->due_on?->toDateString(), $row->compliance_status,
                ))->all(),
            ],
            'legal_filing' => [
                'part' => CapabilityRegister::FILINGS,
                'permission' => Permissions::LEGAL_VIEW,
                'route' => '/legal/filings',
                'named' => self::DUTY_OF_A_FILING,
                'recency' => 'period_to',
                'order' => 'desc',
                // By the duty it answers, the form it is on and the number its authority gave it.
                'query' => fn (string $like): Builder => LegalFiling::query()
                    ->with(['legalEntity:id,name,name_ar,short_name', 'obligation.rule:id,title,title_ar'])
                    ->where(fn (Builder $q) => $q
                        ->where('form_code', 'ilike', $like)
                        ->orWhereIn('legal_obligation_id', $this->dutiesCalled($like)->select('id'))
                        ->orWhereIn('form_definition_id', LegalFormDefinition::query()
                            ->where('title', 'ilike', $like)
                            ->orWhere('title_ar', 'ilike', $like)
                            ->select('id'))
                        ->orWhereIn('id', LegalFilingSubmission::query()
                            ->where('submission_reference', 'ilike', $like)
                            ->select('legal_filing_id'))),
                'present' => fn ($rows): array => $rows->map(function (LegalFiling $row): array {
                    $duty = $row->obligation?->called();

                    return [
                        ...$this->hit($row, $row->legalEntity, $duty['en'] ?? $row->form_code, $duty['ar'] ?? null, $row->period_to->toDateString(), $row->status),
                        'company_id' => $row->book()->companyId,
                    ];
                })->all(),
            ],
            'legal_document' => [
                'permission' => Permissions::LEGAL_VIEW,
                'route' => '/legal/documents',
                'named' => ['title', 'title_ar'],
                'recency' => 'id',
                'order' => 'desc',
                'query' => fn (string $like): Builder => LegalDocument::query()
                    ->with('legalEntity:id,name,name_ar,short_name')
                    ->whereKey($this->readableDocuments($reader, $like)),
                'present' => fn ($rows): array => $rows->map(fn (LegalDocument $row): array => $this->hit(
                    $row, $row->legalEntity, $row->title, $row->title_ar, $row->issued_on?->toDateString(), $row->state,
                ))->all(),
            ],
            'legal_governance_act' => [
                'part' => 'governance',
                'permission' => Permissions::LEGAL_VIEW,
                'route' => '/legal/governance',
                'named' => ['title', 'title_ar'],
                'recency' => 'id',
                'order' => 'desc',
                'query' => fn (string $like): Builder => LegalGovernanceAct::query()
                    ->with('entity:id,name,name_ar,short_name')
                    ->whereIn('kind', $this->governanceKindsReadBy($reader))
                    ->where(fn (Builder $q) => $q
                        ->where('title', 'ilike', $like)
                        ->orWhere('title_ar', 'ilike', $like)
                        ->orWhere('minute_reference', 'ilike', $like)),
                'present' => fn ($rows): array => $rows->map(fn (LegalGovernanceAct $row): array => $this->hit(
                    $row, $row->entity, $row->title, $row->title_ar, $row->decided_on?->toDateString(), $row->record_state,
                ))->all(),
            ],
            'legal_correspondence' => [
                'part' => CapabilityRegister::CORRESPONDENCE,
                'permission' => Permissions::LEGAL_VIEW_SENSITIVE_PARTIES,
                'route' => '/legal/correspondence',
                'named' => ['subject', 'subject_ar'],
                'recency' => 'id',
                'order' => 'desc',
                // The letters the register itself does not keep back.
                'query' => fn (string $like): Builder => $this->letters->reached(null, $this->companies->grantedIds())
                    ->with('legalEntity:id,name,name_ar,short_name')
                    ->where(fn (Builder $q) => $q
                        ->where('subject', 'ilike', $like)
                        ->orWhere('subject_ar', 'ilike', $like)
                        ->orWhere('authority_reference', 'ilike', $like)),
                'present' => fn ($rows): array => $rows->map(fn (LegalCorrespondence $row): array => $this->hit(
                    $row, $row->legalEntity, $row->subject, $row->subject_ar, ($row->received_on ?? $row->issued_on)?->toDateString(), $row->state,
                ))->all(),
            ],
            'legal_case' => [
                'part' => 'cases',
                'permission' => Permissions::LEGAL_VIEW_SENSITIVE_PARTIES,
                'route' => '/legal/cases',
                'named' => ['title', 'title_ar'],
                'recency' => 'id',
                'order' => 'desc',
                'query' => fn (string $like): Builder => LegalCase::query()
                    ->with('legalEntity:id,name,name_ar,short_name')
                    ->where(fn (Builder $q) => $q
                        ->where('title', 'ilike', $like)
                        ->orWhere('title_ar', 'ilike', $like)
                        ->orWhere('counterparty', 'ilike', $like)
                        ->orWhere('reference', 'ilike', $like)),
                'present' => fn ($rows): array => $rows->map(fn (LegalCase $row): array => $this->hit(
                    $row, $row->legalEntity, $row->title, $row->title_ar, $row->filed_on?->toDateString(), $row->stage,
                ))->all(),
            ],
            'legal_risk' => [
                'part' => 'risks',
                'permission' => Permissions::LEGAL_VIEW_SENSITIVE_PARTIES,
                'route' => '/legal/risks',
                'named' => ['title', 'title_ar'],
                'recency' => 'id',
                'order' => 'desc',
                'query' => fn (string $like): Builder => LegalRisk::query()
                    ->with('legalEntity:id,name,name_ar,short_name')
                    ->where(fn (Builder $q) => $q
                        ->where('title', 'ilike', $like)
                        ->orWhere('title_ar', 'ilike', $like)),
                'present' => fn ($rows): array => $rows->map(fn (LegalRisk $row): array => $this->hit(
                    $row, $row->legalEntity, $row->title, $row->title_ar, $row->detected_on?->toDateString(), $row->remediation_state,
                ))->all(),
            ],
        ];
    }

    /**
     * The duties this could be the name of: by the rule behind it, which is public knowledge, or by the
     * name somebody typed for a duty no rule found.
     *
     * @return Builder<LegalObligation>
     */
    private function dutiesCalled(string $like): Builder
    {
        return LegalObligation::query()->where(fn (Builder $q): Builder => $q
            ->where('manual_title', 'ilike', $like)
            ->orWhere('manual_title_ar', 'ilike', $like)
            ->orWhereIn('legal_rule_id', $this->rulesCalled($like)));
    }

    /** @return Builder<LegalRule> the rules this could be the name of */
    private function rulesCalled(string $like): Builder
    {
        return LegalRule::query()
            ->where('title', 'ilike', $like)
            ->orWhere('title_ar', 'ilike', $like)
            ->select('id');
    }

    /** @return array<string, mixed> */
    private function hit(Model $row, ?LegalEntity $whose, ?string $title, ?string $titleAr, ?string $date, ?string $status): array
    {
        return SearchHit::of(
            $row,
            SearchHit::inLanguage($title, $titleAr),
            [$whose?->displayName(app()->getLocale() === 'ar' ? 'ar' : 'en')],
            $date,
            $status,
            (int) $row->getAttribute('legal_entity_id'),
        );
    }

    /**
     * The matching documents whose words this reader is shown on the register itself.
     *
     * Asked of the same two rules the register asks, one document at a time, rather than restated as
     * a query that would go on answering the old way when one of them changes.
     *
     * @return list<int>
     */
    private function readableDocuments(User $reader, string $like): array
    {
        $disclosure = DocumentDisclosure::visibleTo($reader);
        // What they hold and not what they are looking at, as on the register.
        $companies = $this->companies->grantedIds();

        return LegalDocument::query()
            ->with('attachment:id,company_ids,legal_entity_id')
            ->where(fn (Builder $q) => $q
                ->where('title', 'ilike', $like)
                ->orWhere('title_ar', 'ilike', $like)
                ->orWhere('reference', 'ilike', $like))
            ->get(['id', 'classification', 'classification_method', 'ai_attachment_id'])
            ->filter(static fn (LegalDocument $document): bool => $disclosure->showsWordsOf($document)
                && ($document->attachment === null || $document->attachment->stillReadableBy($companies)))
            ->map(static fn (LegalDocument $document): int => (int) $document->id)
            ->values()
            ->all();
    }

    /** @return list<string> */
    private function governanceKindsReadBy(User $reader): array
    {
        return $reader->hasPermission(Permissions::LEGAL_VIEW_SENSITIVE_PARTIES)
            ? GovernanceActKind::all()
            : array_values(array_diff(GovernanceActKind::all(), GovernanceActKind::sensitiveKinds()));
    }
}
