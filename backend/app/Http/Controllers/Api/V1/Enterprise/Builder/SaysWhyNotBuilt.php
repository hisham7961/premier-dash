<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Enterprise\Builder;

use App\Domain\Connect\Build\NotBuilt;
use App\Domain\Connect\Build\Steps;
use App\Http\Support\Refusal;
use Closure;
use Illuminate\Http\JsonResponse;

trait SaysWhyNotBuilt
{
    /** @param  Closure(): JsonResponse  $does */
    private function unlessNotBuilt(Closure $does): JsonResponse
    {
        try {
            return $does();
        } catch (NotBuilt $not) {
            $status = $not->problems === ['changed_meanwhile'] ? 409 : 422;
            // A fault of the contract goes with its place and its step, in the sentence the contract has for it.
            $faults = array_values(array_filter($not->problems, static fn (string $one): bool => str_starts_with($one, 'fault:')));
            $answer = Refusal::because(array_values(array_diff($not->problems, $faults)), $not->catalogue, $status);

            if ($faults === []) {
                return $answer;
            }

            $told = $answer->getData(true);

            foreach ($faults as $one) {
                [, $at, $why] = explode(':', $one, 3) + [2 => 'other'];
                $key = trans()->has("enterprise_wire.fault.{$why}", 'en', false) ? "enterprise_wire.fault.{$why}" : 'enterprise_builder.fault_other';
                $told['problems'][] = $one;
                $told['details'][] = ['code' => $one, 'at' => $at, 'step' => Steps::of($at), 'en' => "{$at}: ".__($key, locale: 'en'), 'ar' => "{$at}: ".__($key, locale: 'ar')];
            }

            return response()->json($told, $status);
        }
    }
}
