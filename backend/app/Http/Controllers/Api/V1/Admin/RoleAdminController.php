<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Escalation;
use App\Domain\Access\Permissions;
use App\Domain\Access\Roles;
use App\Http\Controllers\Controller;
use App\Http\Support\AuthorityRefusal;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Roles, and the permission catalogue they are built from.
 *
 * The owner role is not listed as editable: it holds everything by definition, and the code
 * that answers "may this person see profit?" short-circuits on `is_owner` before it ever reads
 * a permission row. Showing checkboxes for it would imply they do something.
 */
final class RoleAdminController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(Request $request): JsonResponse
    {
        $roles = Role::query()
            ->with('permissions:id,key')
            ->withCount('users')
            ->orderBy('sort_order')
            ->get();

        return response()->json([
            'data' => $roles->map(fn (Role $role): array => [
                'id' => $role->id,
                'key' => $role->key,
                'name' => $role->name,
                'name_ar' => $role->name_ar,
                'description' => $role->description,
                'is_system' => $role->is_system,
                'is_owner_role' => $role->key === 'owner',
                'user_count' => $role->users_count,
                // In one order however the database reads them: the same question has one answer.
                'permissions' => $role->permissions->pluck('key')->sort()->values()->all(),
            ])->all(),
            'meta' => [
                'catalogue' => $this->catalogue(),
                // What the reader may write into a role. The rest is shown, and says who gives it.
                'grantable' => Escalation::mayGive($request->user()),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'key' => ['required', 'string', 'max:60', 'regex:/^[a-z][a-z0-9_]*$/', Rule::unique('roles', 'key')],
            'name' => ['required', 'string', 'max:120'],
            'name_ar' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:500'],
            'permissions' => ['required', 'array'],
            'permissions.*' => [Rule::in(array_keys(Permissions::catalogue()))],
        ]);

        if ($refused = Escalation::beyond($request->user(), $data['permissions'])) {
            return AuthorityRefusal::toGive($refused);
        }

        $role = new Role;
        $role->key = $data['key'];
        $role->name = $data['name'];
        $role->name_ar = $data['name_ar'];
        $role->description = $data['description'] ?? null;
        $role->is_system = false;
        $role->sort_order = (int) (Role::max('sort_order') ?? 0) + 10;
        $role->save();

        $role->permissions()->sync($this->permissionIds($data['permissions']));

        $this->audit->log('admin.role_created', $role, context: ['permissions' => $data['permissions']]);

        return response()->json(['data' => ['id' => $role->id, 'key' => $role->key]], 201);
    }

    public function update(Request $request, Role $role): JsonResponse
    {
        if ($role->key === 'owner') {
            return response()->json([
                'error' => 'owner_role_immutable',
                'message' => 'The owner role always holds every permission and cannot be edited.',
                'message_ar' => 'دور المالك يملك كل الصلاحيات دائماً، ولا يمكن تعديله.',
            ], 422);
        }

        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:120'],
            'name_ar' => ['sometimes', 'string', 'max:120'],
            'description' => ['sometimes', 'nullable', 'string', 'max:500'],
            'permissions' => ['sometimes', 'array'],
            'permissions.*' => [Rule::in(array_keys(Permissions::catalogue()))],
        ]);

        if (Roles::isOutside($role->key) && array_key_exists('permissions', $data)) {
            return response()->json([
                'error' => 'outside_role',
                'message' => __('legal_advisers.accounts.role_opens_nothing', locale: 'en'),
                'message_ar' => __('legal_advisers.accounts.role_opens_nothing', locale: 'ar'),
            ], 422);
        }

        if (Escalation::isOwnAuthority($request->user(), role: $role)) {
            return response()->json([
                'error' => 'own_role',
                'message' => 'You cannot edit the role you hold yourself. Ask the owner to change it.',
                'message_ar' => 'لا يمكنك تعديل الدور الذي تحمله. اطلب من المالك تغييره.',
            ], 422);
        }

        // What the role holds already was given by whoever gave it, and saving something beside it hands nothing out.
        $added = array_values(array_diff($data['permissions'] ?? [], $role->permissions()->pluck('key')->all()));

        if (($refused = Escalation::beyond($request->user(), $added)) !== null) {
            return AuthorityRefusal::toGive($refused);
        }

        $before = [
            ...$role->getAttributes(),
            'permissions' => $role->permissions()->pluck('key')->sort()->values()->all(),
        ];

        $role->fill(array_intersect_key($data, array_flip(['name', 'name_ar', 'description'])));
        $role->save();

        if (array_key_exists('permissions', $data)) {
            $role->permissions()->sync($this->permissionIds($data['permissions']));

            // Tokens carry permissions as abilities, so a role that loses a permission has to
            // lose its sessions too — otherwise the change only applies to people who happen
            // to sign in again.
            $removed = array_diff($before['permissions'], $data['permissions']);

            if ($removed !== []) {
                foreach ($role->users()->get() as $member) {
                    $member->tokens()->delete();
                }

                $this->audit->log('admin.role_permissions_narrowed', $role, context: [
                    'removed' => array_values($removed),
                    'sessions_revoked_for' => $role->users()->count(),
                ]);
            }
        }

        $this->audit->log('admin.role_updated', $role, changes: [
            'before' => $before['permissions'],
            'after' => $role->permissions()->pluck('key')->sort()->values()->all(),
        ]);

        return response()->json(['data' => ['id' => $role->id, 'key' => $role->key]]);
    }

    public function destroy(Role $role): JsonResponse
    {
        if ($role->is_system) {
            return response()->json([
                'error' => 'system_role',
                'message' => 'The roles that ship with the platform cannot be deleted. Edit their permissions instead.',
                'message_ar' => 'لا تُحذف الأدوار التي تأتي مع المنصة. عدّل صلاحياتها بدلاً من ذلك.',
            ], 422);
        }

        if ($role->users()->exists()) {
            return response()->json([
                'error' => 'role_in_use',
                'message' => 'Move the people in this role to another role first.',
                'message_ar' => 'انقل مستخدمي هذا الدور إلى دور آخر أولاً.',
                'user_count' => $role->users()->count(),
            ], 422);
        }

        $this->audit->log('admin.role_deleted', $role, context: ['key' => $role->key]);
        $role->delete();

        return response()->json(['data' => ['deleted' => true]]);
    }

    /**
     * @param  list<string>  $keys
     * @return list<int>
     */
    private function permissionIds(array $keys): array
    {
        return Permission::query()->whereIn('key', $keys)->pluck('id')->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function catalogue(): array
    {
        $groups = [];

        // Permissions::catalogue() yields [group, name, name_ar, sensitive, description, description_ar].
        foreach (Permissions::catalogue() as $key => [$group, $name, $nameAr, $sensitive, $description, $descriptionAr]) {
            $groups[$group][] = [
                'key' => $key,
                'name' => $name,
                'name_ar' => $nameAr,
                'description' => $description,
                'description_ar' => $descriptionAr,
                'sensitive' => $sensitive,
                'by_an_owner_only' => in_array($key, Permissions::givenByAnOwnerOnly(), true),
            ];
        }

        return array_map(
            static fn (string $group, array $items): array => [
                'group' => $group,
                'permissions' => $items,
            ],
            array_keys($groups),
            $groups,
        );
    }
}
