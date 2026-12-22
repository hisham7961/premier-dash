<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Platform;

use App\Domain\Platform\IntegrationProvider;
use App\Domain\Platform\PlatformState;
use App\Http\Controllers\Controller;
use App\Models\Locale;
use App\Models\PlatformIntegration;
use Illuminate\Http\JsonResponse;

/**
 * What the clients ask for when they resume — V4-OPS.
 *
 * The owner asked that the apps and the websites hear what the dashboard changes. Most of the time
 * they hear it for free: every API response carries the state version in a header, so a client that
 * is being used at all sees the new number on its next ordinary request. This route is for the
 * client that has been asleep — a handset coming back from the background, a tab left open
 * overnight — which has no recent request to read a header from.
 *
 * ## It is deliberately small and deliberately public to any signed-in reader
 *
 * Small, because a handset calls it on every resume and the answer is almost always "nothing
 * changed": a version, a hash per area, and the handful of facts a client needs to configure
 * itself. Open to any signed-in user, because needing a permission to learn what language the
 * interface is in would be a permission check standing between a reader and the interface.
 *
 * ## The monitoring DSN is here, and that is not a leak
 *
 * A Sentry DSN is embedded in every browser bundle and app binary by design — it is a write-only
 * ingest address, not a credential. Serving it here instead of baking it in is what lets the owner
 * turn monitoring on from the dashboard and have a browser pick it up on its next request rather
 * than its next deploy. The auth token, which IS a secret, is never served anywhere.
 */
final class PlatformStateController extends Controller
{
    public function __construct(private readonly PlatformState $state) {}

    public function show(): JsonResponse
    {
        $stamp = $this->state->stamp();
        $monitoring = PlatformIntegration::liveSentry();

        return response()->json([
            'data' => [
                /*
                 * One number for "is anything different", and a hash per area for "what". A client
                 * holding the same locale hash re-downloads no dictionary — which matters, because
                 * a dictionary is the largest thing either client fetches.
                 */
                'version' => $stamp['version'],
                'areas' => $stamp['areas'],

                'locales' => Locale::query()->offered()->orderBy('code')->get()
                    ->map(fn (Locale $l): array => [
                        'code' => (string) $l->code,
                        'native_name' => (string) $l->native_name,
                        'direction' => (string) $l->direction,
                        'is_built_in' => $l->isBuiltIn(),
                    ])->all(),

                /*
                 * What a client needs to start its own error reporting, and nothing more. Absent
                 * rather than null-filled when monitoring is off, so a client that forgot to check
                 * `enabled` cannot read a DSN that is not meant to be used.
                 */
                'monitoring' => $monitoring instanceof PlatformIntegration ? [
                    'enabled' => true,
                    'dsn' => $monitoring->publicValue('dsn'),
                    'environment' => $monitoring->publicValue('environment'),
                    'traces_sample_rate' => $monitoring->publicValue('traces_sample_rate'),
                ] : ['enabled' => false],

                /*
                 * Which sign-in providers a reader may use. The client needs this to draw its
                 * buttons, and drawing a button for a provider that is off is how a reader meets a
                 * dead end on the one screen they cannot get past.
                 */
                'sign_in_with' => $this->signInProviders(),
            ],
        ])->header(PlatformState::HEADER, $stamp['version']);
    }

    /**
     * The sign-in providers that are actually live, with what a client needs to start one.
     *
     * The client id is public — it travels in the redirect URL — and the secret never leaves the
     * server.
     *
     * @return list<array<string, mixed>>
     */
    private function signInProviders(): array
    {
        $out = [];

        foreach ([IntegrationProvider::GOOGLE_SIGN_IN, IntegrationProvider::APPLE_SIGN_IN] as $provider) {
            $row = PlatformIntegration::live($provider);

            if (! $row instanceof PlatformIntegration) {
                continue;
            }

            $out[] = [
                'provider' => $provider,
                'client_id' => $row->publicValue('client_id'),
                'redirect_uri' => $row->publicValue('redirect_uri'),
            ];
        }

        return $out;
    }
}
