<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Legal\LegalSettings;
use App\Http\Controllers\Api\V1\Legal\Concerns\SaysWhyRefused;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** How the centre is run, read and changed by whoever may, with a recent sign-in to change it. */
final class LegalSettingsController extends Controller
{
    use SaysWhyRefused;

    public function show(Request $request, LegalSettings $settings): JsonResponse
    {
        return response()->json(['data' => $settings->shownTo($request->user())]);
    }

    public function update(Request $request, LegalSettings $settings): JsonResponse
    {
        $wanted = $request->validate([
            'two_people_for' => ['sometimes', 'array', 'max:100'],
            'two_people_for.*' => ['string', 'max:64'],
            'cadences' => ['sometimes', 'array', 'max:50'],
            'cadences.*' => ['string', 'max:16'],
            'paid_research' => ['sometimes', 'boolean'],
        ]);

        if (isset($wanted['paid_research'])) {
            $wanted['paid_research'] = $request->boolean('paid_research');
        }

        $problems = $settings->change($request->user(), $wanted);

        return $problems === []
            ? response()->json(['data' => $settings->shownTo($request->user())])
            : $this->refused($problems);
    }
}
