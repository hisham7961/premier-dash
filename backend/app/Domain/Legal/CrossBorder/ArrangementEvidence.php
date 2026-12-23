<?php

declare(strict_types=1);

namespace App\Domain\Legal\CrossBorder;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permissions;
use App\Domain\Legal\Documents\DocumentDisclosure;
use App\Domain\Money\Money;
use App\Models\IntercompanyArrangement;
use App\Models\IntercompanyArrangementEvidence as Paper;
use App\Models\Invoice;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use App\Models\Payment as MirroredPayment;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * The papers behind an agreement: uploaded documents and rows of the books, side by side.
 *
 * A paper of the other side is one of the owner's entities showing another its file. It is asked
 * for through {@see TwoSides} each time it is read, so the row stays and its content goes the
 * moment the two are no longer linked.
 */
final readonly class ArrangementEvidence
{
    public const DOCUMENT = 'document';

    public const INVOICE = 'invoice';

    public const PAYMENT = 'payment';

    /** @var list<string> */
    public const WHAT = [self::DOCUMENT, self::INVOICE, self::PAYMENT];

    /** What is said where a paper an agreement needs is not there. */
    public const ABSENT = [
        CrossBorderVocabulary::EVIDENCE_CONTRACT => 'there_is_no_contract_on_file',
        CrossBorderVocabulary::EVIDENCE_RATE_BENCHMARK => 'nothing_shows_a_stranger_would_pay_that_rate',
        CrossBorderVocabulary::EVIDENCE_SERVICE_RENDERED => 'nothing_shows_the_service_was_rendered',
        CrossBorderVocabulary::EVIDENCE_ALLOCATION_BASIS => 'nothing_shows_how_the_shares_were_counted',
    ];

    private const COLUMN = [self::DOCUMENT => 'legal_document_id', self::INVOICE => 'invoice_id', self::PAYMENT => 'payment_id'];

    public function __construct(private TwoSides $sides, private ReadableBooks $books, private AuditLogger $audit) {}

    /**
     * @param  array{purpose: string, side: string, what: string, id: int, note?: string|null}  $values
     * @return array{0: Paper|null, 1: list<string>}
     */
    public function attach(LegalEntity $entity, IntercompanyArrangement $row, array $values, User $by): array
    {
        [$what, $id] = [$values['what'], (int) $values['id']];
        $isOurs = $values['side'] === CrossBorderVocabulary::OURS;
        $open = $isOurs ? null : $this->otherSide($entity, $row);

        $problems = array_keys(array_filter([
            'the_other_side_is_not_open' => ! $isOurs && $open === null,
            'the_paper_is_not_in_that_file' => ($isOurs || $open !== null) && $this->find($entity, $open, $what, $id) === null,
            'it_is_already_there_for_that' => Paper::query()->where('intercompany_arrangement_id', $row->id)
                ->where('purpose', $values['purpose'])->where(self::COLUMN[$what], $id)->exists(),
        ]));

        if ($problems !== []) {
            return [null, $problems];
        }

        $paper = $row->evidence()->create([
            'legal_entity_id' => (int) $row->legal_entity_id,
            'purpose' => $values['purpose'],
            'side' => $values['side'],
            self::COLUMN[$what] => $id,
            'note' => $values['note'] ?? null,
            'recorded_by' => (int) $by->id,
        ]);

        $this->say('attached', $row, $paper, $by);

        return [$paper, []];
    }

    public function detach(IntercompanyArrangement $row, Paper $paper, User $by): void
    {
        $this->say('detached', $row, $paper, $by);
        $paper->delete();
    }

    /**
     * Every paper, in the same shape whether or not this reader may know what it is.
     *
     * @return list<array<string, mixed>>
     */
    public function rows(LegalEntity $entity, IntercompanyArrangement $row, User $reader): array
    {
        $open = $this->otherSide($entity, $row);

        return $row->evidence->sortBy('id')->map(function (Paper $paper) use ($entity, $open, $reader): array {
            [$what, $id] = self::target($paper);
            $isOurs = $paper->side === CrossBorderVocabulary::OURS;
            $found = $isOurs || $open !== null ? $this->find($entity, $isOurs ? null : $open, $what, $id) : null;

            return [
                'id' => (int) $paper->id,
                'purpose' => $paper->purpose,
                'side' => $paper->side,
                'what' => $what,
                'withheld' => $found === null,
                ...($found === null
                    ? ['target_id' => null, 'name' => null, 'name_ar' => null, 'reference' => null, 'on' => null, 'amount' => null, 'note' => null]
                    : [...self::shown($found, $reader), 'note' => $paper->note]),
            ];
        })->values()->all();
    }

    /**
     * What this kind of agreement still has no paper for in this entity's own file.
     *
     * A paper the other side keeps is not counted. Each entity answers for its own file, and one
     * that rests on somebody else's is empty on the day the two are no longer linked.
     *
     * @param  Collection<int, Paper>  $papers
     * @return list<string>
     */
    public static function missing(IntercompanyArrangement $row, Collection $papers): array
    {
        $held = $papers->where('side', CrossBorderVocabulary::OURS)->pluck('purpose')->all();

        return array_values(array_diff(CrossBorderVocabulary::EVIDENCE_NEEDED[$row->kind], $held));
    }

    /** @return array{relationship: mixed, theirs: LegalEntity, links: mixed}|null */
    private function otherSide(LegalEntity $entity, IntercompanyArrangement $row): ?array
    {
        $other = $row->party?->counterparty_legal_entity_id;

        return $this->sides->open($entity, $other === null ? null : (int) $other);
    }

    /** @param  array{theirs: LegalEntity}|null  $open  the other side, or null for our own */
    private function find(LegalEntity $entity, ?array $open, string $what, int $id): LegalDocument|Invoice|MirroredPayment|null
    {
        $whose = $open['theirs'] ?? $entity;

        if ($what === self::DOCUMENT) {
            return $open === null
                ? LegalDocument::query()->openToWhoeverAsks()->where('legal_entity_id', $entity->id)->find($id)
                : $this->sides->document((int) $whose->id, $id);
        }

        // On the other side only what is between the two is theirs to show us.
        if ($open !== null && IntercompanyLedgers::rowOf($whose, $entity, $what === self::INVOICE ? 'document' : 'payment', $id) === null) {
            return null;
        }

        $model = $what === self::INVOICE ? Invoice::class : MirroredPayment::class;

        return $model::query()->withoutCompanyScope()->whereIn('company_id', $this->books->of($whose))->find($id);
    }

    /** @return array{0: string, 1: int} */
    private static function target(Paper $paper): array
    {
        return match (true) {
            $paper->legal_document_id !== null => [self::DOCUMENT, (int) $paper->legal_document_id],
            $paper->invoice_id !== null => [self::INVOICE, (int) $paper->invoice_id],
            default => [self::PAYMENT, (int) $paper->payment_id],
        };
    }

    /** @return array<string, mixed> */
    private static function shown(LegalDocument|Invoice|MirroredPayment $found, User $reader): array
    {
        if ($found instanceof LegalDocument) {
            $seen = DocumentDisclosure::visibleTo($reader)->payload($found);

            return [
                'target_id' => $seen['id'], 'name' => $seen['title'], 'name_ar' => $seen['title_ar'],
                'reference' => $seen['reference'], 'on' => $seen['issued_on'], 'amount' => null,
            ];
        }

        $isAPayment = $found instanceof MirroredPayment;
        $total = $isAPayment ? $found->amount : $found->amount_total;

        return [
            'target_id' => (int) $found->id,
            'name' => $found->name,
            'name_ar' => $found->name,
            'reference' => $isAPayment ? $found->memo : $found->ref,
            'on' => ($isAPayment ? $found->date : ($found->invoice_date ?? $found->date))?->toDateString(),
            'amount' => $reader->hasPermission(Permissions::FINANCE_VIEW)
                ? Money::fromDatabase($total, (string) $found->currency_code)->jsonSerialize() : null,
        ];
    }

    private function say(string $what, IntercompanyArrangement $row, Paper $paper, User $by): void
    {
        $this->audit->log('legal.intercompany_arrangement.evidence_'.$what, $row, [], [
            'legal_entity_id' => (int) $row->legal_entity_id, 'evidence_id' => (int) $paper->id,
            'purpose' => $paper->purpose, 'side' => $paper->side,
        ], $by);
    }
}
