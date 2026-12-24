<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\EntityClock;
use App\Domain\Access\MissingPermission;
use App\Domain\Access\Permissions;
use App\Domain\Legal\LegalEntityDirectory;
use App\Domain\Legal\Profile\Completeness;
use App\Domain\Legal\Profile\EntityOnADay;
use App\Domain\Legal\Profile\Gap;
use App\Domain\Legal\Profile\MinimumEvidence;
use App\Domain\Legal\Profile\Onboarding;
use App\Domain\Legal\Profile\RegistrationChanges;
use App\Http\Support\EntityTwin;
use App\Http\Support\Words;
use App\Models\Company;
use App\Models\LegalEntity;
use App\Models\LegalOnboarding;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Entering a company: where to begin, where somebody stopped, and what each part still lacks.
 *
 * What is typed into a part is saved by the part's own route, the one any later change goes
 * through. Nothing is held here to be written at the end.
 */
final class EntityOnboardingController extends EntityRecordController
{
    protected const CATALOGUE = 'legal_onboarding';

    public function __construct(
        AuditLogger $audit,
        private readonly Onboarding $onboarding,
        private readonly LegalEntityDirectory $directory,
    ) {
        parent::__construct($audit);
    }

    /** The ways in, what was begun and not finished, and the companies on Odoo that have no record. */
    public function index(): JsonResponse
    {
        $begun = LegalOnboarding::query()->unfinished()->with(['legalEntity', 'startedBy'])->orderByDesc('updated_at')->get()
            ->filter(static fn (LegalOnboarding $row): bool => $row->legalEntity !== null);

        return response()->json([
            'data' => [
                'unfinished' => $begun->map(fn (LegalOnboarding $row): array => $this->begun($row))->values()->all(),
                'companies' => $this->directory->unclaimedCompanies()
                    ->map(static fn (Company $company): array => [
                        'id' => (int) $company->id, 'name' => $company->name,
                        'legal_name' => $company->legal_name, 'country_code' => $company->country_code, 'currency' => $company->currency_code,
                    ])->all(),
            ],
            'meta' => ['ways' => array_map(static fn (string $way): array => [
                'key' => $way, ...Words::name('legal_onboarding.ways.'.$way), ...Words::text('legal_onboarding.what.'.$way),
            ], LegalOnboarding::WAYS)],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $company = $request->input('company_id');
        $given = $request->except(['way_in', 'company_id', 'kind', 'status']);
        $by = $this->actor($request);
        $keeps = Permissions::TAX_MANAGE_REGISTRATIONS;

        // The number a tax authority gave it is written by whoever manages tax registrations, here as well.
        if (RegistrationChanges::movesTheNumber(null, $given)
            && ! (is_numeric($company) ? CompanyAuthority::holds($by, $keeps, (int) $company) : $by->hasPermission($keeps))) {
            throw MissingPermission::of($keeps, $by);
        }

        [$begun, $problems] = $this->onboarding->start(
            $request->string('way_in')->value(), $given, is_numeric($company) ? (int) $company : null, $by,
        );

        if ($begun === null) {
            return $this->refused($problems);
        }

        $entity = $this->reach((int) $begun->legal_entity_id);
        $this->audit->log('legal.entity.created', $entity, [], [
            'kind' => $entity?->kind, 'country_code' => $entity?->country_code, 'way_in' => $begun->way_in,
            'company_id' => is_numeric($company) ? (int) $company : null,
        ], $this->actor($request));

        return $this->answer($request, $begun, 201);
    }

    public function show(Request $request, int $entity): JsonResponse
    {
        $begun = $this->onboarding->of($entity);

        return $begun === null ? $this->notFound() : $this->answer($request, $begun);
    }

    public function say(Request $request, int $entity): JsonResponse
    {
        [$begun, $problems] = $this->onboarding->say(
            $entity, $request->string('step')->value(), $request->string('state')->value(), $request->input('note'), $this->actor($request),
        );

        if ($begun === null) {
            return $this->refused($problems);
        }

        // Which part and how it stands. What was written beside it can name a partner, and stays there.
        $this->audit->log('legal.entity.entry_marked', $begun, [], [
            'legal_entity_id' => $entity,
            'step' => $request->string('step')->value(),
            'state' => $request->string('state')->value(),
        ], $this->actor($request));

        return $this->answer($request, $begun);
    }

    public function finish(Request $request, int $entity): JsonResponse
    {
        [$begun, $problems] = $this->onboarding->finish($entity, $this->actor($request));

        if ($begun === null) {
            return $this->refused($problems);
        }

        $this->audit->log('legal.entity.entered', $begun, [], ['legal_entity_id' => $entity], $this->actor($request));

        return $this->answer($request, $begun);
    }

    private function answer(Request $request, LegalOnboarding $begun, int $status = 200): JsonResponse
    {
        /** @var LegalEntity $entity */
        $entity = $this->reach((int) $begun->legal_entity_id);
        $mayReadParties = $this->records($request)->mayReadParties();
        $gaps = Completeness::of(EntityOnADay::read($entity, (new EntityClock)->today($entity)->toDateString()), $mayReadParties);
        $said = $begun->steps ?? [];
        $steps = array_map(static function (string $step) use ($gaps, $said, $mayReadParties): array {
            // "Waiting for the other partner's papers" says who the other partner is.
            $withheld = isset($said[$step]['note']) && ! $mayReadParties && MinimumEvidence::namesParties($step);
            $here = array_values(array_filter($gaps, static fn (Gap $gap): bool => $gap->section === $step));
            $short = array_values(array_filter($here, static fn (Gap $gap): bool => $gap->state !== Gap::HEALTHY));

            return [
                'key' => $step,
                ...Words::name('legal_entities.sections.'.$step),
                'state' => $said[$step]['state'] ?? Onboarding::OPEN,
                'note' => $withheld ? null : ($said[$step]['note'] ?? null),
                'note_masked' => $withheld,
                'at' => $said[$step]['at'] ?? null,
                'record' => Completeness::counted($here),
                // By name, so that a part somebody called finished still says what it lacks.
                'lacks' => EntityTwin::findings($short),
            ];
        }, MinimumEvidence::SECTIONS);

        return response()->json(['data' => [...$this->begun($begun->load(['legalEntity', 'startedBy'])), 'steps' => $steps]], $status);
    }

    /** @return array<string, mixed> */
    private function begun(LegalOnboarding $row): array
    {
        /** @var LegalEntity $entity */
        $entity = $row->legalEntity;
        $next = Onboarding::next($row);

        return [
            'entity' => ['id' => (int) $entity->id, 'name' => $entity->name, 'name_ar' => $entity->name_ar, 'kind' => $entity->kind, 'status' => $entity->status, 'country_code' => $entity->country_code],
            'way_in' => ['key' => $row->way_in, ...Words::name('legal_onboarding.ways.'.$row->way_in)],
            'gone_through' => count($row->steps ?? []),
            'parts' => count(MinimumEvidence::SECTIONS),
            'next' => $next === null ? null : ['key' => $next, ...Words::name('legal_entities.sections.'.$next)],
            'started_by' => $row->startedBy?->name,
            'started_at' => $row->created_at?->toIso8601String(),
            'last_at' => $row->updated_at?->toIso8601String(),
            'finished_at' => $row->finished_at?->toIso8601String(),
        ];
    }
}
