<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Legal\LegalEntityDirectory;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Monitoring\ReEvaluation;
use App\Http\Controllers\Controller;
use App\Models\LegalEntity;
use App\Models\LegalEntityCompany;
use App\Models\LegalEntityEstablishment;
use App\Models\LegalEntityFact;
use App\Models\LegalEntityRegistration;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * V4 §5's legal entities: the identity half of the Legal & Compliance Center.
 *
 * Thin, as §2 asks. Every decision is in {@see LegalEntityDirectory} and every boundary is in
 * {@see LegalEntityContext}; this translates HTTP to those and back.
 *
 * ## What it never does
 *
 * It does not check the scope itself. The global scope has already narrowed every query by the time
 * a method here runs, and the directory re-checks on write. A controller that re-implemented the
 * check would be a second opinion about authorisation, and the pre-V4 review found six places where
 * a second opinion had drifted from the first.
 *
 * It does not distinguish "not yours" from "does not exist". Every refusal is a 404, and §29 is
 * explicit about why: "Prevent cross-company disclosure via ... error messages." A 403 on an entity
 * id tells the caller the id is real.
 *
 * ## Masking
 *
 * `legal.view_sensitive_parties` decides whether a shareholding, a beneficial owner, a bank account
 * or an advisor comes back with its values or with `•••`. Masked, not omitted: a shareholder list
 * that is absent reads as a company with no shareholders, which is a false fact about the company;
 * one that is masked reads as a company whose shareholders this reader may not see, which is true.
 * {@see LegalEntityFact::maskedValue()} keeps the keys and the count for exactly that reason.
 */
