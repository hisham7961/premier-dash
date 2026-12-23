<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\CompanyContext;
use App\Domain\Analytics\KpiCacheVersion;
use App\Domain\Money\CurrencyPrecision;
use App\Http\Controllers\Controller;
use App\Models\Currency;
use App\Models\SalesTarget;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Sales targets.
 *
 * Targets live only in this platform — they are never written to Odoo, which has no equivalent
 * for them. A target names the metric it is measured against, so "2.5 million" is always
 * "2.5 million of what", and progress is read from that same metric rather than from whichever
 * figure happens to be nearest.
 *
 * The period is stored as explicit start and end dates rather than only a type, so that a target
 * set for March still describes March after the code's idea of "this month" has moved on.
 */
final class TargetController extends Controller
{
    /** Metrics a target can be set against — each one has a matching progress measure. */
    private const METRICS = ['confirmed_orders', 'net_invoiced_sales', 'gross_profit'];

    private const PERIOD_TYPES = ['month', 'quarter', 'year'];

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly CompanyContext $companies,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $targets = SalesTarget::query()
            ->with(['company:id,name,display_name_override', 'brand:id,name'])
            ->whereIn('company_id', $this->companies->ids())
            ->when($request->filled('period_type'), fn ($q) => $q->where('period_type', $request->string('period_type')->value()))
            ->when($request->boolean('current_only'), function ($q): void {
                $today = CarbonImmutable::now()->toDateString();
                $q->where('period_start', '<=', $today)->where('period_end', '>=', $today);
            })
            ->orderByDesc('period_start')
            ->orderBy('company_id')
            ->get();

