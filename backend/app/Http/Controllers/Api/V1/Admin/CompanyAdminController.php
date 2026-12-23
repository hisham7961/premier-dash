<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\CompanyContext;
use App\Domain\Analytics\KpiCacheVersion;
use App\Domain\Business\Profiles\ActivityDetector;
use App\Domain\Business\Profiles\ActivityRegistry;
use App\Domain\Business\Profiles\BusinessProfile;
use App\Http\Controllers\Controller;
use App\Models\Company;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Companies come from Odoo and are never created, renamed or deleted here.
 *
 * What this screen owns is the short label the owner prefers to see on a card, the accent
 * colour that tells two companies apart at a glance, the order they appear in — and whether
 * the company belongs in Premier at all. All of it is stored locally and none of it is written
 * back. The real name stays visible underneath so nobody is ever looking at a figure
 * attributed to a company they cannot identify.
 *
 * Whoever is not an owner finds here the companies they were given, one that was taken out of
 * Premier as well, so that they can bring it back. A company nobody was given yet is the owner's.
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

    public function index(Request $request): JsonResponse
    {
        $companies = Company::query()
            ->when(! $request->user()->is_owner, static fn ($held) => $held->whereKey(CompanyContext::givenTo($request->user())))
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
                // What kind of business this is — V3 §15. The owner's answer, which no sync
                // writes, and which narrows what Premier offers without changing a figure.
                'profile' => BusinessProfile::for($company)->describe(),
                'synced_at' => $company->synced_at?->toIso8601String(),
                'connection' => $company->connection === null ? null : [
                    'id' => $company->connection->id,
                    'name' => $company->connection->name,
                    'provider' => $company->connection->provider,
                ],
            ])->all(),
            'meta' => [
                'editable_fields' => ['display_name_override', 'accent_color', 'sequence', 'is_selected'],
                // Offered separately from `editable_fields` because it is set through its own
                // endpoint: choosing a business profile is a decision with a suggestion attached,
                // not a field on a form.
                'activities' => array_map(
                    static fn ($activity): array => $activity->toArray(),
                    array_values(ActivityRegistry::all()),
                ),
                'presets' => ActivityRegistry::presets(),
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

    /**
     * What this company appears to do, and what Premier cannot tell from the mirror — V3 §15.
     *
     * Read-only, and deliberately so: §15 asks for detection *and* for the owner to confirm it,
     * and a detector that wrote would be `companies.is_active` all over again — an answer the
     * owner gave, overwritten at whatever hour the scheduler next ran.
     *
     * The suggestion carries the counts it was made from, because a suggestion the owner cannot
     * check is one they have to take on trust, and it is their business.
     */
    public function suggestedProfile(Request $request, Company $company): JsonResponse
    {
        self::answersOnlyWhoHolds($request, $company);

        $suggestion = ActivityDetector::suggest($company);

        return response()->json([
            'data' => [
                'company_id' => $company->id,
                'current' => BusinessProfile::for($company)->describe(),
                ...$suggestion,
            ],
            'meta' => [
                'activities' => array_map(
                    static fn ($activity): array => $activity->toArray(),
                    array_values(ActivityRegistry::all()),
                ),
                'presets' => ActivityRegistry::presets(),
                'note' => 'Premier can tell a business that handles physical goods from one that sells work. '
                    .'It cannot tell retail from wholesale from e-commerce: all three raise orders and ship from '
                    .'warehouses, and the difference is in how the business sells rather than in anything Odoo records.',
                'note_ar' => 'يستطيع بريمير التمييز بين نشاط يتعامل بسلع مادية وآخر يبيع عملاً. ولا يستطيع التمييز '
                    .'بين التجزئة والجملة والتجارة الإلكترونية: فثلاثتها تُنشئ طلبات وتشحن من مستودعات، والفرق في '
                    .'طريقة البيع لا في شيء يسجله أودو.',
            ],
        ]);
    }

    /**
     * Set what kind of business this company is — V3 §15, and §11's step 10.
     *
     * Several activities at once, because §15 asks for that explicitly and because a company that
     * both distributes products and bills for installation is both. A preset is a starting point
     * that expands into activities, never a binding: §15 says a company is not permanently bound
     * to one, so what is stored is always the expanded set and the preset itself is not kept.
     *
     * Saving is the confirmation §15 asks for. Clearing the list clears the confirmation with it,
     * because a company with nothing enabled has not been classified, and recording that as
     * confirmed would stop the wizard ever asking again.
     */
    public function setProfile(Request $request, Company $company): JsonResponse
    {
        self::answersOnlyWhoHolds($request, $company);

        $data = $request->validate([
            'activities' => ['sometimes', 'array'],
            'activities.*' => ['string', Rule::in(ActivityRegistry::keys())],
            'preset' => ['sometimes', 'string', Rule::in(ActivityRegistry::presets())],
        ]);

        if (! array_key_exists('activities', $data) && ! array_key_exists('preset', $data)) {
            return response()->json([
                'error' => 'nothing_to_set',
                'message' => 'Send either a list of activities or a preset.',
                'message_ar' => 'أرسل إما قائمة أنشطة أو إعداداً مسبقاً.',
            ], 422);
        }

        $activities = array_key_exists('preset', $data)
            ? ActivityRegistry::preset($data['preset'])
            : $data['activities'];

        $before = BusinessProfile::for($company)->activities;
        $after = BusinessProfile::set($company, $activities, $request->user());

        if ($before !== $after) {
            // A profile decides which figures are offered, and figures are cached by a key that
            // accounts for the scope they were computed for. It changes no figure's value, so
            // this is about the catalogue rather than the arithmetic — but a cached catalogue is
            // still a catalogue.
            KpiCacheVersion::bump();

            $this->audit->log('admin.company_profile_set', $company, context: [
                'from' => $before,
                'to' => $after,
                'preset' => $data['preset'] ?? null,
            ], companyId: (int) $company->id);
        }

        return response()->json([
            'data' => [
                'company_id' => $company->id,
                'profile' => BusinessProfile::for($company->fresh())->describe(),
            ],
        ]);
    }

    /** A company that was not given to this person is, to them, one that nobody has. */
    private static function answersOnlyWhoHolds(Request $request, Company $company): void
    {
        abort_if(CompanyContext::heldBy($request->user(), [(int) $company->id]) === [], 404);
    }

    public function update(Request $request, Company $company): JsonResponse
    {
        self::answersOnlyWhoHolds($request, $company);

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
                companyId: (int) $company->id,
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