class LegalEntityController extends Controller
{
    public function __construct(
        private readonly LegalEntityContext $entities,
        private readonly CompanyContext $companies,
        private readonly LegalEntityDirectory $directory,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * The entities in scope.
     *
     * No pagination: a business has tens of legal entities, not thousands, and the Control Tower
     * needs the whole set to compute a group figure. If that stops being true the paging belongs
     * here, with the total.
     */
    public function index(Request $request): JsonResponse
    {
        $query = LegalEntity::query()
            ->with(['jurisdiction:id,code,level,name,name_ar,country_code'])
            ->withCount(['facts' => fn ($facts) => $facts->aboutTheEntity(), 'establishments', 'registrations']);

        if ($request->string('kind')->isNotEmpty()) {
            $query->where('kind', $request->string('kind')->value());
        }

        if ($request->string('country')->isNotEmpty()) {
            $query->where('country_code', strtoupper($request->string('country')->value()));
        }

        if ($request->string('search')->trim()->isNotEmpty()) {
            $term = '%'.$request->string('search')->trim()->value().'%';
            $query->where(fn ($inner) => $inner->where('name', 'ilike', $term)
                ->orWhere('name_ar', 'ilike', $term)
                ->orWhere('short_name', 'ilike', $term)
                ->orWhere('registration_number', 'ilike', $term));
        }

        $entities = $query->orderBy('name')->get();

        $links = LegalEntityCompany::query()
            ->with(['company:id,name,display_name_override,odoo_connection_id', 'connection:id,name'])
            ->whereIn('legal_entity_id', $entities->pluck('id'))
            ->get()
            ->groupBy('legal_entity_id');

        return response()->json([
            'data' => $entities->map(fn (LegalEntity $entity): array => $this->present(
                $entity,
                $links->get($entity->id)?->all() ?? [],
            ))->all(),
            'meta' => [
                // §4: a count the reader can trust is a count that says what it excludes. Planned
                // entities are reported separately and never inside a compliance denominator.
                'registered' => $entities->where('kind', LegalEntity::KIND_REGISTERED)->count(),
                'planned' => $entities->where('kind', LegalEntity::KIND_PLANNED)->count(),
                'scope' => [
                    'entity_ids' => $this->entities->ids(),
                    'is_combined' => $this->entities->isCombined(),
                    'connection_ids' => $this->entities->connectionIds(),
                ],
            ],
        ]);
    }

    public function show(Request $request, int $entity): JsonResponse
    {
        $row = LegalEntity::query()
            ->with(['jurisdiction:id,code,level,name,name_ar,country_code'])
            ->whereKey($entity)
            ->first();

        if ($row === null) {
            return response()->json(['message' => __('legal.entity_not_found')], 404);
        }

        $links = LegalEntityCompany::query()
            ->with(['company:id,name,display_name_override,odoo_connection_id', 'connection:id,name'])
            ->where('legal_entity_id', $row->id)
            ->orderByDesc('id')
            ->get()
            ->all();

        $facts = LegalEntityFact::query()
            ->where('legal_entity_id', $row->id)
            ->aboutTheEntity()
            ->current()
            ->orderBy('fact_key')
            ->orderByDesc('effective_from')
            ->get();

        return response()->json([
            'data' => $this->present($row, $links) + [
                'facts' => $facts->map(fn (LegalEntityFact $fact): array => $this->presentFact($fact, $request))->all(),
                'establishments' => $row->establishments()->orderBy('name')->get()
                    ->map($this->presentEstablishment(...))->all(),
                'registrations' => $row->registrations()->orderBy('kind')->get()
                    ->map($this->presentRegistration(...))->all(),
                'shareholding' => $this->presentShareholding($this->directory->shareholdingTotal($row->id), $request),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $attributes = $request->all();
        $problems = $this->directory->problemsWith($attributes);

        if ($problems !== []) {
            return response()->json(['message' => __('legal.entity_rejected'), 'problems' => $problems], 422);
        }

        /** @var User $actor */
        $actor = $request->user();

        $entity = $this->directory->create($attributes, $actor);

        $this->audit->log('legal.entity.created', $entity, [], [
            'kind' => $entity->kind,
            'country_code' => $entity->country_code,
        ], $actor);

        // The scope was resolved before this row existed, so a caller creating an entity and then
        // reading it back in the same request would be refused by their own scope. Re-resolving
        // here keeps the response consistent with what the next request will see.
        $this->entities->resolve($actor);

        return response()->json(['data' => $this->present($entity->fresh(), [])], 201);
    }

    public function update(Request $request, int $entity): JsonResponse
    {
        $existing = LegalEntity::query()->whereKey($entity)->first();

        if ($existing === null) {
            return response()->json(['message' => __('legal.entity_not_found')], 404);
        }

        $problems = $this->directory->problemsWith($request->all(), $existing);

        if ($problems !== []) {
            return response()->json(['message' => __('legal.entity_rejected'), 'problems' => $problems], 422);
        }

        /** @var User $actor */
        $actor = $request->user();

        $updated = $this->directory->update($entity, $request->all(), $actor);

        if ($updated === null) {
            return response()->json(['message' => __('legal.entity_not_found')], 404);
        }

        $this->audit->log('legal.entity.updated', $updated, [], [
            'changed' => array_values(array_intersect(
                array_keys($request->all()),
                ['kind', 'status', 'name', 'name_ar', 'short_name', 'country_code', 'jurisdiction_id',
                    'entity_form', 'registration_number', 'tax_identification_number', 'formation_date',
                    'dissolution_date', 'functional_currency', 'tax_residency_country', 'accent_color', 'notes'],
            )),
        ], $actor);

        return response()->json(['data' => $this->present($updated, [])]);
    }

    /** Claim that a company and this entity are the same legal person. */
    public function proposeLink(Request $request, int $entity): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        [$link, $problems] = $this->directory->propose(
            $entity,
            (int) $request->input('company_id'),
            $actor,
            $request->string('reason')->trim()->value() ?: null,
        );

        if ($link === null) {
            $notFound = array_intersect($problems, ['unknown:legal_entity', 'unknown:company']) !== [];

            return response()->json(
                ['message' => __('legal.link_rejected'), 'problems' => $problems],
                $notFound ? 404 : 409,
            );
        }

        $this->audit->log('legal.link.proposed', $link, [], [
            'legal_entity_id' => $entity,
            'company_id' => (int) $link->company_id,
        ], $actor);

        return response()->json(['data' => $link], 201);
    }

    /** Confirm a claim. The act that grants anything. */
    public function verifyLink(Request $request, int $entity, int $link): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        [$row, $problems] = $this->directory->verify($entity, $link, $actor);

        if ($row === null) {
            return response()->json(
                ['message' => __('legal.link_rejected'), 'problems' => $problems],
                in_array('unknown:link', $problems, true) || in_array('unknown:company', $problems, true) ? 404 : 409,
            );
        }

        $this->audit->log('legal.link.verified', $row, [], [
            'legal_entity_id' => (int) $row->legal_entity_id,
            'company_id' => (int) $row->company_id,
        ], $actor);

        return response()->json(['data' => $row]);
    }

    public function unlink(Request $request, int $entity, int $link): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        [$row, $problems] = $this->directory->unlink(
            $entity,
            $link,
            $actor,
            $request->string('reason')->trim()->value() ?: null,
        );

        if ($row === null) {
            return response()->json(
                ['message' => __('legal.link_rejected'), 'problems' => $problems],
                in_array('unknown:link', $problems, true) ? 404 : 409,
            );
        }

        $this->audit->log('legal.link.unlinked', $row, [], [
            'legal_entity_id' => (int) $row->legal_entity_id,
            'company_id' => (int) $row->company_id,
        ], $actor);

        return response()->json(['data' => $row]);
    }

    /** Record a dated fact. */
    public function recordFact(Request $request, int $entity, ReEvaluation $again): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        /** @var array<string, mixed> $value */
        $value = is_array($request->input('value')) ? $request->input('value') : [];

        [$fact, $problems] = $this->directory->recordFact(
            $entity,
            (string) $request->input('fact_key'),
            $value,
            (string) $request->input('provenance', LegalFactKey::ASSERTED),
            (string) $request->input('effective_from', now()->toDateString()),
            $actor,
            $request->filled('supersedes') ? (int) $request->input('supersedes') : null,
            $request->string('source_note')->trim()->value() ?: null,
        );

        if ($fact === null) {
            return response()->json(
                ['message' => __('legal.fact_rejected'), 'problems' => $problems],
                in_array('unknown:legal_entity', $problems, true) ? 404 : 422,
            );
        }

        // Deliberately without the value. §29 forbids keeping private raw content in the audit
        // log, and a shareholding is the most disclosive thing V4 holds.
        $this->audit->log('legal.fact.recorded', $fact, [], [
            'legal_entity_id' => $entity,
            'fact_key' => $fact->fact_key,
            'provenance' => $fact->provenance,
        ], $actor);

        $again->afterFact(LegalEntity::query()->findOrFail($entity), (int) $fact->id, $actor);

        return response()->json(['data' => $this->presentFact($fact, $request)], 201);
    }

