<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Access\AuditLogger;
use App\Http\Controllers\Controller;
use App\Models\Company;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Companies come from Odoo and are never created, renamed or deleted here.
 *
 * What this screen owns is purely presentational — the short label the owner prefers to see on
 * a card, and the accent colour that tells two companies apart at a glance. Both are stored
 * locally and neither is written back. The real name stays visible underneath so nobody is
 * ever looking at a figure attributed to a company they cannot identify.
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
                'editable_fields' => ['display_name_override', 'accent_color', 'sequence'],
                'note' => 'Company records mirror Odoo. Only the label and colour used in this platform can be changed, and neither is sent to Odoo.',
                'note_ar' => 'سجلات الشركات منسوخة من أودو. يمكن تغيير التسمية واللون المستخدمين في هذه المنصة فقط، ولا يُرسل أي منهما إلى أودو.',
            ],
        ]);
    }

    public function update(Request $request, Company $company): JsonResponse
    {
        $data = $request->validate([
            'display_name_override' => ['sometimes', 'nullable', 'string', 'max:120'],
            'accent_color' => ['sometimes', 'nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'sequence' => ['sometimes', 'integer', 'min:0', 'max:999'],
        ]);

        $before = $company->getAttributes();

        $company->fill($data);
        $company->save();

        $this->audit->logChange('admin.company_presentation_updated', $company, $before);

        return response()->json([
            'data' => [
                'id' => $company->id,
                'display_name' => $company->displayName(),
                'accent_color' => $company->accent_color,
                'sequence' => $company->sequence,
            ],
        ]);
    }
}
