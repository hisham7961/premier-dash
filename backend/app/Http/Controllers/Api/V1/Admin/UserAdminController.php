<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\EffectivePermissions;
use App\Domain\Access\Escalation;
use App\Domain\Access\Permissions;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Currency;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Who may sign in, and what each of them can see.
 *
 * Accounts are created here and nowhere else — there is no public registration. A new account
 * gets a one-time password that must be changed on first sign-in, so an administrator never
 * knows the password a colleague ends up using.
 */
final class UserAdminController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(Request $request): JsonResponse
    {
        $users = User::query()
            ->with(['role:id,key,name,name_ar', 'companies:id,name,display_name_override', 'permissionOverrides'])
            ->when($request->boolean('with_deleted'), fn ($q) => $q->withTrashed())
            ->when($request->string('search')->trim()->isNotEmpty(), function ($q) use ($request): void {
                $term = '%'.$request->string('search')->trim()->value().'%';
                $q->where(fn ($inner) => $inner->where('name', 'ilike', $term)->orWhere('email', 'ilike', $term));
            })
            ->orderByDesc('is_owner')
            ->orderBy('name')
            ->get();

        return response()->json([
            'data' => $users->map(fn (User $user): array => $this->present($user))->all(),
            'meta' => [
                'roles' => Role::query()->orderBy('sort_order')->get(['id', 'key', 'name', 'name_ar', 'is_system']),
                'companies' => Company::query()->orderBy('sequence')->get(['id', 'name', 'display_name_override']),
            ],
        ]);
    }

    /**
     * What one person may actually do — §28's "preview effective permissions".
     *
     * Read-only, and deliberately so: this is the screen an administrator opens to answer "can
     * they see the margin?", which should not cost a password or leave an audit entry. The acts
     * that change the answer are behind `reauth` and are audited; reading it is not.
     */
    public function permissions(Request $request, User $user): JsonResponse
    {
        $user->loadMissing(['role.permissions', 'companies.connection', 'permissionOverrides']);

        $rows = EffectivePermissions::for($user);

        return response()->json([
            'data' => [
                'user' => $this->present($user),
                'permissions' => $rows,
                'reach' => EffectivePermissions::reach($user),
            ],
            'meta' => [
                'counts' => EffectivePermissions::summarise($rows),
                'groups' => Permissions::groups(),
                // What the reader is allowed to hand out. An administrator cannot grant a
                // permission they do not hold themselves, so the screen greys those rather than
                // offering a control that will be refused on save.
                'grantable' => $request->user()?->is_owner
                    ? array_keys(Permissions::catalogue())
                    : ($request->user()?->grantedPermissionKeys() ?? []),
                'note' => 'A permission is only half of what somebody can reach. The companies '
                    .'below bound every figure they are allowed to read, and a permission over a '
                    .'company they do not hold shows them nothing.',
                'note_ar' => 'الصلاحية نصف ما يستطيع الشخص الوصول إليه. فالشركات أدناه تحدّ كل '
                    .'رقم يُسمح له بقراءته، والصلاحية على شركة لا يملكها لا تُظهر له شيئاً.',
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            // 'rfc' without 'dns': the dns rule performs a live MX lookup, which makes creating
            // a colleague's account depend on an outbound DNS query and sends the domain to a
            // resolver. On a deployment with restricted egress it fails for perfectly good
            // addresses, and a validator that rejects real input is worse than a lenient one.
            'email' => ['required', 'email:rfc', 'max:190', Rule::unique('users', 'email')->withoutTrashed()],
            'role_id' => ['required', Rule::exists('roles', 'id')],
            'company_ids' => ['required', 'array', 'min:1'],
            'company_ids.*' => [Rule::exists('companies', 'id')],
            'locale' => ['sometimes', Rule::in(config('premier.supported_locales', ['ar', 'en']))],
            'timezone' => ['sometimes', 'timezone'],
            'reporting_currency' => ['sometimes', 'nullable', ...Currency::codeRules()],
            'permission_overrides' => ['sometimes', 'array'],
            'permission_overrides.*' => ['required'],
            'permission_overrides.*.key' => ['sometimes', Rule::in(array_keys(Permissions::catalogue()))],
            'permission_overrides.*.granted' => ['sometimes', 'boolean'],
        ]);

        if ($refused = $this->wouldEscalate($request->user(), $data, null)) {
            return $refused;
        }

        // A password nobody chose and nobody keeps: it exists only to get the person to the
        // change-password screen, and `must_change_password` makes that the only screen they
        // can reach. It is returned once, in this response, and never stored in readable form.
        $temporaryPassword = Str::password(16);

        $user = DB::transaction(function () use ($data, $temporaryPassword): User {
            $user = new User;
            $user->name = $data['name'];
            $user->email = mb_strtolower($data['email']);
            $user->password = Hash::make($temporaryPassword);
            $user->role_id = $data['role_id'];
            $user->locale = $data['locale'] ?? config('app.locale');
            $user->timezone = $data['timezone'] ?? config('premier.business_timezone', 'Asia/Kuwait');
            $user->reporting_currency = $data['reporting_currency'] ?? null;
            $user->is_owner = false;
            $user->is_active = true;
            $user->must_change_password = true;
            $user->save();

            $user->companies()->sync($data['company_ids']);
            $this->syncOverrides($user, $data['permission_overrides'] ?? []);

            return $user;
        });

        $this->audit->log('admin.user_created', $user, context: [
            'role_id' => $user->role_id,
            'company_ids' => $data['company_ids'],
        ]);

        return response()->json([
            'data' => $this->present($user->fresh(['role', 'companies', 'permissionOverrides'])),
            'meta' => [
                'temporary_password' => $temporaryPassword,
                'note' => 'Shown once. The account must change it at first sign-in and cannot reach anything else until it does.',
            ],
        ], 201);
    }

    public function update(Request $request, User $user): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:120'],
            'email' => ['sometimes', 'email:rfc', 'max:190', Rule::unique('users', 'email')->ignore($user->id)->withoutTrashed()],
            'role_id' => ['sometimes', Rule::exists('roles', 'id')],
            'is_active' => ['sometimes', 'boolean'],
            'company_ids' => ['sometimes', 'array'],
            'company_ids.*' => [Rule::exists('companies', 'id')],
            'locale' => ['sometimes', Rule::in(config('premier.supported_locales', ['ar', 'en']))],
            'timezone' => ['sometimes', 'timezone'],
            'reporting_currency' => ['sometimes', 'nullable', ...Currency::codeRules()],
            // Two shapes: a plain key, which grants, or {key, granted}, which can also revoke.
            // §28 asks for "enable or disable" and the second half had no spelling until now.
            'permission_overrides' => ['sometimes', 'array'],
            'permission_overrides.*' => ['required'],
            'permission_overrides.*.key' => ['sometimes', Rule::in(array_keys(Permissions::catalogue()))],
            'permission_overrides.*.granted' => ['sometimes', 'boolean'],
            'force_password_change' => ['sometimes', 'boolean'],
        ]);

        // The owner account keeps its own keys. Letting an administrator demote, deactivate or
        // re-scope it is how a platform locks everyone out of itself.
        if ($user->is_owner) {
            foreach (['role_id', 'is_active', 'company_ids'] as $protected) {
                if (array_key_exists($protected, $data)) {
                    return response()->json([
                        'error' => 'owner_account_protected',
                        'message' => 'The owner account\'s role, active state and company access cannot be changed here.',
                    ], 422);
                }
            }
        }

        if ($refused = $this->wouldEscalate($request->user(), $data, $user)) {
            return $refused;
        }

        $before = $user->getAttributes();

        DB::transaction(function () use ($user, $data): void {
            $user->fill(array_intersect_key($data, array_flip([
                'name', 'role_id', 'is_active', 'locale', 'timezone', 'reporting_currency',
            ])));

            if (array_key_exists('email', $data)) {
                $user->email = mb_strtolower($data['email']);
            }

            if (($data['force_password_change'] ?? false) === true) {
                $user->must_change_password = true;
            }

            $user->save();

            if (array_key_exists('company_ids', $data)) {
                $user->companies()->sync($data['company_ids']);
            }

            if (array_key_exists('permission_overrides', $data)) {
                $this->syncOverrides($user, $data['permission_overrides']);
            }
        });

        $this->audit->logChange('admin.user_updated', $user, $before);

        // Anything that narrows what this person may see takes effect on their next request,
        // not whenever their current token happens to expire.
        if ($this->accessWasNarrowed($data) || ($data['force_password_change'] ?? false)) {
            $user->tokens()->delete();
            $this->audit->log('admin.user_tokens_revoked', $user, context: ['reason' => 'access_changed']);
        }

        return response()->json(['data' => $this->present($user->fresh(['role', 'companies', 'permissionOverrides']))]);
    }

    public function destroy(Request $request, User $user): JsonResponse
    {
        if ($user->is_owner) {
            return response()->json([
                'error' => 'owner_account_protected',
                'message' => 'The owner account cannot be deactivated.',
            ], 422);
        }

        if ($user->is($request->user())) {
            return response()->json([
                'error' => 'cannot_deactivate_self',
                'message' => 'Deactivate your own account from another administrator\'s session.',
            ], 422);
        }

        $user->tokens()->delete();
        $user->is_active = false;
        $user->save();
        $user->delete();

        $this->audit->log('admin.user_deactivated', $user);

        return response()->json([
            'data' => ['deactivated' => true],
            'meta' => ['note' => 'The account is kept so the audit trail still names who did what. It can be restored.'],
        ]);
    }

    public function restore(int $id): JsonResponse
    {
        $user = User::onlyTrashed()->findOrFail($id);
        $user->restore();
        $user->is_active = true;
        $user->must_change_password = true;
        $user->save();

        $this->audit->log('admin.user_restored', $user);

        return response()->json(['data' => $this->present($user->fresh(['role', 'companies', 'permissionOverrides']))]);
    }

    /**
     * @param  list<string>  $keys
     */
    /**
     * Refuse any change that would hand out authority the person making it has not got.
     *
     * Two ways to walk up the ladder through this screen: assign somebody a role that holds
     * more than you do, or tick a permission override you do not hold — on a colleague, who
     * then tells you what it says, or on yourself. Both are closed here, and so is editing
     * your own account's authority at all. The owner is outside the rule.
     *
     * @param  array<string, mixed>  $data
     */
    private function wouldEscalate(User $actor, array $data, ?User $subject): ?JsonResponse
    {
        $touchesAuthority = array_key_exists('role_id', $data) || array_key_exists('permission_overrides', $data);

        if ($touchesAuthority && Escalation::isOwnAuthority($actor, subject: $subject)) {
            return response()->json([
                'error' => 'own_account',
                'message' => 'You cannot change your own role or permissions. Ask the owner.',
            ], 422);
        }

        if (array_key_exists('role_id', $data)) {
            $role = Role::query()->find($data['role_id']);

            if ($role !== null && ($refused = Escalation::beyondRole($actor, $role)) !== null) {
                return response()->json([
                    'error' => 'role_beyond_your_own',
                    'message' => 'You can only give somebody a role that holds no more than you do.',
                    'permission' => $refused,
                ], 422);
            }
        }

        // Only the grants. Taking a permission away needs no authority over it, and refusing a
        // revoke would stop an administrator from narrowing access they can already see.
        if (array_key_exists('permission_overrides', $data)
            && ($refused = Escalation::beyond($actor, EffectivePermissions::granted(
                EffectivePermissions::overridesFrom($data['permission_overrides'])
            ))) !== null) {
            return response()->json([
                'error' => 'permission_not_held',
                'message' => 'You can only grant permissions you hold yourself.',
                'permission' => $refused,
            ], 422);
        }

        return null;
    }

    /** @param  array<int, mixed>  $input */
    private function syncOverrides(User $user, array $input): void
    {
        EffectivePermissions::write($user, EffectivePermissions::overridesFrom($input));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function accessWasNarrowed(array $data): bool
    {
        return array_key_exists('role_id', $data)
            || array_key_exists('company_ids', $data)
            || array_key_exists('permission_overrides', $data)
            || ($data['is_active'] ?? true) === false;
    }

    /**
     * @return array<string, mixed>
     */
    private function present(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'is_owner' => $user->is_owner,
            'is_active' => $user->is_active,
            'is_deactivated' => $user->trashed(),
            'must_change_password' => $user->must_change_password,
            'two_factor_enabled' => $user->hasTwoFactorEnabled(),
            'locale' => $user->locale,
            'timezone' => $user->timezone,
            'reporting_currency' => $user->reporting_currency,
            'role' => $user->role === null ? null : [
                'id' => $user->role->id,
                'key' => $user->role->key,
                'name' => $user->role->name,
                'name_ar' => $user->role->name_ar,
            ],
            'companies' => $user->companies->map(fn (Company $c): array => [
                'id' => $c->id,
                'name' => $c->displayName(),
            ])->all(),
            // Each with its direction, because a revoke and a grant look nothing alike to an
            // administrator and the flat list of keys could not tell them apart.
            'permission_overrides' => $user->permissionOverrides->map(fn (Permission $p): array => [
                'key' => $p->key,
                'granted' => (bool) $p->pivot->granted,
            ])->values()->all(),
            'last_login_at' => $user->last_login_at?->toIso8601String(),
            'locked_until' => $user->locked_until?->toIso8601String(),
            'created_at' => $user->created_at?->toIso8601String(),
        ];
    }
}
