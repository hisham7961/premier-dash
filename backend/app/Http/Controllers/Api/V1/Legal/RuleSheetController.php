<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\AdviserAssignments;
use App\Domain\Legal\Packs\RuleSheet;
use App\Http\Controllers\Controller;
use App\Http\Support\Refusal;
use App\Models\LegalRuleVersion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * One version of a rule whole, by its own number: what it asks and of which record, what it gives,
 * the texts it rests on, its cases, what it changes and how far it has come.
 *
 * Found by its own number because that is what a trace, a duty, an approval and a task carry. The
 * place and the pack come with it, so nobody reads it without knowing whose law it is.
 */
final class RuleSheetController extends Controller
{
    public function show(Request $request, int $version, RuleSheet $sheet, AdviserAssignments $given): JsonResponse
    {
        $row = LegalRuleVersion::query()->whereKey($version)->first();
        $reader = $request->user();

        // An adviser reads the version they were asked to look at, or all of the law where they were given it.
        if ($reader?->isFromOutside() === true && ! $given->opens($reader, 'rule_version', $version) && ! $given->opensRegister($reader, 'law')) {
            $row = null;
        }

        return $row === null
            ? Refusal::notFound('legal_rules')
            : response()->json(['data' => $sheet->of($row)]);
    }
}
