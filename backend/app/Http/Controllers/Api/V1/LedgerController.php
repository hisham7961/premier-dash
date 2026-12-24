<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Access\CompanyContext;
use App\Domain\Business\LedgerDisclosure;
use App\Domain\Money\CurrencyPrecision;
use App\Http\Controllers\Controller;
use App\Http\Support\ListQuery;
use App\Http\Support\RequestedRange;
use App\Models\AccountingEntryLine;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * The journal lines behind a financial figure.
 *
 * V3 §26 asks for "drilldowns into source transactions" under the Expense Center, and §20 asks
 * that every important figure open onto the records it came from. Until now the ledger was served
 * only as totals: `FinanceMetrics` answers what operating expenses were, `FactSource` groups them
 * by account since the §18 work, and neither could show the four postings behind a number. This is
 * that list.
 *
 * It is the widest read in the application, so three things bound it.
 *
 * **Permission narrows the rows, it does not merely open the door.** `LedgerDisclosure` maps each
 * of the five finance permissions to the account segment it opens, and a reader sees the union of
 * their own. A single `finance.view` gate would hand anyone entitled to expenses the whole chart of
 * accounts by paging through it, which is exactly the exposure §27 lists under "search; sorting;
 * aggregates".
 *
 * **The answer says what it is not showing.** A reader holding expenses alone is seeing one segment
 * of the book, and `meta.segments` names it. A bounded list that looks unbounded invites a total
 * that is wrong by everything it omits.
 *
 * **Posted entries only, by default.** A draft journal entry is not an accounting fact, and the
 * dashboard's own expense figure excludes them. A list that included drafts could not add back to
 * the §18 expense breakdown this list exists to open, which is the figure it is reached from.
 *
 * ## What these rows are, said plainly
 *
 * This is the drilldown the registry declares it is: `ledger-lines`, filtered by account and
 * company, behind the expense breakdown — "a row reading 6100 Rent - 1,200 opens the four postings
 * that make it up". Each row carries its own **posted balance in the company's own currency**, and
 * `meta.measure` and `meta.measure_currency` now say so, because a reader who could not tell which
 * measure the column was would reasonably read it as the figure on whatever screen they came from.
 *
 * It is deliberately *not* the working-capital drilldown. There is no residual as at a date and no
 * maturity date here, so these rows are not what `receivablesAsOf()` or the ageing are built from —
 * `balance - reconciled` and `coalesce(date_maturity, date)`. The receivables figure opens onto its
 * records through the Reports Centre's `receivables_ageing` report, which carries `residual_as_of`,
 * `due_date` and `days_overdue`, and `ReceivablesAgeingTest` proves those rows add back to the
 * ageing total. Adding a residual here would be a decision to make this the working-capital
 * drilldown as well, which is a product question rather than a defect.
 */
final class LedgerController extends Controller
{
    private const SORTABLE = [
        'date' => 'date',
        'account' => 'account_code',
        'entry' => 'move_name',
        'debit' => 'debit',
        'credit' => 'credit',
        'balance' => 'balance',
    ];

    public function __construct(private readonly CompanyContext $companies) {}

