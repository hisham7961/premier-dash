<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Legal\Packs\FormsOfCompany;
use App\Http\Controllers\Controller;
use App\Models\Jurisdiction;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The forms a company may take in a place on a day, with what the approved rules ask of each. */
final class FormsOfCompanyController extends Controller
{
    public function __invoke(Request $request, FormsOfCompany $forms, int $jurisdiction): JsonResponse
    {
        $place = Jurisdiction::query()->whereKey($jurisdiction)->first(['id', 'name', 'name_ar']);

        if ($place === null) {
            return response()->json(['message' => __('legal.jurisdiction_not_found')], 404);
        }

        $on = $request->validate(['on' => ['sometimes', 'nullable', 'date_format:Y-m-d']])['on'] ?? BusinessTime::today()->toDateString();

        return response()->json(['data' => [
            'place' => $place->only(['id', 'name', 'name_ar']),
            'on' => $on,
            ...$forms->in((int) $place->id, $on),
        ]]);
    }
}
