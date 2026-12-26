<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Enterprise\Runs;

use App\Domain\Connect\Runs\InWords;
use App\Domain\Connect\Runs\RunRefused;
use App\Models\ConnectAccount;
use App\Models\User;
use Closure;
use Illuminate\Http\JsonResponse;

/** What a desk of readings refuses, in words a person can act on. */
trait SaysWhyNotRead
{
    /** @param  Closure(): JsonResponse  $does */
    private function unlessRefused(Closure $does): JsonResponse
    {
        try {
            return $does();
        } catch (RunRefused $not) {
            $why = isset($not->with['why']) ? InWords::why((string) $not->with['why']) : null;
            $said = static fn (string $language): string => (string) __("enterprise_runs.problems.{$not->problem}", ($why === null ? [] : ['why' => $why[$language]]) + $not->with, $language);

            return response()->json([
                'message' => __('enterprise_runs.not_saved', [], 'en'), 'message_ar' => __('enterprise_runs.not_saved', [], 'ar'),
                'problems' => [$not->problem], 'details' => [['code' => $not->problem, 'en' => $said('en'), 'ar' => $said('ar')]],
            ], 422);
        }
    }

    /** @return ?array{id: int, name: string, provider: string} an account of a company out of sight is not told */
    private static function account(?ConnectAccount $account): ?array
    {
        return $account === null ? null : ['id' => (int) $account->id, 'name' => $account->name, 'provider' => $account->provider];
    }

    /** @return ?array{id: int, name: string} */
    private static function person(?User $person): ?array
    {
        return $person === null ? null : ['id' => (int) $person->id, 'name' => $person->name];
    }
}