    public function entryLines(Request $request): JsonResponse
    {
        RequestedRange::resolve($request);

        $request->validate([
            ...ListQuery::rules(self::SORTABLE),
            'search' => ['sometimes', 'string', 'max:120'],
            'segment' => ['sometimes', 'array'],
            'segment.*' => [Rule::in(array_keys(LedgerDisclosure::names()))],
            'accounting_account_id' => ['sometimes', 'integer'],
            'account_code' => ['sometimes', 'string', 'max:64'],
            'account_type' => ['sometimes', 'string', 'max:64'],
            // Expenses nobody has said the kind of, which no value of `account_type` can ask for.
            'kind_not_known' => ['sometimes', 'boolean'],
            'move_state' => ['sometimes', Rule::in(['posted', 'draft', 'cancel'])],
            'include_unposted' => ['sometimes', 'boolean'],
            ...RequestedRange::rules(),
            'company_id' => ['sometimes', 'integer'],
        ]);

        $user = $request->user();
        // What is open is asked for the company of each line: with two companies in view, a permission
        // held for one of them opens its lines and not those of the other.
        $byCompany = LedgerDisclosure::visibleByCompany($user, $this->companies->ids());
        $open = array_keys($byCompany);

        if ($open === []) {
            return response()->json([
                'error' => 'not_permitted',
                'message' => __('ledger.no_kind', locale: 'en'),
                'message_ar' => __('ledger.no_kind', locale: 'ar'),
            ], 403);
        }

        $asked = $request->array('segment');

        // Asking for a segment the reader does not hold is refused by name rather than quietly
        // narrowed to the ones they do. A filter that silently answers a different question is how
        // a reader comes to believe a figure is complete when it is not.
        $refused = array_values(array_diff($asked, $open));

        if ($refused !== []) {
            $kinds = array_intersect_key(LedgerDisclosure::names(), array_flip($refused));

            return response()->json([
                'error' => 'not_permitted',
                'message' => __('ledger.segments_refused', ['kinds' => implode(', ', array_column($kinds, 'label'))], 'en'),
                'message_ar' => __('ledger.segments_refused', ['kinds' => implode('، ', array_column($kinds, 'label_ar'))], 'ar'),
            ], 403);
        }

        $segments = $asked === [] ? $open : array_values(array_intersect($open, $asked));

        $query = AccountingEntryLine::query()
            // The name a reader recognises lives on `partners`; this table carries the key only.
            // Eager-loaded, because a page of 200 lines would otherwise be 200 lookups.
            ->with('partner:id,name')
            ->when($request->filled('company_id'), fn ($q) => $q->where('company_id', $request->integer('company_id')))
            ->when(
                $request->filled('accounting_account_id'),
                fn ($q) => $q->where('accounting_account_id', $request->integer('accounting_account_id')),
            )
            ->when($request->filled('account_code'), fn ($q) => $q->where('account_code', $request->string('account_code')->value()))
            ->when($request->filled('account_type'), fn ($q) => $q->where(DB::raw(AccountingEntryLine::kindSql()), $request->string('account_type')->value()))
            ->when($request->boolean('kind_not_known'), fn ($q) => $q->ofUnknownKind())
            ->when($request->filled('from'), fn ($q) => $q->where('date', '>=', $request->date('from')->toDateString()))
            ->when($request->filled('to'), fn ($q) => $q->where('date', '<=', $request->date('to')->toDateString()));

        $state = $request->string('move_state')->value();

        if ($state !== '') {
            $query->where('move_state', $state);
        } elseif (! $request->boolean('include_unposted')) {
            $query->where('move_state', 'posted');
        }

        // Counted before the search is applied: how many closed lines hold a word would say that it is there.
        $counted = LedgerDisclosure::countedByKind(clone $query);
        $withheld = LedgerDisclosure::withheldOf($counted, $byCompany);

        if ($request->filled('search')) {
            $term = '%'.$request->string('search')->trim()->value().'%';
            $query->where(fn ($inner) => $inner
                ->where('name', 'ilike', $term)
                ->orWhere('move_name', 'ilike', $term)
                ->orWhere('account_code', 'ilike', $term)
                // The counterparty is searched through the relation, because the name is not
                // denormalised onto this table the way it is on orders and invoices.
                ->orWhereHas('partner', fn ($p) => $p->where('name', 'ilike', $term)));
            $counted = LedgerDisclosure::countedByKind(clone $query);
        }

        $shown = array_intersect_key($byCompany, array_flip($segments));
        $page = ListQuery::apply(
            LedgerDisclosure::first(
                $query,
                $shown,
                static fn (Builder $lines): Builder => ListQuery::ordered($lines, $request, self::SORTABLE, 'date'),
                ListQuery::reach($request),
            ),
            $request, self::SORTABLE, 'date', total: LedgerDisclosure::openOf($counted, $shown),
        );

        return response()->json([
            'data' => collect($page->items())
                ->map(fn (AccountingEntryLine $line): array => $this->present($line))
                ->all(),
            'meta' => [
                ...ListQuery::meta($page, $request, self::SORTABLE, 'date'),
                'company_scope' => $this->companies->ids(),
                'segments' => $segments,
                'segments_available' => $open,
                'segments_note' => 'Only the ledger segments this account is permitted to read are included. Totals taken from this list are totals of those segments, not of the whole ledger.',
                'segments_note_ar' => 'لا تتضمن القائمة إلا أقسام دفتر الأستاذ المسموح لهذا الحساب بقراءتها. وأي إجمالي يُحسب منها هو إجمالي تلك الأقسام لا دفتر الأستاذ كاملاً.',
                // Which kinds of line the days asked for hold beside these, and how many, whatever was searched for.
                'withheld' => $withheld,
                'incomplete' => LedgerDisclosure::saidOfWithheld($withheld),
                // Which figure these rows are, and in which currency. Without it the meta said
                // what the list omits and never what it holds, so a reader could take a posted
                // company-currency balance for a residual, or for a figure in the reporting
                // currency they had selected elsewhere.
                'measure' => 'posted_balance',
                'measure_currency' => 'company_currency',
                'measure_note' => 'Each row is the line\'s own posted balance in its company\'s currency, not a residual as at a date and not converted into a reporting currency. Use the receivables ageing report for what is still owed.',
                'measure_note_ar' => 'كل سطر هو رصيده المرحَّل بعملة شركته، لا الرصيد المتبقي في تاريخ معيَّن ولا محوَّلاً إلى عملة عرض. وللمتبقي من المستحقات استخدم تقرير أعمار الذمم المدينة.',
                'date_basis' => 'accounting_date',
                'posted_only' => $state === '' && ! $request->boolean('include_unposted'),
            ],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function present(AccountingEntryLine $line): array
    {
        return [
            'id' => $line->id,
            'date' => $line->date?->toDateString(),
            'entry' => $line->move_name,
            'entry_state' => $line->move_state,
            'label' => $line->name,
            'account_id' => $line->accounting_account_id,
            'account_code' => $line->account_code,
            // What Odoo says, or what was approved here for the day of this line. Which of the two is said beside it.
            'account_type' => $line->kind(),
            'kind_is_from_here' => $line->account_type === null && $line->classified_kind !== null,
            'internal_group' => $line->internal_group,
            'partner_id' => $line->partner_id,
            'partner_name' => $line->partner?->name,
            'invoice_id' => $line->invoice_id,
            // Debit and credit are in the company's currency, which is what makes them addable
            // across a company's accounts. The document currency is alongside, not instead.
            'debit' => (string) $line->debit,
            'credit' => (string) $line->credit,
            'balance' => (string) $line->balance,
            'company_currency' => $line->company_currency_code,
            'company_currency_decimals' => CurrencyPrecision::for(
                (string) $line->company_currency_code,
                (int) $line->odoo_connection_id,
            ),
            'currency' => $line->currency_code,
            'company_id' => $line->company_id,
        ];
    }
}
