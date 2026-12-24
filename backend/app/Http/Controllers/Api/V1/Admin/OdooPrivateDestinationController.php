<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Access\Permissions;
use App\Domain\Odoo\HostApprovals;
use App\Domain\Odoo\PrivateNetwork\PrivateDestinations;
use App\Domain\Odoo\PrivateNetwork\PrivateNetwork;
use App\Domain\Support\PublicAddress;
use App\Domain\Sync\SyncFailure;
use App\Http\Controllers\Controller;
use App\Http\Support\Refusal;
use App\Models\OdooConnection;
use App\Models\OdooPrivateDestination;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * An Odoo inside the company's own network: asked for, approved, tried, opened and closed, for one account.
 *
 * The acts are {@see PrivateDestinations}'. Opening the way takes the password and a code each time.
 * Closing it takes neither, so that it can be done from anywhere at once.
 */
final class OdooPrivateDestinationController extends Controller
{
    private const WORDS = 'odoo.private';

    public function __construct(private readonly PrivateDestinations $destinations) {}

    public function show(Request $request, OdooConnection $connection): JsonResponse
    {
        return $this->answer($request, $connection);
    }

    public function store(Request $request, OdooConnection $connection): JsonResponse
    {
        // The last day of it, and the whole of that day where the company is.
        $zone = (string) config('premier.business_timezone');
        $asked = $request->validate([
            // Typed back, so that asking is about a named place and not about whatever the account says by then.
            'host' => ['required', 'string', 'max:253'],
            'addresses' => ['required', 'array', 'min:1', 'max:4'],
            'addresses.*' => ['required', 'string', 'max:64', 'ip'],
            'certificate' => ['sometimes', 'nullable', 'string', 'max:40000'],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
            'expires_at' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'after_or_equal:'.CarbonImmutable::now($zone)->toDateString()],
        ]);

        if (strtolower(trim($asked['host'])) !== HostApprovals::hostOf((string) $connection->base_url)) {
            return Refusal::because(['another_host'], self::WORDS);
        }

        [$destination, $problems] = $this->destinations->request($connection, [
            'addresses' => array_values($asked['addresses']),
            'certificate' => blank($asked['certificate'] ?? null) ? null : $asked['certificate'],
            'reason' => trim($asked['reason']),
            'expires_at' => isset($asked['expires_at']) ? CarbonImmutable::parse($asked['expires_at'], $zone)->endOfDay()->utc()->toIso8601String() : null,
        ], $this->person($request));

