<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Enterprise\Life;

use App\Domain\Access\AuditLogger;
use App\Domain\Connect\Life\BeforeItGoesOn;
use App\Domain\Connect\Life\Diagnosis;
use App\Domain\Connect\Life\DiagnosisFile;
use App\Http\Controllers\Api\V1\Enterprise\Wire\SaysWhyNot;
use App\Http\Controllers\Controller;
use App\Models\ConnectAccount;
use App\Models\ConnectStop;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** What somebody who helps needs to know, shown before it is taken, and what to look at before a stopped reading goes on. */
final class DiagnosisController extends Controller
{
    use SaysWhyNot;

    public function __construct(private readonly Diagnosis $diagnosis) {}

    public function show(int $entity, ConnectAccount $account): JsonResponse
    {
        return $this->unlessRefused(fn (): JsonResponse => response()->json(['data' => $this->diagnosis->of($account)]));
    }

    public function file(Request $request, AuditLogger $audit, int $entity, ConnectAccount $account): JsonResponse
    {
        $request->validate(['format' => ['required', 'string', 'in:'.DiagnosisFile::FORMAT]]);

        return $this->unlessRefused(function () use ($request, $audit, $account): JsonResponse {
            $told = $this->diagnosis->of($account);
            $audit->log('enterprise.account.diagnosed', $account, actor: $request->user());

            return response()->json($told, options: JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)
                ->withHeaders(['Content-Disposition' => "attachment; filename=\"connector-{$account->provider}-{$account->id}.json\"", 'Cache-Control' => 'no-store']);
        });
    }

    public function beforeItGoesOn(BeforeItGoesOn $before, int $entity, ConnectStop $stop): JsonResponse
    {
        $said = static fn (string $key, int $count, string $language): string => trans_choice("enterprise_wire.life.before.{$key}", $count, ['count' => $count], $language);

        return response()->json(['data' => array_map(static fn (array $one): array => $one + ['label' => $said($one['key'], $one['count'], 'en'), 'label_ar' => $said($one['key'], $one['count'], 'ar')], $before->of($stop))]);
    }
}
