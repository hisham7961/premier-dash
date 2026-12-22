<?php

declare(strict_types=1);

namespace App\Domain\Legal\Workspace;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Legal\Documents\Correspondence\CorrespondenceSearch;
use App\Domain\Legal\Documents\DocumentDisclosure;
use App\Domain\Legal\Governance\GovernanceActKind;
use App\Domain\Legal\RecordPage;
use App\Models\LegalCase;
use App\Models\LegalCorrespondence;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use App\Models\LegalGovernanceAct;
use App\Models\LegalObligation;
use App\Models\LegalRisk;
use App\Models\LegalRule;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * The legal records the one search box finds, and for whom.
 *
 * Searching a word is reading it. A reader whose screen shows a case without its title could type
 * names until one answered, and a count alone would be the answer. So a kind whose words are kept
 * back is not searched for that reader at all, and where only some of a kind are, those are left out
 * of the hits and of the total.
 *
 * Which legal persons are searched is not said here. Every model carries the scope that decides it.
 *
 * The shape is the one `App\Domain\Business\GlobalSearch` reads; this module may not name it.
 */
final class LegalSearch
{
    public function __construct(
        private readonly CompanyContext $companies,
        private readonly CorrespondenceSearch $letters = new CorrespondenceSearch,
    ) {}

    /**
     * @return array<string, array{permission: string, route: string, recency: string, order: string, query: callable(string): Builder, present: callable(mixed): list<array<string, mixed>>}>
     */
    public function definitions(User $reader): array
    {
        return [
            'legal_entity' => [
                'permission' => Permissions::LEGAL_VIEW,
                'route' => '/legal/entities',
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
            'legal_obligation' => [
                'permission' => Permissions::LEGAL_VIEW,
                'route' => '/legal/calendar',
                'recency' => 'due_on',
                'order' => 'desc',
                // Named by the rule behind it, which is public knowledge.
                'query' => fn (string $like): Builder => LegalObligation::query()
                    ->with(['legalEntity:id,name,name_ar,short_name', 'rule:id,title,title_ar'])
                    ->whereIn('legal_rule_id', LegalRule::query()
                        ->where('title', 'ilike', $like)
                        ->orWhere('title_ar', 'ilike', $like)
                        ->select('id')),
                'present' => fn ($rows): array => $rows->map(fn (LegalObligation $row): array => $this->hit(
                    $row, $row->legalEntity, $row->rule?->title, $row->rule?->title_ar, $row->due_on?->toDateString(), $row->compliance_status,
                ))->all(),
            ],
            'legal_document' => [
                'permission' => Permissions::LEGAL_VIEW,
                'route' => '/legal/documents',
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
                'permission' => Permissions::LEGAL_VIEW,
                'route' => '/legal/governance',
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
                'permission' => Permissions::LEGAL_VIEW_SENSITIVE_PARTIES,
                'route' => '/legal/correspondence',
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
                'permission' => Permissions::LEGAL_VIEW_SENSITIVE_PARTIES,
                'route' => '/legal/cases',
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
                'permission' => Permissions::LEGAL_VIEW_SENSITIVE_PARTIES,
                'route' => '/legal/risks',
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
     * Enough to recognise the record and go to it: its name, whose it is and when.
     *
     * @return array<string, mixed>
     */
    private function hit(Model $row, ?LegalEntity $whose, ?string $title, ?string $titleAr, ?string $date, ?string $status): array
    {
        $arabic = app()->getLocale() === 'ar';
        $entity = (int) $row->getAttribute('legal_entity_id');

        return [
            'id' => (int) $row->getKey(),
            'title' => (string) ($arabic ? ($titleAr ?: $title) : ($title ?: $titleAr)),
            'subtitle' => $whose?->displayName($arabic ? 'ar' : 'en'),
            'date' => $date,
            'status' => $status,
            'company_id' => null,
            'legal_entity_id' => $entity,
            'to' => RecordPage::of(RecordPage::about($row), $entity),
        ];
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
