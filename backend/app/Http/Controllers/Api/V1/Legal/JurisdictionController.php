<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\AuditLogger;
use App\Domain\Legal\DependentsInReach;
use App\Domain\Legal\Fetch\Search\SourceFinds;
use App\Domain\Legal\JurisdictionRegistry;
use App\Domain\Legal\JurisdictionRetention;
use App\Domain\Legal\Monitoring\ReEvaluation;
use App\Domain\Legal\Rules\RuleWords;
use App\Http\Controllers\Controller;
use App\Http\Support\Refusal;
use App\Models\Jurisdiction;
use App\Models\LegalAuthority;
use App\Models\LegalSourceFind;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * §6's Country Builder, as far as M1 takes it: the registry of jurisdictions and the authorities
 * that issue registrations in them.
 *
 * Reading costs `legal.view`, because a jurisdiction is public legal knowledge about a country and
 * §29 permits that to be shared "without company facts". Changing one costs
 * `legal.manage_jurisdictions` — "the Country Builder: jurisdictions, authorities, entity forms, tax
 * types and draft rule packs", in that permission's own words.
 *
 * **What this endpoint cannot do, and must not learn to.** It cannot move `coverage_status`. §4's
 * "No coverage means unknown, not 100% compliance" is only true if the field that says what is known
 * is moved by the thing that knows — a sourced, approved Country Compliance Pack — and not by
 * whoever typed the country's name in. A payload naming it is refused with a reason rather than
 * ignored, so a client that tries learns that it tried.
 */
