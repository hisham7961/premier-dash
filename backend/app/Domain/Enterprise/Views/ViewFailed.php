<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Views;

use Illuminate\Http\JsonResponse;
use RuntimeException;
use Throwable;

/** One page could not be worked out. The others of its area are not harmed, and what went wrong is not told to its reader. */
final class ViewFailed extends RuntimeException
{
    public function __construct(public readonly string $view, Throwable $because)
    {
        parent::__construct("The view '{$view}' failed: ".$because::class.' at '.basename($because->getFile()).':'.$because->getLine().'.', previous: null);
    }

    public function render(): JsonResponse
    {
        return response()->json(['error' => 'view_failed', 'message' => (string) __('enterprise_ground.view_failed', [], 'en'), 'message_ar' => (string) __('enterprise_ground.view_failed', [], 'ar')], 500);
    }
}