    /** The fact keys a client may offer, with their shapes and which of them are masked. */
    public function factKeys(): JsonResponse
    {
        $keys = [];

        foreach (LegalFactKey::catalogue() as $key => [$sensitive, $required, $optional]) {
            $keys[] = [
                'key' => $key,
                'sensitive' => $sensitive,
                'required' => $required,
                'optional' => $optional,
            ];
        }

        return response()->json([
            'data' => $keys,
            'meta' => [
                'provenances' => LegalFactKey::PROVENANCES,
                'authoritative' => LegalFactKey::AUTHORITATIVE,
                'entity_kinds' => LegalEntity::KINDS,
                'entity_statuses' => LegalEntity::STATUSES,
            ],
        ]);
    }

    /**
     * @param  list<LegalEntityCompany>  $links
     * @return array<string, mixed>
     */
    private function present(LegalEntity $entity, array $links): array
    {
        return [
            'id' => (int) $entity->id,
            'kind' => $entity->kind,
            'status' => $entity->status,
            'name' => $entity->name,
            'name_ar' => $entity->name_ar,
            'short_name' => $entity->short_name,
            'display_name' => $entity->displayName(app()->getLocale()),
            'country_code' => $entity->country_code,
            'jurisdiction' => $entity->relationLoaded('jurisdiction') ? $entity->jurisdiction : null,
            'entity_form' => $entity->entity_form,
            'registration_number' => $entity->registration_number,
            'tax_identification_number' => $entity->tax_identification_number,
            'formation_date' => $entity->formation_date?->toDateString(),
            'dissolution_date' => $entity->dissolution_date?->toDateString(),
            'functional_currency' => $entity->functional_currency,
            'tax_residency_country' => $entity->tax_residency_country,
            'accent_color' => $entity->accent_color,
            'notes' => $entity->notes,
            'fact_count' => $entity->facts_count ?? null,
            'establishment_count' => $entity->establishments_count ?? null,
            'registration_count' => $entity->registrations_count ?? null,
            // The link history, not only the live one. §5 asks for audit history and a screen that
            // shows only the current state cannot answer "what was this company before".
            'company_links' => array_map(static fn (LegalEntityCompany $link): array => [
                'id' => (int) $link->id,
                'company_id' => (int) $link->company_id,
                'company_name' => $link->company?->displayName(),
                'odoo_connection_id' => (int) $link->odoo_connection_id,
                'connection_name' => $link->connection?->name,
                'link_state' => $link->link_state,
                'verified_at' => $link->verified_at?->toIso8601String(),
                'unlinked_at' => $link->unlinked_at?->toIso8601String(),
                'reason' => $link->reason,
            ], $links),
            // §5's four kinds of entity, said out loud rather than left for a client to infer from
            // an empty array — "no ERP" and "an ERP nobody has linked yet" are different states and
            // the onboarding screen has to tell them apart.
            'source' => $this->sourceOf($links, $entity),
        ];
    }