        return $destination === null ? Refusal::because($problems, self::WORDS) : $this->answer($request, $connection, 201);
    }

    public function approve(Request $request, OdooConnection $connection): JsonResponse
    {
        return $this->after($this->destinations->approve($connection, $this->asSeen($request), $this->person($request)), $request, $connection);
    }

    /** What came of it is on the request itself: a test that did not pass is an answer and not a refusal. */
    public function test(Request $request, OdooConnection $connection): JsonResponse
    {
        [, $problems] = $this->destinations->test($connection, $this->asSeen($request), $this->person($request));

        return $this->after($problems, $request, $connection);
    }

    public function activate(Request $request, OdooConnection $connection): JsonResponse
    {
        return $this->after($this->destinations->activate($connection, $this->asSeen($request), $this->person($request)), $request, $connection);
    }

    public function destroy(Request $request, OdooConnection $connection): JsonResponse
    {
        return $this->destinations->close($connection, $this->person($request)) === null
            ? Refusal::because(['closed_already'], self::WORDS)
            : $this->answer($request, $connection);
    }

    /** @param list<string> $problems */
    private function after(array $problems, Request $request, OdooConnection $connection): JsonResponse
    {
        return $problems === [] ? $this->answer($request, $connection) : Refusal::because($problems, self::WORDS);
    }

    private function asSeen(Request $request): int
    {
        return (int) $request->validate(['request' => ['required', 'integer']])['request'];
    }

    private function person(Request $request): User
    {
        $user = $request->user();
        assert($user instanceof User);

        return $user;
    }

    private function answer(Request $request, OdooConnection $connection, int $status = 200): JsonResponse
    {
        $by = $this->person($request);
        $on = PrivateNetwork::isSwitchedOn();
        $host = HostApprovals::hostOf((string) $connection->base_url);
        $latest = PrivateDestinations::latestOf($connection)?->load(['requester', 'approver', 'tester', 'activator', 'closer']);
        // Looked up only where the server allows such an address at all.
        $leadsTo = $on && $host !== '' ? $this->destinations->leadsTo($host) : [];
        $approver = $by->hasPermission(Permissions::ADMIN_APPROVE_PRIVATE_ODOO);
        $state = $latest?->state();

        return response()->json(['data' => [
            'server' => [
                'allows' => $on,
                'settings' => PrivateNetwork::SETTINGS,
                'ranges' => PrivateNetwork::ranges(),
                'refused_ranges' => array_map(static fn (array $one): array => $one + [
                    'said' => (string) __('odoo.private.ranges.'.$one['why'], locale: 'en'), 'said_ar' => (string) __('odoo.private.ranges.'.$one['why'], locale: 'ar'),
                ], PrivateNetwork::refusedRanges()),
            ],
            'account' => [
                'host' => $host === '' ? null : $host,
                'port' => HostApprovals::portOf((string) $connection->base_url),
                'leads_to' => $leadsTo,
                'is_inside' => array_any($leadsTo, static fn (string $one): bool => ! PublicAddress::is($one)),
            ],
            'request' => $latest === null ? null : self::present($latest),
            'may' => [
                'ask' => $on && $host !== '',
                'approve' => $on && $approver && $state === OdooPrivateDestination::REQUESTED && $this->destinations->whyNotBy($latest, $by) === null,
                'test' => $on && $approver && in_array($state, [OdooPrivateDestination::APPROVED, OdooPrivateDestination::TESTED, OdooPrivateDestination::OPEN], true),
                'open' => $on && $approver && $state === OdooPrivateDestination::TESTED,
                // Also while the server allows nothing: what stands on record can always be ended.
                'close' => $latest !== null && $latest->revoked_at === null,
            ],
            'waits_for_somebody_else' => $approver && $state === OdooPrivateDestination::REQUESTED && $this->destinations->whyNotBy($latest, $by) !== null,
        ]], $status);
    }

    /** @return array<string, mixed> */
    private static function present(OdooPrivateDestination $one): array
    {
        $act = static fn (?User $by, ?CarbonImmutable $at): ?array => $at === null ? null : ['by' => $by?->name, 'at' => $at->toIso8601String()];
        $failure = $one->test_passed === false && $one->test_result !== 'no_odoo_there' ? SyncFailure::describe($one->test_result) : null;

        return [
            'id' => $one->id,
            'state' => $one->state(),
            'host' => $one->host,
            'port' => $one->port,
            'addresses' => $one->addresses,
            'certificate' => $one->certificate_kind ?? 'public',
            'reason' => $one->reason,
            'expires_at' => $one->expires_at?->toIso8601String(),
            'requested' => $act($one->requester, $one->requested_at),
            'approved' => $act($one->approver, $one->approved_at),
            // One person said both. It is allowed where nobody else could have, and stays visible.
            'one_person_decided' => $one->approved_by !== null && $one->approved_by === $one->requested_by,
            'tested' => $one->tested_at === null ? null : $act($one->tester, $one->tested_at) + [
                'passed' => $one->test_passed === true,
                'counts' => $one->testCounts(),
                'said' => $failure['title']['en'] ?? (string) __('odoo.private.test.'.$one->test_result, locale: 'en'),
                'said_ar' => $failure['title']['ar'] ?? (string) __('odoo.private.test.'.$one->test_result, locale: 'ar'),
                'fix' => $failure['fix']['en'] ?? null,
                'fix_ar' => $failure['fix']['ar'] ?? null,
                'certificate_sha256' => $one->certificate_seen_sha256,
                'certificate_until' => $one->certificate_seen_until?->toIso8601String(),
            ],
            'opened' => $act($one->activator, $one->activated_at),
            'closed' => $act($one->closer, $one->revoked_at),
        ];
    }
}
