<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Auth;

use App\Domain\Access\SignedInDevices;
use App\Http\Controllers\Controller;
use App\Models\DeviceToken;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Push notification device registration.
 *
 * The FCM token is looked up by its SHA-256 hash, so re-registering the same device
 * updates one row rather than accumulating duplicates. Tokens are never returned by the
 * API: the list shows the device, not the credential that addresses it.
 */
class DeviceController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $data = $request->validate([
            'token' => ['required', 'string', 'min:32', 'max:512'],
            'platform' => ['required', 'in:ios,android,web'],
            'app_version' => ['nullable', 'string', 'max:32'],
            'os_version' => ['nullable', 'string', 'max:32'],
            'device_name' => ['nullable', 'string', 'max:120'],
            'device_model' => ['nullable', 'string', 'max:120'],
            // The push is written in the device's own language and the server has no other
            // way to know which that is: without this the column stayed null and every push
            // fell back to the application default.
            'locale' => ['nullable', 'string', 'in:ar,en'],
        ]);

        $hash = hash('sha256', $data['token']);

        // An app that sends no locale keeps whatever was recorded before: a client too old
        // to send one should not wipe a language the device already told us about.
        $locale = array_key_exists('locale', $data)
            ? ['locale' => $data['locale']]
            : [];

        $session = $user->currentAccessToken();

        $device = DeviceToken::updateOrCreate(
            ['token_hash' => $hash],
            [
                'user_id' => $user->id,
                // Its notices end with the session it is signed in with. {@see SignedInDevices}
                'access_token_id' => $session instanceof PersonalAccessToken ? $session->getKey() : null,
                'token' => $data['token'],
                'platform' => $data['platform'],
                'app_version' => $data['app_version'] ?? null,
                'os_version' => $data['os_version'] ?? null,
                'device_name' => $data['device_name'] ?? null,
                'device_model' => $data['device_model'] ?? null,
                'last_seen_at' => now(),
                'revoked_at' => null,
                'account_recovery_id' => null,
                ...$locale,
            ],
        );

        return response()->json([
            'id' => $device->id,
            'message' => 'Device registered for notifications.',
            'message_ar' => 'سُجّل الجهاز ليتلقى الإشعارات.',
        ], $device->wasRecentlyCreated ? 201 : 200);
    }

    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json([
            'data' => $user->deviceTokens()
                ->whereNull('revoked_at')
                ->latest('last_seen_at')
                ->get()
                ->map(fn (DeviceToken $d) => [
                    'id' => $d->id,
                    'platform' => $d->platform,
                    'device_name' => $d->device_name,
                    'device_model' => $d->device_model,
                    'app_version' => $d->app_version,
                    'os_version' => $d->os_version,
                    'last_seen_at' => $d->last_seen_at?->toIso8601String(),
                ])
                ->values(),
        ]);
    }

    public function destroy(Request $request, int $device): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $token = $user->deviceTokens()->whereKey($device)->first();

        if ($token === null) {
            return response()->json(['message' => 'That device is not registered.', 'message_ar' => 'هذا الجهاز غير مسجّل.'], 404);
        }

        $token->forceFill(['revoked_at' => now()])->save();

        return response()->json([
            'message' => 'Device removed. It will no longer receive notifications.',
            'message_ar' => 'أُزيل الجهاز، ولن يتلقى إشعارات بعد الآن.',
        ]);
    }
}
