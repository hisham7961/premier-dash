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
use App\Domain\Legal\Capabilities\CapabilityStates;
use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\Modules\ComplianceModuleRegistry;
use App\Domain\Legal\Modules\Cost\LegalCostVocabulary;
use App\Domain\Legal\RecordPage;
use App\Domain\Money\Money;
use App\Models\LegalCost;
use App\Models\LegalEntity;
use Illuminate\Support\Facades\DB;

/**
 * The legal costs a cash statement has to name, from the register each company keeps of them.
 *
 * A cost belongs to a company at law and a statement is about sets of books. Where all the books of
 * that company are in the statement it is counted once. Where some of them are not, it is named and
 * not counted, because nothing says which of them will pay it.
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

        $found = [];

        foreach ($this->booksOf($context) as $id => $books) {
            // One company at a time, by its number: the reader holds its books, or nobody is asking.
            array_push($found, ...$this->entities->runOnly($id, fn (): array => $this->of($id, $books, $context, $horizon, count($found))));
        }

        return $found;
    }

    /** @return list<LegalPayment> */
    private function of(int $id, array $books, MetricContext $context, Horizon $horizon, int $position): array
    {
        $entity = LegalEntity::query()->find($id);
        $labels = array_column(LegalCostVocabulary::categoryLabels(), null, 'value');
        $mayRead = $context->can(Permissions::LEGAL_VIEW) && $context->can(Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE);

        return LegalCost::query()->committed()
            ->where('legal_entity_id', $id)
            ->whereNotNull('due_on')
            ->whereDate('due_on', '<=', $horizon->to()->toDateString())
            ->orderBy('due_on')->orderBy('id')->get()
            ->map(static function (LegalCost $cost) use ($entity, $labels, $mayRead, $books, $context, $horizon, &$position): LegalPayment {
                $on = $cost->due_on->toDateString();

                return new LegalPayment(
                    key: $mayRead ? 'cost:'.$cost->id : 'cost-'.$position++,
                    label: $mayRead ? $labels[$cost->category]['label'] : 'A legal cost',
                    labelAr: $mayRead ? $labels[$cost->category]['label_ar'] : 'تكلفة قانونية',
                    entity: $mayRead ? (string) $entity?->displayName('en') : '',
                    entityAr: $mayRead ? (string) $entity?->displayName('ar') : '',
                    companyId: EntityBooks::ratesOf($books, $context->reportingCurrency),
                    amount: $mayRead ? Metric::ok(Money::of((string) $cost->amount, (string) $cost->currency)) : Metric::unavailable(
                        Unavailable::NOT_PERMITTED,
                        'What a legal cost comes to needs the permission to see legal amounts.',
                        [],
                        'الاطلاع على مبلغ تكلفة قانونية يحتاج إلى صلاحية رؤية المبالغ القانونية.',
                    ),
                    on: $on,
                    standing: match (true) {
                        array_diff($books, $context->companyIds) !== [] => LegalPayment::NOT_ALL_BOOKS_HERE,
                        $on < $horizon->from->toDateString() => LegalPayment::PAYMENT_NOT_RECORDED,
                        default => LegalPayment::OWED,
                    },
                    page: $mayRead ? RecordPage::of('/legal/controls/'.ComplianceModuleRegistry::LEGAL_COST_FORECAST, (int) $cost->legal_entity_id) : null,
                );
            })->values()->all();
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

        $held = $context->user === null ? array_keys($books) : array_intersect(array_keys($books), LegalEntityContext::grantedTo($context->user));

        return array_intersect_key($books, array_flip($this->states->awake('cases', array_values($held))));
    }
}
