<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Access\AuditLogger;
use App\Domain\Business\Subscriptions\BillingPeriod;
use App\Domain\Odoo\CapabilityDiscovery;
use App\Domain\Odoo\CapabilityLadder;
use App\Domain\Odoo\ConnectionRetention;
use App\Domain\Odoo\Exceptions\OdooException;
use App\Domain\Odoo\Exceptions\UnsafeOdooHostException;
use App\Domain\Odoo\HostApprovals;
use App\Domain\Odoo\KeyLife;
use App\Domain\Odoo\ModelRegistry;
use App\Domain\Odoo\OdooProtocol;
use App\Domain\Odoo\OdooSetupGuide;
use App\Domain\Odoo\PrivateNetwork\PrivateDestinations;
use App\Domain\Odoo\ProtocolProbe;
use App\Domain\Odoo\ProviderFactory;
use App\Domain\Odoo\ReadOnlyRights;
use App\Domain\Odoo\ReleaseDifferences;
use App\Domain\Odoo\ServerIdentity;
use App\Domain\Odoo\SubscriptionSource;
use App\Domain\Odoo\Support\AuthorizedHosts;
use App\Domain\Odoo\Support\HostGuard;
use App\Domain\Support\Redactor;
use App\Domain\Sync\AccountCheck;
use App\Domain\Sync\AccountHealth;
use App\Domain\Sync\ConnectionConcurrency;
use App\Domain\Sync\ProtocolAnswers;
use App\Domain\Sync\SyncCursors;
use App\Domain\Sync\SyncFailure;
use App\Domain\Sync\SyncLane;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\OdooAuthorizedHost;
use App\Models\OdooAuthorizedHostPort;
use App\Models\OdooCapability;
use App\Models\OdooConnection;
use App\Models\SyncCheckpoint;
use App\Models\SyncError;
use App\Models\SyncJob;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Throwable;

/**
 * The Odoo connection: what it points at, whether its key is still good, and whether Odoo
 * itself agrees the integration user cannot write.
 *
 * Three rules this controller exists to keep:
 *
 *  - The API key never comes back out. Not in a response, not in a log, not in the audit trail.
 *    Only the last four characters and the expiry date leave the server.
 *  - A live connection is only ever attempted when someone asks for it in so many words. There
 *    is no implicit test on save, because "save" should not be the thing that first sends a
 *    credential to a third party.
 *  - Switching to the live provider requires a key that is installed and not expired. Half a
 *    configuration is how you end up with an empty dashboard and no idea why.
 */
