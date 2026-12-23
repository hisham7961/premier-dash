<?php

declare(strict_types=1);

namespace App\Domain\Legal\Products;

use App\Domain\Access\AuditLogger;
use App\Domain\Legal\Corrections;
use App\Domain\Legal\EntityClock;
use App\Domain\Legal\Work\TaskBoard;
use App\Domain\Legal\Work\WorkHolder;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\Product;
use App\Models\ProductAdverseEvent;
use App\Models\ProductAdverseEventChange;
use App\Models\ProductComplianceProfile;
use App\Models\ProductImportRestriction;
use App\Models\ProductSafetyDocument;
use App\Models\Task;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The safety file, the restrictions at the border, and reports that a product harmed somebody.
 */
final readonly class ProductSafety
{
    /** What a report says about the harm, which can turn out to be otherwise. The person is never among it. */
    public const CORRECTABLE = ['severity', 'jurisdiction_id', 'reported_on', 'occurred_on', 'source', 'batch'];

    /** What decides whether a law asks for something, and by when. */
    private const COUNTED_FROM = ['severity', 'jurisdiction_id', 'reported_on'];

    public function __construct(
        private AuditLogger $audit,
        private ProductRequirements $requirements,
        private TaskBoard $tasks,
        private WordsAboutAPerson $words,
        private ProductCaseNews $news,
        private EntityClock $clock = new EntityClock,
    ) {}

    /**
     * Put a reviewed safety document in the file. It replaces the one of the same kind before it.
     *
     * @param  array<string, mixed>  $values
     * @return array{0: ProductSafetyDocument|null, 1: list<string>}
     */
    public function recordDocument(ProductComplianceProfile $file, array $values, User $by): array
    {
        $problems = [];

        if (! in_array($values['kind'] ?? null, ProductSafetyVocabulary::SAFETY_DOCUMENTS, true)) {
            $problems[] = 'the_kind_of_safety_document_is_not_one_of_ours';
        }

        if (trim((string) ($values['title'] ?? '')) === '') {
            $problems[] = 'a_safety_document_needs_a_title';
        }

        if (trim((string) ($values['reviewed_by'] ?? '')) === '' || ($values['reviewed_on'] ?? null) === null) {
            $problems[] = 'a_safety_document_needs_its_reviewer_and_the_date';
        }

        if (isset($values['reviewed_on'], $values['review_due_on'])
            && CarbonImmutable::parse((string) $values['review_due_on'])->lt(CarbonImmutable::parse((string) $values['reviewed_on']))) {
            $problems[] = 'the_end_is_before_the_start';
        }

        $problems = [...$problems, ...ProductFiles::documentProblems((int) $file->legal_entity_id, $values['legal_document_id'] ?? null)];

        if ($problems !== []) {
            return [null, $problems];
        }

        $document = DB::transaction(function () use ($file, $values, $by): ProductSafetyDocument {
            /** @var ProductSafetyDocument $row */
            $row = ProductSafetyDocument::query()->create([
                'legal_entity_id' => (int) $file->legal_entity_id,
                'product_compliance_profile_id' => (int) $file->id,
                'recorded_by' => (int) $by->id,
                ...array_intersect_key($values, array_flip([
                    'kind', 'title', 'summary', 'reviewed_by', 'reviewed_on', 'review_due_on', 'legal_document_id',
                ])),
            ]);

            ProductSafetyDocument::query()
                ->where('product_compliance_profile_id', $file->id)
                ->where('kind', $row->kind)
                ->whereNull('superseded_by_id')
                ->whereKeyNot($row->id)
                ->whereDate('reviewed_on', '<=', $row->reviewed_on->toDateString())
                ->update(['superseded_by_id' => $row->id]);

            return $row;
        });

        $this->audit->log('legal.product_safety_document_recorded', $document, context: [
            'kind' => $document->kind,
            'review_due_on' => $document->review_due_on?->toDateString(),
        ], actor: $by, companyId: (int) $file->company_id);

        return [$document, []];
    }

    /**
     * Record that a border restriction reaches this product.
     *
     * The rule is what says there is a restriction; the person says it reaches this product. So the
     * kind recorded has to be the kind the rule states, and the rule has to be in force here.
     *
     * @param  array<string, mixed>  $values
     * @return array{0: ProductImportRestriction|null, 1: list<string>}
     */
    public function restrictImport(ProductComplianceProfile $file, array $values, User $by): array
    {
        $problems = [];
        $today = $this->clock->date($file->legalEntity);
        $from = CarbonImmutable::parse((string) ($values['effective_from'] ?? $today->toDateString()));

        $version = $this->requirements->governingVersion(
            (int) $file->jurisdiction_id, (int) ($values['legal_rule_version_id'] ?? 0), $today,
        );

        $outcome = is_array($version?->outcome) ? $version->outcome : [];

        if ($version === null || ($outcome['subject'] ?? null) !== ProductRequirement::IMPORT) {
            $problems[] = 'a_restriction_needs_a_rule_about_imports_in_force_in_this_market';
        } elseif (($outcome['requirement'] ?? null) !== ($values['kind'] ?? null)) {
            $problems[] = 'the_restriction_is_not_what_the_rule_says';
        }

        $summary = trim((string) ($values['summary'] ?? '')) ?: trim((string) ($values['summary_ar'] ?? ''));

        if ($summary === '') {
            $problems[] = 'say_what_the_restriction_is';
        }

        $quantity = $values['quota_quantity'] ?? null;

        if (($quantity === null) !== (($values['quota_unit'] ?? null) === null)) {
            $problems[] = 'a_quota_is_a_quantity_and_a_unit_together';
        }

        if ($quantity !== null) {
            try {
                if (is_float($quantity) || BigDecimal::of((string) $quantity)->isNegative()) {
                    $problems[] = 'the_quota_is_not_a_quantity';
                }
            } catch (MathException) {
                $problems[] = 'the_quota_is_not_a_quantity';
            }
        }

        if (isset($values['effective_to']) && CarbonImmutable::parse((string) $values['effective_to'])->lt($from)) {
            $problems[] = 'the_end_is_before_the_start';
        }

        if ($problems !== [] || $version === null) {
            return [null, $problems];
        }

        /** @var ProductImportRestriction $row */
        $row = ProductImportRestriction::query()->create([
            'legal_entity_id' => (int) $file->legal_entity_id,
            'product_compliance_profile_id' => (int) $file->id,
            'kind' => $values['kind'],
            'legal_rule_version_id' => (int) $version->id,
            'summary' => $summary,
            'summary_ar' => $values['summary_ar'] ?? null,
            'quota_quantity' => $quantity === null ? null : (string) $quantity,
            'quota_unit' => $values['quota_unit'] ?? null,
            'effective_from' => $from->toDateString(),
            'effective_to' => $values['effective_to'] ?? null,
            'recorded_by' => (int) $by->id,
        ]);

        $this->audit->log('legal.product_import_restriction_recorded', $row, context: [
            'kind' => $row->kind, 'legal_rule_version_id' => (int) $version->id,
        ], actor: $by, companyId: (int) $file->company_id);

        return [$row, []];
    }

    /**
     * Record a report of harm.
     *
     * The audit trail gets the product, the date and the severity. The person is in the row, behind
     * its own permission, and nowhere else.
     *
     * @param  array<string, mixed>  $values
     * @return array{0: ProductAdverseEvent|null, 1: list<string>}
     */
    public function reportHarm(LegalEntity $entity, int $companyId, Product $product, array $values, User $by): array
    {
        $reported = CarbonImmutable::parse((string) ($values['reported_on'] ?? $this->clock->today($entity)->toDateString()));
        $problems = self::problemsWithTheHarm(['reported_on' => $reported->toDateString()] + $values);

        if ($problems !== []) {
            return [null, $problems];
        }

        $event = DB::transaction(function () use ($entity, $companyId, $product, $values, $reported, $by): ProductAdverseEvent {
            /** @var ProductAdverseEvent $row */
            $row = ProductAdverseEvent::query()->create([
                'legal_entity_id' => (int) $entity->id,
                'company_id' => $companyId,
                'product_id' => (int) $product->id,
                'reference' => CaseReference::next('product_adverse_events', 'AE', $entity),
                'reported_on' => $reported->toDateString(),
                'state' => ProductSafetyVocabulary::EVENT_RECORDED,
                'recorded_by' => (int) $by->id,
                ...array_intersect_key($values, array_flip([
                    'jurisdiction_id', 'occurred_on', 'source', 'severity', 'batch',
                    ...array_diff(ProductAdverseEvent::PERSONAL, ['assessment']),
                ])),
            ]);

            return $row;
        });

        $this->audit->log('legal.product_adverse_event_recorded', $event, context: [
            'product_id' => (int) $product->id,
            'severity' => $event->severity,
            'reported_on' => $event->reported_on?->toDateString(),
        ], actor: $by, companyId: $companyId);

        $this->news->ofAReport($event, $by);

        return [$event, []];
    }

    /**
     * Put right what an open report says about the harm, with why.
     *
     * How serious it was and where it happened are often not known on the first day, and a law may ask
     * for something because of either. What it says about the person is not touched here.
     *
     * @param  array<string, mixed>  $values
     * @return array{0: ProductAdverseEvent|null, 1: list<string>}
     */
    public function correct(ProductAdverseEvent $event, array $values, string $reason, User $by): array
    {
        $values = array_intersect_key($values, array_flip(self::CORRECTABLE));

        if (trim($reason) === '') {
            return [null, ['say_why']];
        }

        [$held, $problems, $changes] = DB::transaction(function () use ($event, $values, $reason, $by): array {
            // Two people correcting one report are judged one after the other, each on what it then says.
            $held = ProductAdverseEvent::query()->whereKey($event->getKey())->lockForUpdate()->firstOrFail();

            if ($held->isClosed()) {
                return [null, ['the_report_is_closed'], []];
            }

            $problems = self::problemsWithTheHarm($values + [
                'source' => $held->source,
                'severity' => $held->severity,
                'reported_on' => $held->reported_on->toDateString(),
                'occurred_on' => $held->occurred_on?->toDateString(),
            ]);

            if ($problems !== []) {
                return [null, $problems, []];
            }

            $changes = array_filter(Corrections::put($held, $values, []), is_array(...));

            if ($changes === []) {
                return [null, ['nothing_was_changed'], []];
            }

            $held->save();

            /** @var ProductAdverseEventChange $change */
            $change = ProductAdverseEventChange::query()->create([
                'legal_entity_id' => (int) $held->legal_entity_id,
                'product_adverse_event_id' => (int) $held->id,
                'changes' => $changes,
                'reason' => trim($reason),
                'recorded_by' => (int) $by->id,
                'recorded_at' => CarbonImmutable::now(),
            ]);

            $this->audit->log('legal.product_adverse_event_corrected', $held, $changes, [
                'legal_entity_id' => (int) $held->legal_entity_id,
                'product_adverse_event_change_id' => (int) $change->id,
            ], $by, companyId: (int) $held->company_id);

            return [$held, [], $changes];
        });

        if ($held !== null && array_intersect_key($changes, array_flip(self::COUNTED_FROM)) !== []) {
            $this->news->ofAReport($held, $by);
        }

        return [$held, $problems];
    }

    /**
     * Give somebody something to do about a report: ask the doctor, look at the batch, write to the
     * authority.
     *
     * The work stands on lists that more people read than the report, so it repeats nothing about the
     * person.
     *
     * @param  array{title: string, detail?: string|null, target_on?: string|null}  $values
     * @return array{0: Task|null, 1: list<string>}
     */
    public function assign(ProductAdverseEvent $event, array $values, User $to, User $by): array
    {
        if ($event->isClosed()) {
            return [null, ['the_report_is_closed']];
        }

        // Somebody who cannot open the report would be given a task they never see.
        if (WorkHolder::problems($to, (int) $event->legal_entity_id, (int) $event->company_id, Task::REPORT_ACTION) !== []) {
            return [null, ['this_person_cannot_open_the_case']];
        }

        if ($this->words->repeat($event, [$values['title'], $values['detail'] ?? null], $event, $by)) {
            return [null, ['these_words_say_something_about_the_person']];
        }

        return $this->tasks->openFor($event, Task::REPORT_ACTION, $values, $by, $to);
    }

    /**
     * Move a report along: under assessment, assessed with a conclusion, closed.
     *
     * @return array{0: ProductAdverseEvent|null, 1: list<string>}
     */
    public function moveReport(ProductAdverseEvent $event, string $to, ?string $assessment, User $by): array
    {
        if (! ProductSafetyVocabulary::eventMayMove((string) $event->state, $to)) {
            return [null, ['a_report_does_not_move_from_there_to_there']];
        }

        if ($to === ProductSafetyVocabulary::EVENT_CLOSED && Task::query()->forSubject($event)->whereIn('state', Task::LIVE)->exists()) {
            // Closed, it would say that the harm was dealt with while somebody is still asked to.
            return [null, ['somebody_still_has_work_to_do_on_it']];
        }

        // Closing a report nobody assessed is itself a conclusion, so it is written down as one.
        $concludes = $to === ProductSafetyVocabulary::EVENT_ASSESSED
            || ($to === ProductSafetyVocabulary::EVENT_CLOSED && $event->state !== ProductSafetyVocabulary::EVENT_ASSESSED);

        if ($concludes && trim((string) $assessment) === '') {
            return [null, ['an_assessment_needs_its_conclusion']];
        }

        $from = (string) $event->state;
        $event->state = $to;

        if ($concludes) {
            $event->assessment = trim((string) $assessment);
            $event->assessed_by = (int) $by->id;
            $event->assessed_at = CarbonImmutable::now();
        }

        $event->save();

        $this->audit->log('legal.product_adverse_event_moved', $event, [
            'state' => ['from' => $from, 'to' => $to],
        ], actor: $by, companyId: (int) $event->company_id);

        return [$event, []];
    }

    /**
     * What is wrong with what a report says about the harm. The whole of it is asked about, so that
     * correcting one day is held against the other one.
     *
     * @param  array<string, mixed>  $values
     * @return list<string>
     */
    private static function problemsWithTheHarm(array $values): array
    {
        $problems = [];

        if (! in_array($values['source'] ?? null, ProductSafetyVocabulary::EVENT_SOURCES, true)
            || ! in_array($values['severity'] ?? null, ProductSafetyVocabulary::SEVERITIES, true)) {
            $problems[] = 'say_who_reported_it_and_how_serious_it_was';
        }

        if (isset($values['occurred_on']) && CarbonImmutable::parse((string) $values['occurred_on'])->gt(CarbonImmutable::parse((string) $values['reported_on']))) {
            $problems[] = 'it_was_reported_before_it_happened';
        }

        if (isset($values['jurisdiction_id']) && ! Jurisdiction::query()->whereKey((int) $values['jurisdiction_id'])->exists()) {
            $problems[] = 'the_market_is_not_on_record';
        }

        return $problems;
    }
}
