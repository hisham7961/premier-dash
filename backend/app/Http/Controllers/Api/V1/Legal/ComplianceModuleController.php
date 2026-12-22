<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Modules\Adapters\ExternalSource;
use App\Domain\Legal\Modules\Adapters\ExternalSourceRegistry;
use App\Domain\Legal\Modules\ComplianceModule;
use App\Domain\Legal\Modules\ComplianceModuleRegistry;
use App\Domain\Legal\Modules\ModuleApplicability;
use App\Http\Controllers\Controller;
use App\Models\LegalEntity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * §24's module directory: which compliance modules exist, and the honest state of each.
 *
 * This route exists to stop a client inventing the list. §24 forbids a navigation entry that opens
 * onto nothing, and the only way a screen can honour that is by being told, per module, whether
 * there is a record store behind it, whether anything outside this platform has to be connected
 * first, and whether the module even applies to the entity in front of the reader. A client that
 * hard-coded nineteen tiles would show nineteen working modules the day one of them was still a
 * migration away.
 *
 * ## Three different absences, kept apart
 *
 * - `record_model` is null — the platform has nowhere to put the records. The module says why.
 * - `external_source` names a source whose adapter is unconfigured — the records could be stored,
 *   but the answer has to come from a register, a list or a payroll system nobody has connected.
 * - `applicability` is `unknown` — nobody has researched whether the module applies here, which is
 *   not the same as having researched it and found that it does not.
 *
 * Collapsing any two of those into "unavailable" would tell a reader that a gap they could close
 * this afternoon is the same as one that needs a government portal.
 *
 * ## Permissions
 *
 * `legal.view` reaches the directory, because the directory is a catalogue rather than anybody's
 * data. Each entry carries the permission its own module costs, and `permitted` says whether this
 * reader holds it — so a client can grey a tile instead of opening it and being refused. The
 * entries themselves carry no figures, so naming a module a reader may not open discloses nothing
 * beyond the fact that this platform has such a module at all.
 */
class ComplianceModuleController extends Controller
{
    public function __construct(private readonly ModuleApplicability $applicability) {}

    /**
     * The nineteen modules, each with its state, and — where an entity is named — its applicability.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        $entity = null;
        $entityId = $request->integer('legal_entity_id');

        if ($entityId > 0) {
            // Through the scoped query, so an entity outside this reader's scope is simply not
            // found rather than refused: a 403 would confirm that the entity exists.
            $entity = LegalEntity::query()->whereKey($entityId)->firstOrFail();
        }

        $applicability = $entity === null ? [] : $this->applicability->forEntity($entity);
        $sources = ExternalSourceRegistry::all();

        $modules = [];

        foreach (ComplianceModuleRegistry::all() as $key => $module) {
            $modules[] = $this->entry($module, $applicability[$key] ?? null, $sources, $user);
        }

        return response()->json([
            'data' => [
                'legal_entity_id' => $entity === null ? null : (int) $entity->id,
                'modules' => $modules,
                'decided_share' => $entity === null
                    ? null
                    : $this->applicability->decidedShare($applicability),
            ],
            'meta' => [
                'module_count' => count($modules),
                'modules_with_a_record_store' => count(ComplianceModuleRegistry::withARecordStore()),
                'external_sources_configured' => ExternalSourceRegistry::anyConfigured(),
                // Said once, in the envelope, rather than repeated on nineteen tiles.
                'absence_note' => __('legal.modules_absence_is_not_compliance'),
                'applicability_note' => __('legal.modules_unknown_is_not_not_applicable'),
            ],
        ]);
    }

    /**
     * One module's entry: what it is, whether anything is behind it, and whether it applies.
     *
     * @param  array<string, ExternalSource>  $sources
     * @param  array<string, mixed>|null  $applicability
     * @return array<string, mixed>
     */
    private function entry(
        ComplianceModule $module,
        ?array $applicability,
        array $sources,
        mixed $user,
    ): array {
        $entry = $module->toArray();

        $entry['permitted'] = $user?->hasPermission($module->permission) === true;
        $entry['applicability'] = $applicability;

        if ($module->externalSource !== null) {
            $adapter = $sources[$module->externalSource] ?? null;
            $outcome = $adapter?->query([]);

            $entry['external_source_state'] = [
                'key' => $module->externalSource,
                'configured' => $adapter?->isConfigured() ?? false,
                // The adapter's own sentence, not a second wording of it. The request is not
                // echoed back: §32 keeps the names of screened parties out of ordinary responses,
                // and this call passes none anyway.
                'detail' => $outcome?->detail,
                'detail_ar' => $outcome?->detailAr,
            ];
        }

        unset($entry['permission']);
        $entry['required_permission'] = $module->permission;

        return $entry;
    }
}
