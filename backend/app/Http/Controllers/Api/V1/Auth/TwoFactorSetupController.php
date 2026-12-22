<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Auth;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\CredentialCheck;
use App\Domain\Access\TwoFactor;
use App\Http\Controllers\Controller;
use App\Models\User;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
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
 * Disabling and re-enrolment both require the current password, so a borrowed signed-in
 * session cannot remove the second factor. Disabling requires a code from the second factor
 * as well: the password alone was enough until this review, which meant that an attacker who
 * had worked the password out of the then-unthrottled `PUT /auth/password` could strip off the
 * very thing that was supposed to stop them, with no second factor ever asked for. A password
 * check inside a session now goes through `CredentialCheck`, so a wrong one is counted and the
 * account locks, as it does at the sign-in screen.
 */
class TwoFactorSetupController extends Controller
{
    public function __construct(
        private readonly TwoFactor $twoFactor,
        private readonly AuditLogger $audit,
        private readonly CredentialCheck $credentials,
    ) {}

    public function begin(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $this->assertPassword($request, $user);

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
            'qr_svg' => $this->qrSvg($enrolment['uri']),
            'message' => 'Scan the code, then confirm with a six-digit code from your authenticator.',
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
        ]);
    }

    public function regenerateRecoveryCodes(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $this->assertPassword($request, $user);

        if (! $user->hasTwoFactorEnabled()) {
            return response()->json(['message' => 'Two-factor authentication is not enabled.', 'message_ar' => 'التحقق بخطوتين غير مفعّل.'], 409);
        }

        $codes = $this->twoFactor->generateRecoveryCodes();
        $user->forceFill(['two_factor_recovery_codes' => $codes['hashed']])->save();

        $this->audit->log('auth.recovery_codes_regenerated', $user, actor: $user);

        return response()->json([
            'recovery_codes' => $codes['plain'],
            'message' => 'New recovery codes issued. The previous ones no longer work.',
        ]);
    }

    public function disable(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $this->assertPassword($request, $user);
        $this->assertSecondFactor($request, $user);

        $this->twoFactor->disable($user);
        $this->audit->log('auth.2fa_disabled', $user, actor: $user);

        return response()->json(['message' => 'Two-factor authentication is off.']);
    }

    private function assertPassword(Request $request, User $user): void
    {
        $data = $request->validate([
            'current_password' => ['required', 'string'],
        ]);

        $this->credentials->verify($user, $data['current_password'], 'two_factor_disable');
    }

    /**
     * Turning the second factor off takes the second factor.
     *
     * A code from the authenticator, or a recovery code — the same two proofs the sign-in
     * challenge accepts, and the same two `ReauthenticationController` accepts, because
     * somebody who has lost the device has to be able to clear it with the codes they were
     * given for exactly that. Only asked for where the account has a confirmed second factor:
     * there is nothing to prove otherwise, and `disable()` on an account without one is the
     * no-op it always was.
     */
    private function assertSecondFactor(Request $request, User $user): void
    {
        if (! $user->hasTwoFactorEnabled()) {
            return;
        }

        $data = $request->validate([
            'code' => ['nullable', 'string', 'max:16'],
            'recovery_code' => ['nullable', 'string', 'max:32'],
        ]);

        $recovery = $data['recovery_code'] ?? null;
        $code = $data['code'] ?? null;

        if (blank($recovery) && blank($code)) {
            throw ValidationException::withMessages([
                'code' => [__('auth.code_missing')],
            ]);
        }

        if (filled($recovery)) {
            if (! $this->twoFactor->consumeRecoveryCode($user, (string) $recovery)) {
                $this->audit->log('auth.2fa_failed', $user, actor: $user, context: [
                    'purpose' => 'two_factor_disable',
                    'reason' => 'recovery_code',
                ]);

                throw ValidationException::withMessages([
                    'recovery_code' => [__('auth.recovery_code_wrong')],
                ]);
            }

            $this->audit->log('auth.recovery_code_used', $user, actor: $user, context: [
                'remaining_codes' => $this->twoFactor->remainingRecoveryCodes($user),
                'purpose' => 'two_factor_disable',
            ]);

            return;
        }

        $secret = $user->two_factor_secret;

        if (! is_string($secret) || ! $this->twoFactor->verify($secret, (string) $code)) {
            $this->audit->log('auth.2fa_failed', $user, actor: $user, context: [
                'purpose' => 'two_factor_disable',
                'reason' => 'totp',
            ]);

            throw ValidationException::withMessages([
                'code' => [__('auth.code_wrong')],
            ]);
        }
    }

    /** An inline SVG, so the client needs no QR library and the secret never leaves our origin. */
    private function qrSvg(string $uri): string
    {
        $writer = new Writer(new ImageRenderer(new RendererStyle(240, 1), new SvgImageBackEnd));

        return $writer->writeString($uri);
    }
}
