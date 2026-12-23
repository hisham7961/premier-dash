<?php

declare(strict_types=1);

namespace App\Http\Support;

use Illuminate\Http\JsonResponse;

/**
 * Whose request it is, where a decision was refused because whoever asked for something is not the one
 * who allows it.
 *
 * The name is the one the request carries everywhere else, so that somebody told that another person has
 * to decide can see other than whom, and show it to them.
 */
final class WhoAsked
{
    public static function beside(JsonResponse $refusal, ?string $name): JsonResponse
    {
        $said = (array) $refusal->getData(true);

        return in_array('needs_a_second_person', (array) ($said['problems'] ?? []), true)
            ? $refusal->setData([...$said, 'requested_by' => $name])
            : $refusal;
    }
}