class JurisdictionController extends Controller
{
    public function __construct(
        private readonly JurisdictionRegistry $registry,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * The registry, as a flat list with each row's parent named.
     *
     * No pagination, for the reason the entity and source lists have none: §6's registry is a
     * handful of rows per country, and the Country Builder needs the set to draw the hierarchy. When
     * an installation has thousands, paging belongs here with the total.
     */
    public function index(Request $request): JsonResponse
    {
        $query = Jurisdiction::query()
            // `parent_id` is in the select because `lineage()` walks it. A partial model without it
            // raises `MissingAttributeException` the moment anything reads the grandparent, which is
            // a 500 rather than a missing field — see the note on `show()`.
            ->with(['parent:id,parent_id,code,level,name,name_ar,country_code'])
            ->withCount(['children', 'authorities']);

        if ($request->string('country')->isNotEmpty()) {
            $query->where('country_code', mb_strtoupper($request->string('country')->value()));
        }

        if ($request->string('level')->isNotEmpty()) {
            $query->where('level', $request->string('level')->value());
        }

        if ($request->has('parent_id')) {
            $parent = $request->input('parent_id');
            $parent === null || $parent === '' || $parent === 'none'
                ? $query->whereNull('parent_id')
                : $query->where('parent_id', (int) $parent);
        }

        if ($request->boolean('active_only')) {
            $query->inUse();
        }

        $rows = $query->orderBy('country_code')->orderBy('level')->orderBy('name')->get();

        return response()->json([
            'data' => $rows->map(fn (Jurisdiction $j): array => $this->present($j))->all(),
            'meta' => [
                'levels' => Jurisdiction::LEVELS,
                'coverage_states' => Jurisdiction::COVERAGE,
                'authority_kinds' => LegalAuthority::KINDS,
                // Said plainly, because a registry that lists a country reads as a country that is
                // covered. §6 forbids claiming universal coverage and §4 forbids reading silence as
                // compliance; this is the sentence that keeps both true on the screen.
                'coverage_note' => __('legal.jurisdiction_registry_is_not_coverage'),
            ],
        ]);
    }

    /** One jurisdiction, with its lineage, its children and its authorities. */
    public function show(DependentsInReach $reach, int $jurisdiction): JsonResponse
    {
        $row = Jurisdiction::query()
            ->with([
                // The whole row: `lineage()` walks `->parent` up the chain, and the walk also asks
                // each step whether it is switched off. The remaining steps lazy-load a row each,
                // which is at most a few queries, because the registry is country, level, sub-level,
                // zone deep and `lineage()` caps the walk regardless.
                'parent',
                'children' => fn ($q) => $q->orderBy('level')->orderBy('name'),
                'authorities' => fn ($q) => $q->with('sourceVersion.source')->orderBy('kind')->orderBy('name'),
            ])
            ->withCount(['children', 'authorities'])
            ->whereKey($jurisdiction)
            ->first();

        if ($row === null) {
            return response()->json(['message' => __('legal.jurisdiction_not_found')], 404);
        }

        return response()->json([
            'data' => $this->present($row) + [
                'switched_off' => self::switchedOff($row),
                // Nearest first, this row included, so a client can render "Dubai · UAE" without a
                // second request or a guess about depth.
                'lineage' => array_map(
                    static fn (Jurisdiction $j): array => [
                        'id' => (int) $j->id,
                        'code' => $j->code,
                        'level' => $j->level,
                        'name' => $j->name,
                        'name_ar' => $j->name_ar,
                    ],
                    $row->lineage(),
                ),
                'children' => $row->children
                    ->map(fn (Jurisdiction $j): array => $this->present($j))
                    ->all(),
                'authorities' => $row->authorities
                    ->map(fn (LegalAuthority $a): array => $this->presentAuthority($a))
                    ->all(),
            ],
            'meta' => [
                'dependents' => $reach->ofJurisdiction($row),
                'authority_kinds' => RuleWords::offered('authority', LegalAuthority::KINDS),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:48'],
            'level' => ['required', 'string', 'max:24'],
            'country_code' => ['required', 'string', 'size:2'],
            'name' => ['required', 'string', 'max:255'],
            'name_ar' => ['required', 'string', 'max:255'],
            'parent_id' => ['nullable', 'integer'],
            // Length only. The shape is `JurisdictionRegistry`'s to state, the same way `code` and
            // `level` are, so there is one rule and one refusal message rather than two. It is
            // deliberately not `Currency::codeRules()`: that rule requires the code to exist in the
            // mirror's `currencies` table, which is right for a currency that labels a money figure
            // (MCC-10) and wrong for this one. A jurisdiction's statutory currency is a fact about a
            // country, true whether or not this installation has ever synchronised it — §6 names
            // Syria and Iraq as research targets, and a membership rule would make them unrecordable.
            // Nothing turns this column into a money figure, and two tests keep it that way:
            // `ModuleBoundaryTest` forbids app/Domain/Legal from importing the Money module at all,
            // and `JurisdictionApiTest::the_legal_http_layer_never_turns_a_jurisdiction_currency_into_a_money_figure`
            // says the same of this directory. The day a statutory amount is computed in a
            // jurisdiction's currency, membership has to be checked at that point, not here.
            'currency_code' => ['nullable', 'string', 'max:8'],
            'timezone' => ['nullable', 'string', 'max:64'],
            'fiscal_year_start_month' => ['nullable', 'integer'],
            'fiscal_year_start_day' => ['nullable', 'integer'],
            'is_active' => ['nullable', 'boolean'],
            'switched_off_because' => ['nullable', 'string', 'max:4000'],
            'notes' => ['nullable', 'string', 'max:4000'],
            // Accepted by the validator so that naming it reaches the registry's refusal rather than
            // being silently dropped by `validate()`.
            'coverage_status' => ['sometimes'],
        ]);

        [$row, $problems] = $this->registry->create($data, $request->user());

        if ($row === null) {
            return response()->json(
                ['message' => $this->refusalMessage($problems), 'problems' => $problems, 'details' => Refusal::sentences($problems, 'legal_rules')],
                in_array('unknown:parent', $problems, true) ? 404 : 422,
            );
        }

        $this->audit->log('legal.jurisdiction.created', $row, [], [
            'code' => $row->code,
            'level' => $row->level,
            'country_code' => $row->country_code,
            'parent_id' => $row->parent_id === null ? null : (int) $row->parent_id,
        ], $request->user());

        return response()->json(['data' => $this->present($row->fresh())], 201);
    }

    /**
     * Correct what is on record about a place, or switch it off and on again.
     *
     * A place that is switched off brings nobody a new duty. That is a decision of its own, with a
     * reason, so it stands on the trail under its own name. Once it is on again the companies there
     * are gone through again, and the answer says how many.
     */
    public function update(Request $request, ReEvaluation $again, int $jurisdiction): JsonResponse
    {
        $row = Jurisdiction::query()->whereKey($jurisdiction)->first();

        if ($row === null) {
            return response()->json(['message' => __('legal.jurisdiction_not_found')], 404);
        }

        $data = $request->validate([
            'code' => ['sometimes', 'string', 'max:48'],
            'level' => ['sometimes', 'string', 'max:24'],
            'country_code' => ['sometimes', 'string', 'size:2'],
            'name' => ['sometimes', 'string', 'max:255'],
            'name_ar' => ['sometimes', 'string', 'max:255'],
            'parent_id' => ['sometimes', 'nullable', 'integer'],
            // Length only; see the note in `store()`.
            'currency_code' => ['sometimes', 'nullable', 'string', 'max:8'],
            'timezone' => ['sometimes', 'nullable', 'string', 'max:64'],
            'fiscal_year_start_month' => ['sometimes', 'nullable', 'integer'],
            'fiscal_year_start_day' => ['sometimes', 'nullable', 'integer'],
            'is_active' => ['sometimes', 'boolean'],
            // Length and presence are the registry's to refuse, beside the switch they belong to.
            'switched_off_because' => ['sometimes', 'nullable', 'string', 'max:4000'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:4000'],
            'coverage_status' => ['sometimes'],
        ]);

        $wasInUse = $row->is_active !== false;
        [$updated, $problems] = $this->registry->update($row, $data, $request->user());

        if ($updated === null) {
            return response()->json(
                ['message' => $this->refusalMessage($problems), 'problems' => $problems, 'details' => Refusal::sentences($problems, 'legal_rules')],
                in_array('unknown:parent', $problems, true) ? 404 : 422,
            );
        }

        $corrected = array_diff(array_keys($data), ['is_active', 'switched_off_because']);
        $asked = 0;

        if ($corrected !== []) {
            $this->audit->log('legal.jurisdiction.updated', $updated, array_values($corrected), [
                'code' => $updated->code,
            ], $request->user());
        }

        if ($wasInUse !== (bool) $updated->is_active) {
            $this->audit->log($wasInUse ? 'legal.jurisdiction.switched_off' : 'legal.jurisdiction.switched_on', $updated, [], [
                'code' => $updated->code,
                ...($wasInUse ? ['because' => $updated->switched_off_because] : []),
            ], $request->user());

            $asked = $wasInUse ? 0 : $again->afterPlace($updated, $request->user());
        }

        return response()->json([
            'data' => $this->present($updated) + ['switched_off' => self::switchedOff($updated)],
            'meta' => ['entities_asked_again' => $asked],
        ]);
    }

    /**
     * Remove a jurisdiction, if nothing depends on it.
     *
     * The 409 carries the counts, because "this is in use" is not an answer somebody can act on and
     * "three child jurisdictions, one authority and two registrations" is. Of records this person
     * may not open it says that there are some, and not which or how many.
     */
    public function destroy(Request $request, DependentsInReach $reach, int $jurisdiction): JsonResponse
    {
        $row = Jurisdiction::query()->whereKey($jurisdiction)->first();

        if ($row === null) {
            return response()->json(['message' => __('legal.jurisdiction_not_found')], 404);
        }

        $told = $reach->ofJurisdiction($row);
        $others = $told !== JurisdictionRetention::inventory($row);
        [$removed, $problems] = $this->registry->remove($row);

        if (! $removed) {
            return response()->json([
                'message' => __('legal.jurisdiction_is_in_use').($others ? ' '.__('legal.in_use_by_records_out_of_reach') : ''),
                'problems' => $problems,
                'meta' => ['dependents' => $told, 'others_you_cannot_open' => $others],
            ], 409);
        }

        $this->audit->log('legal.jurisdiction.removed', null, [], [
            'jurisdiction_id' => $jurisdiction,
            'code' => $row->code,
            'country_code' => $row->country_code,
        ], $request->user());

        return response()->json(['data' => ['removed' => true]]);
    }

    // ── Authorities ──────────────────────────────────────────────────────────────────

    /** Every authority in one list, each with the place it belongs to. */
    public function authorities(): JsonResponse
    {
        return response()->json([
            'data' => LegalAuthority::query()
                ->with(['jurisdiction:id,code,level,country_code,name,name_ar', 'sourceVersion.source'])
                ->orderBy('jurisdiction_id')
                ->orderBy('name')
                ->get()
                ->map(fn (LegalAuthority $authority): array => $this->presentAuthority($authority) + [
                    'jurisdiction' => $authority->jurisdiction?->only(['id', 'code', 'level', 'country_code', 'name', 'name_ar']),
                ])
                ->all(),
        ]);
    }

    public function storeAuthority(Request $request, SourceFinds $finds, int $jurisdiction): JsonResponse
    {
        if (Jurisdiction::query()->whereKey($jurisdiction)->doesntExist()) {
            return response()->json(['message' => __('legal.jurisdiction_not_found')], 404);
        }

        $data = $request->validate([
            'code' => ['required', 'string', 'max:64'],
            'kind' => ['required', 'string', 'max:24'],
            'name' => ['required', 'string', 'max:255'],
            'name_ar' => ['required', 'string', 'max:255'],
            'website' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:4000'],
            'legal_source_version_id' => ['nullable', 'integer'],
            'source_locator' => ['nullable', 'string', 'max:255'],
            // The body a search brought up, where this is entered from one.
            'found' => ['nullable', 'integer'],
        ]);

        [$row, $problems] = $finds->takeUp(
            $request->integer('found') ?: null,
            LegalSourceFind::AUTHORITY,
            $jurisdiction,
            $request->user(),
            fn (): array => $this->registry->createAuthority($data + ['jurisdiction_id' => $jurisdiction], $request->user()),
        );

        if ($row === null) {
            return Refusal::because($problems, 'legal_rules', $problems === [SourceFinds::UNKNOWN] ? 404 : 422);
        }

        $this->audit->log('legal.authority.created', $row, [], [
            'jurisdiction_id' => $jurisdiction,
            'code' => $row->code,
            'kind' => $row->kind,
            ...($row->legal_source_find_id === null ? [] : ['found_by_search' => (int) $row->legal_source_find_id]),
        ], $request->user());

        return response()->json(['data' => $this->presentAuthority($row->fresh())], 201);
    }

    public function updateAuthority(Request $request, int $jurisdiction, int $authority): JsonResponse
    {
        $row = $this->authorityOf($jurisdiction, $authority);

        if ($row === null) {
            return response()->json(['message' => __('legal.authority_not_found')], 404);
        }

        $data = $request->validate([
            'code' => ['sometimes', 'string', 'max:64'],
            'kind' => ['sometimes', 'string', 'max:24'],
            'name' => ['sometimes', 'string', 'max:255'],
            'name_ar' => ['sometimes', 'string', 'max:255'],
            'website' => ['sometimes', 'nullable', 'string', 'max:255'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:4000'],
            'jurisdiction_id' => ['sometimes', 'integer'],
            'legal_source_version_id' => ['sometimes', 'nullable', 'integer'],
            'source_locator' => ['sometimes', 'nullable', 'string', 'max:255'],
        ]);

        [$updated, $problems] = $this->registry->updateAuthority($row, $data);

        if ($updated === null) {
            return Refusal::because($problems, 'legal_rules', in_array('unknown:jurisdiction', $problems, true) ? 404 : 422);
        }

        $this->audit->log('legal.authority.updated', $updated, array_keys($data), [
            'code' => $updated->code,
        ], $request->user());

        return response()->json(['data' => $this->presentAuthority($updated)]);
    }

    public function destroyAuthority(Request $request, DependentsInReach $reach, int $jurisdiction, int $authority): JsonResponse
    {
        $row = $this->authorityOf($jurisdiction, $authority);

        if ($row === null) {
            return response()->json(['message' => __('legal.authority_not_found')], 404);
        }

        $told = $reach->ofAuthority($row);
        $others = $told !== JurisdictionRetention::authorityInventory($row);
        [$removed, $problems] = $this->registry->removeAuthority($row);

        if (! $removed) {
            return response()->json([
                'message' => __('legal.authority_is_in_use').($others ? ' '.__('legal.in_use_by_records_out_of_reach') : ''),
                'problems' => $problems,
                'meta' => ['dependents' => $told, 'others_you_cannot_open' => $others],
            ], 409);
        }

        $this->audit->log('legal.authority.removed', null, [], [
            'jurisdiction_id' => $jurisdiction,
            'authority_id' => $authority,
            'code' => $row->code,
        ], $request->user());

        return response()->json(['data' => ['removed' => true]]);
    }

    /**
     * The sentence that answers this refusal.
     *
     * One problem gets a message of its own: a client that tried to set `coverage_status` has
     * misunderstood what the field is, and "the jurisdiction was not saved" would leave it
     * misunderstanding. Everything else is a field-level problem the `problems` list already names.
     *
     * @param  list<string>  $problems
     */
    private function refusalMessage(array $problems): string
    {
        return in_array('coverage_is_not_set_by_hand', $problems, true)
            ? __('legal.jurisdiction_coverage_is_not_set_by_hand')
            : __('legal.jurisdiction_rejected');
    }

    /** An authority of this jurisdiction, or null. Scoped to the pair, so a mismatch reads as 404. */
    private function authorityOf(int $jurisdiction, int $authority): ?LegalAuthority
    {
        return LegalAuthority::query()
            ->where('jurisdiction_id', $jurisdiction)
            ->whereKey($authority)
            ->first();
    }

    /**
     * Who switched the place off, when and why, or null where it is in use. One that lies in a place
     * that was switched off names that place.
     *
     * @return ?array{at: ?string, by: ?string, because: ?string, with: ?array{id: int, name: string, name_ar: ?string}}
     */
    private static function switchedOff(Jurisdiction $place): ?array
    {
        $with = $place->switchedOffWith();

        return $with === null ? null : [
            'at' => $with->switched_off_at?->toIso8601String(),
            'by' => $with->switchedOffBy?->name,
            'because' => $with->switched_off_because,
            'with' => $with->is($place) ? null : ['id' => (int) $with->id, 'name' => (string) $with->name, 'name_ar' => $with->name_ar],
        ];
    }

    /** @return array<string, mixed> */
    private function present(Jurisdiction $jurisdiction): array
    {
        return [
            'id' => (int) $jurisdiction->id,
            'code' => $jurisdiction->code,
            'level' => $jurisdiction->level,
            'level_name' => RuleWords::say('level.'.$jurisdiction->level),
            'country_code' => $jurisdiction->country_code,
            'name' => $jurisdiction->name,
            'name_ar' => $jurisdiction->name_ar,
            'parent_id' => $jurisdiction->parent_id === null ? null : (int) $jurisdiction->parent_id,
            'currency_code' => $jurisdiction->currency_code,
            'timezone' => $jurisdiction->timezone,
            'fiscal_year_start_month' => $jurisdiction->fiscal_year_start_month,
            'fiscal_year_start_day' => $jurisdiction->fiscal_year_start_day,
            'coverage_status' => $jurisdiction->coverage_status,
            // Not a synonym for the status. A reader deciding whether to trust a figure asks this
            // question, and §4 answers it with three states out of nine rather than with "not
            // unknown".
            'has_coverage' => $jurisdiction->hasCoverage(),
            'is_active' => (bool) $jurisdiction->is_active,
            'notes' => $jurisdiction->notes,
            'children_count' => (int) ($jurisdiction->children_count ?? 0),
            'authorities_count' => (int) ($jurisdiction->authorities_count ?? 0),
            'parent' => $jurisdiction->relationLoaded('parent') && $jurisdiction->parent !== null
                ? [
                    'id' => (int) $jurisdiction->parent->id,
                    'code' => $jurisdiction->parent->code,
                    'level' => $jurisdiction->parent->level,
                    'name' => $jurisdiction->parent->name,
                    'name_ar' => $jurisdiction->parent->name_ar,
                ]
                : null,
        ];
    }

    /** @return array<string, mixed> */
    private function presentAuthority(LegalAuthority $authority): array
    {
        $text = $authority->sourceVersion;

        return [
            'id' => (int) $authority->id,
            'jurisdiction_id' => (int) $authority->jurisdiction_id,
            'code' => $authority->code,
            'kind' => $authority->kind,
            'kind_name' => RuleWords::say('authority.'.$authority->kind),
            'name' => $authority->name,
            'name_ar' => $authority->name_ar,
            'website' => $authority->website,
            'notes' => $authority->notes,
            'standing' => [
                'code' => $authority->standing(),
                'en' => (string) __('legal_forms.authority_standing.'.$authority->standing(), [], 'en'),
                'ar' => (string) __('legal_forms.authority_standing.'.$authority->standing(), [], 'ar'),
            ],
            'legal_source_version_id' => $text === null ? null : (int) $text->id,
            'source_locator' => $authority->source_locator,
            'text' => $text === null ? null : [
                'source_version_id' => (int) $text->id,
                'source_id' => (int) $text->legal_source_id,
                'name' => $text->source?->name,
                'name_ar' => $text->source?->name_ar ?: $text->source?->name,
                'version' => $text->version_label,
            ],
        ];
    }
}
