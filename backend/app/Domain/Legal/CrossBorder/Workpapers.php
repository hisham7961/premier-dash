<?php

declare(strict_types=1);

namespace App\Domain\Legal\CrossBorder;

use App\Domain\Access\AuditLogger;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\Rules\RuleEvaluator;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Money\Money;
use App\Models\Approval;
use App\Models\IntercompanyArrangement;
use App\Models\LegalEntity;
use App\Models\LegalRuleVersion;
use App\Models\RelatedParty;
use App\Models\TransferPricingWorkpaper;
use App\Models\User;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Why a price between two related parties is one a stranger would have paid: drafted, tied to the
 * rules that ask for it, approved, and replaced by a new version when it changes.
 *
 * The transactions are copied out of the books as they stood, and nothing is copied back. The
 * platform holds no comparables and draws no conclusion: the benchmark is a paper somebody attached
 * and the conclusion is what somebody wrote.
 */
final readonly class Workpapers
{
    /** The columns somebody fills in, and may change until it is approved. */
    private const ARGUMENT = [
        'method', 'method_reason', 'tested_party', 'benchmark_source', 'benchmark_document_id',
        'range_unit', 'range_low', 'range_high', 'tested_result', 'conclusion',
    ];

    public function __construct(private AskedRules $rules, private ApprovalGate $approvals, private AuditLogger $audit) {}

    /**
     * Begin one, or the next version of one that was approved.
     *
     * @param  array<string, mixed>  $values
     * @return array{0: TransferPricingWorkpaper|null, 1: list<string>}
     */
    public function draft(LegalEntity $entity, array $values, User $by): array
    {
        $arrangement = ($values['intercompany_arrangement_id'] ?? null) === null ? null : IntercompanyArrangement::query()
            ->where('legal_entity_id', $entity->id)->find((int) $values['intercompany_arrangement_id']);
        $partyId = (int) ($arrangement?->related_party_id ?? $values['related_party_id'] ?? 0);
        $party = RelatedParty::query()->where('legal_entity_id', $entity->id)->authoritative()->whereNull('superseded_by_id')->find($partyId);
        $category = (string) ($arrangement?->kind ?? $values['category'] ?? '');

        $problems = array_keys(array_filter([
            'choose_who_it_is_with' => $party === null,
            'that_agreement_is_not_on_this_entity_s_record' => ($values['intercompany_arrangement_id'] ?? null) !== null && $arrangement === null,
            'say_what_was_priced' => ! in_array($category, CrossBorderVocabulary::WORKPAPER_CATEGORIES, true),
            'it_is_not_on_odoo_so_choose_an_agreement' => ($values['intercompany_arrangement_id'] ?? null) === null && EntityBooks::verifiedCompanies($entity) === [],
            ...array_fill_keys($this->problemsWithPapers($entity, $values), true),
        ]));

        if ($problems !== [] || $party === null) {
            return [null, $problems];
        }

        [$from, $to] = [CarbonImmutable::parse($values['period_from']), CarbonImmutable::parse($values['period_to'])];
        $before = TransferPricingWorkpaper::query()
            ->where('legal_entity_id', $entity->id)->where('related_party_id', $party->id)->where('category', $category)
            ->where('intercompany_arrangement_id', $arrangement?->id)
            ->whereDate('period_from', $from->toDateString())->whereDate('period_to', $to->toDateString())
            ->orderByDesc('version')->first();

        if ($before?->state === CrossBorderVocabulary::WORKPAPER_DRAFT) {
            return [null, ['there_is_already_a_draft_of_it']];
        }

        $row = new TransferPricingWorkpaper([
            'legal_entity_id' => (int) $entity->id,
            'related_party_id' => (int) $party->id,
            'intercompany_arrangement_id' => $arrangement?->id,
            'category' => $category,
            'period_from' => $from->toDateString(),
            'period_to' => $to->toDateString(),
            'version' => (int) ($before?->version ?? 0) + 1,
            'supersedes_id' => $before?->id,
            'state' => CrossBorderVocabulary::WORKPAPER_DRAFT,
            'drafted_by' => (int) $by->id,
        ]);

        return [DB::transaction(function () use ($row, $entity, $values, $before, $by): TransferPricingWorkpaper {
            // The next version starts from the argument of the one before it.
            $row->forceFill([
                ...($before === null ? [] : $before->only(self::ARGUMENT)),
                ...array_intersect_key($values, array_flip(self::ARGUMENT)),
                ...$this->asTheBooksStand($entity, $row),
            ])->save();
            $this->say('drafted', $row, $by);

            return $row->refresh();
        }), []];
    }

    /**
     * Change the argument, or read the books and the rules again.
     *
     * @param  array<string, mixed>  $values
     * @return array{0: TransferPricingWorkpaper|null, 1: list<string>}
     */
    public function revise(LegalEntity $entity, TransferPricingWorkpaper $row, array $values, User $by): array
    {
        $problems = array_keys(array_filter([
            'it_is_no_longer_a_draft' => $row->state !== CrossBorderVocabulary::WORKPAPER_DRAFT,
            ...array_fill_keys($this->problemsWithPapers($entity, [...$row->only(self::ARGUMENT), ...$values], $row->benchmark_document_id), true),
        ]));

        if ($problems !== []) {
            return [null, $problems];
        }

        $row->forceFill([
            ...array_intersect_key($values, array_flip(self::ARGUMENT)),
            ...$this->asTheBooksStand($entity, $row),
        ])->save();
        $this->say('revised', $row, $by);

        return [$row->refresh(), []];
    }

    /** @return array<string, mixed> what an approval is given on: the argument and every figure it is about */
    public static function payload(TransferPricingWorkpaper $row): array
    {
        return [
            'operation' => ApprovalOperation::TRANSFER_PRICING_APPROVE,
            'workpaper_id' => (int) $row->id,
            'version' => (int) $row->version,
            'category' => $row->category,
            'period' => [$row->period_from->toDateString(), $row->period_to->toDateString()],
            'method' => $row->method,
            'tested_party' => $row->tested_party,
            'range' => [$row->range_unit, $row->range_low, $row->range_high],
            'tested_result' => $row->tested_result,
            'conclusion' => $row->conclusion,
            'rule_version_ids' => $row->rule_version_ids,
            'transactions' => count($row->tested_transactions),
            'content' => hash('sha256', json_encode([
                $row->method_reason, $row->benchmark_source, $row->benchmark_document_id,
                // The database keeps the keys of an object in its own order.
                array_map(static function (array $one): array {
                    ksort($one);

                    return $one;
                }, $row->tested_transactions),
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)),
        ];
    }

    /** @return array{0: Approval|null, 1: list<string>} */
    public function requestApproval(LegalEntity $entity, TransferPricingWorkpaper $row, User $by): array
    {
        $problems = $this->problemsWithApproval($entity, $row);

        return $problems !== [] ? [null, $problems] : $this->approvals->request(
            ApprovalOperation::TRANSFER_PRICING_APPROVE,
            $by,
            self::payload($row),
            legalEntityId: (int) $row->legal_entity_id,
            subjectType: TransferPricingWorkpaper::class,
            subjectId: (int) $row->id,
            idempotencyKey: 'workpaper:'.$row->id.':'.$row->updated_at?->getTimestamp(),
        );
    }

    /** @return array{0: TransferPricingWorkpaper|null, 1: list<string>} */
    public function approve(LegalEntity $entity, TransferPricingWorkpaper $row, int $approvalId, User $by): array
    {
        $problems = $this->problemsWithApproval($entity, $row);

        if ($problems !== []) {
            return [null, $problems];
        }

        return DB::transaction(function () use ($row, $approvalId, $by): array {
            [$approval, $refused] = $this->approvals->consume(ApprovalOperation::TRANSFER_PRICING_APPROVE, $approvalId, $by, self::payload($row), 'workpaper:'.$row->id);

            if (! $approval instanceof Approval) {
                return [null, $refused];
            }

            $row->forceFill([
                'state' => CrossBorderVocabulary::WORKPAPER_APPROVED,
                'approval_id' => (int) $approval->id,
                'approved_by' => $approval->decided_by === null ? null : (int) $approval->decided_by,
                'approved_at' => CarbonImmutable::now(),
            ])->save();

            TransferPricingWorkpaper::query()->whereKey($row->supersedes_id)
                ->where('state', CrossBorderVocabulary::WORKPAPER_APPROVED)
                ->update(['state' => CrossBorderVocabulary::WORKPAPER_SUPERSEDED]);

            $this->say('approved', $row, $by);

            return [$row->refresh(), []];
        });
    }

    /** Whether the books or the agreement now say something other than what it was drawn up on. */
    public function hasDrifted(LegalEntity $entity, TransferPricingWorkpaper $row): bool
    {
        // `==`, because the database keeps the keys of an object in its own order.
        return $this->transactions($entity, $row) != $row->tested_transactions;
    }

    /** @return array{tested_transactions: list<array<string, mixed>>, rule_version_ids: list<int>} */
    private function asTheBooksStand(LegalEntity $entity, TransferPricingWorkpaper $row): array
    {
        return [
            'tested_transactions' => $this->transactions($entity, $row),
            'rule_version_ids' => $this->rulesThatAsk($entity, CarbonImmutable::parse($row->period_to)),
        ];
    }

    /**
     * What was priced: what was recorded under an agreement and what that came to, or else the
     * documents the two sides exchanged.
     *
     * The whole entity's books are read here, whoever drafts it. What a reader is then shown of it
     * is decided when it is shown.
     *
     * @return list<array{what: string, id: int|null, name: string|null, on: string|null, flow: string, currency: string, amount: string}>
     */
    private function transactions(LegalEntity $entity, TransferPricingWorkpaper $row): array
    {
        [$from, $to] = [CarbonImmutable::parse($row->period_from), CarbonImmutable::parse($row->period_to)];
        $arrangement = $row->intercompany_arrangement_id === null ? null
            : IntercompanyArrangement::query()->with('entries.shares')->findOrFail($row->intercompany_arrangement_id);

        if ($arrangement === null) {
            return RelatedDealings::rows((int) $entity->id, EntityBooks::verifiedCompanies($entity), $from, $to, (int) $row->related_party_id)
                ->where('what', 'document')->where('state', RelatedDealings::POSTED)
                ->orderBy('on_day')->orderBy('id')->get()
                ->map(static fn (object $one): array => [
                    'what' => 'document', 'id' => (int) $one->id, 'name' => $one->name, 'on' => substr((string) $one->on_day, 0, 10),
                    'flow' => ($one->reverses ? 'credit_' : '').$one->flow, 'currency' => (string) $one->currency_code,
                    'amount' => Money::fromDatabase($one->total, (string) $one->currency_code)->rounded()->toDecimalString(),
                ])->all();
        }

        $currency = (string) $arrangement->currency_code;
        $entries = $arrangement->entries
            ->filter(static fn ($one): bool => $one->entry_on->toDateString() >= $from->toDateString() && $one->entry_on->toDateString() <= $to->toDateString())
            ->sortBy([['entry_on', 'asc'], ['id', 'asc']])
            ->map(static fn ($one): array => [
                'what' => 'entry', 'id' => (int) $one->id, 'name' => null, 'on' => $one->entry_on->toDateString(),
                'flow' => $one->kind, 'currency' => $currency,
                'amount' => Money::fromDatabase($one->amount, $currency)->rounded()->toDecimalString(),
            ])->values()->all();
        $due = ArrangementFigures::due($arrangement, $from, $to);

        return $due instanceof Metric && $due->value instanceof Money ? [...$entries, [
            'what' => 'worked_out', 'id' => null, 'name' => null, 'on' => null, 'flow' => CrossBorderVocabulary::PAYMENT_OF[$arrangement->kind] ?? $arrangement->kind,
            'currency' => $currency, 'amount' => $due->value->rounded()->toDecimalString(),
        ]] : $entries;
    }

    /**
     * The approved rules of the entity's own country that speak about pricing between related
     * parties, and whose condition it meets.
     *
     * @return list<int>
     */
    private function rulesThatAsk(LegalEntity $entity, CarbonImmutable $on): array
    {
        $asked = $entity->jurisdiction_id === null ? [] : $this->rules->put(
            RuleOutcome::CROSS_BORDER_TREATMENT,
            static fn (LegalRuleVersion $version): bool => ($version->outcome['question'] ?? null) === CrossBorderVocabulary::TRANSFER_PRICING,
            [(int) $entity->jurisdiction_id], [], $entity, $on,
        )['asked'];

        return array_values(array_map(
            static fn (array $one): int => $one['rule_version_id'],
            array_filter($asked, static fn (array $one): bool => $one['answer'] === RuleEvaluator::YES),
        ));
    }

    /**
     * @param  array<string, mixed>  $values
     * @return list<string>
     */
    private function problemsWithPapers(LegalEntity $entity, array $values, ?int $benchmark = null): array
    {
        $low = $values['range_low'] ?? null;
        $high = $values['range_high'] ?? null;

        return [
            ...array_keys(array_filter([
                'a_range_has_two_ends_and_a_unit' => ($low === null) !== ($high === null)
                    || ($low !== null && (($values['range_unit'] ?? null) === null || BigDecimal::of((string) $high)->isLessThan((string) $low))),
            ])),
            ...CrossBorderRecords::problemsWithDocument($entity, ['legal_document_id' => $values['benchmark_document_id'] ?? null], $benchmark),
        ];
    }

    /** @return list<string> */
    private function problemsWithApproval(LegalEntity $entity, TransferPricingWorkpaper $row): array
    {
        $isEmpty = static fn (?string $text): bool => trim((string) $text) === '';

        return array_keys(array_filter([
            'it_is_no_longer_a_draft' => $row->state !== CrossBorderVocabulary::WORKPAPER_DRAFT,
            'say_which_method_and_why' => $row->method === null || $isEmpty($row->method_reason) || $row->tested_party === null,
            'it_rests_on_no_benchmark' => $isEmpty($row->benchmark_source) && $row->benchmark_document_id === null,
            'it_has_no_conclusion' => $isEmpty($row->conclusion),
            'it_cites_no_approved_rule' => $row->rule_version_ids === [],
            'there_is_nothing_in_it_to_price' => $row->tested_transactions === [],
            'the_books_have_changed_since' => $row->state === CrossBorderVocabulary::WORKPAPER_DRAFT && $this->hasDrifted($entity, $row),
        ]));
    }

    private function say(string $what, TransferPricingWorkpaper $row, User $by): void
    {
        $this->audit->log('legal.transfer_pricing_workpaper.'.$what, $row, [], [
            'legal_entity_id' => (int) $row->legal_entity_id, 'version' => (int) $row->version, 'category' => $row->category,
        ], $by);
    }
}