final class OdooConnectionController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * The Integration Center: every Odoo account the owner has connected.
     */
    public function index(): JsonResponse
    {
        $connections = OdooConnection::query()->orderBy('id')->get();

        return response()->json([
            'data' => $connections->map(fn (OdooConnection $c): array => $this->present($c) + [
                /*
                 * The companies this account holds, under the account.
                 *
                 * `withoutGlobalScopes` because this endpoint administers the connections
                 * themselves: an owner adding a second Odoo account has not yet been granted
                 * access to the companies it is about to discover, and a scoped read would
                 * show the new account as holding nothing. It is safe here and only here,
                 * because the filter on `odoo_connection_id` is unconditional, the route sits
                 * behind `admin.manage_odoo` and a confirmed second factor, and nothing but
                 * the name, currency, colour and the two states leaves the server — no
                 * figures, no partners, no documents. `MultiAccountAdministrationTest`
                 * asserts the filter holds with the two accounts' company ids colliding, and
                 * that a reader without the permission cannot reach this list at all.
                 *
                 * `accent_color` is the colour the owner chose for that company, so the
                 * screen can mark which company a row belongs to in the owner's own scheme
                 * rather than inventing one; `is_selected` is their answer to whether the
                 * company appears in Premier, which is a different question from Odoo's own
                 * `is_active` and must not be collapsed into it.
                 */
                'companies' => Company::withoutGlobalScopes()
                    ->where('odoo_connection_id', $c->id)
                    ->orderBy('sequence')
                    ->get(['id', 'name', 'currency_code', 'accent_color', 'is_active', 'is_selected'])
                    ->map(fn (Company $company): array => [
                        'id' => $company->id,
                        'name' => $company->name,
                        'currency_code' => $company->currency_code,
                        'accent_color' => $company->accent_color,
                        'is_active' => (bool) $company->is_active,
                        'is_selected' => (bool) $company->is_selected,
                    ])->all(),
                'initial_sync_completed_at' => $c->initial_sync_completed_at?->toIso8601String(),
                'unresolved_errors' => SyncError::query()
                    ->where('odoo_connection_id', $c->id)
                    ->whereNull('resolved_at')
                    ->count(),
            ])->all(),
            'meta' => [
                'total' => $connections->count(),
                'active' => $connections->where('is_active', true)->count(),
                // Each account is read on its own schedule, through its own credentials and
                // its own circuit breaker; one failing does not hold up another.
                'note' => $connections->where('is_active', true)->count() > 1
                    ? 'Each active account is synchronised independently.'
                    : null,
                // What the account's form offers. It came with the first save, so on opening the form
                // no version could be chosen, only confirmed.
                'choices' => self::choices(),
            ],
        ]);
    }

    /** @return array<string, mixed> what an account can be set to, and what each protocol needs besides */
    private static function choices(): array
    {
        return [
            'protocols' => OdooProtocol::ALL,
            'requires' => array_combine(OdooProtocol::ALL, array_map(OdooProtocol::requires(...), OdooProtocol::ALL)),
            'series' => OdooProtocol::SERIES,
            'hosting_types' => ServerIdentity::HOSTING_TYPES,
            'editions' => ServerIdentity::EDITIONS,
        ];
    }

    /**
     * Add an Odoo account.
     *
     * It starts disabled and on the demo provider, with no key: adding a connection must not
     * be the thing that first sends a credential to a third party, and must not start
     * reading a server the owner has not yet tested. The sequence is add → install key →
     * verify read-only → test → switch to live, each step authorised on its own.
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120', Rule::unique('odoo_connections', 'name')],
            'base_url' => ['required', 'url:https', 'max:255'],
            'database_name' => ['sometimes', 'nullable', 'string', 'max:120'],
            'hosting_type' => ['sometimes', 'nullable', Rule::in(ServerIdentity::HOSTING_TYPES)],
            'edition' => ['sometimes', 'nullable', Rule::in(ServerIdentity::EDITIONS)],
            'source_identity' => ['sometimes', 'nullable', 'string', 'max:120'],
            'timeout_seconds' => ['sometimes', 'integer', 'min:5', 'max:300'],
            'max_concurrency' => ['sometimes', 'integer', 'min:1', 'max:8'],
            'max_retries' => ['sometimes', 'integer', 'min:0', 'max:5'],
            'page_size' => ['sometimes', 'integer', 'min:20', 'max:2000'],
            'min_sync_interval_seconds' => ['sometimes', 'nullable', 'integer', 'min:60', 'max:32767'],
        ]);

        try {
            HostGuard::fromConfig()->assertSafe($data['base_url']);
        } catch (OdooException $e) {
            // Saved all the same where the server allows an address inside to be asked for. Nothing is sent
            // there before that was approved and opened for this account.
            if (! app(PrivateDestinations::class)->mayBeAskedFor((string) $data['base_url'])) {
                return self::hostRefused('host_not_allowed', $e);
            }
        }

        $connection = OdooConnection::query()->create($data + [
            'provider' => 'mock',
            'is_active' => false,
            'health_state' => 'unknown',
            'circuit_state' => 'closed',
            'consecutive_failures' => 0,
            'created_by' => $request->user()?->id,
        ]);

        // Its own queue lane, so this account's synchronisation does not wait behind another
        // account's chain. Assigned, not asked for: the owner should not have to know what a
        // queue is, and a free-text queue name is the one mistake that makes jobs vanish.
        SyncLane::assign($connection);

        $this->audit->log('admin.odoo_connection_added', $connection, context: [
            'name' => $connection->name,
            'base_url' => $connection->base_url,
        ]);

        return response()->json([
            'data' => $this->present($connection),
            'meta' => [
                // A prefill for the wizard, not something the server decided: a custom domain
                // may point at Odoo Online, and an Odoo.sh production branch answers on
                // .odoo.com like any other. The column stays the owner's own answer.
                'hosting_type_suggestion' => $connection->hosting_type
                    ?? ServerIdentity::suggestHosting($connection->base_url),
                /*
                 * The guided sequence, from here — replacing a hard-coded list of five English
                 * sentences that said roughly this and could not say it in Arabic.
                 *
                 * §13's P2 asked that adding an account *raise its own approval*. It does not, and
                 * that is deliberate: the host's two answers — allowed on this installation, and
                 * approved for this account — are the whole of P2's security half, and approving one
                 * of them as a side effect of creating a row would make the second answer a
                 * formality. What the owner needed was not for the step to disappear but to know it
                 * is next, which is what this is. It names the step, says why it is not done and
                 * gives the route that does it, in the reader's own language.
                 */
                'setup' => OdooSetupGuide::for($connection),
            ],
        ], 201);
    }

    /**
     * What this account holds locally, and what removing it would cost.
     *
     * Read-only. It exists so the two answers in {@see ConnectionRetention} are a decision
     * made with the numbers in hand rather than a click.
     */
    public function dataInventory(OdooConnection $connection): JsonResponse
    {
        $inventory = ConnectionRetention::inventory($connection);

        return response()->json([
            'data' => $inventory,
            'meta' => [
                'keeping_the_data' => __('odoo.removal.keep'),
                'deleting_the_data' => __($inventory['mirror_total'] > 0 ? 'odoo.removal.purge_first' : 'odoo.removal.empty'),
                'legal_records_warning' => ConnectionRetention::whyItIsKept($connection, app()->getLocale()),
                'local_configuration_warning' => $inventory['local_configuration_total'] > 0
                    ? __('odoo.removal.work_too', ['what' => implode(app()->getLocale() === 'ar' ? '، ' : ', ', array_map(
                        static fn (string $table): string => (string) __('odoo.removal.work.'.$table),
                        array_keys($inventory['local_configuration']),
                    ))])
                    : null,
                // Reported apart from the mirror and apart from the local configuration, because
                // the remedy is different: a legal link is not purged from here, it is ended in
                // the Legal & Compliance Center by whoever is entitled to decide it.
                'legal_identity_warning' => $inventory['legal_identity_total'] > 0
                    ? self::aboutTheLinks('links', $inventory, app()->getLocale())
                    : null,
            ],
        ]);
    }

    /**
     * Delete this account's local data. Nothing is sent to Odoo.
     */
    public function purgeData(Request $request, OdooConnection $connection): JsonResponse
    {
        if (($refusal = $this->confirmDestruction($request, $connection)) !== null) {
            return $refusal;
        }

        if ($connection->is_active && ! $connection->isMock()) {
            return response()->json([
                'error' => 'connection_is_live',
                'message' => 'Disable this connection before purging its data, or the next scheduled sync will '
                    .'begin re-importing it while the purge is still running.',
                'message_ar' => 'عطّل هذا الاتصال قبل حذف بياناته، وإلا بدأت المزامنة المجدولة التالية استيرادها من جديد أثناء الحذف.',
            ], 422);
        }

        if (($why = ConnectionRetention::whyItIsKept($connection)) !== null) {
            return response()->json([
                'error' => 'connection_holds_legal_records',
                'message' => $why,
                'message_ar' => ConnectionRetention::whyItIsKept($connection, 'ar'),
                'data' => ConnectionRetention::inventory($connection),
            ], 409);
        }

        $removed = ConnectionRetention::purge($connection);

        $this->audit->log('admin.odoo_connection_data_purged', $connection, context: [
            'mirror_total' => $removed['mirror_total'],
            'local_configuration_total' => $removed['local_configuration_total'],
            'legal_identity_total' => $removed['legal_identity_total'],
            'tables' => array_keys($removed['mirror']),
        ]);

        return response()->json([
            'data' => ['removed' => $removed],
            'meta' => [
                'note' => 'Local rows only. Odoo was not contacted and nothing in it was changed.',
            ],
        ]);
    }

    /**
     * Remove the connection itself — only once it holds nothing.
     */
    public function destroy(Request $request, OdooConnection $connection): JsonResponse
    {
        if (($refusal = $this->confirmDestruction($request, $connection)) !== null) {
            return $refusal;
        }

        // Before the data check, and refused separately: `assertSafeToDelete()` on the model's
        // `deleting` event would stop this too, but as a RuntimeException and a 500. A refusal
        // the caller can act on says which links are in the way and where they are ended.
        if (ConnectionRetention::holdsLegalIdentity($connection)) {
            $inventory = ConnectionRetention::inventory($connection);

            return response()->json([
                'error' => 'connection_holds_legal_links',
                'message' => self::aboutTheLinks('links_first', $inventory, 'en'),
                'message_ar' => self::aboutTheLinks('links_first', $inventory, 'ar'),
                'data' => $inventory,
            ], 409);
        }

        if (ConnectionRetention::holdsData($connection)) {
            $inventory = ConnectionRetention::inventory($connection);

            return response()->json([
                'error' => 'connection_holds_data',
                'message' => __('odoo.removal.still_holds', ['count' => number_format($inventory['mirror_total'])], 'en'),
                'message_ar' => __('odoo.removal.still_holds', ['count' => number_format($inventory['mirror_total'])], 'ar'),
                'data' => $inventory,
            ], 409);
        }

        $name = $connection->name;
        $id = $connection->id;

        $connection->delete();

        $this->audit->log('admin.odoo_connection_deleted', null, context: [
            'connection_id' => $id,
            'name' => $name,
        ]);

        return response()->json(['data' => ['deleted' => true, 'id' => $id, 'name' => $name]]);
    }

    /**
     * The two safeguards every destructive step here shares: the reader's own password, and
     * the connection's name typed back. The name is what stops the right action being taken
     * against the wrong account, which with several connected is the mistake to design for.
     */
    private function confirmDestruction(Request $request, OdooConnection $connection): ?JsonResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'string'],
            'confirm_name' => ['required', 'string'],
        ]);

        if (! Hash::check($data['current_password'], $request->user()->password)) {
            $this->audit->log('admin.odoo_connection_destructive_rejected', $connection, context: ['reason' => 'bad_password']);

            return response()->json([
                'errors' => ['current_password' => [__('auth.password_wrong')]],
            ], 422);
        }

        if ($data['confirm_name'] !== $connection->name) {
            return response()->json([
                'errors' => ['confirm_name' => [__('requests.account_typed_back', ['name' => $connection->name])]],
            ], 422);
        }

        return null;
    }

    public function show(OdooConnection $connection): JsonResponse
    {
        return response()->json(['data' => $this->present($connection)]);
    }

    public function update(Request $request, OdooConnection $connection): JsonResponse
    {
        $data = $request->validate([
            /*
             * Unique, and ignoring this row so re-saving the same name is not an error.
             *
             * `store()` has always required a unique name and `update()` did not, which was
             * harmless while the screen could only ever show one account. It is not harmless
             * now: the name is the owner's own label for an account, it is what the
             * Integration Center lists accounts by, and it is what both destructive steps ask
             * to be typed back — the confirmation whose whole purpose is to stop the right
             * action being taken against the wrong account. Two accounts called the same
             * thing would make that confirmation unable to tell them apart.
             */
            'name' => ['sometimes', 'string', 'max:120', Rule::unique('odoo_connections', 'name')->ignore($connection->id)],
            'base_url' => ['sometimes', 'url:https', 'max:255'],
            'database_name' => ['sometimes', 'nullable', 'string', 'max:120'],
            'hosting_type' => ['sometimes', 'nullable', Rule::in(ServerIdentity::HOSTING_TYPES)],
            'edition' => ['sometimes', 'nullable', Rule::in(ServerIdentity::EDITIONS)],
            'source_identity' => ['sometimes', 'nullable', 'string', 'max:120'],
            'timeout_seconds' => ['sometimes', 'integer', 'min:5', 'max:300'],
            'max_concurrency' => ['sometimes', 'integer', 'min:1', 'max:8'],
            'max_retries' => ['sometimes', 'integer', 'min:0', 'max:5'],
            'page_size' => ['sometimes', 'integer', 'min:20', 'max:2000'],
            // Seconds, and a floor rather than a cadence: the per-model intervals still decide
            // the relative order, this only says how often this account may be read at all.
            // The minimum of 60 is the tightest per-model interval there is, so a floor below
            // it would change nothing while reading as though it had.
            'min_sync_interval_seconds' => ['sometimes', 'nullable', 'integer', 'min:60', 'max:32767'],
            // A lane is one of a fixed set, checked against the queues a worker actually reads.
            // Offered at all because an owner with more accounts than lanes may want to choose
            // which two share one.
            'sync_queue' => ['sometimes', Rule::in(SyncLane::LANES)],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        // A base URL is an outbound destination. Validating it here, before it is stored, keeps
        // a typo or a hostile value from turning the sync engine into a request forwarder.
        if (array_key_exists('base_url', $data)) {
            try {
                HostGuard::fromConfig()->assertSafe($data['base_url']);
            } catch (OdooException $e) {
                // The message names the host that was turned away, which is the whole point of
                // it; the redactor leaves that intact and masks the userinfo of a pasted
                // https://user:pass@host, which must not come back out in a response (SEC-07).
                if (! app(PrivateDestinations::class)->mayBeAskedFor((string) $data['base_url'])) {
                    return self::hostRefused('host_not_allowed', $e);
                }
            }
        }

        $before = $connection->getAttributes();

        $connection->fill($data);

        // Pointing at a different server or database invalidates everything we concluded about
        // the old one, including that it was read-only.
        if ($connection->isDirty(['base_url', 'database_name'])) {
            AccountCheck::forget($connection, anotherServer: true);
        }

        $moved = $connection->isDirty('base_url');
        $connection->save();

        // A way inside was opened to the address before, and to no other.
        if ($moved) {
            app(PrivateDestinations::class)->close($connection, $request->user());
        }

        $this->audit->logChange('admin.odoo_connection_updated', $connection, $before);

        return response()->json(['data' => $this->present($connection)]);
    }

    /**
     * Install a new API key.
     *
     * The key arrives once, in the body of a single HTTPS request, and is encrypted before the
     * response is written. It is removed from PHP's memory afterwards, which is belt-and-braces
     * rather than a guarantee, and is deliberately kept out of every log and audit field.
     */
    public function installKey(Request $request, OdooConnection $connection): JsonResponse
    {
        $data = $request->validate([
            // Left out where one is installed and only its end is to be put right: Odoo shows a key once.
            'api_key' => [Rule::requiredIf(blank($connection->api_key_encrypted)), 'nullable', 'string', 'min:16', 'max:255'],
            'expires_at' => ['nullable', 'date', 'after:today'],
            // Somebody says so, and it is not taken from a day that was left out by mistake.
            'without_end' => ['sometimes', 'boolean'],
            'expires_at_confirmed' => ['sometimes', 'boolean'],
            // Whose key it is. The two older protocols sign in with it, and it is no secret.
            'auth_login' => ['sometimes', 'nullable', 'string', 'max:255'],
            'current_password' => ['required', 'string'],
        ]);

        $expiresAt = isset($data['expires_at']) ? CarbonImmutable::parse($data['expires_at']) : null;
        $withoutEnd = (bool) ($data['without_end'] ?? false);
        $objection = KeyLife::objection($connection, $expiresAt, $withoutEnd, (bool) ($data['expires_at_confirmed'] ?? false));

        if ($objection !== null) {
            return response()->json(['errors' => ['expires_at' => [$objection]]], 422);
        }

        if (! Hash::check($data['current_password'], $request->user()->password)) {
            $this->audit->log('odoo.key_install_rejected', $connection, context: ['reason' => 'bad_password']);

            return response()->json([
                'errors' => ['current_password' => [__('auth.password_wrong')]],
            ], 422);
        }

        $another = filled($data['api_key'] ?? null);
        $end = static fn (): array => ['ends' => KeyLife::state($connection), 'expires_at' => KeyLife::endsAt($connection)?->toDateString()];
        $before = $end();

        if ($another) {
            $connection->setApiKey($data['api_key'], $expiresAt, $withoutEnd);
            $data['api_key'] = str_repeat("\0", strlen($data['api_key']));
        } else {
            $connection->keyEnds($expiresAt, $withoutEnd);
        }

        unset($data['api_key'], $data['current_password']);

        if (filled($data['auth_login'] ?? null)) {
            $connection->auth_login = $data['auth_login'];
        }

        $anotherLogin = $connection->isDirty('auth_login');

        // It may belong to another user of Odoo, who may see and do other things.
        if ($another || $anotherLogin) {
            AccountCheck::forget($connection);
        }

        $connection->save();

        $this->audit->log($another ? 'odoo.key_installed' : 'odoo.key_end_changed', $connection, context: [
            'last_four' => $connection->api_key_last_four,
            ...($another ? $end() : ['from' => $before, 'to' => $end()]),
            'login_changed' => $anotherLogin,
            'source' => 'admin_panel',
        ]);

        return response()->json([
            'data' => $this->present($connection->fresh()),
            'meta' => [
                'next_steps' => [
                    'Give the Odoo user this key belongs to the right to read, and no other.',
                    'Test the connection. What that user may do is read from Odoo right after it.',
                    'Go live once both are in order, and then switch the account on.',
                ],
            ],
        ]);
    }

    public function clearKey(Request $request, OdooConnection $connection): JsonResponse
    {
        $request->validate(['current_password' => ['required', 'string']]);

        if (! Hash::check($request->string('current_password')->value(), $request->user()->password)) {
            return response()->json([
                'errors' => ['current_password' => [__('auth.password_wrong')]],
            ], 422);
        }

        $connection->api_key_encrypted = null;
        $connection->api_key_last_four = null;
        $connection->api_key_created_at = null;
        $connection->keyEnds(null);
        AccountCheck::forget($connection);

        if ($connection->provider !== 'mock') {
            $connection->provider = 'mock';
        }

        $connection->save();

        $this->audit->log('odoo.key_cleared', $connection, context: ['source' => 'admin_panel']);

        return response()->json([
            'data' => $this->present($connection),
            'meta' => ['note' => 'The key was removed and the connection fell back to demo data, which the dashboard labels as such.'],
        ]);
    }

    /**
     * Switch between demo data and the live Odoo server.
     */
    public function switchProvider(Request $request, OdooConnection $connection): JsonResponse
    {
        $data = $request->validate([
            'provider' => ['required', Rule::in(['mock', 'json2'])],
            'acknowledge_demo_data_replaced' => ['required_if:provider,json2', 'accepted'],
            // Only read when the detected series is not one this platform has been tested
            // against; see the refusal below.
            'acknowledge_unverified_version' => ['sometimes', 'accepted'],
        ]);

        if ($data['provider'] === 'json2') {
            if (! $connection->hasApiKey()) {
                return response()->json([
                    'error' => 'no_api_key',
                    'message' => 'Install an API key before switching to the live connection.',
                    'message_ar' => 'ثبّت مفتاح API قبل التحويل إلى الاتصال المباشر.',
                ], 422);
            }

            if (KeyLife::isOver($connection)) {
                return response()->json([
                    'error' => 'api_key_expired',
                    'message' => 'The stored API key has expired. Generate a new one in Odoo and install it first.',
                    'message_ar' => 'انتهت صلاحية مفتاح API المحفوظ. أنشئ مفتاحاً جديداً في Odoo وثبّته أولاً.',
                ], 422);
            }

            /*
             * V3 §10: "Do not claim support for an untested version."
             *
             * Odoo introduced the `/json/2/<model>/<method>` endpoint in 19. Against 18 or
             * earlier it does not exist, so every read 404s — a connection that tested green on
             * its version probe and then returns nothing at all, with the owner left to guess
             * why. The series is therefore stated before the switch, in both languages, and
             * going ahead takes a second explicit acknowledgement. It is not refused outright:
             * the owner may know something the registry does not, and this is their server.
             */
            // Asked about the protocol it will speak: while it is still on the demo fixtures,
            // the current transport's answer is always `demo`.
            $identity = ServerIdentity::of($connection)->as($connection->protocol ?? OdooProtocol::DEFAULT);

            if ($identity->support() === 'unverified' && ! $request->boolean('acknowledge_unverified_version')) {
                return response()->json([
                    'error' => 'version_not_verified',
                    'message' => $identity->describe()['en'],
                    'message_ar' => $identity->describe()['ar'],
                    'data' => ['server' => $identity->toArray()],
                    'meta' => [
                        'acknowledge_with' => 'acknowledge_unverified_version',
                        'says' => $identity->describe(),
                    ],
                ], 422);
            }
        }

        $from = $connection->provider;
        $connection->provider = $data['provider'];
        $connection->forceFill(AccountHealth::NOT_ASKED);
        $connection->save();

        // The mock's field map is not Odoo's, and Odoo's is not the mock's.
        CapabilityDiscovery::invalidate($connection);

        // Neither are its cursors. A checkpoint written while reading the demo dataset says
        // "everything up to the demo run has been read"; left in place, the first live run
        // reads only records Odoo edited AFTER that moment and every older invoice, order and
        // customer is never asked for — while every step reports success. Clearing the cursor
        // makes the next run of each step read the model whole. Sync bookkeeping only: no
        // mirrored row is touched.
        if ($from !== $data['provider']) {
            $reset = SyncCursors::reset($connection);
        }

        $this->audit->log('odoo.provider_switched', $connection, context: [
            'from' => $from,
            'to' => $data['provider'],
            'checkpoints_reset' => $reset ?? 0,
            'server_series' => $connection->server_series,
            // Recorded so that "we went live on a version nothing had been tested against"
            // is answerable later from the trail rather than from memory.
            'version_support' => ServerIdentity::of($connection)->support(),
        ]);

        return response()->json([
            'data' => $this->present($connection),
            'meta' => [
                'note' => $data['provider'] === 'json2'
                    ? 'Run a full historical import from the Sync page. Every step will read its model whole on the next run.'
                    : 'The dashboard will show demo data, labelled as demo, until you switch back.',
            ],
        ]);
    }

    /**
     * Which protocol and which Odoo version this account speaks — V4's P2.
     *
     * The owner's report: *"the current Odoo account management interface has no option to select
     * the Odoo version or communication protocol"*. This is that option, and the three rules
     * around it are the owner's own.
     *
     * **The adapters are real.** *"Do not implement cosmetic dropdowns without implementing the
     * underlying adapters."* Each protocol here is a wire with its own encoding, its own
     * authentication and its own reading of a refusal, exercised end to end by
     * `ProtocolAdapterTest`, and `WireBoundaryTest` refuses a protocol offered with no adapter.
     *
     * **Choosing bypasses nothing.** *"Manual selection must not bypass actual compatibility,
     * authentication or security verification."* Saving here clears the capability ladder and the
     * health state, because what was verified was verified over the old protocol and claiming it
     * for the new one would be exactly the false health P2 is about. The account is `degraded`
     * until it is tested again.
     *
     * **An impossible pairing is refused; an untested one is warned about.** `/json/2/` arrived in
     * Odoo 19, so against 18 and earlier it is a 404 on every call — that is a refusal. XML-RPC
     * against Odoo 17 may well work and this platform has not tested it — that is a warning, and
     * §10 forbids claiming it either way.
     *
     * **Asking says what each of them answered.** The two older protocols sign in with a login, which
     * an account set up for JSON-2 does not have, so the login can be given in the same request and one
     * that cannot be asked says what it lacks.
     *
     * Nothing is deleted. The key, the companies, the history and the mirror are untouched:
     * *"preserve all existing working connections, credentials, historical records"*.
     */
    public function protocol(Request $request, OdooConnection $connection, ProtocolProbe $probe): JsonResponse
    {
        $data = $request->validate([
            'protocol' => ['sometimes', Rule::in(OdooProtocol::ALL)],
            'protocol_mode' => ['sometimes', Rule::in(OdooProtocol::MODES)],
            // A series the screen offers, or one a server reported that this list does not know:
            // "and future versions". The shape is checked by the database either way.
            'configured_series' => ['sometimes', 'nullable', 'string', 'regex:/^\d{1,2}\.\d{1,2}$/'],
            'hosting_type' => ['sometimes', 'nullable', Rule::in(ServerIdentity::HOSTING_TYPES)],
            'edition' => ['sometimes', 'nullable', Rule::in(ServerIdentity::EDITIONS)],
            // The login JSON-RPC and XML-RPC authenticate with. Not a secret, and correctable
            // without re-entering the key.
            'auth_login' => ['sometimes', 'nullable', 'string', 'max:255'],
            // Ask the server which protocols it answers, and move an automatic account onto what
            // answered. Off by default: a probe is several live calls and the owner says when.
            'detect' => ['sometimes', 'boolean'],
        ]);

        $protocol = (string) ($data['protocol'] ?? $connection->protocol);
        $series = array_key_exists('configured_series', $data)
            ? ($data['configured_series'] ?: null)
            : $connection->configured_series;

        /*
         * Refused where a person chose the protocol and nothing that is known of the version allows it.
         * What was typed and what the server said may differ, and either of them may be the old one, so
         * one yes is enough to let a test decide. An automatic account is not refused: its protocol is
         * this platform's own guess, and whoever says "this is a 17" is putting that guess right.
         */
        $chosen = isset($data['protocol']) || ($data['protocol_mode'] ?? $connection->protocol_mode) === OdooProtocol::MANUAL;
        $allowing = array_filter(
            array_filter([$series, $connection->server_series]) ?: [null],
            static fn (?string $one): bool => ! OdooProtocol::isImpossible($protocol, $one),
        );

        if ($chosen && $allowing === []) {
            return response()->json([
                'message' => __('odoo.protocol_pairing_impossible'),
                'problems' => OdooProtocol::problemsWith($protocol, $series ?? $connection->server_series),
            ], 422);
        }

        /*
         * The credentials this protocol needs, checked before it is saved rather than discovered
         * from three hundred failed datasets. A missing one is a refusal with the field named:
         * `execute_kw` takes the database as its first argument, so switching to an RPC protocol
         * without one produces a connection that cannot authenticate at all.
         */
        $after = ['database_name' => $connection->database_name, 'auth_login' => $connection->auth_login];

        foreach (['database_name', 'auth_login'] as $field) {
            if (array_key_exists($field, $data)) {
                $after[$field] = $data[$field] ?: null;
            }
        }

        $missing = array_values(array_filter(
            OdooProtocol::requires($protocol),
            static fn (string $field): bool => $field !== 'api_key' && blank($after[$field] ?? null),
        ));

        if ($missing !== []) {
            return response()->json([
                'message' => __('odoo.protocol_needs_more'),
                'problems' => array_map(static fn (string $f): string => 'missing:'.$f, $missing),
            ], 422);
        }

        $was = [
            'protocol' => $connection->protocol,
            'protocol_mode' => $connection->protocol_mode,
            'configured_series' => $connection->configured_series,
        ];

        $connection->forceFill(array_filter([
            'protocol' => $data['protocol'] ?? null,
            'protocol_mode' => $data['protocol_mode'] ?? null,
            'hosting_type' => $data['hosting_type'] ?? null,
            'edition' => $data['edition'] ?? null,
        ], static fn (mixed $value): bool => $value !== null));

        foreach (['configured_series', 'auth_login'] as $field) {
            if (array_key_exists($field, $data)) {
                $connection->{$field} = $data[$field] ?: null;
            }
        }

        // The two older protocols sign in with the login as well, so another login is another user.
        $anotherLogin = $connection->isDirty('auth_login');
        $mustBeTested = $connection->isDirty('protocol')
            || ($anotherLogin && in_array('auth_login', OdooProtocol::requires($connection->protocol), true));

        if ($anotherLogin) {
            $connection->protocol_answers = null;
        }

        if ($mustBeTested) {
            /*
             * What was verified was verified over the old protocol. Keeping the ladder would mean
             * an account that had never spoken a word of XML-RPC presenting eight green rungs —
             * the false health this whole priority is about. Cleared, and `degraded` until a test
             * says otherwise.
             *
             * `verified_at` goes for the same reason, exactly as installing a new key clears it.
             * Nothing else is touched: the key, the companies, the mirror and the history stay.
             */
            AccountCheck::forget($connection, onlyTheProtocol: ! $anotherLogin);
            $connection->health_state = 'degraded';
        }

        $connection->save();

        $detection = null;

        if (($data['detect'] ?? false) === true) {
            $detection = $probe->refresh($connection->fresh() ?? $connection);
            $connection = $connection->fresh() ?? $connection;

            // Moved by what answered is moved all the same.
            if ($detection['switched']) {
                AccountCheck::forget($connection, onlyTheProtocol: true);
                $connection->health_state = 'degraded';
                $connection->save();
                $mustBeTested = true;
            }
        }

        $this->audit->log('odoo.protocol.changed', $connection, array_keys($data), [
            'from' => $was,
            'to' => [
                'protocol' => $connection->protocol,
                'protocol_mode' => $connection->protocol_mode,
                'configured_series' => $connection->configured_series,
            ],
            ...($detection === null ? [] : [
                'detected' => $detection['detected'],
                'server_series' => $connection->server_series,
                'answers' => array_column($detection['answers'], 'state', 'protocol'),
            ]),
        ], $request->user());

        return response()->json([
            'data' => $this->presentProtocol($connection),
            'meta' => [
                'detection' => $detection,
                // Untested is not refused, and is said out loud. §10: "Do not claim support for an
                // untested version."
                'warnings' => array_values(array_unique([
                    ...OdooProtocol::problemsWith($connection->protocol, $connection->server_series ?? $connection->configured_series),
                    ...OdooProtocol::problemsOf($connection),
                ])),
                'requires' => OdooProtocol::requires($connection->protocol),
                'must_be_tested_again' => $mustBeTested,
            ],
        ]);
    }

    /**
     * What this account speaks, what the server said, and what is merely configured.
     *
     * Three facts kept apart because the interesting state is when they disagree: an owner who has
     * pinned 17.0 against a server reporting 19.0 has either upgraded Odoo or made a mistake, and
     * one column would hide which.
     *
     * @return array<string, mixed>
     */
    private function presentProtocol(OdooConnection $connection): array
    {
        return [
            'id' => (int) $connection->id,
            'protocol' => $connection->protocol,
            'protocol_mode' => $connection->protocol_mode,
            'detected_protocol' => $connection->detected_protocol,
            'protocol_detected_at' => $connection->protocol_detected_at?->toIso8601String(),
            'configured_series' => $connection->configured_series,
            'detected_series' => $connection->server_series,
            'protocol_answers' => ProtocolAnswers::of($connection),
            'protocol_problems' => OdooProtocol::problemsOf($connection),
            'hosting_type' => $connection->hosting_type,
            'edition' => $connection->edition,
            'auth_login' => $connection->auth_login,
            'database_name' => $connection->database_name,
            ...self::choices(),
        ];
    }

    /**
     * Attempt a live connection: only here, only when asked, and only to the account named in the URL.
     *
     * What is asked and what is kept of the answer is `AccountCheck`'s, which the command line uses as
     * well. An account that has a key is asked at its own server even while the platform still shows it
     * on demo data, because the question of a new account is whether its server lets it in.
     */
    public function test(Request $request, OdooConnection $connection, AccountCheck $check): JsonResponse
    {
        $request->validate(['confirm' => ['required', 'accepted']]);

        try {
            ['ladder' => $ladder, 'result' => $result, 'demo' => $demo, 'moved_from' => $movedFrom] = $check->run($connection);
        } catch (Throwable $e) {
            $said = Redactor::string($e->getMessage());
            $connection->forceFill([
                'health_state' => AccountHealth::FAILING,
                'last_health_check_at' => CarbonImmutable::now(),
                'last_error' => mb_substr($said, 0, 1000),
                'last_error_code' => 'internal_error',
            ])->save();

            return $this->failedTest($connection, $said, 'internal_error');
        }

        if ($result === null) {
            return $this->failedTest($connection, (string) $ladder->said(), $ladder->category(), $ladder);
        }

        $identity = ServerIdentity::of($connection->refresh());

        $this->audit->log('odoo.connection_tested', $connection, context: [
            // Not "succeeded": a probe that answered and a connection that works are two facts,
            // and the trail has to be able to tell them apart afterwards.
            'outcome' => $ladder->verified() ? 'verified' : 'incomplete',
            'failed_at' => $ladder->failedAt(),
            'series' => $identity->series,
            'support' => $identity->support(),
            ...($demo ? ['answered_by' => 'demo'] : []),
            ...($movedFrom === null ? [] : ['protocol_from' => $movedFrom, 'protocol_to' => $connection->protocol]),
        ]);

        return response()->json([
            'data' => $this->present($connection->fresh()),
            'meta' => [
                'result' => $result,
                'read_only_verified' => $connection->isVerified(),
                // Said in the reader's language: nobody was asked, the account is read over another
                // protocol than before, or the rest is being read now.
                'warning' => $demo ? __('odoo.test.answered_by_the_demo') : null,
                'note' => implode(' ', array_filter([
                    $movedFrom === null ? null : __('odoo.test.moved', ['from' => OdooProtocol::NAMES[$movedFrom], 'to' => OdooProtocol::NAMES[$connection->protocol]]),
                    AccountCheck::progress($connection) === AccountCheck::READING ? __('odoo.test.reading') : null,
                ])) ?: null,
                'server' => $identity->toArray(),
                // What was actually shown to work, rung by rung, and which rung stopped it. Nothing of
                // the kind where the demo dataset answered: it shows nothing about a server.
                'capabilities' => $demo ? null : $ladder->toArray(),
                'capabilities_verified' => $demo ? null : $ladder->verified(),
                'capabilities_failed_at' => $demo ? null : $ladder->failedAt(),
                // A page that keeps this open says when it was shown, and not that it is so now.
                'capabilities_checked_at' => $demo ? null : CarbonImmutable::now()->toIso8601String(),
                'failure' => $ladder->category() === null ? null : SyncFailure::describe($ladder->category()),
            ],
        ]);
    }

    /** An address this server would not open. It may have been typed with a password in it, so it is redacted. */
    private static function hostRefused(string $error, OdooException $e): JsonResponse
    {
        $arabic = $e instanceof UnsafeOdooHostException ? $e->messageAr : null;

        return response()->json([
            'error' => $error,
            'message' => Redactor::string($e->getMessage()),
            'message_ar' => $arabic === null ? null : Redactor::string($arabic),
        ], 422);
    }

    /**
     * The legal links that name this account, and the entities that would be left without a company.
     *
     * @param  array{legal_identity_total: int, legal_entities_losing_their_last_company: list<array{id: int, name: string}>}  $inventory
     */
    private static function aboutTheLinks(string $sentence, array $inventory, string $locale): string
    {
        $names = array_column($inventory['legal_entities_losing_their_last_company'], 'name');

        return (string) __('odoo.removal.'.$sentence, [
            'count' => number_format($inventory['legal_identity_total']),
            'without' => $names === [] ? '' : __('odoo.removal.'.$sentence.'_without', ['names' => implode($locale === 'ar' ? '، ' : ', ', $names)], $locale),
        ], $locale);
    }

    /**
     * Nobody was signed in: what was answered, what that means and which setting it is about.
     *
     * The sentence is Odoo's or this platform's own and comes in English. What it means is written in
     * both languages, so an Arabic reader is given that.
     */
    private function failedTest(OdooConnection $connection, string $message, ?string $category, ?CapabilityLadder $ladder = null): JsonResponse
    {
        $failure = SyncFailure::describe($category);

        $this->audit->log('odoo.connection_tested', $connection, context: [
            'outcome' => 'failed',
            'failed_at' => $ladder?->failedAt(),
            'error_class' => $category ?? 'unknown',
        ]);

        return response()->json([
            'error' => 'connection_failed',
            'message' => $message,
            'message_ar' => $failure['title']['ar'],
            'data' => $this->present($connection->fresh()),
            'meta' => [
                'failure' => $failure,
                'capabilities' => $ladder?->toArray(),
                'capabilities_verified' => false,
                'capabilities_failed_at' => $ladder?->failedAt(),
                'capabilities_checked_at' => $ladder === null ? null : CarbonImmutable::now()->toIso8601String(),
            ],
        ], 502);
    }

    /**
     * What the platform discovered about this server's models and fields.
     */
    /**
     * Where this account is in its setup, and what to do next.
     *
     * §13's P2's last piece. Thirteen steps existed and no sequence did; this answers the sequence
     * from the state the other thirteen already maintain, so there is nothing here that can drift
     * from them. {@see OdooSetupGuide} explains why there is no stored step.
     *
     * Behind `admin.manage_odoo` and `two_factor` with the rest of this group: the answer names the
     * host, says whether a key is installed and lists the companies this account can see, which
     * together describe somebody's ERP connection.
     */
    /**
     * Why this account is not synchronising, answered from the record alone.
     *
     * The owner added a second Odoo account, watched all thirty datasets fail, and had nothing to
     * read but a count of failures per dataset. Everything needed to answer *what is wrong with this
     * account* already existed and was spread across four screens — the setup guide, the
     * synchronisation health, the error list and the connection itself — so the one question an
     * owner actually asks had no endpoint, and the answer had to be assembled by somebody who knew
     * the schema.
     *
     * Four things, in the order a reader needs them:
     *
     *  1. **What is stopping it**, if anything is: the preflight's own answer, with the step, the
     *     reason and the screen that advances it. A `null` here means the account is ready and the
     *     trouble is further on.
     *  2. **What happened last time**: the most recent attempt, its dataset, the stage it reached,
     *     and its failure said in words with what to do about it.
     *  3. **Which failures the datasets are sitting on now**, grouped — thirty datasets on one
     *     cause is one line, which is the whole point.
     *  4. **When this account last worked**: the last successful live call and the last successful
     *     synchronisation, so "it has never worked" and "it stopped working on Tuesday" are
     *     different answers.
     *
     * **It contacts nothing.** The one thing an account in this state cannot do is answer a request,
     * so a diagnosis that made a live call would fail for the reasons it exists to report. The live
     * call is `test`, next door, and an owner who needs one is told so by the step this names.
     *
     * Nothing here carries a key, an authorization header, a response body or a record's contents.
     * The messages are the sanitised ones already stored, and the advice is written to be true of
     * any account.
     */
    public function diagnostics(OdooConnection $connection): JsonResponse
    {
        $blocking = OdooSetupGuide::blockingSynchronisation($connection);
        $health = AccountHealth::of($connection);

        // A test that was signed in, or the older mark of an account that has not been tested since.
        $answeredAt = in_array(CapabilityLadder::storedFailedAt($connection), [CapabilityLadder::REACHABLE, CapabilityLadder::AUTHENTICATION], true)
            ? $connection->verified_at
            : $connection->capabilities_checked_at ?? $connection->verified_at;
        // When anything of this one account was last read, and no answer to how old a figure is: that is `Freshness`.
        $readAt = $connection->checkpoints()->max('last_success_at');

        $latest = SyncJob::query()
            ->where('odoo_connection_id', $connection->id)
            ->orderByDesc('id')
            ->first();

        // One row per failure the datasets are currently sitting on, with how many are on it.
        // Grouped because thirty datasets failing for one reason is one fact, and listing it thirty
        // times is how the original screen managed to say nothing.
        $byCategory = SyncCheckpoint::query()
            ->where('odoo_connection_id', $connection->id)
            ->whereNotNull('last_error_code')
            ->where('consecutive_failures', '>', 0)
            ->selectRaw('last_error_code, count(*) as datasets, max(last_attempt_at) as last_attempt_at')
            ->groupBy('last_error_code')
            ->orderByDesc('datasets')
            ->get()
            ->map(static fn (object $row): array => [
                ...SyncFailure::describe((string) $row->last_error_code),
                'datasets' => (int) $row->datasets,
                'last_attempt_at' => $row->last_attempt_at === null
                    ? null
                    : CarbonImmutable::parse((string) $row->last_attempt_at)->toIso8601String(),
            ])
            ->all();

        // The newest failure this account recorded, for the three facts every category's advice
        // points at and nothing published.
        $newestError = SyncError::query()
            ->where('odoo_connection_id', $connection->id)
            ->whereNull('resolved_at')
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->first();

        return response()->json([
            'data' => [
                'connection' => [
                    'id' => $connection->id,
                    'name' => $connection->name,
                    'provider' => $connection->provider,
                    'is_active' => (bool) $connection->is_active,
                    'health_state' => $connection->health_state,
                    'circuit_state' => $health['circuit_state'],
                    'health' => $health,
                    'read_only_verified' => $connection->isVerified(),
                    'api_key_days_remaining' => KeyLife::daysLeft($connection),
                ],
                // The preflight, which is the first thing to read and usually the only thing.
                'blocking' => $blocking === null ? null : [
                    'step' => $blocking['key'],
                    'step_title' => __('odoo.setup.step.'.$blocking['key']),
                    'reason' => $blocking['reason'],
                    'reason_text' => __('odoo.setup.reason.'.$blocking['reason']),
                    'action' => $blocking['action'],
                ],
                'can_synchronise' => $blocking === null,
                'last_attempt' => $latest === null ? null : [
                    'sync_job_id' => $latest->id,
                    'step_key' => $latest->step_key,
                    'model' => $latest->model,
                    'mode' => $latest->mode,
                    'status' => $latest->status,
                    // Which part of the step it reached. A failure in `discovery` is a different
                    // problem from one in `write`, and the stage is the cheapest way to say which.
                    'stage' => $latest->stage,
                    'started_at' => $latest->started_at?->toIso8601String(),
                    'finished_at' => $latest->finished_at?->toIso8601String(),
                    'records_read' => $latest->records_read,
                    'records_written' => $latest->records_written,
                    // Already sanitised where it was stored; never a raw body.
                    'error_summary' => $latest->error_summary,
                ],
                'failures' => $byCategory,
                /*
             * The evidence the advice points at.
             *
             * Every category's `fix` ends by telling the reader to look at the sanitised message
             * and the stage beside it, and until the owner photographed a real account in this
             * state nothing put either on a screen. `unknown` and `internal_error` are the two that
             * are useless without it — *the cause has not been classified* is a true sentence and
             * an unusable one — so the newest error's own three facts travel with the diagnosis.
             *
             * All three are already redacted where they were stored: `message` through
             * `Redactor::string()`, `context` through `Redactor::array()`. `exception` is a class
             * basename and `stage` is one of this runner's own words.
             */
                'last_error' => $newestError === null ? null : [
                    'model' => $newestError->model,
                    'error_code' => $newestError->error_code,
                    'severity' => $newestError->severity,
                    'message' => $newestError->message,
                    'stage' => $newestError->context['stage'] ?? null,
                    // What threw, where Odoo was not the one refusing. The single most diagnostic fact
                    // about an unclassified failure, and it was already being stored.
                    'exception' => $newestError->context['exception'] ?? null,
                    'occurred_at' => $newestError->occurred_at?->toIso8601String(),
                ],
                /*
                 * What the connection was last SHOWN to be able to do, read from the record.
                 *
                 * Stored rather than probed here: this endpoint is opened to read a diagnosis, and
                 * a page that reaches Odoo every time it is drawn is a page that cannot be opened
                 * while Odoo is the thing that is broken. `checked_at` is what makes the answer
                 * usable — a ladder from three weeks ago is a different fact from one taken now —
                 * and a connection nobody has asked carries null, which the screens say outright
                 * instead of drawing an empty ladder as a passing one.
                 */
                'capabilities' => $connection->capability_ladder,
                'capabilities_verified' => $connection->capability_ladder === null ? null : CapabilityLadder::storedIsVerified($connection),
                'capabilities_checked_at' => $connection->capabilities_checked_at?->toIso8601String(),
                'last_successful_connection_at' => $answeredAt?->toIso8601String(),
                'last_successful_sync_at' => $readAt === null ? null : CarbonImmutable::parse($readAt)->toIso8601String(),
                'setup' => OdooSetupGuide::for($connection),
            ],
            'meta' => [
                // Said once rather than inferred from an empty list: "nothing has ever worked" and
                // "it worked until Tuesday" are the two answers an owner is choosing between, and a
                // null date is not an answer to either.
                'has_ever_connected' => $answeredAt !== null,
                'has_ever_synchronised' => $readAt !== null,
            ],
        ]);
    }

    public function setup(OdooConnection $connection): JsonResponse
    {
        $guide = OdooSetupGuide::for($connection);

        return response()->json([
            'data' => $guide,
            'meta' => [
                // The sentence for each step and each reason, in the reader's own language. Built
                // here from the keys rather than at the client, because a client that composed
                // these would be a second place to keep them in step — and because the Arabic has
                // to be written by somebody who read the step, not inferred from its key.
                'steps' => array_map(
                    static fn (array $step): array => [
                        'key' => $step['key'],
                        'title' => __('odoo.setup.step.'.$step['key']),
                        'reason' => __('odoo.setup.reason.'.$step['reason']),
                    ],
                    $guide['steps'],
                ),
                'states' => [
                    OdooSetupGuide::DONE => __('odoo.setup.state.done'),
                    OdooSetupGuide::WAITING => __('odoo.setup.state.waiting'),
                    OdooSetupGuide::BLOCKED => __('odoo.setup.state.blocked'),
                ],
                'check' => self::presentCheck($connection),
                // Why an account with open steps is being read all the same.
                'carried_over' => $guide['carried_over'] ? __('odoo.setup.carried_over') : null,
            ],
        ]);
    }

    /**
     * What a test left to be read after it, and what Odoo then said about this account's user.
     *
     * The names are Odoo's own names of its models: whoever corrects the user's rights looks for them.
     *
     * @return array<string, mixed>
     */
    private static function presentCheck(OdooConnection $connection): array
    {
        $said = (array) ($connection->server_capabilities ?? []);
        $state = AccountCheck::progress($connection);

        return [
            'state' => $state,
            'says' => match ($state) {
                AccountCheck::READING => __('odoo.test.reading'),
                AccountCheck::UNFINISHED => __('odoo.test.unfinished'),
                default => null,
            },
            'checked_at' => $said['checked_at'] ?? null,
            'models_asked' => $said['models_asked'] ?? null,
            'models_readable' => $said['models_readable'] ?? null,
            ReadOnlyRights::MAY_CHANGE => $said[ReadOnlyRights::MAY_CHANGE] ?? [],
            ReadOnlyRights::MAY_NOT_READ => $said[ReadOnlyRights::MAY_NOT_READ] ?? [],
            ReadOnlyRights::UNANSWERED => $said[ReadOnlyRights::UNANSWERED] ?? [],
        ];
    }

    public function capabilities(OdooConnection $connection): JsonResponse
    {
        $capabilities = OdooCapability::query()
            ->where('odoo_connection_id', $connection->id)
            ->orderBy('model')
            ->get();

        return response()->json([
            'data' => $capabilities->map(fn (OdooCapability $capability): array => [
                'model' => $capability->model,
                'available' => $capability->available,
                'readable' => $capability->readable,
                'missing_fields' => $capability->missing_fields ?? [],
                'notes' => $capability->notes,
                'probed_at' => $capability->probed_at?->toIso8601String(),
                'needed' => self::isNeeded($capability),
                // Not copied, and it should be. A field this release has no name for hinders nothing.
                'incomplete' => self::isIncomplete($capability),
                // What would be copied if it were there. What is only asked about is not missed.
                'left_out' => ModelRegistry::isCopied($capability->model)
                    && ModelRegistry::doesWithout($capability->model, $capability->obstacle()),
            ])->all(),
            'meta' => [
                'probed' => $capabilities->count(),
                'incomplete' => $capabilities->filter(self::isIncomplete(...))->count(),
                'release' => ReleaseDifferences::for($connection),
            ],
        ]);
    }

    /** False where the account is as healthy without it, and where nothing would be copied from it anyway. */
    private static function isNeeded(OdooCapability $capability): bool
    {
        return ModelRegistry::isCopied($capability->model)
            && ! ModelRegistry::mayBeLeftOut($capability->model)
            && ! ModelRegistry::doesWithout($capability->model, $capability->obstacle());
    }

    private static function isIncomplete(OdooCapability $capability): bool
    {
        return self::isNeeded($capability) && $capability->obstacle() !== null;
    }

    /**
     * Whether this Odoo database records subscriptions, and under which of Odoo's three names.
     *
     * A pure read of what the capability probes already found. §17's first instruction is to
     * discover the source rather than hardcode it, and this is where the answer is reported: the
     * shape, every candidate that was considered, which fields of it this database has, and —
     * the answer that matters most — whether anyone has asked yet.
     */
    public function subscriptions(OdooConnection $connection, SubscriptionSource $source): JsonResponse
    {
        return response()->json([
            'data' => $source->report($connection),
            'meta' => [
                'models' => SubscriptionSource::probeModels(),
                'periods' => $this->billingPeriods(),
            ],
        ]);
    }

    /**
     * Ask Odoo now, for the subscription models only.
     *
     * The nightly capability refresh covers these as well, because they are registered models.
     * This endpoint exists because the owner should not have to wait a day to find out, and
     * because a database that has just had the subscriptions module installed answers
     * differently from the one that was probed yesterday.
     *
     * Every call here is `fields_get` and a `search_count` of an id that cannot exist. A model
     * this database does not have answers 404, which is recorded as an answer.
     */
    public function probeSubscriptions(
        Request $request,
        OdooConnection $connection,
        ProviderFactory $providers,
        SubscriptionSource $source,
    ): JsonResponse {
        $request->validate(['confirm' => ['required', 'accepted']]);

        $discovery = new CapabilityDiscovery($providers->for($connection), $connection);
        $failed = [];

        foreach (SubscriptionSource::probeModels() as $model) {
            try {
                $discovery->discover($model);
            } catch (Throwable $e) {
                // A model this database does not have is not a failure — `CapabilityDiscovery`
                // records a 404 as an answer. What lands here is a transport or permission
                // problem, which is reported next to the result rather than instead of it.
                $failed[$model] = Redactor::string($e->getMessage());
            }
        }

        // Worked out once and written onto the account, so the dashboards that need the answer
        // read a recorded fact rather than reaching back through the integration for it.
        $source->record($connection);

        $report = $source->report($connection);

        $this->audit->log('odoo.subscription_source_probed', $connection, context: [
            'state' => $report['state'],
            'shape' => $report['shape'],
            'unreachable' => array_keys($failed),
        ]);

        return response()->json([
            'data' => $report,
            'meta' => [
                'models' => SubscriptionSource::probeModels(),
                'unreachable' => $failed,
                'periods' => $this->billingPeriods(),
            ],
        ]);
    }

    /**
     * The billing cycles this platform can restate per month, and which of them are exact.
     *
     * Published with the discovery report rather than hidden inside the metric layer, because a
     * monthly figure derived from a weekly plan rests on a calendar convention and the owner is
     * entitled to know which figures those are before reading one.
     *
     * @return list<array{unit:string, interval:int, key:string, label:string, label_ar:string, months_per_cycle:string, exact:bool}>
     */
    private function billingPeriods(): array
    {
        return array_map(
            fn (string $unit): array => BillingPeriod::of($unit)->toArray(),
            BillingPeriod::UNITS,
        );
    }

    /**
     * Approve the host this account's base URL names — V3 §12.
     *
     * Only the current host, never an arbitrary one from the request body: an endpoint that
     * approved whatever host it was handed would be a way to pre-authorise a destination before
     * pointing a connection at it, which is the shape of the attack the approval exists to stop.
     * To approve a different host, change the base URL first — which runs `HostGuard` — and then
     * approve what it now points at.
     *
     * Approving adds nothing to any allowlist. A host the deployment does not permit stays
     * unreachable, approved or not.
     */
    /**
     * Which hosts this installation may reach at all, and who said so.
     *
     * Two sources, and the answer keeps them apart because they are changed in different places
     * by different people. `ODOO_ALLOWED_HOSTS` belongs to whoever runs the server and cannot be
     * edited from here, so it is listed and marked as such rather than shown as something a
     * button could revoke. The table below it is the owner's own, and every row says who
     * authorised it, when, and — once revoked — who closed it.
     *
     * This is the question the owner could not answer before. Adding a second Odoo account
     * failed with *"add it to ODOO_ALLOWED_HOSTS before connecting"*, which is a file on a
     * machine they have no shell on.
     *
     * A row can also be a record of the server's list: the host of an account that was here before
     * this table was, with where its permission comes from. The server's list decides about that one,
     * so every row says besides whether a request to it passes now.
     */
    public function authorizedHosts(): JsonResponse
    {
        $rows = OdooAuthorizedHost::query()
            ->with(['authorizer:id,name', 'revoker:id,name', 'ports.authorizer:id,name', 'ports.revoker:id,name'])
            ->orderByRaw('revoked_at is not null')
            ->orderBy('host')
            ->get();

        $onTheServer = AuthorizedHosts::onTheServer();
        $accounts = OdooConnection::query()->orderBy('id')->get(['id', 'name', 'base_url'])
            ->groupBy(static fn (OdooConnection $account): string => HostApprovals::hostOf((string) $account->base_url));

        return response()->json([
            'data' => $rows->map(static function (OdooAuthorizedHost $host) use ($onTheServer, $accounts): array {
                $byTheServer = AuthorizedHosts::names($onTheServer, $host->host);
                $its = $accounts->get($host->host, collect());

                return [
                    'host' => $host->host,
                    'note' => $host->note,
                    'live' => $host->isLive(),
                    'origin' => $host->origin,
                    'on_the_server' => $byTheServer,
                    'reachable' => $byTheServer || ($host->isLive() && $host->origin === OdooAuthorizedHost::BY_A_PERSON),
                    // Whoever closes a host should know what stands still then.
                    'accounts' => $its->pluck('name')->all(),
                    'authorized_by' => $host->authorizer?->name,
                    'authorized_at' => $host->authorized_at?->toIso8601String(),
                    'revoked_by' => $host->revoker?->name,
                    'revoked_at' => $host->revoked_at?->toIso8601String(),
                    'ports' => $host->ports->map(static fn (OdooAuthorizedHostPort $port): array => [
                        'port' => $port->port,
                        'live' => $port->isLive() && $host->isLive(),
                        'accounts' => $its->filter(static fn (OdooConnection $account): bool => HostApprovals::portOf((string) $account->base_url) === $port->port)
                            ->pluck('name')->values()->all(),
                        'authorized_by' => $port->authorizer?->name,
                        'authorized_at' => $port->authorized_at?->toIso8601String(),
                        'revoked_by' => $port->revoker?->name,
                        'revoked_at' => $port->revoked_at?->toIso8601String(),
                    ])->all(),
                ];
            })->all(),
            'meta' => [
                // Named, not merged: a reader who cannot tell which list a host is on cannot tell
                // whether the button beside it will do anything.
                'from_environment' => $onTheServer,
                'from_environment_note' => 'Set on the server in ODOO_ALLOWED_HOSTS. These cannot be changed from here and are not revoked by anything on this screen.',
                'from_environment_note_ar' => 'مضبوطة على الخادم في ODOO_ALLOWED_HOSTS. ولا يمكن تغييرها من هنا ولا يُلغيها شيء في هذه الشاشة.',
                // Open for every host. Any other is allowed above, for one host.
                'ports' => AuthorizedHosts::portsOnTheServer(),
                'resolves_dns' => (bool) config('odoo.resolve_dns', true),
            ],
        ]);
    }

    /**
     * Authorise a host, having first checked that this server could in fact reach it.
     *
     * The check is the point. Writing the row and finding out later would hand the owner a record
     * that authorises nothing — so the host goes through `HostGuard` here, with itself added to
     * the list, which runs every clause: https, no embedded credentials, and the address check
     * that refuses a private, loopback, link-local or reserved range. A host that resolves inside
     * the network is refused **here**, with the reason, rather than being stored and failing at
     * the first synchronisation.
     *
     * A port besides those the server opens for every host is allowed with it: typed on its own, or
     * standing in the address somebody pasted. It is then open on this host and on no other, and the
     * address check is the same for it. For a host that is authorised already only its port is added,
     * and who authorised the host stays as it was.
     *
     * Three things this will not accept, each for a reason rather than for tidiness:
     *
     *  - **A pattern.** `*.odoo.com` authorises every tenant on a shared platform, including ones
     *    nobody has looked at. The environment variable keeps its wildcards for compatibility;
     *    this list is one host at a time, decided by a person.
     *  - **An IP address.** A literal address names no service and cannot be an Odoo Online host.
     *    It also cannot be re-checked by name, which is what makes the rebinding protection work.
     *  - **A bare label.** `localhost`, `odoo`, an internal short name: these resolve differently
     *    on every network, which is precisely the ambiguity an allowlist exists to remove.
     *
     * Behind `reauth` with the rest of the destination-changing verbs, because this decides what
     * this server may open a connection to.
     */
    public function authorizeHost(Request $request): JsonResponse
    {
        $data = $request->validate([
            'host' => ['required', 'string', 'max:253'],
            'port' => ['sometimes', 'nullable', 'integer'],
            'note' => ['sometimes', 'nullable', 'string', 'max:500'],
        ]);

        $overHttp = preg_match('~^http:~i', trim((string) $data['host'])) === 1;
        $inTheAddress = AuthorizedHosts::portIn((string) $data['host']);
        // The usual port of http, which says no more than the http before it.
        $inTheAddress = $overHttp && $inTheAddress === 80 ? null : $inTheAddress;
        $port = isset($data['port']) ? (int) $data['port'] : $inTheAddress;
        $wrong = match (true) {
            $port === null => null,
            $inTheAddress !== null && $inTheAddress !== $port => 'said_twice',
            $port < 1 || $port > 65535 => 'no_such_port',
            in_array($port, AuthorizedHosts::portsOnTheServer(), true) => null,
            AuthorizedHosts::belongsToAnotherService($port) => 'another_service',
            // Odoo itself without a proxy before it, as a rule on 8069. It would be asked over https in vain.
            $overHttp && $inTheAddress !== null => 'not_encrypted',
            default => null,
        };

        if ($wrong !== null) {
            return response()->json([
                'error' => 'port_'.$wrong,
                'message' => trans('odoo.port_refused.'.$wrong, ['port' => $port, 'other' => $inTheAddress], 'en'),
                'message_ar' => trans('odoo.port_refused.'.$wrong, ['port' => $port, 'other' => $inTheAddress], 'ar'),
            ], 422);
        }

        // Open for every host already, so there is nothing to allow with this one.
        $port = in_array($port, AuthorizedHosts::portsOnTheServer(), true) ? null : $port;
        $host = AuthorizedHosts::normalize((string) $data['host']);

        if ($host === '' || str_contains($host, '*')) {
            return response()->json([
                'error' => 'host_not_a_single_name',
                'message' => 'Authorise one host at a time, by name. Patterns such as *.odoo.com are not accepted here.',
                'message_ar' => 'صرِّح بمضيف واحد في كل مرة وباسمه. ولا تُقبل هنا الأنماط مثل ‎*.odoo.com‎.',
            ], 422);
        }

        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return response()->json([
                'error' => 'host_is_an_address',
                'message' => 'Authorise a host name rather than an IP address. A name can be checked again on every request, which is what keeps a host that later points somewhere else from being reached.',
                'message_ar' => 'صرِّح باسم مضيف لا بعنوان IP. فالاسم يمكن التحقق منه مع كل طلب، وهو ما يمنع الوصول إلى مضيف صار يشير لاحقاً إلى مكان آخر.',
            ], 422);
        }

        if (! str_contains($host, '.') || preg_match('/^[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)+$/', $host) !== 1) {
            return response()->json([
                'error' => 'host_not_a_public_name',
                'message' => 'That is not a public host name. A short internal name resolves differently on every network, which is the ambiguity this list exists to remove.',
                'message_ar' => 'هذا ليس اسم مضيف عام. فالاسم الداخلي المختصر يُحلّ إلى عنوان مختلف في كل شبكة، وهو الالتباس الذي وُجدت هذه القائمة لإزالته.',
            ], 422);
        }

        // Would this server actually reach it? Asked with the host added to the list, so that the
        // name clause passes and every other clause is the one being tested — above all the
        // address check, which is what refuses a name pointing inside the network.
        try {
            (new HostGuard(
                allowedHosts: [$host],
                allowedPorts: [...AuthorizedHosts::portsOnTheServer(), ...($port === null ? [] : [$port])],
                resolveDns: (bool) config('odoo.resolve_dns', true),
            ))->assertSafe('https://'.$host.($port === null ? '' : ':'.$port).'/');
        } catch (UnsafeOdooHostException $e) {
            return self::hostRefused('host_not_reachable_safely', $e);
        }

        $existing = OdooAuthorizedHost::query()->where('host', $host)->first();

        $carriedOver = $existing?->origin === OdooAuthorizedHost::BY_THE_SERVER;

        if ($port !== null && $existing?->isLive() && ! $carriedOver) {
            return $this->allowPort($existing, $port, $data['note'] ?? null, $request->user());
        }

        $row = $existing ?? new OdooAuthorizedHost(['host' => $host]);
        // Somebody answers for it by name from here on, whatever the server's own list says.
        $row->origin = OdooAuthorizedHost::BY_A_PERSON;
        $row->note = $data['note'] ?? null;
        $row->authorized_by = $request->user()?->id;
        $row->authorized_at = now();
        // Re-authorising a revoked host revives that row rather than writing a second one, so one
        // host keeps one history and one state. The same rule `HostApprovals::approve()` follows.
        $row->revoked_by = null;
        $row->revoked_at = null;

        DB::transaction(static function () use ($row, $port, $request): void {
            $row->save();

            if ($port !== null) {
                $row->allowPort($port, $request->user());
            }
        });

        $this->audit->log('admin.odoo_host_authorized', null, context: [
            'host' => $row->host,
            ...($port === null ? [] : ['port' => $port]),
            'note' => $row->note,
            'reauthorized' => $existing !== null && ! $carriedOver,
            ...($carriedOver ? ['allowed_by_the_server_until_now' => true] : []),
        ]);

        return response()->json(
            ['data' => ['host' => $row->host, 'port' => $port, 'live' => true, 'ports' => AuthorizedHosts::portsOf($row->host)]],
            $existing === null ? 201 : 200,
        );
    }

    /** A port more on a host that somebody has authorised already. */
    private function allowPort(OdooAuthorizedHost $host, int $port, ?string $note, ?User $by): JsonResponse
    {
        DB::transaction(static function () use ($host, $port, $note, $by): void {
            $host->allowPort($port, $by);

            // Left out, it is not a wish to have the note of the host taken away.
            if (filled($note)) {
                $host->update(['note' => $note]);
            }
        });

        $this->audit->log('admin.odoo_host_port_allowed', null, context: ['host' => $host->host, 'port' => $port, 'note' => $host->note]);

        return response()->json(['data' => ['host' => $host->host, 'port' => $port, 'live' => true, 'ports' => AuthorizedHosts::portsOf($host->host)]]);
    }

    /**
     * Take a host off this installation's list.
     *
     * The next outbound request to it is refused, not the next deploy: {@see AuthorizedHosts} is asked
     * before every request and keeps nothing, so a synchronisation already running stops at its next
     * call. That is what *immediate revocation* has to mean when the alternative was editing a server
     * environment variable and restarting.
     *
     * The row is kept. Who opened a destination and who closed it is the sort of thing an audit
     * asks about a year later, and a deleted row answers neither.
     *
     * A host the **environment** names cannot be revoked here, and the answer says so plainly
     * rather than reporting a success that changes nothing. The same where somebody authorised it here
     * as well: their yes is taken back, and the answer says that the server still allows it.
     *
     * With a port, only that port is closed. Without one the ports go with the host, so that authorising
     * it again some day does not open them along with it.
     */
    public function revokeAuthorizedHost(Request $request): JsonResponse
    {
        $data = $request->validate([
            'host' => ['required', 'string', 'max:253'],
            'port' => ['sometimes', 'nullable', 'integer'],
        ]);
        $host = AuthorizedHosts::normalize((string) $data['host']);
        $port = isset($data['port']) ? (int) $data['port'] : AuthorizedHosts::portIn((string) $data['host']);

        $row = OdooAuthorizedHost::query()->where('host', $host)->first();

        if ($port !== null) {
            return $this->closePort($row, $port, $request->user());
        }

        $onTheServer = AuthorizedHosts::names(AuthorizedHosts::onTheServer(), $host);

        if ($row === null || ! $row->isLive() || $row->origin === OdooAuthorizedHost::BY_THE_SERVER) {
            return response()->json([
                'error' => $onTheServer ? 'host_is_set_on_the_server' : 'host_not_authorized',
                'message' => $onTheServer
                    ? 'This host is set on the server in ODOO_ALLOWED_HOSTS and cannot be revoked from here.'
                    : 'That host is not on this installation\'s list.',
                'message_ar' => $onTheServer
                    ? 'هذا المضيف مضبوط على الخادم في ODOO_ALLOWED_HOSTS ولا يمكن إلغاؤه من هنا.'
                    : 'هذا المضيف ليس على قائمة هذا التثبيت.',
            ], 422);
        }

        $ports = AuthorizedHosts::portsOf($row->host);

        DB::transaction(static function () use ($row, $request): void {
            $row->closePorts($request->user());
            $row->revoked_by = $request->user()?->id;
            $row->revoked_at = now();
            $row->save();
        });

        $this->audit->log('admin.odoo_host_authorization_revoked', null, context: [
            'host' => $row->host,
            ...($ports === [] ? [] : ['ports' => $ports]),
            ...($onTheServer ? ['still_allowed_by_the_server' => true] : []),
        ]);

        $still = static fn (string $locale): ?string => $onTheServer
            ? trans('odoo.installation_allows.still_the_server', [], $locale)
                .($ports === [] ? '' : ' '.trans('odoo.installation_allows.but_not_its_ports', ['ports' => implode($locale === 'ar' ? '، ' : ', ', $ports)], $locale))
            : null;

        return response()->json([
            'data' => ['host' => $row->host, 'live' => false, 'reachable' => $onTheServer],
            'meta' => ['note' => $still('en'), 'note_ar' => $still('ar')],
        ]);
    }

    /** One port of a host that stays authorised. The next request to it is refused, as with a host. */
    private function closePort(?OdooAuthorizedHost $host, int $port, ?User $by): JsonResponse
    {
        $openForAll = in_array($port, AuthorizedHosts::portsOnTheServer(), true);
        $say = static fn (string $sentence): array => [
            'en' => trans($sentence, ['port' => $port], 'en'),
            'ar' => trans($sentence, ['port' => $port], 'ar'),
        ];

        if ($host === null || ! $host->isLive() || ! $host->closePorts($by, $port)) {
            $why = $say('odoo.port_refused.'.($openForAll ? 'set_on_the_server' : 'not_allowed_here'));

            return response()->json([
                'error' => $openForAll ? 'port_is_set_on_the_server' : 'port_not_allowed_here',
                'message' => $why['en'],
                'message_ar' => $why['ar'],
            ], 422);
        }

        $this->audit->log('admin.odoo_host_port_revoked', null, context: [
            'host' => $host->host,
            'port' => $port,
            ...($openForAll ? ['still_allowed_by_the_server' => true] : []),
        ]);

        $note = $openForAll ? $say('odoo.installation_allows.port_still_the_server') : null;

        return response()->json([
            'data' => ['host' => $host->host, 'port' => $port, 'live' => false, 'reachable' => $openForAll],
            'meta' => ['note' => $note['en'] ?? null, 'note_ar' => $note['ar'] ?? null],
        ]);
    }

    public function approveHost(Request $request, OdooConnection $connection): JsonResponse
    {
        $data = $request->validate([
            'note' => ['sometimes', 'nullable', 'string', 'max:500'],
            // Typed back by the person approving, so that approving is a deliberate act about a
            // named destination rather than a button whose meaning depends on state they cannot
            // see. Mismatches are refused rather than corrected.
            'host' => ['required', 'string', 'max:255'],
        ]);

        $current = HostApprovals::hostOf((string) $connection->base_url);

        if ($current === '' || strtolower(trim($data['host'])) !== $current) {
            return response()->json([
                'error' => 'host_does_not_match',
                'message' => "This connection's base URL names the host [{$current}]. Approve that, or change the base URL first.",
                'message_ar' => 'عنوان هذا الاتصال يشير إلى مضيف آخر. وافق على المضيف الحالي، أو غيّر العنوان أولاً.',
                'current_host' => $current === '' ? null : $current,
            ], 422);
        }

        // The guard again, here, even though the base URL passed it when it was saved: the
        // allowlist is deployment configuration and may have changed since, and approving a host
        // this server would refuse to reach would put a record on file that means nothing.
        try {
            HostGuard::fromConfig()->assertSafe((string) $connection->base_url);
        } catch (OdooException $e) {
            return self::hostRefused('host_not_allowed', $e);
        }

        $approval = HostApprovals::approve($connection, $current, $request->user(), $data['note'] ?? null);

        $this->audit->log('admin.odoo_host_approved', $connection, context: [
            'host' => $approval->host,
            'note' => $approval->note,
        ]);

        return response()->json(['data' => $this->present($connection->fresh())]);
    }

    /**
     * Take a host off this account's record.
     *
     * The next request to it is refused, not the next save: `HostApprovals::assertApproved()`
     * runs on every call, so a revocation stops a synchronisation that is already running at its
     * next request. The connection is left exactly as it is — nothing is disabled, nothing is
     * deleted — because revoking says "not this destination", not "not this account".
     */
    public function revokeHost(Request $request, OdooConnection $connection): JsonResponse
    {
        $data = $request->validate([
            'host' => ['required', 'string', 'max:255'],
        ]);

        $approval = HostApprovals::revoke($connection, $data['host'], $request->user());

        if ($approval === null) {
            return response()->json([
                'error' => 'no_live_approval',
                'message' => 'There is no live approval for that host on this connection.',
                'message_ar' => 'لا توجد موافقة سارية لهذا المضيف على هذا الاتصال.',
            ], 422);
        }

        $this->audit->log('admin.odoo_host_revoked', $connection, context: ['host' => $approval->host]);

        return response()->json(['data' => $this->present($connection->fresh())]);
    }

    /**
     * @return array<string, mixed>
     */
    private function present(OdooConnection $connection): array
    {
        return [
            'id' => $connection->id,
            'name' => $connection->name,
            'base_url' => $connection->base_url,
            'database_name' => $connection->database_name,
            'provider' => $connection->provider,

            /*
             * P2: which wire this account speaks, what the server said, and what the owner pinned.
             *
             * Three fields rather than one, because the state worth seeing is them disagreeing: an
             * owner who has pinned 17.0 against a server reporting 19.0 has either upgraded Odoo or
             * made a mistake, and a single value would hide which. `auth_login` is here because it
             * is not a secret — it is in Odoo's own audit trail — and it has to be correctable
             * without re-entering the key.
             */
            'protocol' => $connection->protocol,
            'protocol_mode' => $connection->protocol_mode,
            'detected_protocol' => $connection->detected_protocol,
            'protocol_detected_at' => $connection->protocol_detected_at?->toIso8601String(),
            // What each of them answered then, and what stands against the present choice.
            'protocol_answers' => ProtocolAnswers::of($connection),
            'protocol_problems' => OdooProtocol::problemsOf($connection),
            'signs_in_with' => OdooProtocol::signsInWith($connection),
            'configured_series' => $connection->configured_series,
            'auth_login' => $connection->auth_login,
            'is_demo' => $connection->isMock(),
            'is_active' => $connection->is_active,
            'api_key' => [
                'installed' => $connection->hasApiKey(),
                'last_four' => $connection->api_key_last_four,
                'created_at' => $connection->api_key_created_at?->toIso8601String(),
                // On a day, never, or nobody has recorded it. Three answers, and an empty day is none of them.
                'ends' => KeyLife::state($connection),
                'expires_at' => KeyLife::endsAt($connection)?->toIso8601String(),
                'days_remaining' => KeyLife::daysLeft($connection),
                'expired' => KeyLife::isOver($connection),
                'asks' => KeyLife::asks($connection),
            ],
            'source_identity' => $connection->source_identity,
            /*
             * Whether this account is permitted to reach the host its base URL names — §12's
             * "explicit approval of custom hosts". Separate from `HostGuard`, which decides what
             * this server may reach at all and still runs first: this only narrows.
             */
            'host' => HostApprovals::describe($connection)
                + ['installation' => AuthorizedHosts::describe(HostApprovals::hostOf((string) $connection->base_url), HostApprovals::portOf((string) $connection->base_url))],
            'server' => ServerIdentity::of($connection)->toArray(),
            'read_only_verified_at' => $connection->verified_at?->toIso8601String(),
            'health' => AccountHealth::of($connection),
            'transport' => [
                'timeout_seconds' => $connection->timeout_seconds,
                'max_retries' => $connection->max_retries,
                'page_size' => $connection->page_size,
            ],
            /*
             * How this account is synchronised, as distinct from how it is read.
             *
             * `lane` is the queue its jobs go on; `shares_lane` says whether another account is
             * on the same one, because two accounts on one lane are two accounts taking turns
             * at one worker and the owner should be able to see that rather than wonder why one
             * of them is always behind.
             *
             * `min_interval_seconds` is the floor the owner set, null meaning none. The
             * per-model intervals in `config/odoo.php` still decide the relative cadence; the
             * floor only says how often this account may be read at all.
             */
            'sync' => [
                'lane' => SyncLane::for($connection),
                'shares_lane' => SyncLane::isShared($connection),
                'min_interval_seconds' => $connection->min_sync_interval_seconds,
                /*
                 * `max_concurrency` was listed under `transport`, beside the timeout and the
                 * page size, as though it were an HTTP setting. It is not, and it never was:
                 * the reader has no parallelism at all — `SyncRunner::paginate()` walks offsets
                 * one request at a time — so for as long as that field has existed it has
                 * governed nothing while reading, on the administration screen, as a promise
                 * about how hard this platform leans on the owner's server.
                 *
                 * It now limits what can actually be limited, and what §14 asks for: how many
                 * synchronisation jobs may work on this account at once. Reported under its own
                 * name so the number means what it says.
                 */
                'max_parallel_jobs' => ConnectionConcurrency::slots($connection),
                'parallel_jobs_running' => ConnectionConcurrency::inUse($connection),
            ],
            'version_info' => $connection->version_info,
        ];
    }
}
