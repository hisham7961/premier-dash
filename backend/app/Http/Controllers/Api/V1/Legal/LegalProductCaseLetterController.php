<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Legal\Products\ProductCaseLetters;
use App\Http\Controllers\Controller;
use App\Http\Support\LegalCorrespondenceView;
use App\Models\ProductAdverseEvent;
use App\Models\ProductRecall;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * A draft for the authority about a report of harm or a recall.
 *
 * The answer is a letter like every other one. It is written, approved and recorded as handed in where
 * letters are, and nothing here or there sends it.
 */
final class LegalProductCaseLetterController extends Controller
{
    public function __construct(private readonly ProductCaseLetters $letters, private readonly LegalCorrespondenceView $view) {}

    public function aboutAReport(Request $request, ProductAdverseEvent $event): JsonResponse
    {
        return $this->open($request, $event);
    }

    public function aboutARecall(Request $request, ProductRecall $recall): JsonResponse
    {
        return $this->open($request, $recall);
    }

    private function open(Request $request, ProductAdverseEvent|ProductRecall $case): JsonResponse
    {
        $data = $request->validate(['duty_id' => ['sometimes', 'nullable', 'integer']]);

        return $this->view->answer(
            $this->letters->prepare($case, isset($data['duty_id']) ? (int) $data['duty_id'] : null, $request->user()),
            $request->user(),
            201,
        );
    }
}