    /**
     * @param  list<LegalEntityCompany>  $links
     */
    private function sourceOf(array $links, LegalEntity $entity): string
    {
        if ($entity->isPlanned()) {
            return 'planned';
        }

        $verified = array_filter($links, static fn (LegalEntityCompany $l): bool => $l->isVerified());

        if ($verified === []) {
            return array_filter($links, static fn (LegalEntityCompany $l): bool => $l->link_state === LegalEntityCompany::PROPOSED) !== []
                ? 'link_proposed'
                : 'standalone';
        }

        $connections = array_unique(array_map(
            static fn (LegalEntityCompany $l): int => (int) $l->odoo_connection_id,
            $verified,
        ));

        return count($connections) > 1 ? 'multi_source' : 'odoo_linked';
    }

    /**
     * A place the entity operates from.
     *
     * Field by field rather than the model serialized whole. Two reasons, and the second is the one
     * that bites: a raw model publishes every column it happens to have, so adding one to the table
     * silently changes the API contract; and `SchemaColumnUseTest` holds every column in the schema
     * to being named somewhere outside the migrations, which a `->get()->all()` does not do. That
     * test caught `licence_number` here — a column the migration promised and nothing read.
     *
     * @return array<string, mixed>
     */
    private function presentEstablishment(LegalEntityEstablishment $place): array
    {
        return [
            'id' => (int) $place->id,
            'kind' => $place->kind,
            'name' => $place->name,
            'name_ar' => $place->name_ar,
            'display_name' => $place->displayName(app()->getLocale()),
            'jurisdiction_id' => $place->jurisdiction_id === null ? null : (int) $place->jurisdiction_id,
            'country_code' => $place->country_code,
            'licence_number' => $place->licence_number,
            'address' => $place->address,
            // The link into the existing mirror, not a copy of it. Null for a branch that is not a
            // warehouse, and for one whose warehouse this reader's company scope does not reach.
            'warehouse_id' => $place->warehouse_id === null ? null : (int) $place->warehouse_id,
            'opened_on' => $place->opened_on?->toDateString(),
            'closed_on' => $place->closed_on?->toDateString(),
        ];
    }

