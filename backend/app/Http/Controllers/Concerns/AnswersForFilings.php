<?php

declare(strict_types=1);

namespace App\Http\Controllers\Concerns;

use App\Domain\Legal\Filings\FilingWords;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * How every address of the filing register refuses: with a reason for each thing in the way, in
 * both languages.
 */
trait AnswersForFilings
{
    /**
     * 403 where it is not theirs to do. 409 where what they were looking at has changed: nothing is
     * wrong with the request, and the answer is to look again.
     *
     * @param  list<string>|list<array{code: string, message: string, message_ar: string}>  $problems
     */
    private static function refused(array $problems): JsonResponse
    {
        $said = is_string($problems[0] ?? null) ? FilingWords::say($problems) : $problems;
        $codes = array_column($said, 'code');

        [$error, $status] = match (true) {
            in_array('not_permitted', $codes, true) => ['forbidden', 403],
            array_intersect($codes, ['digest_mismatch', 'document_changed', 'state_moved', 'not_pending']) !== [] => ['conflict', 409],
            default => ['unprocessable', 422],
        };

        return response()->json([
            'error' => $error,
            'problems' => $codes,
            'details' => array_map(static fn (array $one): array => [
                'code' => $one['code'], 'en' => $one['message'], 'ar' => $one['message_ar'],
            ], $said),
        ], $status);
    }

    private static function reader(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
