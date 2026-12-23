<?php

declare(strict_types=1);

namespace App\Providers\Legal;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Intelligence\CashFlow\Horizon;
use App\Domain\Intelligence\CashFlow\LegalPayment;
use App\Domain\Intelligence\CashFlow\LegalPaymentSource;
use App\Domain\Legal\Capabilities\CapabilityRegister;
use App\Domain\Legal\Capabilities\CapabilityStates;
use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\Modules\ComplianceModuleRegistry;
use App\Domain\Legal\Modules\Cost\LegalCostVocabulary;
use App\Domain\Legal\RecordPage;
use App\Domain\Legal\Risk\FinePayments;
use App\Models\LegalCost;
use App\Models\LegalEntity;
use App\Models\LegalRiskFine;
use Illuminate\Support\Facades\DB;

/**
 * The legal costs and fines a cash statement has to name, from the registers each company keeps of them.
 *
 * Each belongs to a company at law and a statement is about sets of books. Where all the books of
 * that company are in the statement it is counted once. Where some of them are not, it is named and
 * not counted, because nothing says which of them will pay it.
 *
 * Of a fine what is left is named here. What was paid is gone, and what is put down to be paid on a day
 * of its own is one of the costs. A fine on a tax reaches the statement with the taxes.
 */
final readonly class LegalCostsInCash implements LegalPaymentSource
{
    public function __construct(private LegalEntityContext $entities, private CapabilityStates $states) {}

    /** @return list<LegalPayment> */
    public function agreed(MetricContext $context, Horizon $horizon): array
    {
        if ($context->user === null && ! $context->answersOnNobodysBehalf()) {
            return [];
        }

        $books = $this->booksOf($context);
        // Turning a part of the center off ends nothing that is owed. Only the way to its page goes.
        $costs = $this->states->awake('cases', array_keys($books));
        $fines = $this->states->awake(CapabilityRegister::RISKS, array_keys($books));
        $until = $horizon->to()->toDateString();
        $found = [];

        foreach ($books as $id => $own) {
            // One company at a time, by its number: the reader holds its books, or nobody is asking.
            array_push($found, ...$this->entities->runOnly($id, fn (): array => $this->of($id, [
                ...self::linkedWhere(in_array($id, $costs, true), self::costs($id, $until)),
                ...self::linkedWhere(in_array($id, $fines, true), self::fines($id, $until)),
            ], $own, $context, $horizon, count($found))));
        }

        return $found;
    }

    /**
     * @param  list<array{key: string, label: string, label_ar: string, amount: Metric, on: ?string, page: string}>  $owed
     * @return list<array{key: string, label: string, label_ar: string, amount: Metric, on: ?string, page: ?string}>
     */
    private static function linkedWhere(bool $isOpen, array $owed): array
    {
        return $isOpen ? $owed : array_map(static fn (array $one): array => [...$one, 'page' => null], $owed);
    }

    /**
     * @param  list<array{key: string, label: string, label_ar: string, amount: Metric, on: ?string, page: ?string}>  $owed
     * @param  list<int>  $books
     * @return list<LegalPayment> as this reader may have them, in the order they are to be paid
     */
    private function of(int $id, array $owed, array $books, MetricContext $context, Horizon $horizon, int $position): array
    {
        $entity = $owed === [] ? null : LegalEntity::query()->find($id);
        $mayRead = $context->can(Permissions::LEGAL_VIEW) && $context->can(Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE);
        $from = $horizon->from->toDateString();
        usort($owed, static fn (array $one, array $next): int => [$one['on'] === null, $one['on']] <=> [$next['on'] === null, $next['on']]);

        return array_map(static fn (array $one, int $at): LegalPayment => new LegalPayment(
            key: $mayRead ? $one['key'] : 'cost-'.($position + $at),
            label: $mayRead ? $one['label'] : 'A legal cost',
            labelAr: $mayRead ? $one['label_ar'] : 'تكلفة قانونية',
            entity: $mayRead ? (string) $entity?->displayName('en') : '',
            entityAr: $mayRead ? (string) $entity?->displayName('ar') : '',
            companyId: EntityBooks::ratesOf($books, $context->reportingCurrency),
            amount: $mayRead ? $one['amount'] : Metric::unavailable(
                Unavailable::NOT_PERMITTED,
                'What a legal cost comes to needs the permission to see legal amounts.',
                [],
                'الاطلاع على مبلغ تكلفة قانونية يحتاج إلى صلاحية رؤية المبالغ القانونية.',
            ),
            on: $one['on'],
            standing: match (true) {
                array_diff($books, $context->companyIds) !== [] => LegalPayment::NOT_ALL_BOOKS_HERE,
                $one['on'] === null => LegalPayment::NO_DAY_KNOWN,
                $one['on'] < $from => LegalPayment::PAYMENT_NOT_RECORDED,
                default => LegalPayment::OWED,
            },
            page: $mayRead && $one['page'] !== null ? RecordPage::of($one['page'], $id) : null,
        ), $owed, array_keys($owed));
    }

    /** @return list<array{key: string, label: string, label_ar: string, amount: Metric, on: string, page: string}> what is agreed and falls due by that day */
    private static function costs(int $id, string $until): array
    {
        $labels = array_column(LegalCostVocabulary::categoryLabels(), null, 'value');

        return LegalCost::query()->committed()
            ->where('legal_entity_id', $id)->whereNotNull('due_on')->whereDate('due_on', '<=', $until)
            ->orderBy('due_on')->orderBy('id')->get()
            ->map(static fn (LegalCost $cost): array => [
                'key' => 'cost:'.$cost->id,
                'label' => $labels[$cost->category]['label'],
                'label_ar' => $labels[$cost->category]['label_ar'],
                'amount' => Metric::ok($cost->money()),
                'on' => $cost->due_on->toDateString(),
                'page' => '/legal/controls/'.ComplianceModuleRegistry::LEGAL_COST_FORECAST,
            ])->values()->all();
    }

    /** @return list<array{key: string, label: string, label_ar: string, amount: Metric, on: ?string, page: string}> what is left of the fines that stand and are on no tax */
    private static function fines(int $id, string $until): array
    {
        $owed = [];

        foreach (LegalRiskFine::query()->standing()
            ->where('legal_entity_id', $id)->where('on_tax_register', false)
            ->where(static fn ($due) => $due->whereNull('due_on')->orWhereDate('due_on', '<=', $until))
            ->orderBy('due_on')->orderBy('id')->get() as $fine) {
            $left = FinePayments::left($fine);

            // Paid, or put down to be paid on a day of its own. One nobody can convert is still named.
            if ($left->money()?->isPositive() === false) {
                continue;
            }

            $owed[] = [
                'key' => 'fine:'.$fine->id,
                'label' => 'A fine an authority decided',
                'label_ar' => 'غرامة قررتها جهة رسمية',
                'amount' => $left,
                'on' => $fine->due_on?->toDateString(),
                'page' => (string) RecordPage::about($fine),
            ];
        }

        return $owed;
    }

    /** @return array<int, list<int>> the books of each company at law behind this statement, by its id */
    private function booksOf(MetricContext $context): array
    {
        $verified = static fn () => DB::table('legal_entity_companies')->where('link_state', 'verified');
        $books = [];

        $links = $verified()
            ->whereIn('legal_entity_id', $verified()->whereIn('company_id', $context->companyIds)->select('legal_entity_id'))
            ->orderBy('legal_entity_id')->orderBy('company_id')->distinct()
            ->get(['legal_entity_id', 'company_id']);

        foreach ($links as $link) {
            $books[(int) $link->legal_entity_id][] = (int) $link->company_id;
        }

        return $context->user === null ? $books : array_intersect_key($books, array_flip(LegalEntityContext::grantedTo($context->user)));
    }
}
