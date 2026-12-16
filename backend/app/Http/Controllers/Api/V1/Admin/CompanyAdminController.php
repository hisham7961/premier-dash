<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Access\AuditLogger;
use App\Domain\Analytics\KpiCacheVersion;
use App\Http\Controllers\Controller;
use App\Models\Company;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Companies come from Odoo and are never created, renamed or deleted here.
 *
 * What this screen owns is the short label the owner prefers to see on a card, the accent
 * colour that tells two companies apart at a glance, the order they appear in — and whether
 * the company belongs in Premier at all. All of it is stored locally and none of it is written
 * back. The real name stays visible underneath so nobody is ever looking at a figure
 * attributed to a company they cannot identify.
 *
 * On selection (V3 §9, §11 step 8): `is_selected` is the owner's answer and `is_active` is
 * Odoo's. They are separate columns because the sync rewrites Odoo's from `res.company.active`
 * on every run, so an owner's choice stored there would be undone silently at whatever hour
 * the scheduler next ran. Deselecting hides a company everywhere — scoped queries, exports,
 * the AI, cached figures — by removing it from the resolved scope, which is the one place
 * everything downstream reads. It deletes nothing.
 */
final class CompanyAdminController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(): JsonResponse
    {
        $companies = Company::query()
            ->with('connection:id,name,provider')
            ->withCount('warehouses')
            ->orderBy('sequence')
            ->get();

        return response()->json([
            'data' => $companies->map(fn (Company $company): array => [
                'id' => $company->id,
                'odoo_id' => $company->odoo_id,
                'name' => $company->name,
                'legal_name' => $company->legal_name,
                'display_name' => $company->displayName(),
                'display_name_override' => $company->display_name_override,
                'accent_color' => $company->accent_color,
                'currency_code' => $company->currency_code,
                'country_code' => $company->country_code,
                'vat' => $company->vat,
                'is_active' => $company->is_active,
                'is_selected' => $company->is_selected,
                'deselected_at' => $company->deselected_at?->toIso8601String(),
                'sequence' => $company->sequence,
                'warehouse_count' => $company->warehouses_count,
                'synced_at' => $company->synced_at?->toIso8601String(),
                'connection' => $company->connection === null ? null : [
                    'id' => $company->connection->id,
                    'name' => $company->connection->name,
                    'provider' => $company->connection->provider,
                ],
            ])->all(),
            'meta' => [
                'editable_fields' => ['display_name_override', 'accent_color', 'sequence', 'is_selected'],
                'selected' => $companies->where('is_selected', true)->count(),
                'note' => 'Company records mirror Odoo. Only the label, colour, ordering and whether the company '
                    .'appears in Premier can be changed here, and none of it is sent to Odoo. Removing a company '
                    .'hides it everywhere — reports, exports and the assistant included — and deletes nothing.',
                'note_ar' => 'سجلات الشركات منسوخة من أودو. يمكن تغيير التسمية واللون والترتيب وما إذا كانت الشركة '
                    .'تظهر في بريمير فقط، ولا يُرسل أي من ذلك إلى أودو. إخفاء شركة يزيلها من كل مكان — التقارير '
                    .'والتصدير والمساعد — ولا يحذف أي بيانات.',
            ],
        ]);
    }

    public function update(Request $request, Company $company): JsonResponse
    {
        $data = $request->validate([
            'display_name_override' => ['sometimes', 'nullable', 'string', 'max:120'],
            'accent_color' => ['sometimes', 'nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'sequence' => ['sometimes', 'integer', 'min:0', 'max:999'],
            'is_selected' => ['sometimes', 'boolean'],
        ]);

        // Deselecting the last one would leave every reader with an empty scope, and an empty
        // scope fails closed: the dashboard would be blank with nothing to say why. Refused
        // rather than allowed and then explained.
        if (array_key_exists('is_selected', $data) && $data['is_selected'] === false && $company->is_selected) {
            $remaining = Company::query()
                ->where('is_selected', true)
                ->whereKeyNot($company->id)
                ->count();

            if ($remaining === 0) {
                return response()->json([
                    'error' => 'last_selected_company',
                    'message' => 'At least one company must stay in Premier. Add or re-select another before removing this one.',
                    'message_ar' => 'يجب أن تبقى شركة واحدة على الأقل في بريمير. أضِف أو أعِد اختيار شركة أخرى قبل إزالة هذه.',
                ], 422);
            }
        }

        $before = $company->getAttributes();

        if (array_key_exists('is_selected', $data) && $data['is_selected'] !== (bool) $company->is_selected) {
            $company->deselected_at = $data['is_selected'] ? null : CarbonImmutable::now();
        }

        $company->fill($data);
        $company->save();

        $this->audit->logChange('admin.company_presentation_updated', $company, $before);

        // A company leaving or rejoining the scope changes every figure computed from a
        // combined total, and those are cached. Left alone, the old totals would keep being
        // served until their own expiry.
        if ($company->wasChanged('is_selected')) {
            KpiCacheVersion::bump();

            $this->audit->log(
                $company->is_selected ? 'admin.company_selected' : 'admin.company_deselected',
                $company,
                context: ['name' => $company->name, 'odoo_connection_id' => $company->odoo_connection_id],
            );
        }

        return response()->json([
            'data' => [
                'id' => $company->id,
                'display_name' => $company->displayName(),
                'accent_color' => $company->accent_color,
                'sequence' => $company->sequence,
                'is_selected' => $company->is_selected,
                'deselected_at' => $company->deselected_at?->toIso8601String(),
            ],
        ]);
    }
}