        return response()->json([
            'data' => $targets->map(fn (SalesTarget $target): array => [
                'id' => $target->id,
                'company_id' => $target->company_id,
                'company' => $target->company?->displayName(),
                'product_brand_id' => $target->product_brand_id,
                'brand' => $target->brand?->name,
                'salesperson_odoo_id' => $target->salesperson_odoo_id,
                'salesperson_name' => $target->salesperson_name,
                'metric' => $target->metric,
                'period_type' => $target->period_type,
                'period_start' => $target->period_start->toDateString(),
                'period_end' => $target->period_end->toDateString(),
                'target_amount' => (string) $target->target_amount,
                'currency_code' => $target->currency_code,
                // A target is typed by the owner in a currency of their choosing, so the row
                // says how many places that currency has rather than leaving the client to
                // assume the home currency's three.
                'currency_decimals' => CurrencyPrecision::for((string) $target->currency_code),
                'note' => $target->note,
                'scope' => $this->describeScope($target),
            ])->all(),
            'meta' => [
                'metrics' => self::METRICS,
                'period_types' => self::PERIOD_TYPES,
                // The codes a target may actually be set in, read from the same table the
                // store rule validates against. Both clients used to build this list from
                // the companies in scope, which could offer a code the save would then
                // refuse — a form that fails only once it has been filled in.
                // Distinct, because the table holds one row per (account, code): without it a
                // two-account installation offers the dinar twice.
                'currencies' => Currency::query()
                    ->where('is_active', true)
                    ->distinct()
                    ->orderBy('code')
                    ->pluck('code')
                    ->all(),
                'note' => 'Targets are stored here only. Nothing is written to Odoo.',
                'note_ar' => 'الأهداف محفوظة هنا فقط. لا يُكتب أي شيء إلى أودو.',
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->upperCaseCurrency($request);

        $data = $request->validate([
            'company_id' => ['required', Rule::in($this->companies->ids())],
            'product_brand_id' => ['nullable', Rule::exists('product_brands', 'id')],
            'salesperson_odoo_id' => ['nullable', 'integer'],
            'salesperson_name' => ['nullable', 'string', 'max:190', 'required_with:salesperson_odoo_id'],
            'metric' => ['required', Rule::in(self::METRICS)],
            'period_type' => ['required', Rule::in(self::PERIOD_TYPES)],
            'period_start' => ['required', 'date'],
            'target_amount' => ['required', 'numeric', 'gt:0', 'max:999999999999'],
            'currency_code' => ['required', 'string', 'size:3', Rule::exists('currencies', 'code')],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        [$start, $end] = $this->boundsFor($data['period_start'], $data['period_type']);

        // One target per company, scope, metric and period. Two overlapping targets for the
        // same thing would make "percent of target" a question with two answers.
        $clash = SalesTarget::query()
            ->where('company_id', $data['company_id'])
            ->where('metric', $data['metric'])
            ->where('period_type', $data['period_type'])
            ->where('period_start', $start->toDateString())
            ->when(
                ($data['product_brand_id'] ?? null) === null,
                fn ($q) => $q->whereNull('product_brand_id'),
                fn ($q) => $q->where('product_brand_id', $data['product_brand_id']),
            )
            ->when(
                ($data['salesperson_odoo_id'] ?? null) === null,
                fn ($q) => $q->whereNull('salesperson_odoo_id'),
                fn ($q) => $q->where('salesperson_odoo_id', $data['salesperson_odoo_id']),
            )
            ->first();

        if ($clash !== null) {
            return response()->json([
                'error' => 'target_exists',
                'message' => 'A target is already set for this company, metric and period. Edit that one instead.',
                'message_ar' => 'يوجد هدف لهذه الشركة وهذا المقياس في الفترة نفسها. عدّل ذلك الهدف.',
                'existing_id' => $clash->id,
            ], 422);
        }

        $target = new SalesTarget;
        $target->fill($data);
        $target->period_start = $start;
        $target->period_end = $end;
        $target->created_by = $request->user()->id;
        $target->save();

        KpiCacheVersion::bump();

        $this->audit->log('admin.target_created', $target, context: [
            'metric' => $target->metric,
            'period' => $start->toDateString().'..'.$end->toDateString(),
            'amount' => (string) $target->target_amount,
            'currency' => $target->currency_code,
        ], companyId: $target->company_id);

        return response()->json(['data' => ['id' => $target->id]], 201);
    }

    /**
     * A target of a company that was not given to this person is, to them, one that nobody has. One of
     * the whole business they see on their own pages, so there they are told that it is not theirs.
     */
    private function answersOnlyWhoMayTouch(SalesTarget $target): void
    {
        abort_if($target->company_id !== null && ! $this->companies->isGranted((int) $target->company_id), 404);
        abort_unless($this->companies->allows((int) $target->company_id), 403);
    }

    public function update(Request $request, SalesTarget $target): JsonResponse
    {
        $this->answersOnlyWhoMayTouch($target);

        $this->upperCaseCurrency($request);

        $data = $request->validate([
            'target_amount' => ['sometimes', 'numeric', 'gt:0', 'max:999999999999'],
            'currency_code' => ['sometimes', 'string', 'size:3', Rule::exists('currencies', 'code')],
            'note' => ['sometimes', 'nullable', 'string', 'max:500'],
            'salesperson_name' => ['sometimes', 'nullable', 'string', 'max:190'],
        ]);

        // The metric and the period are what a target *is*. Changing either would rewrite
        // history on a card someone has been watching all month, so those need a new target.
        $before = $target->getAttributes();

        $target->fill($data);
        $target->save();

        KpiCacheVersion::bump();

        $this->audit->logChange('admin.target_updated', $target, $before);

        return response()->json(['data' => ['id' => $target->id]]);
    }

    public function destroy(SalesTarget $target): JsonResponse
    {
        $this->answersOnlyWhoMayTouch($target);

        $this->audit->log('admin.target_deleted', $target, context: [
            'metric' => $target->metric,
            'period' => $target->period_start->toDateString().'..'.$target->period_end->toDateString(),
        ], companyId: $target->company_id);

        $target->delete();

        KpiCacheVersion::bump();

        return response()->json(['data' => ['deleted' => true]]);
    }

    /**
     * Upper-case the currency code before the rules read it.
     *
     * `currencies.code` holds ISO codes in upper case and Postgres compares them exactly, so
     * a client sending `kwd` used to be told its own currency "is invalid" — the controller
     * upper-cased the value, but only after validation had already refused it. Normalising
     * first means the code is checked and stored in the one form the table keeps.
     */
    private function upperCaseCurrency(Request $request): void
    {
        if ($request->filled('currency_code')) {
            $request->merge([
                'currency_code' => mb_strtoupper($request->string('currency_code')->trim()->value()),
            ]);
        }
    }

    /**
     * Snap whatever date was given to the real boundaries of its period, so a target entered on
     * the 14th still covers the whole month.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function boundsFor(string $date, string $periodType): array
    {
        $anchor = CarbonImmutable::parse($date);

        return match ($periodType) {
            'month' => [$anchor->startOfMonth(), $anchor->endOfMonth()->startOfDay()],
            'quarter' => [$anchor->firstOfQuarter(), $anchor->lastOfQuarter()->startOfDay()],
            'year' => [$anchor->startOfYear(), $anchor->endOfYear()->startOfDay()],
        };
    }

    private function describeScope(SalesTarget $target): string
    {
        return match (true) {
            $target->salesperson_odoo_id !== null => 'salesperson',
            $target->product_brand_id !== null => 'brand',
            default => 'company',
        };
    }
}