    /**
     * One registration with one authority.
     *
     * `filing_period_days` is null where the cycle is event-driven or has not been researched, and
     * the client must show that as unknown rather than as annual — §9: "no implicit conversion of
     * unknown to not applicable."
     *
     * @return array<string, mixed>
     */
    private function presentRegistration(LegalEntityRegistration $registration): array
    {
        return [
            'id' => (int) $registration->id,
            'kind' => $registration->kind,
            'number' => $registration->number,
            'status' => $registration->status,
            'jurisdiction_id' => $registration->jurisdiction_id === null ? null : (int) $registration->jurisdiction_id,
            'authority_id' => $registration->authority_id === null ? null : (int) $registration->authority_id,
            'registered_on' => $registration->registered_on?->toDateString(),
            'effective_from' => $registration->effective_from?->toDateString(),
            'effective_to' => $registration->effective_to?->toDateString(),
            'filing_period_days' => $registration->filing_period_days,
            'notes' => $registration->notes,
        ];
    }

    /**
     * Whether the recorded holdings add up, for a reader who may know what they are.
     *
     * The total is the masked percentages added together, and with one holder it IS the masked
     * percentage. So it goes with them, and so does the direction it is out by: "under one hundred"
     * beside one bulleted holder already says he does not own all of it.
     *
     * Null is nothing recorded. `withheld` is something recorded that this reader may not see. §9
     * keeps the two apart: a cap table nobody has entered is a different fact from a private one.
     *
     * @param  array{total: string, problem: ?string}|null  $held
     * @return array{total: ?string, problem: ?string, withheld: bool}|null
     */
    private function presentShareholding(?array $held, Request $request): ?array
    {
        if ($held === null) {
            return null;
        }

        $mayRead = $request->user()?->hasPermission(Permissions::LEGAL_VIEW_SENSITIVE_PARTIES) === true;

        return $mayRead
            ? $held + ['withheld' => false]
            : ['total' => null, 'problem' => null, 'withheld' => true];
    }

    /**
     * One dated fact, masked for a reader without `legal.view_sensitive_parties`.
     *
     * **The note is masked with the value.** `source_note` is free text a person types beside the
     * fact, and the natural thing to type beside a shareholding is where it was read and whose it
     * is — so publishing it while bulleting the value returns the protected name one field lower
     * down, and does it on a payload that visibly looks masked. Everything else here is metadata
     * about the record rather than the fact: a key, a provenance, two clocks and a confidence
     * disclose that somebody recorded a shareholder, which is what `sensitive` already says.
     *
     * `source_note_masked` is published rather than left to be inferred from a null, because "there
     * is no note" and "there is a note you may not read" are different facts and a screen that
     * cannot tell them apart will show the first.
     *
     * @return array<string, mixed>
     */
    private function presentFact(LegalEntityFact $fact, Request $request): array
    {
        $mayRead = $request->user()?->hasPermission(Permissions::LEGAL_VIEW_SENSITIVE_PARTIES) === true;
        $masked = $fact->isSensitive() && ! $mayRead;
        $noteMasked = $masked && $fact->source_note !== null && $fact->source_note !== '';

        return [
            'id' => (int) $fact->id,
            'fact_key' => $fact->fact_key,
            'sensitive' => $fact->isSensitive(),
            'masked' => $masked,
            'source_note_masked' => $noteMasked,
            'value' => $masked ? $fact->maskedValue() : $fact->value,
            'provenance' => $fact->provenance,
            'confidence' => $fact->confidence,
            'effective_from' => $fact->effective_from?->toDateString(),
            'effective_to' => $fact->effective_to?->toDateString(),
            // §8's two clocks, both published, so a screen can show "true since March, told in
            // December" rather than picking one and implying it is the other.
            'recorded_at' => $fact->recorded_at?->toIso8601String(),
            'verified_at' => $fact->verified_at?->toIso8601String(),
            'source_note' => $masked ? null : $fact->source_note,
        ];
    }
}
