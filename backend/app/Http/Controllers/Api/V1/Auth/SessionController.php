<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Auth;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permissions;
use App\Domain\Access\ScopeSelection;
use App\Domain\Access\SignedInDevices;
use App\Domain\Navigation\PageAccess;
use App\Domain\Navigation\PageRegistry;
use App\Domain\Sync\DataSource;
use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * The signed-in session: who am I, sign out, and the devices holding a token.
 */
class SessionController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function me(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        // Whoever looks after the accounts knows them all. Everybody else is told of those behind the
        // companies they may choose between, and learns of no other.
        $accounts = $user->is_owner || $user->hasPermission(Permissions::ADMIN_MANAGE_ODOO)
            ? null
            : app(ScopeSelection::class)->accountsBehind($user);

        return response()->json([
            'user' => new UserResource($user->load(UserResource::relations())),
            'server_time' => now()->toIso8601String(),
            // The badge follows where the data actually comes from — the active connection's
            // provider — not an environment flag that can be left on after go-live.
            'demo_mode' => DataSource::isDemo($accounts),
            'data_source' => DataSource::describe($accounts),
        ]);
    }

    /**
     * Why a page is closed to whoever followed an address to it, in the names permissions have where
     * they are given, and who gives them. The menus never say it: there the page is simply not drawn.
     */
    public function page(Request $request, string $page, PageAccess $access): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json(['data' => $access->why($user, PageRegistry::find($page) ?? abort(404))]);
    }

    /** Revoke the token this request authenticated with. Other devices stay signed in. */
    public function logout(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $token = $user->currentAccessToken();

        if ($token instanceof PersonalAccessToken) {
            $this->audit->log('auth.logout', $user, actor: $user, context: ['token_id' => $token->getKey()]);
            SignedInDevices::end($user, only: (int) $token->getKey());
        }

        return response()->json(['message' => 'Signed out.', 'message_ar' => 'سُجّل خروجك.']);
    }

    /** Revoke every token for this account — the "sign out everywhere" button. */
    public function logoutAll(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $count = SignedInDevices::end($user);

        $this->audit->log('auth.token_revoked', $user, actor: $user, context: ['scope' => 'all', 'count' => $count]);

        return response()->json([
            'message' => 'Signed out everywhere. Sessions closed: '.$count.'.',
            'message_ar' => 'سُجّل خروجك من كل الأجهزة. الجلسات التي أُغلقت: '.$count.'.',
        ]);
    }

    /**
     * The tokens currently issued for this account.
     *
     * Token values are never returned — only the name, abilities, and when the token was
     * created and last used, so the owner can recognise and revoke a device.
     */
    public function sessions(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $current = $user->currentAccessToken();
        $currentId = $current instanceof PersonalAccessToken ? $current->getKey() : null;

        return response()->json([
            'data' => $user->tokens()->latest('last_used_at')->get()->map(fn (PersonalAccessToken $token) => [
                'id' => $token->getKey(),
                'name' => $token->name,
                'abilities' => $token->abilities,
                'created_at' => $token->created_at?->toIso8601String(),
                'last_used_at' => $token->last_used_at?->toIso8601String(),
                'expires_at' => $token->expires_at?->toIso8601String(),
                'current' => $token->getKey() === $currentId,
            ])->values(),
        ]);
    }

    public function revokeSession(Request $request, int $tokenId): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $token = $user->tokens()->whereKey($tokenId)->first();

        if ($token === null) {
            return response()->json(['message' => 'That session does not exist.', 'message_ar' => 'هذه الجلسة غير موجودة.'], 404);
        }

        $this->audit->log('auth.token_revoked', $user, actor: $user, context: [
            'token_id' => $tokenId,
            'token_name' => $token->name,
        ]);

        SignedInDevices::end($user, only: $tokenId);

        return response()->json(['message' => 'Session revoked.', 'message_ar' => 'أُنهيت الجلسة.']);
    }
}
