<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Auth;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\CredentialCheck;
use App\Domain\Access\TwoFactor;
use App\Http\Controllers\Controller;
use App\Http\Support\AuthenticatorQr;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Managing two-factor authentication on your own account.
 *
 * Enrolment is two steps: begin (returns the secret and a QR code) then confirm (proves a
 * code works and issues recovery codes). The secret alone does not enable 2FA, so losing
 * the authenticator mid-enrolment cannot lock an account.
 *
 * All of it takes the current password, so a borrowed signed-in session changes nothing here. What
 * replaces the second factor takes the second factor as well: switching it off, and new recovery codes,
 * each of which stands in for the authenticator. Both are checked by `CredentialCheck`, so a wrong one is
 * counted and the account locks, as it does at the sign-in screen.
 */
class TwoFactorSetupController extends Controller
{
    private const SWITCHING_ON = 'two_factor_enable';

    private const NEW_CODES = 'recovery_codes';

    private const SWITCHING_OFF = 'two_factor_disable';

    public function __construct(
        private readonly TwoFactor $twoFactor,
        private readonly AuditLogger $audit,
        private readonly CredentialCheck $credentials,
    ) {}

    public function begin(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $this->assertPassword($request, $user, self::SWITCHING_ON);

        if ($user->hasTwoFactorEnabled()) {
            return response()->json([
                'message' => 'Two-factor authentication is already enabled. Disable it first to enrol a new device.',
                'message_ar' => 'التحقق بخطوتين مفعّل. أوقفه أولاً كي تسجّل جهازاً جديداً.',
                'error' => 'already_enabled',
            ], 409);
        }

        $enrolment = $this->twoFactor->beginEnrolment($user);

        return response()->json([
            'secret' => $enrolment['secret'],
            'otpauth_uri' => $enrolment['uri'],
            'qr_svg' => AuthenticatorQr::of($enrolment['uri']),
            'message' => 'Scan the code, then confirm with a six-digit code from your authenticator.',
            'message_ar' => 'امسح الرمز، ثم أكّد برمز من ستة أرقام من تطبيق المصادقة.',
        ]);
    }

    public function confirm(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $data = $request->validate([
            'code' => ['required', 'string', 'size:6'],
        ]);

        $codes = $this->twoFactor->confirmEnrolment($user, $data['code']);

        if ($codes === null) {
            throw ValidationException::withMessages([
                'code' => [__('auth.code_wrong_at_setup')],
            ]);
        }

        $this->audit->log('auth.2fa_enabled', $user, actor: $user);

        return response()->json([
            // Shown exactly once. They are stored hashed and cannot be retrieved again.
            'recovery_codes' => $codes,
            'message' => 'Two-factor authentication is on. Save these recovery codes somewhere safe — they are shown only now.',
            'message_ar' => 'التحقق بخطوتين مفعّل. احفظ رموز الاسترداد هذه في مكان آمن، فهي لا تظهر إلا الآن.',
        ]);
    }

    public function regenerateRecoveryCodes(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $this->assertPassword($request, $user, self::NEW_CODES);

        if (! $user->hasTwoFactorEnabled()) {
            return response()->json(['message' => 'Two-factor authentication is not enabled.', 'message_ar' => 'التحقق بخطوتين غير مفعّل.'], 409);
        }

        $this->assertSecondFactor($request, $user, self::NEW_CODES);

        $codes = $this->twoFactor->generateRecoveryCodes();
        $user->forceFill(['two_factor_recovery_codes' => $codes['hashed']])->save();

        $this->audit->log('auth.recovery_codes_regenerated', $user, actor: $user);

        return response()->json([
            'recovery_codes' => $codes['plain'],
            'message' => 'New recovery codes issued. The previous ones no longer work.',
            'message_ar' => 'صدرت رموز استرداد جديدة، ولم تعد الرموز السابقة صالحة.',
        ]);
    }

    public function disable(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $this->assertPassword($request, $user, self::SWITCHING_OFF);
        $this->assertSecondFactor($request, $user, self::SWITCHING_OFF);

        $this->twoFactor->disable($user);
        $this->audit->log('auth.2fa_disabled', $user, actor: $user);

        return response()->json(['message' => 'Two-factor authentication is off.', 'message_ar' => 'التحقق بخطوتين متوقف.']);
    }

    private function assertPassword(Request $request, User $user, string $purpose): void
    {
        $data = $request->validate([
            'current_password' => ['required', 'string'],
        ]);

        $this->credentials->verify($user, $data['current_password'], $purpose);
    }

    /**
     * What takes the place of the second factor takes the second factor.
     *
     * Only asked for where the account has a confirmed one: there is nothing to prove otherwise, and
     * `disable()` on an account without one is the no-op it always was.
     */
    private function assertSecondFactor(Request $request, User $user, string $purpose): void
    {
        if (! $user->hasTwoFactorEnabled()) {
            return;
        }

        $data = $request->validate([
            'code' => ['nullable', 'string', 'max:16'],
            'recovery_code' => ['nullable', 'string', 'max:32'],
        ]);

        $this->credentials->verifySecondFactor($user, $data['code'] ?? null, $data['recovery_code'] ?? null, $purpose);
    }
}
