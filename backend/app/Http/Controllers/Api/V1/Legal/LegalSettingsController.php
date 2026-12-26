<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Legal\LegalSettings;
use App\Http\Controllers\Api\V1\Legal\Concerns\SaysWhyRefused;
use App\Http\Controllers\Controller;
use App\Http\Support\WordsOfTheWorkforce;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** How the centre is run, read and changed by whoever may, with a recent sign-in to change it. */
final class LegalSettingsController extends Controller
{
    use SaysWhyRefused;

    public function __construct(private readonly LegalSettings $settings, private readonly WordsOfTheWorkforce $workforce) {}

    public function show(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->shownTo($request->user())]);
    }

    public function update(Request $request): JsonResponse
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

        $unnamed = array_diff(ApprovalOperation::keys(), $this->workforce->in(ApprovalOperation::keys(), $request->user()));
        $problems = $this->settings->change($request->user(), $wanted, array_values($unnamed));

        return $problems === []
            ? response()->json(['data' => $this->shownTo($request->user())])
            : $this->refused($problems);
    }

    /** @return array<string, mixed> */
    private function shownTo(User $reader): array
    {
        $shown = $this->settings->shownTo($reader);
        $named = $this->workforce->in(array_column($shown['decisions'], 'code'), $reader);

        return ['decisions' => array_values(array_filter($shown['decisions'], static fn (array $one): bool => in_array($one['code'], $named, true)))] + $shown;
    }
}
