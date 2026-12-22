<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Platform;

use App\Domain\Platform\IntegrationProvider;
use App\Domain\Platform\IntegrationVault;
use App\Domain\Platform\SentryVerifier;
use App\Http\Controllers\Controller;
use App\Models\PlatformIntegration;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Where the owner connects an outside service — V4-OPS.
 *
 * The whole point of this controller is that the owner never has to touch a server file. They asked
 * for a Sentry key they could type into the dashboard, and their own standing rule is that ordinary
 * users are not sent to edit environment variables when a secure administrative workflow exists.
 * This is that workflow.
 *
 * ## It never reads a secret back
 *
 * Not in any response, not for the owner, not for a superuser. The screen shows the last four
 * characters so they can tell which key is stored from the one they rotated, and nothing else. A
 * route that returned a secret would be one screenshot, one screen-share or one browser extension
 * away from publishing it — and `$hidden` on the model means even a careless `->toArray()` here
 * cannot.
 *
 * ## And it never lets a value in through the wrong door
 *
 * The provider's own declaration says which public fields exist; anything else is refused by name.
 * A client secret pasted into the DSN box looks exactly like a typo and would land in the column
 * that is not encrypted.
 */
final class IntegrationController extends Controller
{
    public function __construct(
        private readonly IntegrationVault $vault,
        private readonly SentryVerifier $verifier,
    ) {}

    /**
     * Every provider, configured or not, with what it needs and where it stands.
     *
     * Unconfigured providers are listed too: the screen is how the owner discovers that connecting
     * monitoring is possible at all, and a list that showed only what was already connected would
     * be empty on the one day it matters.
     */
    public function index(): JsonResponse
    {
        $rows = PlatformIntegration::query()->get()->keyBy('provider');

        $data = [];

        foreach (IntegrationProvider::catalogue() as $provider => $spec) {
            /** @var PlatformIntegration|null $row */
            $row = $rows->get($provider);

            $data[] = [
                'provider' => $provider,
                'label' => $spec['label'],
                'label_ar' => $spec['label_ar'],
                'what_it_does' => $spec['what_it_does'],
                'what_it_does_ar' => $spec['what_it_does_ar'],

                // The form's shape, so the screen can draw it without knowing any provider.
                'public_fields' => $spec['public_fields'],
                'secret_field' => $spec['secret_field'],
                'privacy_fields' => array_keys($spec['privacy_defaults']),

                /*
                 * Three states, reported separately, because collapsing them is how a key with a
                 * trailing space gets a green tick.
                 */
                'is_configured' => $row?->isConfigured() ?? false,
                'is_enabled' => $row?->is_enabled ?? false,
                'verified_at' => $row?->verified_at?->toJSON(),

                'public_config' => $row?->public_config ?? [],

                // Which key is stored, and never the key.
                'secret_last_four' => $row?->secret_last_four,
                'secret_set_at' => $row?->secret_set_at?->toJSON(),

                'privacy_policy' => $this->policyOf($row, $provider),

                'last_error_code' => $row?->last_error_code,
                'last_error_detail' => $row?->last_error_detail,
                'last_checked_at' => $row?->last_checked_at?->toJSON(),
            ];
        }

        return response()->json([
            'data' => $data,
            'meta' => [
                'note' => 'A key typed here is encrypted and never shown again. Saving one does not '
                    .'start sending anything: that is a separate switch, because error reports '
                    .'leaving this platform is a decision of its own.',
                'note_ar' => 'يُشفَّر المفتاح المُدخَل هنا ولا يُعرض مرة أخرى. وحفظه لا يبدأ إرسال '
                    .'أي شيء: فذاك مفتاح منفصل، لأن خروج تقارير الأعطال من هذه المنصة قرار قائم '
                    .'بذاته.',
            ],
        ]);
    }

    /** Save a provider's configuration. */
    public function update(Request $request, string $provider): JsonResponse
    {
        abort_unless(IntegrationProvider::known($provider), 404);

        $input = $request->validate([
            'public_config' => ['sometimes', 'array'],
            'public_config.*' => ['nullable', 'string', 'max:500'],

            /*
             * The secret is optional on every save, and absent means UNCHANGED rather than cleared.
             * An owner correcting a typo in a redirect URI must not have to paste their private key
             * again to do it — and a form that cleared the secret when the field was left blank
             * would clear it every time.
             */
            'secret' => ['sometimes', 'nullable', 'string', 'max:8000'],
        ]);

        [$row, $problems] = $this->vault->save(
            $provider,
            $input['public_config'] ?? [],
            $input['secret'] ?? null,
            $this->user($request),
        );

        if ($problems !== [] || $row === null) {
            return response()->json(['error' => 'unprocessable', 'problems' => $problems], 422);
        }

        return $this->index();
    }

    /** Turn a provider on or off. */
    public function setEnabled(Request $request, string $provider): JsonResponse
    {
        abort_unless(IntegrationProvider::known($provider), 404);

        $input = $request->validate(['is_enabled' => ['required', 'boolean']]);

        [$row, $problems] = $input['is_enabled']
            ? $this->vault->enable($provider, $this->user($request))
            : $this->vault->disable($provider, $this->user($request));

        if ($problems !== [] || $row === null) {
            return response()->json(['error' => 'unprocessable', 'problems' => $problems], 422);
        }

        return $this->index();
    }

    /** Change what may be sent to a provider. */
    public function setPrivacy(Request $request, string $provider): JsonResponse
    {
        abort_unless(IntegrationProvider::known($provider), 404);

        $input = $request->validate([
            'privacy_policy' => ['required', 'array'],
            'privacy_policy.*' => ['boolean'],
        ]);

        [$row, $problems] = $this->vault->setPrivacy(
            $provider,
            $input['privacy_policy'],
            $this->user($request),
        );

        if ($problems !== [] || $row === null) {
            return response()->json(['error' => 'unprocessable', 'problems' => $problems], 422);
        }

        return $this->index();
    }

    /**
     * Try the connection for real.
     *
     * A key typed with a trailing space looks perfect in the form and fails on the first real call.
     * The owner has been shown one connection that reported itself healthy while every dataset
     * under it failed, so nothing here is presented as working on the strength of being filled in.
     */
    public function verify(Request $request, string $provider): JsonResponse
    {
        abort_unless(IntegrationProvider::known($provider), 404);

        if ($provider !== IntegrationProvider::SENTRY) {
            /*
             * Honest rather than silently passing. A sign-in provider cannot be verified without a
             * real sign-in — there is no round trip to make on its own — and answering "verified"
             * because nothing failed would be the green tick this platform refuses to draw.
             */
            return response()->json([
                'error' => 'cannot_verify',
                'problems' => ['verification_needs_a_real_sign_in'],
                'message' => 'This provider can only be proven by signing in with it.',
                'message_ar' => 'لا يُثبَت هذا المزوّد إلا بتسجيل دخول فعلي به.',
            ], 422);
        }

        $result = $this->verifier->verify($this->user($request));

        return response()->json([
            'data' => $result,
            'meta' => ['verified' => $result['ok']],
        ], $result['ok'] ? 200 : 422);
    }

    /**
     * The policy in force, defaults included, so a screen draws what is true.
     *
     * @return array<string, bool>
     */
    private function policyOf(?PlatformIntegration $row, string $provider): array
    {
        $policy = [];

        foreach (array_keys(IntegrationProvider::privacyDefaultsOf($provider)) as $key) {
            $policy[$key] = $row?->mayShare($key)
                ?? IntegrationProvider::privacyDefaultsOf($provider)[$key];
        }

        return $policy;
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
