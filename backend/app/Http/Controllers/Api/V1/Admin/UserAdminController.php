<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\CompanyAuthorityDesk;
use App\Domain\Access\CompanyContext;
use App\Domain\Access\EffectivePermissions;
use App\Domain\Access\Escalation;
use App\Domain\Access\OutsideAccounts;
use App\Domain\Access\PasswordPolicy;
use App\Domain\Access\Permissions;
use App\Domain\Access\Recovery\PrivilegedAccount;
use App\Domain\Access\SignedInDevices;
use App\Domain\Access\TwoFactorPolicy;
use App\Domain\Access\WhoDecides;
use App\Http\Controllers\Controller;
use App\Http\Support\AuthorityRefusal;
use App\Http\Support\CompanyGrantView;
use App\Http\Support\RecoveryView;
use App\Http\Support\SignInNameIsFree;
use App\Models\Company;
use App\Models\Currency;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Who may sign in, and what each of them can see.
 *
 * Accounts are created here and nowhere else — there is no public registration.
 *
 * ## The owner creates the account and hands it over
 *
 * This screen used to mint a random sixteen-character password, show it once and force a
 * change at first sign-in, on the reasoning that an administrator should never know a
 * colleague's password. The owner's decision, recorded as note ٤ in
 * `docs/feature-requests/OWNER_NOTES.md` and reaffirmed, is that this is the wrong trade for
 * an internal dashboard he hands out by hand: he types the password, says it to the person,
 * and the account works. So:
 *
 * - the owner sets the password himself, and it may be as simple as `1234` — the rules are
 *   {@see PasswordPolicy}, which is also what the change-password flow reads;
 * - an e-mail address is optional; a `username` is a sign-in identifier in its own right;
 * - two-factor is not required of anybody, the owner included
 *   ({@see TwoFactorPolicy});
 * - a forced change at first sign-in is offered and is off by default, because forcing it
 *   would undo the handover — the colleague changes the password, the owner no longer knows
 *   it, and with no e-mail address there is no self-service way back.
 *
 * None of that touched the defences around signing in. A wrong password is still counted and
 * still locks the account before any hash is compared, the account still has its own rate
 * limiter, and turning the second factor off still takes the second factor.
 *
 * ## Every change to an account is audited
 *
 * Creation, edit, deletion and a password set by an administrator each write an entry naming
 * the actor. That is how the owner finds out if an account he did not create appears.
 */
final class UserAdminController extends Controller
{
    /**
     * Changes to the owner record that NOBODY may make here, the owner included.
     *
     * Role, active state and company access are the three that can lock the platform out of
     * itself, and recovering from any of them needs a shell on the host.
     *
     * @var list<string>
     */
    private const OWNER_FIELDS_NOBODY_MAY_CHANGE = ['role_id', 'is_active', 'company_ids'];

    /**
     * Changes to the owner record that a NON-OWNER administrator may make. Deliberately none.
     *
     * This list is empty and is still written down, because the shape is the point. The guard
     * here used to enumerate the three keys above and allow everything else, so every field
     * added to the validated set since defaulted to writable on the owner's own record:
     *
     * - `email` — the owner's stored sign-in address became whatever the administrator chose,
     *   and the owner could no longer sign in with the address they know.
     * - `force_password_change` — set the flag, and the purge at the end of `update()` took
     *   every one of the owner's tokens with it.
     * - `name`, `locale`, `timezone`, `reporting_currency` — the owner's own profile, edited
     *   by somebody else.
     *
     * Reproduced over HTTP against an administrator holding only `admin.view` and
     * `admin.manage_users`: 200 on each. Inverted, a field added to `update()`'s rules
     * tomorrow is refused on the owner record until somebody puts it in this list on purpose.
     *
     * There is nothing an administrator legitimately needs here: every one of those fields is
     * the owner's own, and the owner changes them from their own profile.
     *
     * @var list<string>
     */
    private const OWNER_FIELDS_A_NON_OWNER_MAY_CHANGE = [];

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly CompanyAuthorityDesk $desk,
        private readonly PrivilegedAccount $privileged,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $users = User::query()
            ->with(['role:id,key,name,name_ar', 'companies:id,name,display_name_override', 'permissionOverrides', 'madeBy:id,name', 'passwordSetBy:id,name'])
            // Both spellings. The web client has always asked for `include_deactivated`, this
            // handler has always read `with_deleted`, and nothing failed loudly: the screen
            // simply never showed a deactivated account, and the "restore" action it renders
            // for one could not be reached from the list it rendered. Accepting both is the fix
            // that does not require every client to ship on the same day.
            ->when(
                $request->boolean('with_deleted') || $request->boolean('include_deactivated'),
                fn ($q) => $q->withTrashed(),
            )
            ->when($request->string('search')->trim()->isNotEmpty(), function ($q) use ($request): void {
                $term = '%'.$request->string('search')->trim()->value().'%';
                // `username` as well, since it is now a sign-in identifier in its own right and
                // may be the only one an account has — searching for the person the owner just
                // created by the name he gave them would otherwise find nothing.
                $q->where(fn ($inner) => $inner->where('name', 'ilike', $term)
                    ->orWhere('email', 'ilike', $term)
                    ->orWhere('username', 'ilike', $term));
            })
            ->orderByDesc('is_owner')
            ->orderBy('name')
            ->get();

