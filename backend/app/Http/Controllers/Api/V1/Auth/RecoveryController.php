<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Auth;

use App\Domain\Access\PasswordPolicy;
use App\Domain\Access\Recovery\RecoveryUse;
use App\Http\Controllers\Controller;
use App\Http\Middleware\RecordRefusedRecoveries;
use App\Http\Support\AuthenticatorQr;
use App\Http\Support\RecoveryView;
use App\Http\Support\Refusal;
use App\Models\AccountRecovery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Letting a colleague back in: the side of the colleague, who has a link and no session.
 *
 * The link, the session it starts and the password are only ever read from the body, and nothing here
 * is kept by whatever stands in between. No answer signs anybody in. A link that ran out, was used or
 * was taken back and one that never was get the same answer.
 */
final class RecoveryController extends Controller
{
    public function __construct(private readonly RecoveryUse $recoveries) {}

    public function look(Request $request): JsonResponse
    {
        $recovery = $this->behind($request, 'token');

        return $recovery === null ? $this->cannotBeUsed() : $this->unkept(['data' => RecoveryView::forTheHolder($recovery)]);
    }

    /** The password, or a new one with the number they were told. It uses the link up and starts a new second factor. */
    public function begin(Request $request): JsonResponse
    {
        // Before the password is looked at: "too short" about a dead link says that it is not dead.
        $recovery = $this->behind($request, 'token');

        if ($recovery === null) {
            return $this->cannotBeUsed();
        }

        $asked = $request->validate($recovery->password_mode === AccountRecovery::SET ? [
            'spoken_number' => ['required', 'string', 'max:32'],
            'password' => ['required', 'confirmed', ...PasswordPolicy::for($recovery->user)->rules()],
        ] : [
            'password' => ['required', 'string', 'max:'.PasswordPolicy::CEILING],
        ]);

        ['recovery' => $begun, 'session' => $session, 'problems' => $problems] = $this->recoveries->begin(
            (string) $request->input('token'), $asked['password'], $asked['spoken_number'] ?? null,
        );

        return match (true) {
            $begun === null => $this->cannotBeUsed(),
            $problems !== [] => $this->unkept(Refusal::because($problems, RecoveryView::WORDS)),
            default => $this->unkept(['data' => ['session' => $session] + $this->enrolmentOf($begun)]),
        };
    }

    /** The same start again, for a page that was opened again half way. */
    public function enrolment(Request $request): JsonResponse
    {
        $recovery = $this->behind($request, 'session');

        return $recovery === null ? $this->cannotBeUsed() : $this->unkept(['data' => $this->enrolmentOf($recovery)]);
    }

    /** A code from the new authenticator. The recovery codes are in this answer and nowhere else. */
    public function finish(Request $request): JsonResponse
    {
        $recovery = $this->behind($request, 'session');

        if ($recovery === null) {
            return $this->cannotBeUsed();
        }

        $code = $request->validate(['code' => ['required', 'string', 'max:16']])['code'];
        ['recovery' => $finished, 'codes' => $codes, 'problems' => $problems] = $this->recoveries->finish((string) $request->input('session'), $code);

        return match (true) {
            $finished === null => $this->cannotBeUsed(),
            $problems !== [] => $this->unkept(Refusal::because($problems, RecoveryView::WORDS)),
            default => $this->unkept([
                'data' => ['recovery_codes' => $codes, 'signs_in_as' => $finished->user->signInIdentifier()],
                'meta' => self::both('finished'),
            ]),
        };
    }

    /**
     * "I did not ask for this." No session either: every one they had was ended.
     *
     * One answer to everything that does not match, whether or not the account exists and whether or not
     * anybody is recovering it.
     */
    public function contest(Request $request): JsonResponse
    {
        $asked = $request->validate([
            // Called as on the sign-in page, whose limit reads it by this name.
            'email' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'max:'.PasswordPolicy::CEILING],
            'code' => ['required_without:recovery_code', 'nullable', 'string', 'max:16'],
            'recovery_code' => ['required_without:code', 'nullable', 'string', 'max:32'],
        ]);

        ['holder' => $holder, 'proven' => $proven, 'stopped' => $stopped] = $this->recoveries->contest(
            $asked['email'], $asked['password'], $asked['code'] ?? null, $asked['recovery_code'] ?? null,
        );

        if (! $proven) {
            RecordRefusedRecoveries::itIsAbout($request, $holder);

            return $this->unkept(response()->json(['error' => 'cannot_be_proven'] + self::both('cannot_be_proven'), 422));
        }

        return $this->unkept([
            'data' => ['stopped' => $stopped !== null],
            'meta' => self::both($stopped === null ? 'nothing_to_stop' : 'stopped'),
        ]);
    }

    /** The recovery a link or a session belongs to while it can be used. */
    private function behind(Request $request, string $by): ?AccountRecovery
    {
        $word = $request->validate([$by => ['required', 'string', 'max:200']])[$by];
        $recovery = $by === 'token' ? $this->recoveries->look($word) : $this->recoveries->during($word);
        RecordRefusedRecoveries::itIsAbout($request, $recovery);

        return $recovery;
    }

    /** @return array<string, mixed> */
    private function enrolmentOf(AccountRecovery $recovery): array
    {
        $uri = $this->recoveries->enrolmentOf($recovery);

        return [
            'name' => $recovery->user->name,
            'secret' => $recovery->new_secret,
            'otpauth_uri' => $uri,
            'qr_svg' => AuthenticatorQr::of($uri),
            'expires_at' => $recovery->session_expires_at?->toIso8601String(),
        ];
    }

    private function cannotBeUsed(): JsonResponse
    {
        return $this->unkept(response()->json(['error' => 'recovery_cannot_be_used'] + self::both('link_cannot_be_used'), 404));
    }

    /** @return array{message: string, message_ar: string} */
    private static function both(string $said): array
    {
        return [
            'message' => (string) __(RecoveryView::WORDS.'.'.$said, locale: 'en'),
            'message_ar' => (string) __(RecoveryView::WORDS.'.'.$said, locale: 'ar'),
        ];
    }

    /**
     * Nothing in between keeps a copy, and no page after this one is told where it came from.
     *
     * @param  JsonResponse|array<string, mixed>  $answer
     */
    private function unkept(JsonResponse|array $answer): JsonResponse
    {
        return ($answer instanceof JsonResponse ? $answer : response()->json($answer))
            ->withHeaders(['Cache-Control' => 'no-store, private', 'Referrer-Policy' => 'no-referrer']);
    }
}
