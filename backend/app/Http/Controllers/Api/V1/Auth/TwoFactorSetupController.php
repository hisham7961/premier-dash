<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Auth;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\TwoFactor;
use App\Http\Controllers\Controller;
use App\Models\User;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Managing two-factor authentication on your own account.
 *
 * Enrolment is two steps: begin (returns the secret and a QR code) then confirm (proves a
 * code works and issues recovery codes). The secret alone does not enable 2FA, so losing
 * the authenticator mid-enrolment cannot lock an account.
 *
 * Disabling and re-enrolment both require the current password, so a borrowed signed-in
 * session cannot remove the second factor.
 */
class TwoFactorSetupController extends Controller
{
    public function __construct(
        private readonly TwoFactor $twoFactor,
        private readonly AuditLogger $audit,
    ) {}

    public function begin(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $this->assertPassword($request, $user);

        if ($user->hasTwoFactorEnabled()) {
            return response()->json([
                'message' => 'Two-factor authentication is already enabled. Disable it first to enrol a new device.',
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
                'code' => ['That code is not correct. Check your authenticator and try again.'],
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
            return response()->json(['message' => 'Two-factor authentication is not enabled.'], 409);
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

        $this->twoFactor->disable($user);
        $this->audit->log('auth.2fa_disabled', $user, actor: $user);

        return response()->json(['message' => 'Two-factor authentication is off.']);
    }

    private function assertPassword(Request $request, User $user): void
    {
        $data = $request->validate([
            'current_password' => ['required', 'string'],
        ]);

        if (! Hash::check($data['current_password'], $user->password)) {
            throw ValidationException::withMessages([
                'current_password' => ['That password is not correct.'],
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
