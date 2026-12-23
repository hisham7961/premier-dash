<?php

declare(strict_types=1);

namespace App\Domain\Legal\Products;

use App\Domain\Access\AuditLogger;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Legal\Work\TaskBoard;
use App\Domain\Legal\Work\WorkHolder;
use App\Models\Approval;
use App\Models\InventoryLot;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\Product;
use App\Models\ProductAdverseEvent;
use App\Models\ProductRecall;
use App\Models\ProductRecallBatch;
use App\Models\ProductRecallEvent;
use App\Models\ProductRecallMarket;
use App\Models\ProductRecallText;
use App\Models\Task;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * A recall, or a corrective action in the field, run as a case inside this business.
 *
 * It holds what was decided, by whom, about which batches in which markets, and who has to do what.
 * It tells nobody. There is no transport behind any method here, a text for an authority or for
 * customers stops at `approved`, and the person who approved it takes it from there.
 */
final readonly class ProductRecalls
{
    public function __construct(
        private AuditLogger $audit,
        private ApprovalGate $approvals,
        private TaskBoard $tasks,
        private WordsAboutAPerson $words,
        private ProductCaseNews $news,
    ) {}

    /**
     * @param  array<string, mixed>  $values
     * @return array{0: ProductRecall|null, 1: list<string>}
     */
    public function open(LegalEntity $entity, int $companyId, Product $product, array $values, User $by): array
    {
        $problems = [];
        $markets = array_values(array_unique(array_map(intval(...), (array) ($values['jurisdiction_ids'] ?? []))));
        $batches = self::batchNames($values['batches'] ?? []);

        if (! in_array($values['kind'] ?? null, ProductSafetyVocabulary::RECALL_KINDS, true)) {
            $problems[] = 'say_whether_it_is_a_recall_or_a_field_action';
        }

        if (trim((string) ($values['title'] ?? '')) === '' || trim((string) ($values['reason'] ?? '')) === '') {
            $problems[] = 'a_recall_needs_a_title_and_a_reason';
        }

        if ($markets !== [] && Jurisdiction::query()->whereIn('id', $markets)->count() !== count($markets)) {
            $problems[] = 'the_market_is_not_on_record';
        }

        $eventId = $values['product_adverse_event_id'] ?? null;
        $report = $eventId === null ? null : ProductAdverseEvent::query()->whereKey((int) $eventId)
            ->where('product_id', $product->id)->where('legal_entity_id', $entity->id)->first();

        if ($eventId !== null && $report === null) {
            $problems[] = 'the_report_is_about_another_product';
        }

        // The case is read by many who may not read the report it began with.
        if ($problems === [] && $report !== null && $this->words->repeat($report, [$values['title'], $values['reason'], ...$batches], $report, $by)) {
            $problems[] = 'these_words_say_something_about_the_person';
        }

        if ($problems !== []) {
            return [null, $problems];
        }

        $recall = DB::transaction(function () use ($entity, $companyId, $product, $values, $markets, $batches, $eventId, $by): ProductRecall {
            /** @var ProductRecall $row */
            $row = ProductRecall::query()->create([
                'legal_entity_id' => (int) $entity->id,
                'company_id' => $companyId,
                'product_id' => (int) $product->id,
                'reference' => CaseReference::next('product_recalls', 'RC', $entity),
                'kind' => $values['kind'],
                'title' => trim((string) $values['title']),
                'reason' => trim((string) $values['reason']),
                'state' => ProductSafetyVocabulary::RECALL_OPEN,
                'product_adverse_event_id' => $eventId,
                'opened_by' => (int) $by->id,
                'opened_at' => CarbonImmutable::now(),
            ]);

            $this->reach($row, $markets, $batches);
            $this->note($row, 'opened', null, ProductSafetyVocabulary::RECALL_OPEN, (string) $row->reason, $by);

            return $row;
        });

        $this->audit->log('legal.product_recall_opened', $recall, context: [
            'product_id' => (int) $product->id,
            'kind' => $recall->kind,
            'markets' => $markets,
            'batches' => count($batches),
        ], actor: $by, companyId: $companyId);

        $this->news->ofARecall($recall, $by);

        return [$recall, []];
    }

    /**
     * Move the case, saying why.
     *
     * @return array{0: ProductRecall|null, 1: list<string>}
     */
    public function move(ProductRecall $recall, string $to, string $note, User $by): array
    {
        if (! ProductSafetyVocabulary::recallMayMove((string) $recall->state, $to)) {
            return [null, ['a_recall_does_not_move_from_there_to_there']];
        }

        if (trim($note) === '') {
            return [null, ['say_why']];
        }

        if ($this->tellsOfThePerson($recall, [$note], $by)) {
            return [null, ['these_words_say_something_about_the_person']];
        }

        $settles = in_array($to, [ProductSafetyVocabulary::RECALL_CLOSED, ProductSafetyVocabulary::RECALL_NOT_NEEDED], true);

        if ($settles && Task::query()->forSubject($recall)->whereIn('state', Task::LIVE)->exists()) {
            // Closing it with work outstanding would say the product was dealt with while somebody
            // is still being asked to deal with it.
            return [null, ['somebody_still_has_work_to_do_on_it']];
        }

        DB::transaction(function () use ($recall, $to, $note, $settles, $by): void {
            $from = (string) $recall->state;

            $recall->update(['state' => $to, 'settled_at' => $settles ? CarbonImmutable::now() : null]);
            $this->note($recall, 'moved', $from, $to, trim($note), $by);
        });

        $this->audit->log('legal.product_recall_moved', $recall, context: ['state' => $to], actor: $by, companyId: (int) $recall->company_id);

        if ($to === ProductSafetyVocabulary::RECALL_NOT_NEEDED) {
            // Nothing was taken back, so nothing follows from it either.
            $this->news->ofARecall($recall, $by);
        }

        return [$recall, []];
    }

    /**
     * Widen the case to more markets or batches. It never narrows: a batch that turned out to be
     * unaffected is said so in the history, where the reason for it can be read.
     *
     * @param  list<int>  $markets
     * @param  list<mixed>  $batches
     * @return array{0: ProductRecall|null, 1: list<string>}
     */
    public function extend(ProductRecall $recall, array $markets, array $batches, string $note, User $by): array
    {
        $markets = array_values(array_unique(array_map(intval(...), $markets)));
        $batches = self::batchNames($batches);

        if ($recall->settled_at !== null) {
            return [null, ['the_recall_is_settled']];
        }

        if ($markets === [] && $batches === []) {
            return [null, ['say_which_markets_or_batches']];
        }

        if ($markets !== [] && Jurisdiction::query()->whereIn('id', $markets)->count() !== count($markets)) {
            return [null, ['the_market_is_not_on_record']];
        }

        if (trim($note) === '') {
            return [null, ['say_why']];
        }

        if ($this->tellsOfThePerson($recall, [$note, ...$batches], $by)) {
            return [null, ['these_words_say_something_about_the_person']];
        }

        DB::transaction(function () use ($recall, $markets, $batches, $note, $by): void {
            $this->reach($recall, $markets, $batches);
            $this->note($recall, 'extended', null, null, trim($note), $by);
        });

        $this->audit->log('legal.product_recall_extended', $recall, context: [
            'markets' => $markets, 'batches' => count($batches),
        ], actor: $by, companyId: (int) $recall->company_id);

        if ($markets !== []) {
            $this->news->ofARecall($recall, $by);
        }

        return [$recall, []];
    }

    /**
     * Give somebody something to do about it.
     *
     * @param  array{title: string, detail?: string|null, target_on?: string|null}  $values
     * @return array{0: Task|null, 1: list<string>}
     */
    public function assign(ProductRecall $recall, array $values, User $to, User $by): array
    {
        if ($recall->settled_at !== null) {
            return [null, ['the_recall_is_settled']];
        }

        // Somebody who cannot open the case would be given a task they never see.
        if (WorkHolder::problems($to, (int) $recall->legal_entity_id, (int) $recall->company_id) !== []) {
            return [null, ['this_person_cannot_open_the_case']];
        }

        if ($this->tellsOfThePerson($recall, [$values['title'], $values['detail'] ?? null], $by)) {
            return [null, ['these_words_say_something_about_the_person']];
        }

        return $this->tasks->openFor($recall, Task::RECALL_ACTION, $values, $by, $to);
    }

    /**
     * Draft words for somebody outside.
     *
     * @return array{0: ProductRecallText|null, 1: list<string>}
     */
    public function draft(ProductRecall $recall, string $audience, string $language, string $body, User $by): array
    {
        $problems = [];

        if ($recall->settled_at !== null) {
            $problems[] = 'the_recall_is_settled';
        }

        if (! in_array($audience, ProductSafetyVocabulary::TEXT_AUDIENCES, true)) {
            $problems[] = 'say_who_the_text_is_for';
        }

        if (preg_match('/^[a-z]{2}$/', $language) !== 1) {
            $problems[] = 'the_language_is_not_a_language_code';
        }

        if (trim($body) === '') {
            $problems[] = 'the_text_is_empty';
        }

        if ($problems === [] && $this->tellsOfThePerson($recall, [$body], $by)) {
            $problems[] = 'these_words_say_something_about_the_person';
        }

        if ($problems !== []) {
            return [null, $problems];
        }

        /** @var ProductRecallText $text */
        $text = ProductRecallText::query()->create([
            'legal_entity_id' => (int) $recall->legal_entity_id,
            'product_recall_id' => (int) $recall->id,
            'audience' => $audience,
            'language' => $language,
            'body' => trim($body),
            'state' => ProductSafetyVocabulary::TEXT_DRAFT,
            'drafted_by' => (int) $by->id,
        ]);

        $this->audit->log('legal.product_recall_text_drafted', $text, context: [
            'audience' => $audience, 'language' => $language,
        ], actor: $by, companyId: (int) $recall->company_id);

        return [$text, []];
    }

    /** @return array<string, mixed> */
    public function payload(ProductRecallText $text): array
    {
        return [
            'operation' => ApprovalOperation::RECALL_TEXT_APPROVE,
            'recall_text_id' => (int) $text->id,
            'product_recall_id' => (int) $text->product_recall_id,
            'audience' => $text->audience,
            'language' => $text->language,
            // The words themselves. An approval of a draft is not an approval of what it became.
            'body' => $text->body,
        ];
    }

    /** @return array{0: Approval|null, 1: list<string>} */
    public function requestTextApproval(ProductRecallText $text, User $by): array
    {
        if ($text->state !== ProductSafetyVocabulary::TEXT_DRAFT) {
            return [null, ['this_text_is_no_longer_a_draft']];
        }

        // Asked again: more can have been written about the person since the words were drafted.
        if ($text->recall !== null && $this->tellsOfThePerson($text->recall, [$text->body], $by)) {
            return [null, ['these_words_say_something_about_the_person']];
        }

        return $this->approvals->request(
            ApprovalOperation::RECALL_TEXT_APPROVE,
            $by,
            $this->payload($text),
            legalEntityId: (int) $text->legal_entity_id,
            subjectType: ProductRecallText::class,
            subjectId: (int) $text->id,
            idempotencyKey: 'product_recall_text:'.$text->id,
        );
    }

    /**
     * Mark a text as approved for a person to use. Nothing is sent.
     *
     * @return array{0: ProductRecallText|null, 1: list<string>}
     */
    public function approveText(ProductRecallText $text, User $by, int $approvalId): array
    {
        if ($text->state !== ProductSafetyVocabulary::TEXT_DRAFT) {
            return [null, ['this_text_is_no_longer_a_draft']];
        }

        [$consumed, $problems] = $this->approvals->consume(
            ApprovalOperation::RECALL_TEXT_APPROVE, $approvalId, $by, $this->payload($text), reference: 'product_recall_text:'.$text->id,
        );

        if ($consumed === null) {
            return [null, $problems];
        }

        $text->update([
            'state' => ProductSafetyVocabulary::TEXT_APPROVED,
            'approval_id' => (int) $consumed->id,
            'approved_by' => (int) $by->id,
            'approved_at' => CarbonImmutable::now(),
        ]);

        $this->audit->log('legal.product_recall_text_approved', $text, context: [
            'audience' => $text->audience, 'approval_id' => (int) $consumed->id,
        ], actor: $by);

        return [$text, []];
    }

    /** @return array{0: ProductRecallText|null, 1: list<string>} */
    public function withdrawText(ProductRecallText $text, User $by): array
    {
        if ($text->state === ProductSafetyVocabulary::TEXT_WITHDRAWN) {
            return [null, ['this_text_is_no_longer_a_draft']];
        }

        $text->update(['state' => ProductSafetyVocabulary::TEXT_WITHDRAWN]);
        $this->audit->log('legal.product_recall_text_withdrawn', $text, actor: $by);

        return [$text, []];
    }

    /**
     * Whether words for this case repeat what the report it began with keeps about a person. A case
     * that began with no report has nobody to protect here.
     *
     * @param  list<string|null>  $texts
     */
    private function tellsOfThePerson(ProductRecall $recall, array $texts, User $by): bool
    {
        $report = $recall->product_adverse_event_id === null ? null : ProductAdverseEvent::query()->withoutCompanyScope()
            ->where('legal_entity_id', $recall->legal_entity_id)->find($recall->product_adverse_event_id);

        return $report instanceof ProductAdverseEvent && $this->words->repeat($report, $texts, $recall, $by);
    }

    /**
     * @param  list<int>  $markets
     * @param  list<string>  $batches
     */
    private function reach(ProductRecall $recall, array $markets, array $batches): void
    {
        foreach ($markets as $jurisdictionId) {
            ProductRecallMarket::query()->firstOrCreate(
                ['product_recall_id' => (int) $recall->id, 'jurisdiction_id' => $jurisdictionId],
                ['legal_entity_id' => (int) $recall->legal_entity_id],
            );
        }

        foreach ($batches as $batch) {
            ProductRecallBatch::query()->firstOrCreate(
                ['product_recall_id' => (int) $recall->id, 'batch' => $batch],
                [
                    'legal_entity_id' => (int) $recall->legal_entity_id,
                    // The lot of that name for this very product, where the books keep one. A lot
                    // name alone repeats between products and between accounts.
                    'inventory_lot_id' => InventoryLot::query()
                        ->where('product_id', $recall->product_id)
                        ->where('name', $batch)
                        ->value('id'),
                ],
            );
        }
    }

    private function note(ProductRecall $recall, string $action, ?string $from, ?string $to, string $note, User $by): void
    {
        ProductRecallEvent::query()->create([
            'legal_entity_id' => (int) $recall->legal_entity_id,
            'product_recall_id' => (int) $recall->id,
            'action' => $action,
            'from_state' => $from,
            'to_state' => $to,
            'note' => $note,
            'actor_id' => (int) $by->id,
            'occurred_at' => CarbonImmutable::now(),
        ]);
    }

    /** @return list<string> */
    private static function batchNames(mixed $batches): array
    {
        return array_values(array_unique(array_filter(array_map(
            static fn ($batch): string => mb_substr(trim((string) $batch), 0, 96),
            is_array($batches) ? $batches : [],
        ), static fn (string $batch): bool => $batch !== '')));
    }
}