        return response()->json([
            'data' => $users->map(fn (User $user): array => $this->present($user, $request->user()))->all(),
            'meta' => [
                'roles' => Role::query()->orderBy('sort_order')->get(['id', 'key', 'name', 'name_ar', 'is_system']),
                // What this reader may open to somebody, which is what they hold.
                'companies' => Company::query()
                    ->when(! $request->user()->is_owner, static fn ($held) => $held->whereKey(CompanyContext::givenTo($request->user())))
                    ->orderBy('sequence')->get(['id', 'name', 'display_name_override']),
                // So the create form can state the minimum rather than discovering it from a
                // rejection. A policy the person meets by trial and error is a policy that
                // reads as an obstacle, which is the complaint note ٤ is about.
                'password_policy' => PasswordPolicy::current(),
                // Whether this installation obliges anybody to enrol. Shipped false, so the
                // screen can say "optional" truthfully instead of implying a requirement that
                // the middleware no longer enforces.
                'two_factor_required_for_admin' => TwoFactorPolicy::requiredForAdministration(),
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

        $rows = EffectivePermissions::for($user, $request->user());

        return response()->json([
            'data' => [
                'user' => $this->present($user, $request->user()),
                'permissions' => $rows,
                'reach' => EffectivePermissions::reach($user, $request->user()),
            ],
            'meta' => [
                'counts' => EffectivePermissions::summarise($rows),
                'groups' => Permissions::groups(),
                // What the reader is allowed to hand out. An administrator cannot grant a
                // permission they do not hold themselves, nor one that only an owner gives, so the
                // screen greys those rather than offering a control that will be refused on save.
                'grantable' => Escalation::mayGive($request->user()),
                'note' => 'A permission is only half of what somebody can reach. The companies '
                    .'below bound every figure they are allowed to read, and a permission over a '
                    .'company they do not hold shows them nothing.',
                'note_ar' => 'الصلاحية نصف ما يستطيع الشخص الوصول إليه. فالشركات أدناه تحدّ كل '
                    .'رقم يُسمح له بقراءته، والصلاحية على شركة لا يملكها لا تُظهر له شيئاً.',
            ],
        ]);
    }

    /**
     * Who may say yes today to what waits for a second person: everybody who holds a permission that
     * only an owner gives, permission by permission, and how they came by it.
     */
    public function whoDecides(Request $request): JsonResponse
    {
        $holders = WhoDecides::today($request->user());

        return response()->json([
            'data' => array_map(
                static fn (string $permission, array $people): array => CompanyGrantView::permission($permission) + ['people' => $people],
                array_keys($holders),
                $holders,
            ),
            'meta' => [
                'as_of' => now()->toIso8601String(),
                // They hold every one of these, so they are named once and not under each.
                'owners' => User::query()->where('is_owner', true)->where('is_active', true)->orderBy('name')->get(['id', 'name'])
                    ->map(static fn (User $owner): array => ['id' => (int) $owner->id, 'name' => $owner->name])->all(),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $policy = PasswordPolicy::current();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],

            /*
             * One of these two is required, not both and not neither.
             *
             * `required_without` on each, so an account always has something to sign in with
             * and the error names the field the owner left blank rather than a rule he cannot
             * see. The table carries the same guarantee as a check constraint, because a
             * seeder or a console command reaches the rows without passing through here.
             */
            'username' => [
                'nullable',
                'required_without:email',
                'string',
                'min:3',
                'max:64',
                // No '@', so a username can never look like an e-mail address. Sign-in searches
                // both columns in one query; if the namespaces could overlap, one person's
                // username could shadow another's address and the planner would decide whose
                // account the password was checked against. Letters, digits, dot, dash and
                // underscore — enough for `ali`, `ali.hassan` or `warehouse-2`, and nothing
                // that reads as an address or a path.
                'regex:/^[A-Za-z0-9._-]+$/',
                new SignInNameIsFree,
            ],

            // 'rfc' without 'dns': the dns rule performs a live MX lookup, which makes creating
            // a colleague's account depend on an outbound DNS query and sends the domain to a
            // resolver. On a deployment with restricted egress it fails for perfectly good
            // addresses, and a validator that rejects real input is worse than a lenient one.
            'email' => [
                'nullable',
                'required_without:username',
                'email:rfc',
                'max:190',
                new SignInNameIsFree,
            ],

            /*
             * The password the owner types, and hands over.
             *
             * Required, and not defaulted. Falling back to a generated string when the field
             * is absent would put this handler back where it started — an account whose
             * password is something the owner never saw — and would do it silently, to a
             * client that had simply left the field out. If the owner is handing the account
             * over, he types what he is handing over.
             *
             * The rules are the stored policy, shipped permissive so that `1234` is accepted,
             * and they are the same rules `PasswordController` applies to a change — so an
             * owner is never told here that a password is fine and told the opposite when the
             * person tries to keep it.
             */
            'password' => ['required', ...$policy->rules()],

            /*
             * Whether the person must change it at first sign-in. Off unless asked for.
             *
             * It used to be unconditional. With a password the owner chose and said out loud,
             * forcing a change hands the account to the colleague and takes it away from the
             * owner in the same breath — and because an e-mail address is optional there is no
             * reset link to fall back on, so the owner's only way back in is to set the
             * password again from this screen. The capability is kept, because an owner who
             * dictates a password over the telephone may well want it changed, and
             * `ForcePasswordPage` is still the screen that does it.
             */
            'must_change_password' => ['sometimes', 'boolean'],

            'role_id' => ['required', Rule::exists('roles', 'id')],
            // Always sent, and it may be empty: a company opens its legal entity with it and has no
            // last day, so whoever is let into one legal entity by name and until a day holds none.
            'company_ids' => ['present', 'array'],
            'company_ids.*' => self::companyRule($request->user()),
            'locale' => ['sometimes', Rule::in(config('premier.supported_locales', ['ar', 'en']))],
            'timezone' => ['sometimes', 'timezone'],
            'reporting_currency' => ['sometimes', 'nullable', ...Currency::codeRules()],
            'permission_overrides' => ['sometimes', 'array'],
            'permission_overrides.*' => ['required'],
            'permission_overrides.*.key' => ['sometimes', Rule::in(array_keys(Permissions::catalogue()))],
            'permission_overrides.*.granted' => ['sometimes', 'boolean'],
        ]);

        if ($refused = $this->wouldEscalate($request->user(), $data, null) ?? $this->refuseForAnAdviser(null, $data)) {
            return $refused;
        }

        $user = DB::transaction(function () use ($data, $request): User {
            $user = new User;
            $user->name = $data['name'];
            $user->username = $this->normaliseUsername($data['username'] ?? null);
            $user->email = filled($data['email'] ?? null) ? mb_strtolower((string) $data['email']) : null;
            $user->givePassword(Hash::make($data['password']), $request->user(), (bool) ($data['must_change_password'] ?? false));
            $user->created_by = $request->user()?->id;
            $user->role_id = $data['role_id'];
            $user->locale = $data['locale'] ?? config('app.locale');
            $user->timezone = $data['timezone'] ?? config('premier.business_timezone', 'Asia/Kuwait');
            $user->reporting_currency = $data['reporting_currency'] ?? null;
            $user->is_owner = false;
            $user->is_active = true;
            $user->save();

            $user->companies()->sync(self::numbers($data['company_ids']));
            $this->syncOverrides($user, $data['permission_overrides'] ?? []);

            /*
             * The audit entry, in the same transaction as the account: a recovery reads here who gave
             * somebody their password. No password and no hash in the context — `Redactor` would mask a
             * key called `password` anyway, and nothing here hands it one to mask.
             *
             * `identifier` is recorded because it is the thing the owner reads this entry for: an
             * account he did not create appearing in the list is the case this trail exists to
             * answer, and "a user was created" without saying which one does not answer it.
             */
            $this->audit->log('admin.user_created', $user, context: [
                'identifier' => $user->signInLabel(),
                'role_id' => $user->role_id,
                'company_ids' => self::numbers($data['company_ids']),
                'has_email' => $user->email !== null,
                'must_change_password' => $user->must_change_password,
            ]);

            return $user;
        });

        return response()->json([
            // No `temporary_password` in the meta: there is no longer a password the server
            // chose. The owner knows what he typed, which is the whole point of the change,
            // and echoing it back would put it in a response body, a browser's memory and
            // possibly a log for no benefit at all.
            'data' => $this->present($user->fresh(['role', 'companies', 'permissionOverrides']), $request->user()),
            'meta' => [
                'note' => $user->must_change_password
                    ? 'Hand the password over. The account must change it at first sign-in and cannot reach anything else until it does.'
                    : 'Hand the password over. The account can sign in with it straight away.',
            ],
        ], 201);
    }

    /**
     * Set somebody's password for them, because there is nobody else who can.
     *
     * An account may have no e-mail address, so there is no reset link and no mailbox to send
     * one to; this is the answer to "they forgot it". It is the handover again rather than a
     * recovery flow: the owner types a password, says it to the person, and the account works.
     *
     * What it deliberately does:
     *
     * - runs the same authority checks the rest of this controller runs, because setting
     *   somebody's password is taking their account, and an administrator must not be able to
     *   take an account that holds more than they do;
     * - deletes every token the account holds. The old password may be what somebody else is
     *   using; leaving its sessions open would make the reset ornamental;
     * - writes an audit entry naming who did it.
     *
     * It is behind `reauth`, like every other act here, so a borrowed session cannot use it.
     */
    public function setPassword(Request $request, User $user): JsonResponse
    {
        $policy = PasswordPolicy::for($user);

        $data = $request->validate([
            'password' => ['required', ...$policy->rules()],
            'must_change_password' => ['sometimes', 'boolean'],
        ]);

        $actor = $request->user();

        // The owner's own password is the owner's own business. An administrator who could set
        // it would hold the owner's account, and with it every permission and every company —
        // which is precisely what `OWNER_FIELDS_A_NON_OWNER_MAY_CHANGE` being empty is for.
        if ($user->is_owner && ! (bool) $actor?->actsAsOwner()) {
            return response()->json([
                'error' => 'owner_account_protected',
                'message' => 'Only the owner can set the owner account\'s password.',
                'message_ar' => 'لا يضبط كلمة مرور حساب المالك إلا المالك.',
            ], 403);
        }

        // The same gauntlet `restore()` runs, and for the same reason: an administrator who
        // cannot grant themselves the profit figures must not be able to take over an account
        // that already holds them.
        if ($actor !== null && ! $user->is($actor) && ($refused = $this->refuseTheAccount('password', $actor, $user)) !== null) {
            return $refused;
        }

        $revoked = DB::transaction(function () use ($user, $data, $actor): int {
            // The recovery asks its holder for the password they have, which proves something only while
            // nobody else decides what that is.
            if ($this->isBeingRecovered($user)) {
                throw new HttpResponseException(RecoveryView::passwordWaits());
            }

            $user->givePassword(Hash::make($data['password']), $actor, (bool) ($data['must_change_password'] ?? false))->forceFill([
                // The streak and the lockout belong to the old password. An account locked out
                // by somebody guessing is an account whose owner is now being handed a new
                // password, and making them wait out the lockout as well helps nobody.
                'failed_login_count' => 0,
                'locked_until' => null,
            ])->save();

            $count = SignedInDevices::end($user);

            // While the row is held. A recovery that waits for this change reads here who made it.
            $this->audit->log('admin.user_password_set', $user, context: [
                'identifier' => $user->signInLabel(),
                'sessions_revoked' => $count,
                'must_change_password' => $user->must_change_password,
            ]);

            return $count;
        });

        return response()->json([
            'data' => ['sessions_revoked' => $revoked],
            'meta' => ['note' => 'Hand the password over. Every session the account had open has been signed out.'],
        ]);
    }

    public function update(Request $request, User $user): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:120'],

            /*
             * Either identifier may be cleared, but not the last one standing.
             *
             * `nullable` on both, so an owner who typed an address and changed his mind can
             * take it off again; and a rule object below that refuses the combination which
             * would leave the account with nothing to sign in with. Doing it as a closure
             * rather than `required_without` is deliberate: on an update the other identifier
             * may be absent from the payload and still present on the record, which
             * `required_without` cannot see and would reject.
             */
            'username' => [
                'sometimes',
                'nullable',
                'string',
                'min:3',
                'max:64',
                // See `store()`: no '@', so usernames and addresses stay disjoint namespaces
                // and the sign-in lookup can never match two accounts.
                'regex:/^[A-Za-z0-9._-]+$/',
                new SignInNameIsFree($user),
            ],
            'email' => ['sometimes', 'nullable', 'email:rfc', 'max:190', new SignInNameIsFree($user)],
            'role_id' => ['sometimes', Rule::exists('roles', 'id')],
            'is_active' => ['sometimes', 'boolean'],
            'company_ids' => ['sometimes', 'array'],
            'company_ids.*' => self::companyRule($request->user()),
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

        // An account with neither identifier cannot sign in, and the row would be refused by
        // the table's own check constraint as a 500 rather than as something the owner can
        // read. Computed against the record as it will be, not as the payload is: an update
        // that clears the address while leaving an existing username alone is fine, and an
        // update that clears the only one there is, is not.
        if ($refused = $this->refuseLeavingNoIdentifier($user, $data)) {
            return $refused;
        }

        // The owner account keeps its own keys, whoever is asking — the owner included.
        // Letting anybody demote, deactivate or re-scope it is how a platform locks everyone
        // out of itself, and an owner can do that to themselves by accident as readily as an
        // administrator can on purpose.
        if ($user->is_owner) {
            foreach (self::OWNER_FIELDS_NOBODY_MAY_CHANGE as $protected) {
                if (array_key_exists($protected, $data)) {
                    return response()->json([
                        'error' => 'owner_account_protected',
                        'message' => 'The owner account\'s role, active state and company access cannot be changed here.',
                        'message_ar' => 'لا يُغيَّر من هنا دور حساب المالك ولا حالته ولا الشركات التي يصل إليها.',
                    ], 422);
                }
            }
        }

        if ($refused = $this->refuseNonOwnerEditingOwner($request->user(), $user, $data)) {
            return $refused;
        }

        if ($refused = $this->wouldEscalate($request->user(), $data, $user) ?? $this->refuseForAnAdviser($user, $data)) {
            return $refused;
        }

        $before = $user->getAttributes();
        $reached = self::reach($user);

        $ended = DB::transaction(function () use ($user, $data, $request, $reached, $before): Collection {
            $recovered = $this->isBeingRecovered($user);

            $user->fill(array_intersect_key($data, array_flip([
                'name', 'role_id', 'is_active', 'locale', 'timezone', 'reporting_currency',
            ])));

            if (array_key_exists('email', $data)) {
                $user->email = filled($data['email']) ? mb_strtolower((string) $data['email']) : null;
            }

            if (array_key_exists('username', $data)) {
                $user->username = $this->normaliseUsername($data['username']);
            }

            if (($data['force_password_change'] ?? false) === true) {
                $user->must_change_password = true;
            }

            $user->save();

            $lost = array_key_exists('company_ids', $data)
                ? $user->companies()->sync(Escalation::companiesAfter($request->user(), self::numbers($data['company_ids']), $reached['admin.company_access_changed']))['detached']
                : [];

            if (array_key_exists('permission_overrides', $data)) {
                $this->syncOverrides($user, $data['permission_overrides']);
            }

            // What they sign in with is how they stop it, and their role and rights are why one person or
            // two had to open it. Turning the account off stays possible: no link works for one that is.
            if ($recovered && ($user->wasChanged(['name', 'email', 'username', 'role_id']) || self::reach($user->refresh()) !== $reached)) {
                throw new HttpResponseException(RecoveryView::accountWaits());
            }

            // While the row is held. A recovery that waits for this change reads here who made it.
            $this->audit->logChange('admin.user_updated', $user, $before);

            return $this->desk->endWithTheCompanies($request->user(), $user, array_map(intval(...), $lost));
        });

        // Neither is a column of the account, so the entry above does not say that it changed. Who
        // was given which company is what this trail is read for.
        foreach (self::reach($user->refresh()) as $act => $now) {
            if ($now !== $reached[$act]) {
                $this->audit->log($act, $user, context: ['before' => $reached[$act], 'after' => $now]);
            }
        }

        // What they were allowed in those companies went with them, and each company is told so.
        foreach ($ended as $grant) {
            $this->audit->log('admin.company_authority_taken_back', $grant, context: [
                'person_id' => (int) $grant->user_id,
                'permission' => $grant->permission?->key,
                'with_the_company' => true,
            ], companyId: (int) $grant->company_id);
        }

        /*
         * Anything that narrows what this person may see takes effect on their next request,
         * not whenever their current token happens to expire.
         *
         * `force_password_change` used to be in this condition and is not any more, which is
         * a deliberate decoupling rather than a relaxation. `RequirePasswordChange` already
         * refuses every route but the password change itself while the flag is set, so the
         * flag by itself stops the account reaching any data — deleting the tokens on top of
         * it added no protection and took away the one session from which the person could
         * actually complete the change. What it did add was a weapon: setting the flag signed
         * the account out everywhere, and on the owner's record that meant an administrator
         * could lock the owner out with one field. Deactivating an account is the act that
         * means "stop now", and `destroy()` still takes the tokens.
         */
        if ($this->accessWasNarrowed($data)) {
            // Each notice asks again what its reader may read, so a phone goes on hearing of the rest. Closing the account ends that.
            $user->is_active ? $user->tokens()->delete() : SignedInDevices::end($user);
            $this->audit->log('admin.user_tokens_revoked', $user, context: ['reason' => 'access_changed']);
        }

        return response()->json(['data' => $this->present($user->fresh(['role', 'companies', 'permissionOverrides']), $request->user())]);
    }

    public function destroy(Request $request, User $user): JsonResponse
    {
        if ($user->is_owner) {
            return response()->json([
                'error' => 'owner_account_protected',
                'message' => 'The owner account cannot be deactivated.',
                'message_ar' => 'لا يمكن تعطيل حساب المالك.',
            ], 422);
        }

        if ($user->is($request->user())) {
            return response()->json([
                'error' => 'cannot_deactivate_self',
                'message' => 'Deactivate your own account from another administrator\'s session.',
                'message_ar' => 'لا تعطّل حسابك من جلستك. يعطّله مسؤول آخر من جلسته.',
            ], 422);
        }

        SignedInDevices::end($user);
        $user->is_active = false;
        $user->save();
        $user->delete();

        $this->audit->log('admin.user_deactivated', $user);

        return response()->json([
            'data' => ['deactivated' => true],
            'meta' => ['note' => 'The account is kept so the audit trail still names who did what. It can be restored.'],
        ]);
    }

    /**
     * Bring a deactivated account back — which is a grant, and is now treated as one.
     *
     * Restoring is not an administrative tidy-up: the account comes back holding every
     * permission and every company it held when it was deactivated, and it comes back with the
     * password it had. So it ran none of the three checks `store()` and `update()` run, and an
     * administrator who could not grant themselves profit figures could instead resurrect a
     * dormant account that already held them. Worse, if an owner account had ever been
     * deactivated, a non-owner administrator could bring it back under a password they may
     * well have set themselves.
     *
     * Three things are therefore true here that were not:
     *
     * 1. The authority gauntlet runs. The actor must hold every permission the restored
     *    account holds, and must be able to hand out its role — the same two questions
     *    `wouldEscalate()` asks when that authority is handed out one key at a time.
     * 2. An owner account is restored by the owner and nobody else.
     * 3. The credential does not survive. The old password stops authenticating and a
     *    one-time one is issued, shown once, exactly as a new account's is — so a reset is
     *    what actually happens rather than what `must_change_password` advises. Every token
     *    the account held before it was deactivated goes too; `destroy()` deletes them, and
     *    this makes certain of it rather than assuming.
     */
    public function restore(Request $request, int $id): JsonResponse
    {
        $user = User::onlyTrashed()->with(['role', 'permissionOverrides'])->findOrFail($id);
        $actor = $request->user();

        if ($user->is_owner && ! (bool) $actor?->actsAsOwner()) {
            return response()->json([
                'error' => 'owner_account_protected',
                'message' => 'Only the owner can restore the owner account.',
                'message_ar' => 'لا يستعيد حساب المالك إلا المالك.',
            ], 403);
        }

        if ($actor !== null && ($refused = $this->refuseTheAccount('restore', $actor, $user)) !== null) {
            return $refused;
        }

        $temporaryPassword = Str::password(16);

        DB::transaction(function () use ($user, $temporaryPassword, $actor): void {
            if ($this->isBeingRecovered($user)) {
                throw new HttpResponseException(RecoveryView::passwordWaits());
            }

            $user->restore();
            $user->is_active = true;
            $user->givePassword(Hash::make($temporaryPassword), $actor, mustChange: true)->save();

            SignedInDevices::end($user);
            $this->audit->log('admin.user_restored', $user, context: ['credential' => 'reissued']);
        });

        return response()->json([
            'data' => $this->present($user->fresh(['role', 'companies', 'permissionOverrides']), $request->user()),
            'meta' => [
                'temporary_password' => $temporaryPassword,
                'note' => 'Shown once. The password the account had before it was deactivated no longer works, and this one must be changed at first sign-in.',
            ],
        ]);
    }

    /**
     * Whether somebody is letting them back in now, asked with the row held: a recovery that is opened
     * at the same moment waits for this change, or this change for it.
     */
    private function isBeingRecovered(User $user): bool
    {
        return User::query()->withTrashed()->whereKey($user->id)->lockForUpdate()->value('recovering_since') !== null;
    }

    /**
     * The owner record, edited by somebody who is not the owner: refuse anything not allowed.
     *
     * Allow-list, not deny-list. {@see self::OWNER_FIELDS_A_NON_OWNER_MAY_CHANGE} for what
     * the deny-list cost and why this one is empty. The refusal names the fields it refused,
     * so an administrator is told which control to leave alone rather than being told "no".
     *
     * @param  array<string, mixed>  $data
     */
    private function refuseNonOwnerEditingOwner(?User $actor, User $subject, array $data): ?JsonResponse
    {
        if (! $subject->is_owner || (bool) $actor?->actsAsOwner()) {
            return null;
        }

        $refused = array_values(array_diff(
            array_keys($data),
            self::OWNER_FIELDS_A_NON_OWNER_MAY_CHANGE,
        ));

        if ($refused === []) {
            return null;
        }

        return response()->json([
            'error' => 'owner_account_protected',
            'message' => 'Only the owner can change the owner account.',
            'message_ar' => 'لا يغيّر حساب المالك إلا المالك.',
            'fields' => $refused,
        ], 422);
    }

    /**
     * Refuse any change that would hand out authority the person making it has not got.
     *
     * Two ways to walk up the ladder through this screen: assign somebody a role that holds
     * more than you do, or tick a permission override you do not hold — on a colleague, who
     * then tells you what it says, or on yourself. Both are closed here, and so is editing
     * your own account's authority at all. A company is authority as well: everything somebody
     * may do, they may do there. The owner is outside the rule.
     *
     * @param  array<string, mixed>  $data
     */
    private function wouldEscalate(User $actor, array $data, ?User $subject): ?JsonResponse
    {
        $had = $subject === null ? [] : self::reach($subject)['admin.company_access_changed'];
        $asked = array_key_exists('company_ids', $data) ? self::numbers($data['company_ids']) : $had;
        // A form sends the companies somebody has beside what was changed, and that changes none of them.
        $otherCompanies = array_diff($asked, $had) !== [] || array_diff($had, Escalation::companiesAfter($actor, $asked, $had)) !== [];
        $touchesAuthority = $otherCompanies || array_key_exists('role_id', $data) || array_key_exists('permission_overrides', $data);

        if ($touchesAuthority && Escalation::isOwnAuthority($actor, subject: $subject)) {
            return response()->json([
                'error' => 'own_account',
                'message' => 'You cannot change your own role, permissions or companies. Ask the owner.',
                'message_ar' => 'لا يمكنك تغيير دورك ولا صلاحياتك ولا الشركات المتاحة لك. اطلب ذلك من المالك.',
            ], 422);
        }

        $role = $subject?->role;

        // A form sends the role somebody has beside what was changed. Leaving it is not giving it.
        if (array_key_exists('role_id', $data) && (int) $data['role_id'] !== (int) $role?->id) {
            $role = Role::query()->find($data['role_id']);

            if ($role !== null && ($refused = Escalation::beyondRole($actor, $role)) !== null) {
                return AuthorityRefusal::toGiveTheRole($refused);
            }
        }

        if (array_key_exists('permission_overrides', $data)
            && ($refused = Escalation::beyond($actor, EffectivePermissions::newlyGiven(
                $subject, $role, EffectivePermissions::overridesFrom($data['permission_overrides'])
            ))) !== null) {
            return AuthorityRefusal::toGive($refused);
        }

        return Escalation::companiesBeyond($actor, $asked, $had) === [] ? null : AuthorityRefusal::toOpenACompany();
    }

    /** @return list<mixed> an owner reaches every company there is, and is told of a number that is none */
    private static function companyRule(User $actor): array
    {
        return $actor->is_owner ? ['integer', Rule::exists('companies', 'id')] : ['integer'];
    }

    /**
     * @param  array<array-key, int|string>  $ids
     * @return list<int>
     */
    private static function numbers(array $ids): array
    {
        return array_values(array_unique(array_map(intval(...), $ids)));
    }

    /**
     * Refuse to put into somebody's hands an account that may do or see more than they can: to set
     * its password (`password`) or to bring it back (`restore`).
     *
     * Role first, then the keys, which is the order {@see self::wouldEscalate()} asks them in: what the
     * account may do includes everything its role carries, so asking about the keys first would name
     * one arbitrary key out of a dozen for what is really a role they cannot hand out.
     */
    private function refuseTheAccount(string $act, User $actor, User $user): ?JsonResponse
    {
        if ($actor->actsAsOwner()) {
            return null;
        }

        // Somebody from outside chooses their own from the invitation, and what they sign is worth
        // something because nobody who works here can sign it for them.
        if ($user->isFromOutside()) {
            return AuthorityRefusal::toHaveTheAccount($act, 'outside_account');
        }

        $user->loadMissing(['role', 'permissionOverrides']);

        if ($user->role !== null && ($refused = Escalation::beyondRole($actor, $user->role)) !== null) {
            return AuthorityRefusal::toHaveTheAccount($act, 'role_beyond_your_own', $refused);
        }

        if (($refused = Escalation::beyondAccount($actor, $user)) !== null) {
            return AuthorityRefusal::toHaveTheAccount($act, 'permission_not_held', $refused);
        }

        return $this->privileged->reachesMoreThan($actor, $user) ? AuthorityRefusal::toHaveTheAccount($act, 'reaches_more_than_you') : null;
    }

    /**
     * Refuse to give an account from outside the business anything its engagement does not.
     *
     * @param  array<string, mixed>  $data
     */
    private function refuseForAnAdviser(?User $subject, array $data): ?JsonResponse
    {
        $problem = OutsideAccounts::problemWith($subject, $data, EffectivePermissions::overridesFrom($data['permission_overrides'] ?? []));

        return $problem === null ? null : response()->json([
            'error' => 'outside_account_'.$problem,
            'message' => __('legal_advisers.accounts.'.$problem, locale: 'en'),
            'message_ar' => __('legal_advisers.accounts.'.$problem, locale: 'ar'),
        ], 422);
    }

    /**
     * Lower-cased and trimmed, or null when it is blank.
     *
     * The same normalisation `email` has always had, for the same reason: what is stored is the
     * canonical form and {@see User::findBySignInIdentifier()} asks for the canonical form, so
     * `Ali` and `ali` must not become two accounts. An empty string is a cleared username
     * rather than a username of no characters — the unique index would accept exactly one of
     * those and then refuse every account created after it.
     */
    private function normaliseUsername(mixed $username): ?string
    {
        if (! is_string($username)) {
            return null;
        }

        $normalised = mb_strtolower(trim($username));

        return $normalised === '' ? null : $normalised;
    }

    /**
     * Refuse an update that would leave an account with nothing to sign in with.
     *
     * Computed against the record as it WILL be, not as the payload is. An update that clears
     * the address while leaving an existing username alone is fine, and `required_without`
     * cannot express that: on a PATCH the surviving identifier is usually absent from the
     * payload and present on the row, which the rule reads as absent and refuses.
     *
     * Without this the row reaches the table's `users_identifier_present` check and comes back
     * as a 500 — a constraint violation the owner cannot read, in place of a sentence telling
     * him which box to fill in.
     *
     * @param  array<string, mixed>  $data
     */
    private function refuseLeavingNoIdentifier(User $user, array $data): ?JsonResponse
    {
        $email = array_key_exists('email', $data) ? $data['email'] : $user->email;
        $username = array_key_exists('username', $data) ? $data['username'] : $user->username;

        if (filled($email) || filled($username)) {
            return null;
        }

        return response()->json([
            'error' => 'identifier_required',
            'message' => 'An account needs either an e-mail address or a username to sign in with.',
            'message_ar' => 'يحتاج الحساب إلى بريد إلكتروني أو اسم مستخدم لتسجيل الدخول.',
        ], 422);
    }

    /** @return array<string, array<int|string, int|bool>> what somebody was given beside their role, by the act that changes it */
    private static function reach(User $user): array
    {
        return [
            'admin.company_access_changed' => $user->companies()->orderBy('companies.id')->pluck('companies.id')->map(intval(...))->all(),
            'admin.permissions_changed' => $user->permissionOverrides()->orderBy('key')->get()
                ->mapWithKeys(static fn (Permission $permission): array => [$permission->key => (bool) $permission->pivot->granted])->all(),
        ];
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
    private function present(User $user, User $reader): array
    {
        /*
         * What this account can actually reach, which for the owner is not what the pivot says.
         *
         * The owner's screenshot of this page (note ٤) showed the الشركات column empty on his
         * own row, and that is a display gap rather than a data gap: company access for the
         * owner is not granted row by row, it is implied by `is_owner` and computed in
         * `CompanyContext::allowedIdsFor()`, which returns every active, selected company. So
         * `user_company_access` is legitimately empty for him and this screen read it anyway
         * and reported, of the one account that sees everything, that it sees nothing.
         *
         * Fixed by asking the same question `CompanyContext` asks rather than by writing pivot
         * rows for the owner. Writing them would have put the owner's reach in two places that
         * can disagree: a company discovered from Odoo tomorrow would be reachable by the
         * owner and absent from his list, and the list would then have to be reconciled on
         * every sync. `implicit_companies` says which answer this is, so a client can show
         * "every company" rather than enumerating a list the owner never chose.
         */
        $implicit = (bool) $user->is_owner;

        $companies = $implicit
            ? Company::query()
                ->where('is_active', true)
                ->where('is_selected', true)
                ->orderBy('sequence')
                ->get(['id', 'name', 'display_name_override'])
            : $user->companies;
        $shown = CompanyContext::heldBy($reader, $companies->modelKeys());

        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'username' => $user->username,
            // What the person types at the sign-in screen, so a client does not have to work
            // out which of the two columns is the one to show them.
            'sign_in_identifier' => $user->signInIdentifier(),
            'is_owner' => $user->is_owner,
            // What an adviser may do is in their engagements, so nothing is decided on these pages.
            'from_outside' => $user->isFromOutside(),
            'is_active' => $user->is_active,
            'is_deactivated' => $user->trashed(),
            'must_change_password' => $user->must_change_password,
            // Whoever made an account or gave its password is no second person beside its holder.
            // Null where nobody recorded it, and where they chose the password themselves.
            'made_by' => $user->madeBy?->name,
            'password_given_by' => $user->password_set_by === $user->id ? null : $user->passwordSetBy?->name,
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
            'companies' => $companies->whereIn('id', $shown)->map(fn (Company $c): array => [
                'id' => $c->id,
                'name' => $c->displayName(),
            ])->values()->all(),
            // How many more, which whoever reads this does not hold and is not told the names of.
            'other_companies' => $companies->count() - count($shown),
            'implicit_companies' => $implicit,
            // Each with its direction, because a revoke and a grant look nothing alike to an
            // administrator and the flat list of keys could not tell them apart. By name, so that they keep their places.
            'permission_overrides' => $user->permissionOverrides->sortBy('key')->map(fn (Permission $p): array => [
                'key' => $p->key,
                'granted' => (bool) $p->pivot->granted,
            ])->values()->all(),
            'last_login_at' => $user->last_login_at?->toIso8601String(),
            'locked_until' => $user->locked_until?->toIso8601String(),
            'created_at' => $user->created_at?->toIso8601String(),
        ];
    }
}
