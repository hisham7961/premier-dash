<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Legal\LegalRegistrationKind;
use App\Domain\Legal\Modules\Adapters\ExternalSource;
use App\Domain\Legal\Modules\Adapters\ExternalSourceRegistry;
use App\Domain\Legal\Modules\ComplianceModule;
use App\Domain\Legal\Modules\ComplianceModuleRegistry;
use App\Domain\Legal\Modules\Due\DueItem;
use App\Domain\Legal\Modules\Due\DueItems;
use App\Domain\Legal\Modules\ModuleApplicability;
use App\Domain\Legal\Modules\ModuleStanding;
use App\Domain\Legal\Modules\OnFile\EntityFile;
use App\Domain\Legal\Modules\Records\Places;
use App\Domain\Legal\Modules\Records\RecordKind;
use App\Domain\Legal\Modules\Requirements\ModuleCoverage;
use App\Domain\Legal\Modules\Requirements\PrivacyRegime;
use App\Domain\Legal\Modules\Requirements\RequiredVersusHeld;
use App\Domain\Legal\Modules\Requirements\RequirementSummary;
use App\Domain\Legal\Modules\Requirements\RequirementVocabulary;
use App\Domain\Legal\Tax\RegistrationDisclosure;
use App\Http\Controllers\Api\V1\Legal\Concerns\AnswersForCompliance;
use App\Http\Controllers\Controller;
use App\Models\ComplianceRecord;
use App\Models\ComplianceRequirement;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\User;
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
    use AnswersForCompliance;

    public function __construct(
        private readonly ModuleApplicability $applicability,
        private readonly ModuleCoverage $coverage,
        private readonly RequiredVersusHeld $needed,
        private readonly DueItems $due,
        private readonly EntityFile $file,
    ) {}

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

        // The nineteen unless a page names the workspace it is drawing.
        $workspace = (string) $request->string('workspace');
        $shown = in_array($workspace, ComplianceModule::WORKSPACES, true)
            ? ComplianceModuleRegistry::in($workspace)
            : ComplianceModuleRegistry::all();

        $applicability = $entity === null ? [] : $this->applicability->forEntity($entity, null, $shown);
        $sources = ExternalSourceRegistry::all();

        // Not even how many: a count of a module this reader may not open is something about it.
        $standing = $entity === null || ! $user instanceof User
            ? []
            : ModuleStanding::of($entity, array_values(array_intersect(array_keys($shown), $this->readableModules($user))));

        $modules = [];

        foreach ($shown as $key => $module) {
            $modules[] = [
                ...$this->entry($module, self::asTold($applicability[$key] ?? null, $entity, $user), $sources, $user),
                'standing' => $standing[$key] ?? null,
            ];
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
                'modules_with_a_record_store' => count(array_filter(
                    $shown,
                    static fn (ComplianceModule $module): bool => $module->hasRecordStore(),
                )),
                'external_sources_configured' => ExternalSourceRegistry::anyConfigured(),
                // Said once, in the envelope, rather than repeated on nineteen tiles.
                'absence_note' => __('legal.modules_absence_is_not_compliance'),
                'applicability_note' => __('legal.modules_unknown_is_not_not_applicable'),
            ],
        ]);
    }

    /**
     * One module for one entity: where it applies and why, what is required, and the registers it keeps.
     */
    public function show(Request $request, LegalEntity $entity, string $module): JsonResponse
    {
        $declared = $this->moduleOr404($module);
        $reader = $this->reader($request);

        if (! $this->mayRead($declared, $reader)) {
            abort(403);
        }

        $applicability = $this->applicability->forEntity($entity, null, [$declared->key => $declared])[$declared->key];
        $requirements = ComplianceRequirement::query()
            ->where('legal_entity_id', $entity->id)
            ->where('module_key', $declared->key)
            ->current()
            ->get(['id', 'source_class', 'status']);

        return response()->json([
            'data' => [
                ...$this->entry($declared, self::asTold($applicability, $entity, $reader), ExternalSourceRegistry::all(), $reader),
                'legal_entity_id' => (int) $entity->id,
                'applicability_lines' => $this->applicability->lines($entity, $declared),
                'coverage' => $this->coverage->of($entity, $declared),
                'requirements' => [
                    'total' => $requirements->count(),
                    'by_status' => RequirementSummary::counts($requirements),
                    'by_source' => RequirementSummary::bySource($requirements),
                ],
                'registers' => $this->registers($entity, $declared),
                'required_and_held' => RequiredVersusHeld::answeringKind($declared) === null
                    ? null
                    : $this->needed->of($entity, $declared),
                'on_file' => $this->onFile($entity, $declared, $reader),
            ],
            'meta' => [
                'absence_note' => __('legal.modules_absence_is_not_compliance'),
                'held_states' => self::choices(RequiredVersusHeld::stateLabels()),
                'requirement_statuses' => self::choices(RequirementVocabulary::statusLabels()),
            ],
        ]);
    }

    /**
     * What the entity's own file holds that this module needs, each part only where it asks for it.
     *
     * @return array<string, mixed>
     */
    private function onFile(LegalEntity $entity, ComplianceModule $module, User $reader): array
    {
        $shows = static fn (string $panel): bool => in_array($panel, $module->panels, true);

        return array_filter([
            'regime' => $shows(ComplianceModuleRegistry::PANEL_REGIME) ? PrivacyRegime::of($entity) : null,
            'registrations' => $shows(ComplianceModuleRegistry::PANEL_REGISTRATIONS) ? $this->file->registrations($entity, $module, $reader) : null,
            'parties' => $shows(ComplianceModuleRegistry::PANEL_PARTIES) ? $this->file->parties($entity, $reader) : null,
            'party_documents' => $shows(ComplianceModuleRegistry::PANEL_PARTIES) ? $this->file->partyDocuments($entity, $reader) : null,
            'cases' => $shows(ComplianceModuleRegistry::PANEL_CASES) ? $this->file->cases($entity) : null,
        ], static fn (?array $part): bool => $part !== null);
    }

    /** The countries and regions a register accepts. Geography: it says nothing about any law. */
    public function places(): JsonResponse
    {
        return response()->json(['data' => Places::options()]);
    }

    /** Every date of the registers, controls, cases and workflows of one entity, soonest first. */
    public function due(Request $request, LegalEntity $entity): JsonResponse
    {
        $data = $request->validate([
            'within_days' => ['sometimes', 'integer', 'min:0', 'max:1095'],
            'module' => ['sometimes', 'string', 'in:'.implode(',', array_keys(ComplianceModuleRegistry::every()))],
            'workspace' => ['sometimes', 'string', 'in:'.implode(',', ComplianceModule::WORKSPACES)],
            'jurisdiction_id' => ['sometimes', 'nullable', 'integer'],
            'activity_code' => ['sometimes', 'nullable', 'string', 'max:64'],
        ]);

        $within = (int) ($data['within_days'] ?? DueItems::DEFAULT_DAYS);
        $readable = $this->readableModules($this->reader($request));
        $wanted = match (true) {
            isset($data['module']) => [$data['module']],
            isset($data['workspace']) => array_keys(ComplianceModuleRegistry::in($data['workspace'])),
            default => array_keys(ComplianceModuleRegistry::every()),
        };

        ['items' => $items, 'not_confirmed' => $notConfirmed] = $this->due->of($entity, $within);
        $items = array_filter($items, static fn (DueItem $item): bool => in_array($item->module, $wanted, true));
        [$items, $noPlace] = self::fallingIn($items, isset($data['jurisdiction_id']) ? (int) $data['jurisdiction_id'] : null);
        [$items, $noActivity] = self::ofTheActivity($items, $data['activity_code'] ?? null);
        $mayRead = static fn (DueItem $item): bool => in_array($item->module, $readable, true);
        $shown = array_filter($items, $mayRead);

        return response()->json([
            'data' => array_values(array_map(static fn (DueItem $item): array => $item->toArray(), $shown)),
            'meta' => [
                'legal_entity_id' => (int) $entity->id,
                'within_days' => $within,
                'count' => count($shown),
                'overdue' => count(array_filter($shown, static fn (DueItem $item): bool => $item->isOverdue())),
                // Dates of a module this reader may not open: how many, and nothing about them.
                'withheld' => count($items) - count($shown),
                'not_confirmed' => $notConfirmed,
                // Left out by a country or an activity because they name none, and so not ruled out by it.
                'names_no_place' => count(array_filter($noPlace, $mayRead)),
                'names_no_activity' => count(array_filter($noActivity, $mayRead)),
            ],
        ]);
    }

    /**
     * @param  array<int, DueItem>  $items
     * @return array{0: array<int, DueItem>, 1: array<int, DueItem>} those of the place and of all within it, and those that name none
     */
    private static function fallingIn(array $items, ?int $place): array
    {
        if ($place === null) {
            return [$items, []];
        }

        $within = Jurisdiction::idsWithin($place);

        return [
            array_filter($items, static fn (DueItem $item): bool => in_array($item->jurisdictionId, $within, true)),
            array_filter($items, static fn (DueItem $item): bool => $item->jurisdictionId === null),
        ];
    }

    /**
     * An entry of a register has one activity and a requirement may have several. Nothing else that falls due names any.
     *
     * @param  array<int, DueItem>  $items
     * @return array{0: array<int, DueItem>, 1: array<int, DueItem>} those of the activity, and those that name none
     */
    private static function ofTheActivity(array $items, ?string $activity): array
    {
        if ($activity === null || $activity === '') {
            return [$items, []];
        }

        $about = static fn (string $subject): array => array_values(array_unique(array_map(
            static fn (DueItem $item): int => $item->subjectId, array_filter($items, static fn (DueItem $item): bool => $item->subject === $subject),
        )));
        $named = [
            DueItem::RECORD => ComplianceRecord::query()->whereKey($about(DueItem::RECORD))->whereNotNull('activity_code')->pluck('activity_code', 'id')
                ->map(static fn (string $code): array => [$code])->all(),
            DueItem::REQUIREMENT => ComplianceRequirement::query()->whereKey($about(DueItem::REQUIREMENT))->get(['id', 'activity_codes'])
                ->mapWithKeys(static fn (ComplianceRequirement $row): array => [(int) $row->id => $row->activity_codes ?? []])->all(),
        ];
        $of = static fn (DueItem $item): array => $named[$item->subject][$item->subjectId] ?? [];

        return [
            array_filter($items, static fn (DueItem $item): bool => in_array($activity, $of($item), true)),
            array_filter($items, static fn (DueItem $item): bool => $of($item) === []),
        ];
    }

    /** @return list<array<string, mixed>> Each register with how many entries it holds and how many ran out. */
    private function registers(LegalEntity $entity, ComplianceModule $module): array
    {
        $entries = ModuleStanding::entries($entity, [$module->key]);

        return array_values(array_map(static fn (RecordKind $kind): array => [
            ...$kind->toArray(),
            ...($entries[$kind->key][2] ?? ModuleStanding::NONE),
        ], $module->kinds()));
    }

    /**
     * Whether a module applies, for this reader. Where a registration with a tax authority settles it,
     * which one that is takes the permission to see it, and the answer itself does not.
     *
     * @param  array<string, mixed>|null  $applicability
     * @return array<string, mixed>|null
     */
    private static function asTold(?array $applicability, ?LegalEntity $entity, ?User $reader): ?array
    {
        $kinds = array_filter(
            preg_replace('/^(de)?registration:/', '', array_filter((array) ($applicability['evidence'] ?? []), static fn (mixed $one): bool => preg_match('/^(de)?registration:/', (string) $one) === 1)),
            LegalRegistrationKind::isTax(...),
        );
        $why = $kinds === [] || $entity === null ? null : RegistrationDisclosure::visibleTo($reader)->why((int) $entity->id);

        return $why === null ? $applicability : [
            ...$applicability,
            'basis' => __('legal_entities.a_tax_registration_says_so', [], 'en').' '.$why['en'],
            'basis_ar' => __('legal_entities.a_tax_registration_says_so', [], 'ar').' '.$why['ar'],
            'evidence' => [],
        ];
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
