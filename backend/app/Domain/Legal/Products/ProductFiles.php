<?php

declare(strict_types=1);

namespace App\Domain\Legal\Products;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\Work\TaskBoard;
use App\Domain\Legal\Work\WorkHolder;
use App\Models\Company;
use App\Models\Jurisdiction;
use App\Models\LegalAuthority;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use App\Models\Product;
use App\Models\ProductComplianceProfile;
use App\Models\ProductComplianceRecord;
use App\Models\ProductFormulation;
use App\Models\Task;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Opening a product's file in one market and keeping the papers in it.
 *
 * Every write is a person recording what they know. Nothing here decides that a product may be sold:
 * {@see MarketStatusResolver} reads the file each time it is asked, and a file nobody has researched
 * goes on saying so however many papers are put in it.
 *
 * The product is the mirror's. A file points at it and copies nothing from it.
 */
final readonly class ProductFiles
{
    public function __construct(
        private AuditLogger $audit,
        private CompanyContext $companies,
        private LegalEntityContext $entities,
        private ProductClasses $classes,
        private TaskBoard $tasks,
    ) {}

    /**
     * Open a file, or return the one that is already open.
     *
     * @param  array{company_id: int, product_id: int, jurisdiction_id: int, role: string}  $values
     * @return array{0: ProductComplianceProfile|null, 1: list<string>}
     */
    public function open(LegalEntity $entity, array $values, User $by): array
    {
        [$product, $problems] = $this->productOf($entity, (int) $values['company_id'], (int) $values['product_id']);

        if (! Jurisdiction::query()->whereKey((int) $values['jurisdiction_id'])->inUse()->exists()) {
            $problems[] = 'the_market_is_not_on_record';
        }

        if (! in_array($values['role'], ProductComplianceVocabulary::ROLES, true)) {
            $problems[] = 'the_role_is_not_one_of_ours';
        }

        if ($problems !== [] || $product === null) {
            return [null, $problems];
        }

        // What the product is made of today, so that a file opened after a reformulation starts on
        // the composition an approval will be compared with.
        $formulation = ProductFormulation::query()
            ->where('legal_entity_id', $entity->id)
            ->where('company_id', (int) $values['company_id'])
            ->where('product_id', $product->id)
            ->orderByDesc('version')
            ->first(['id', 'version']);

        $one = [
            'product_id' => (int) $product->id,
            'jurisdiction_id' => (int) $values['jurisdiction_id'],
            'legal_entity_id' => (int) $entity->id,
            'role' => $values['role'],
        ];

        // The entity has one, whichever of its companies keeps it. Whoever is not looking at that
        // company is told that there is one, and nothing of what is in it.
        if (ProductComplianceProfile::query()->where($one)->doesntExist() && ProductComplianceProfile::query()->withoutCompanyScope()->where($one)->exists()) {
            return [null, ['another_company_keeps_this_file']];
        }

        /** @var ProductComplianceProfile $file */
        $file = ProductComplianceProfile::query()->firstOrCreate($one, [
            'company_id' => (int) $values['company_id'],
            'research_state' => ProductComplianceVocabulary::NOT_RESEARCHED,
            'product_formulation_id' => $formulation?->id,
            'formulation_version' => $formulation?->version,
        ]);

        if ($file->wasRecentlyCreated) {
            $this->audit->log('legal.product_file_opened', $file, context: [
                'product_id' => (int) $product->id,
                'jurisdiction_id' => (int) $file->jurisdiction_id,
                'role' => $file->role,
            ], actor: $by, companyId: (int) $file->company_id);
        }

        return [$file, []];
    }

    /**
     * Whether this entity may keep a file on this product, in the name of this company.
     *
     * Three things have to hold and each has its own sentence: the reader holds the company and the
     * entity, the entity's link to the company was verified, and the product belongs to the same
     * account as the company. A product id from another account would name a different product.
     *
     * @return array{0: Product|null, 1: list<string>}
     */
    public function productOf(LegalEntity $entity, int $companyId, int $productId): array
    {
        $company = Company::query()->find($companyId);

        if (! $company instanceof Company || ! $this->companies->isGranted($companyId) || ! $this->entities->isGranted((int) $entity->id)) {
            return [null, ['the_company_is_not_one_you_hold']];
        }

        if (! in_array($companyId, EntityBooks::verifiedCompanies($entity), true)) {
            return [null, ['the_company_is_not_linked_to_this_entity_by_a_verified_link']];
        }

        $product = Product::query()->find($productId);

        if (! $product instanceof Product
            || (int) $product->odoo_connection_id !== (int) $company->odoo_connection_id
            || ($product->company_id !== null && (int) $product->company_id !== $companyId)) {
            return [null, ['the_product_is_not_in_this_company_s_books']];
        }

        return [$product, []];
    }

    /**
     * Give somebody something the file asks for: a registration to renew, a label to put right.
     *
     * It changes no paper. What the file shows changes when somebody records what came of the work.
     *
     * @param  array{title: string, detail?: string|null, target_on?: string|null}  $values
     * @return array{0: Task|null, 1: list<string>}
     */
    public function assign(ProductComplianceProfile $file, array $values, User $to, User $by): array
    {
        // Somebody who cannot open the file would be given a task they never see.
        if (WorkHolder::problems($to, (int) $file->legal_entity_id, (int) $file->company_id, Task::PRODUCT_FILE_ACTION) !== []) {
            return [null, ['this_person_cannot_open_the_file']];
        }

        return $this->tasks->openFor($file, Task::PRODUCT_FILE_ACTION, $values, $by, $to);
    }

    /**
     * Say what was found out about the market, and in the same breath how it classes the product.
     *
     * A class said here has no days: {@see ProductClasses::say()}. Both are kept or neither is.
     *
     * @param  array<string, mixed>  $values
     * @return array{0: ProductComplianceProfile|null, 1: list<string>}
     */
    public function research(ProductComplianceProfile $file, array $values, User $by): array
    {
        $problems = [];
        $changes = [];

        if (array_key_exists('research_state', $values)) {
            $state = (string) $values['research_state'];

            if (! in_array($state, ProductComplianceVocabulary::RESEARCH_STATES, true)) {
                $problems[] = 'the_finding_is_not_one_of_ours';
            }

            $note = trim((string) ($values['notes'] ?? $file->notes ?? ''));

            if ($state === ProductComplianceVocabulary::NO_REGISTRATION_REQUIRED && $note === '') {
                // The one finding with no paper behind it. The researcher's own words are all the
                // next person has to check it against.
                $problems[] = 'a_finding_that_nothing_is_required_needs_a_note';
            }

            $changes['research_state'] = $state;

            if ($state !== ProductComplianceVocabulary::NOT_RESEARCHED) {
                $changes['researched_at'] = CarbonImmutable::now();
                $changes['researched_by'] = (int) $by->id;
            }
        }

        foreach (['notes', 'notes_ar'] as $field) {
            if (array_key_exists($field, $values)) {
                $changes[$field] = $values[$field];
            }
        }

        if ($problems !== []) {
            return [null, $problems];
        }

        return DB::transaction(function () use ($file, $values, $changes, $by): array {
            if (array_key_exists('classification_scheme', $values) || array_key_exists('classification_code', $values)) {
                $source = $values['classification_source_version_id'] ?? null;
                [, $problems] = $this->classes->say(
                    $file, $values['classification_scheme'] ?? null, $values['classification_code'] ?? null, $source === null ? null : (int) $source, $by,
                );

                if ($problems !== []) {
                    return [null, $problems];
                }
            }

            if ($changes !== []) {
                $before = $file->getAttributes();
                $file->fill($changes)->save();
                $this->audit->logChange('legal.product_market_researched', $file, $before, $by, unsaid: ['notes', 'notes_ar']);
            }

            return [$file, []];
        });
    }

    /**
     * Put a registration, a licence or a conformity certificate in the file.
     *
     * @param  array<string, mixed>  $values
     * @return array{0: ProductComplianceRecord|null, 1: list<string>}
     */
    public function record(ProductComplianceProfile $file, array $values, User $by): array
    {
        $record = new ProductComplianceRecord([
            'legal_entity_id' => (int) $file->legal_entity_id,
            'product_compliance_profile_id' => (int) $file->id,
            'recorded_at' => CarbonImmutable::now(),
            'recorded_by' => (int) $by->id,
        ]);

        return $this->keep($file, $record, $values, $by, 'legal.product_document_recorded');
    }

    /**
     * Change what a recorded paper says: a decision that arrived, a suspension, a new expiry.
     *
     * @param  array<string, mixed>  $values
     * @return array{0: ProductComplianceRecord|null, 1: list<string>}
     */
    public function revise(ProductComplianceProfile $file, ProductComplianceRecord $record, array $values, User $by): array
    {
        return $this->keep($file, $record, $values, $by, 'legal.product_document_revised');
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array{0: ProductComplianceRecord|null, 1: list<string>}
     */
    private function keep(
        ProductComplianceProfile $file,
        ProductComplianceRecord $record,
        array $values,
        User $by,
        string $action,
    ): array {
        $writable = [
            'kind', 'status', 'authority_id', 'number', 'holder_name', 'standard_reference', 'submitted_on',
            'decided_on', 'effective_from', 'expires_on', 'granted_for_formulation_id',
            'granted_for_label_version', 'document_reference', 'legal_document_id', 'notes',
        ];

        $before = $record->getAttributes();
        $record->fill(array_intersect_key($values, array_flip($writable)));

        $problems = $this->problemsWith($file, $record);

        if ($problems !== []) {
            return [null, $problems];
        }

        // The number and the row travel together, so the number a reader sees is never typed twice.
        $record->granted_for_formulation_version = $record->granted_for_formulation_id === null
            ? null
            : (int) ProductFormulation::query()->whereKey($record->granted_for_formulation_id)->value('version');

        $record->save();

        // Who holds it costs a permission of its own and what was written beside it stays with the
        // file. The trail has readers who may see neither, and is told only that they changed.
        $changes = [];

        foreach ($record->getAttributes() as $field => $value) {
            if (($before[$field] ?? null) !== $value) {
                $changes[$field] = in_array($field, ['holder_name', 'notes'], true)
                    ? ['rewritten' => true]
                    : ['from' => $before[$field] ?? null, 'to' => $value];
            }
        }

        $this->audit->log($action, $record, $changes, actor: $by, companyId: (int) $file->company_id);

        return [$record, []];
    }

    /** @return list<string> */
    private function problemsWith(ProductComplianceProfile $file, ProductComplianceRecord $record): array
    {
        $problems = [];

        if (! in_array($record->kind, ProductComplianceVocabulary::RECORD_KINDS, true)) {
            $problems[] = 'the_kind_of_paper_is_not_one_of_ours';
        }

        if (! in_array($record->status, ProductComplianceVocabulary::RECORD_STATUSES, true)) {
            $problems[] = 'the_standing_of_the_paper_is_not_one_of_ours';
        }

        if ($record->authority_id !== null && ! LegalAuthority::query()->whereKey($record->authority_id)->exists()) {
            $problems[] = 'the_authority_is_not_on_record';
        }

        if ($record->status === ProductComplianceVocabulary::SUBMITTED && $record->submitted_on === null) {
            $problems[] = 'a_submission_needs_its_date';
        }

        if ($record->status === ProductComplianceVocabulary::APPROVED
            && ($record->number === null || $record->authority_id === null || $record->decided_on === null)) {
            $problems[] = 'an_approval_needs_its_number_its_authority_and_its_date';
        }

        if ($record->kind === ProductComplianceVocabulary::CONFORMITY_CERTIFICATE && $record->standard_reference === null) {
            $problems[] = 'a_conformity_certificate_names_its_standard';
        }

        if ($record->expires_on !== null && $record->effective_from !== null
            && $record->expires_on->lt($record->effective_from)) {
            $problems[] = 'the_end_is_before_the_start';
        }

        if ($record->number !== null && $record->authority_id !== null
            && ProductComplianceRecord::query()
                ->where('product_compliance_profile_id', $file->id)
                ->where('kind', $record->kind)
                ->where('authority_id', $record->authority_id)
                ->where('number', $record->number)
                ->when($record->exists, fn ($query) => $query->whereKeyNot($record->id))
                ->exists()) {
            $problems[] = 'this_paper_is_already_in_the_file';
        }

        if ($record->granted_for_formulation_id !== null && ! ProductFormulation::query()
            ->whereKey($record->granted_for_formulation_id)
            ->where('product_id', $file->product_id)
            ->where('legal_entity_id', $file->legal_entity_id)
            ->exists()) {
            $problems[] = 'the_formulation_is_not_this_product_s';
        }

        return [...$problems, ...self::documentProblems((int) $file->legal_entity_id, $record->legal_document_id, $record->getOriginal('legal_document_id'))];
    }

    /**
     * A paper is evidence for its own entity and no other, and in the hands of whoever could open it.
     *
     * @param  ?int  $before  the paper a record on file names already
     * @return list<string>
     */
    public static function documentProblems(int $legalEntityId, mixed $documentId, ?int $before = null): array
    {
        if ($documentId === null) {
            return [];
        }

        $held = LegalDocument::query()
            ->openToWhoeverAsks([$before])
            ->whereKey((int) $documentId)
            ->where('legal_entity_id', $legalEntityId)
            ->exists();

        return $held ? [] : ['the_document_is_not_in_this_entity_s_file'];
    }
}
