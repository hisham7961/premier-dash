<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\CompanyContext;
use App\Domain\Business\AccountRoles;
use App\Http\Controllers\Controller;
use App\Http\Support\SensitiveAccounts;
use App\Models\AccountingAccount;
use App\Models\Company;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Saying which accounts belong to owners, lenders, later income, stock and depreciation.
 *
 * Configuration, like the expense and revenue categories beside it: no amounts, nothing written to
 * Odoo, and the company is checked against what the administrator was granted rather than against
 * what is selected on the screen. Nothing is discovered here, because Odoo gives none of these a
 * type of its own and a name is not evidence.
 */
final class AccountRoleController extends Controller
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly CompanyContext $companies,
        private readonly SensitiveAccounts $sensitive,
    ) {}

    /** One company's accounts that some role could sit on, with the one each has. */
    public function index(Request $request): JsonResponse
    {
        $request->validate(['company_id' => ['sometimes', 'integer']]);

        $id = $request->filled('company_id') ? $request->integer('company_id') : $this->companies->first();
        abort_unless($id === null || $this->companies->isGranted((int) $id), 404);

        // A business none of whose companies is on Odoo has no such accounts, and may have books kept here.
        $company = $id === null ? null : Company::query()->findOrFail($id);
        $accounts = $company === null ? [] : AccountRoles::forCompany($company);

        return response()->json([
            'data' => [
                'company_id' => $company?->id,
                'company_name' => $company?->name,
                'accounts' => collect($accounts)
                    ->map(static fn (array $row, int $accountId): array => ['account_id' => $accountId, ...$row])
                    ->values()->all(),
                // An account of books kept here has no role: it is marked by itself, on this page as well.
                'books_kept_here' => $this->sensitive->booksKeptHere($request->user()),
            ],
            'meta' => [
                'roles' => collect(AccountRoles::catalogue())
                    ->map(static fn (array $role, string $key): array => ['id' => $key, ...$role, 'opens_with' => SensitiveAccounts::opensWith($key)])
                    ->values()->all(),
                'named' => count(array_filter(array_column($accounts, 'role'))),
                'note' => 'Kept in Premier and never written to Odoo. An account with no role here is left out of the checks that need one.',
                'note_ar' => 'يُحفَظ في بريمير ولا يُكتَب في أودو إطلاقاً. والحساب الذي لا دور له هنا لا يدخل في الفحوص التي تحتاج إلى دور.',
            ],
        ]);
    }

    /** Give one account a role, or take it back with null. */
    public function update(Request $request, int $account): JsonResponse
    {
        $request->validate([
            'role' => ['present', 'nullable', Rule::in(AccountRoles::all())],
            'note' => ['sometimes', 'nullable', 'string', 'max:500'],
        ]);

        // Unscoped for the reason the expense categories give: the screen shows the chart of any
        // company this administrator is granted, and the grant is what is checked on the next line.
        $account = AccountingAccount::query()->withoutGlobalScopes()->findOrFail($account);
        abort_unless($this->companies->isGranted((int) $account->company_id), 404);

        $company = Company::query()->findOrFail($account->company_id);
        $role = $request->filled('role') ? (string) $request->string('role') : null;

        if ($role !== null && ! AccountRoles::fits($role, $account)) {
            return response()->json([
                'error' => 'role_does_not_fit',
                'message' => 'Odoo keeps this account in another part of the chart, where this role cannot sit.',
                'message_ar' => 'يضع أودو هذا الحساب في قسم آخر من دليل الحسابات لا يصلح له هذا الدور.',
            ], 422);
        }

        $before = AccountRoles::of($account);
        $given = AccountRoles::assign($company, $account, $role, $request->user(), $request->input('note'));

        $this->audit->log(
            'admin.account_role_assigned',
            $given ?? $account,
            changes: ['role' => ['from' => $before, 'to' => $role]],
            context: ['account_code' => $account->code, 'account_name' => $account->name],
            companyId: (int) $company->id,
        );

        return response()->json(['data' => ['account_id' => $account->id, 'code' => $account->code, 'role' => $role]]);
    }
}
