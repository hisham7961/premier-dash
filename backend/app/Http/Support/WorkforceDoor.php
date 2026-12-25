<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Workforce\Offices\OfficesInReach;
use Illuminate\Http\JsonResponse;

/** How a closed office is told, wherever it is found to be closed. */
final readonly class WorkforceDoor
{
    /** @param  string  $why  of {@see OfficesInReach}; its sentence is in `workforce_base.closed` */
    public static function closed(string $why): JsonResponse
    {
        return response()->json([
            'error' => $why === OfficesInReach::OFF ? 'workforce_is_off' : $why,
            'message' => (string) __('workforce_base.closed.'.$why, [], 'en'),
            'message_ar' => (string) __('workforce_base.closed.'.$why, [], 'ar'),
        ], $why === OfficesInReach::NOT_THERE ? 404 : 403);
    }
}
