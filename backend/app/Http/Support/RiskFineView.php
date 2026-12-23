<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Access\Book;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Legal\Cases\CaseVocabulary;
use App\Domain\Legal\CrossBorder\ReadableBooks;
use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\Risk\FinePayments;
use App\Domain\Legal\Risk\RiskDisclosure;
use App\Domain\Legal\Risk\RiskFines;
use App\Domain\Legal\Risk\RiskMoney;
use App\Domain\Legal\Tax\FinesOnTaxes;
use App\Domain\Legal\Tax\TaxDomain;
use App\Domain\Legal\Tax\TaxType;
use App\Models\Jurisdiction;
use App\Models\LegalCase;
use App\Models\LegalCaseRisk;
use App\Models\LegalCost;
use App\Models\LegalEntityRegistration;
use App\Models\LegalObligation;
use App\Models\LegalRisk;
use App\Models\LegalRiskFine;
use App\Models\LegalTaxLiabilityEvent;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

/**
 * What an authority decided about the fine of a risk, as one reader is given it: what stands, what it took
 * over from, what waits for somebody else, and what was paid.
 *
 * Amounts go to whoever may see amounts, and what a paper is called and why it was recorded to whoever may
 * read who a matter is with. The rest of a decision is there for every reader of the register.
 */
final readonly class RiskFineView
{
    private const RELATIONS = ['recorder:id,name', 'approval.requester:id,name', 'approval.decider:id,name', 'replaces'];

    public function __construct(
        private RiskFines $fines,
        private FinesOnTaxes $taxes,
        private ReadableBooks $books,
        private RecordNames $names,
        private ApprovalGate $approvals,
    ) {}

    /** @return array<string, mixed> */
    public function of(LegalRisk $risk, RiskDisclosure $disclosure, User $reader): array
    {
        $rows = LegalRiskFine::query()->where('legal_risk_id', $risk->id)->with(self::RELATIONS)->orderByDesc('id')->get();
        $standing = $rows->firstWhere('state', LegalRiskFine::STANDS);
        $waiting = $rows->firstWhere('state', LegalRiskFine::WAITING);
        $shown = $this->shown($rows, $disclosure, $reader);
        $isHere = $standing !== null && ! $standing->on_tax_register;
        $payments = $isHere ? FinePayments::of($standing) : new Collection;
        $left = $isHere ? FinePayments::left($standing) : null;
        $writes = self::writes($disclosure, $reader);

        return [
            'standing' => $standing === null ? null : $shown[$standing->id],
            'waiting' => $waiting === null ? null : $shown[$waiting->id],
            'earlier' => $rows->whereNotIn('state', [LegalRiskFine::STANDS, LegalRiskFine::WAITING])
                ->map(static fn (LegalRiskFine $row): array => $shown[$row->id])->values()->all(),
            // A fine on a tax is paid on the register of that tax, and what is left of it is said there.
            'left' => $disclosure->exposure ? $left : null,
            'payments' => $disclosure->exposure ? $payments->map(self::payment(...))->values()->all() : [],
            'withheld' => ! $disclosure->exposure,
            'may' => [
                'record' => $writes && self::takesADecision($risk, $rows, $reader),
                'pay' => $writes && $isHere && $left?->money()?->isPositive() === true,
                'loosen' => $writes && $payments->isNotEmpty(),
                'put_on_its_tax' => $writes && self::onTaxes($reader) && $isHere && $waiting === null && $payments->isEmpty()
                    && $this->books->withWhatWasKept($risk->legalEntity()->firstOrFail()) !== [],
            ],
        ];
    }

    /**
     * The risks of a case on which the fine its decision set can be recorded, once there is a decision,
     * each with what a later decision has to know of the one that stands.
     *
     * @return list<array{id: int, title: ?string, title_ar: ?string, to: ?string, standing: array{currency: string, on_a_tax: bool}|null}>
     */
    public function placesFor(LegalCase $case, RiskDisclosure $disclosure, User $reader): array
    {
        if (! in_array((string) $case->stage, [CaseVocabulary::DECIDED, CaseVocabulary::SETTLED], true) || ! self::writes($disclosure, $reader)) {
            return [];
        }

        $open = LegalRisk::query()
            ->whereIn('id', LegalCaseRisk::query()->where('legal_case_id', $case->id)->select('legal_risk_id'))
            ->with('fines')->orderBy('id')->get()
            ->filter(static fn (LegalRisk $risk): bool => self::takesADecision($risk, $risk->fines, $reader));
        $names = $this->names->of('risk', $open->modelKeys(), $reader);

        return $open->map(static function (LegalRisk $risk) use ($names): array {
            $standing = $risk->fines->firstWhere('state', LegalRiskFine::STANDS);

            return [
                'id' => (int) $risk->id,
                ...($names[(int) $risk->id] ?? ['title' => null, 'title_ar' => null, 'to' => null]),
                'standing' => $standing === null ? null : ['currency' => (string) $standing->currency, 'on_a_tax' => $standing->on_tax_register],
            ];
        })->values()->all();
    }

    /**
     * What the decision of one case set, with the risk each amount is on.
     *
     * @return list<array<string, mixed>>
     */
    public function onCase(LegalCase $case, RiskDisclosure $disclosure, User $reader): array
    {
        $rows = LegalRiskFine::query()->where('legal_case_id', $case->id)->with(self::RELATIONS)->orderByDesc('id')->get();
        $shown = $this->shown($rows, $disclosure, $reader);
        $risks = $this->names->of('risk', $rows->pluck('legal_risk_id')->map(static fn (int|string $id): int => (int) $id)->all(), $reader);

        return $rows->map(static fn (LegalRiskFine $row): array => [
            ...$shown[$row->id], 'risk' => ['id' => (int) $row->legal_risk_id, ...($risks[(int) $row->legal_risk_id] ?? ['title' => null, 'title_ar' => null, 'to' => null])],
        ])->values()->all();
    }

    /**
     * What there is to choose from when a decision is recorded: the papers aside, which have their own lists.
     *
     * @return array<string, mixed>
     */
    public function offer(LegalRisk $risk, RiskDisclosure $disclosure, User $reader): array
    {
        $entity = $risk->legalEntity()->firstOrFail();
        $duty = $risk->obligation()->with(['rule:id,key', 'determinedByVersion:id,outcome', 'dueByVersion:id,outcome'])->first();
        $standing = $this->fines->standing($risk);
        $onTaxes = self::onTaxes($reader);
        $books = $onTaxes ? $this->books->withWhatWasKept($entity) : [];

        return [
            // Without a number where they are the entity's own, and then no company is named with the decision.
            'books' => array_map(EntityBooks::told(...), $books),
            'taxes' => array_map(static fn (string $tax): array => ['key' => $tax, 'label' => TaxDomain::label($tax), 'label_ar' => TaxDomain::labelAr($tax)], TaxDomain::CHARGED),
            'places' => Jurisdiction::query()->whereKey([
                ...array_filter([$risk->jurisdiction_id, $duty?->jurisdiction_id, $entity->jurisdiction_id]),
                ...LegalEntityRegistration::query()->where('legal_entity_id', $entity->id)->whereNotNull('jurisdiction_id')->distinct()->pluck('jurisdiction_id')->all(),
            ])->orderBy('name')->get(['id', 'name', 'name_ar'])->map(static fn (Jurisdiction $place): array => [
                'id' => (int) $place->id, 'name' => $place->name, 'name_ar' => $place->name_ar,
            ])->values()->all(),
            // Where it can be read off the duty this belongs to, nobody has to type it again.
            'starts_with' => [
                'company_id' => count($books) === 1 ? Book::of($books[0])->companyId : null,
                'jurisdiction_id' => $risk->jurisdiction_id ?? $duty?->jurisdiction_id ?? $entity->jurisdiction_id,
                'tax' => self::taxOf($duty),
                'period_from' => $duty?->period_start?->toDateString(),
                'period_to' => $duty?->period_end?->toDateString(),
                'currency' => $risk->penalty_currency ?? ($books === [] ? null : EntityBooks::currencyOf($books[0])),
            ],
            'penalties' => $books === [] ? [] : $this->taxes->loose($entity)->load('jurisdiction')->map(self::penalty(...))->values()->all(),
            'payments' => $standing === null || $standing->on_tax_register || ! $disclosure->exposure ? [] : FinePayments::loose($standing)->map(self::payment(...))->values()->all(),
            'may_use_the_tax_registers' => $onTaxes,
        ];
    }

    private static function writes(RiskDisclosure $disclosure, User $reader): bool
    {
        return $disclosure->exposure && $reader->hasPermission(Permissions::LEGAL_MANAGE_OBLIGATIONS);
    }

    private static function onTaxes(User $reader): bool
    {
        return $reader->hasPermission(Permissions::TAX_PREPARE_CALCULATIONS);
    }

    /**
     * Whether a decision about its fine can be recorded now, by somebody who may write here.
     *
     * @param  Collection<int, LegalRiskFine>  $rows  all of those it has
     */
    private static function takesADecision(LegalRisk $risk, Collection $rows, User $reader): bool
    {
        $standing = $rows->firstWhere('state', LegalRiskFine::STANDS);

        return ! $risk->isProposal() && ! $rows->contains('state', LegalRiskFine::WAITING)
            && ($standing === null ? ! $risk->isClosed() : (! $standing->on_tax_register || self::onTaxes($reader)));
    }

    /**
     * @param  Collection<int, LegalRiskFine>  $rows
     * @return array<int, array<string, mixed>>
     */
    private function shown(Collection $rows, RiskDisclosure $disclosure, User $reader): array
    {
        $ids = static fn (string $column): array => $rows->pluck($column)->filter()->map(static fn (int|string $id): int => (int) $id)->values()->all();
        $papers = $this->names->of('document', $ids('document_id'), $reader);
        $letters = $this->names->of('letter', $ids('correspondence_id'), $reader);
        $cases = $this->names->of('case', $ids('legal_case_id'), $reader);
        $shown = [];

        foreach ($rows as $row) {
            $paper = match (true) {
                $row->document_id !== null => self::named('document', (int) $row->document_id, $papers),
                $row->correspondence_id !== null => self::named('letter', (int) $row->correspondence_id, $letters),
                default => ['kind' => 'named', 'id' => null, 'title' => $disclosure->parties ? $row->paper : null, 'title_ar' => $disclosure->parties ? $row->paper : null, 'to' => null],
            };

            $shown[$row->id] = [
                'id' => (int) $row->id,
                'state' => (string) $row->state,
                'amount' => $disclosure->exposure ? Metric::ok($row->money()) : null,
                'currency' => $disclosure->exposure ? (string) $row->currency : null,
                'amount_withheld' => ! $disclosure->exposure,
                'decided_on' => $row->decided_on->toDateString(),
                'due_on' => $row->due_on?->toDateString(),
                'reference' => $disclosure->parties ? $row->reference : null,
                'reason' => $disclosure->parties ? $row->reason : null,
                'words_withheld' => ! $disclosure->parties,
                'paper' => $paper,
                // What the risk said until then. An estimate stays an estimate.
                'was' => $disclosure->exposure && ($row->was['basis'] ?? null) !== null
                    ? ['figure' => RiskMoney::before($row->was), 'basis' => $row->was['basis'], 'imposed_on' => $row->was['imposed_on'] ?? null]
                    : null,
                'case' => $row->legal_case_id === null ? null : self::named('case', (int) $row->legal_case_id, $cases),
                'on_a_tax' => $row->on_tax_register,
                'tax' => $row->on_tax_register ? self::tax($this->taxes->eventOf($row)) : null,
                'asks_for_less' => $row->lowers,
                'recorded_by' => $row->recorder?->name,
                'recorded_at' => $row->recorded_at?->toIso8601String(),
                'request' => $row->approval === null ? null : [
                    'id' => (int) $row->approval->id,
                    'asked_by' => $row->approval->requester?->name,
                    'you_asked' => (int) $row->approval->requested_by === (int) $reader->id,
                    'may_decide' => $row->approval->isPending() && $this->approvals->mayAnswer($reader, $row->approval),
                    'decided_by' => $row->approval->decider?->name,
                    'decided_at' => $row->approval->decided_at?->toIso8601String(),
                    'is_of_the_tax' => $row->approval->operation !== ApprovalOperation::RISK_FINE_LOWER,
                ],
            ];
        }

        return $shown;
    }

    /**
     * @param  array<int, array{title: ?string, title_ar: ?string, to: ?string}>  $known
     * @return array{kind: string, id: int, title: ?string, title_ar: ?string, to: ?string}
     */
    private static function named(string $kind, int $id, array $known): array
    {
        return ['kind' => $kind, 'id' => $id, ...($known[$id] ?? ['title' => null, 'title_ar' => null, 'to' => null])];
    }

    /** @return array<string, mixed>|null the tax it is owed on, for whoever reaches those books */
    private static function tax(?LegalTaxLiabilityEvent $event): ?array
    {
        $event?->loadMissing('jurisdiction');

        return $event === null ? null : [
            'label' => TaxDomain::label((string) $event->tax_domain),
            'label_ar' => TaxDomain::labelAr((string) $event->tax_domain),
            'place' => $event->jurisdiction?->name,
            'place_ar' => $event->jurisdiction?->name_ar,
            'period' => ['from' => $event->period_from->toDateString(), 'to' => $event->period_to->toDateString()],
            'company_id' => $event->book()->companyId,
        ];
    }

    /** @return array<string, mixed> */
    private static function penalty(LegalTaxLiabilityEvent $event): array
    {
        return [
            'id' => (int) $event->id,
            ...(array) self::tax($event),
            'amount' => $event->money()->toResponseString(),
            'currency' => (string) $event->currency_code,
            'happened_on' => $event->happened_on->toDateString(),
            'reference' => $event->reference,
        ];
    }

    /** @return array<string, mixed> */
    private static function payment(LegalCost $cost): array
    {
        return [
            'id' => (int) $cost->id,
            'amount' => Metric::ok($cost->money()),
            'on' => ($cost->incurred_on ?? $cost->due_on)?->toDateString(),
            // Agreed to be paid on a later day, and not paid yet.
            'is_still_to_pay' => $cost->incurred_on === null,
            'reference' => $cost->reference,
            'recorded_by' => $cost->recorder?->name,
        ];
    }

    /** The tax the rule behind a duty speaks of, where it is one that can be owed. */
    private static function taxOf(?LegalObligation $duty): ?string
    {
        $version = $duty?->determinedByVersion ?? $duty?->dueByVersion;
        $tax = $version === null ? null : TaxType::of((array) $version->outcome, (string) $duty?->rule?->key);

        return in_array($tax, TaxDomain::CHARGED, true) ? $tax : null;
    }
}
