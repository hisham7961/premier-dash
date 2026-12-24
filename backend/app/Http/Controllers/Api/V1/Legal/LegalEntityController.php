<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\CompanyContext;
use App\Domain\Access\EntityClock;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\MissingPermission;
use App\Domain\Access\Permissions;
use App\Domain\Legal\Capabilities\CapabilityStates;
use App\Domain\Legal\CrossBorder\ReadableBooks;
use App\Domain\Legal\FactField;
use App\Domain\Legal\Governance\LifecycleCases;
use App\Domain\Legal\LegalEntityDirectory;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\LegalRegistrationKind;
use App\Domain\Legal\Obligations\FilingCycle;
use App\Domain\Legal\Profile\ChangeLog;
use App\Domain\Legal\Profile\IdentityConflicts;
use App\Domain\Legal\Profile\IdentityRegister;
use App\Domain\Legal\Profile\MinimumEvidence;
use App\Domain\Legal\Profile\OwnershipRegister;
use App\Domain\Legal\Profile\PlaceRegister;
use App\Domain\Legal\Profile\RegistrationChanges;
use App\Domain\Legal\Profile\RegistrationRegister;
use App\Domain\Legal\Profile\ShareTransfers;
use App\Domain\Legal\Profile\Statement;
use App\Domain\Legal\Tax\RegistrationDisclosure;
use App\Http\Controllers\Controller;
use App\Http\Support\EntityLifecycle;
use App\Http\Support\EntityRecords;
use App\Http\Support\Refusal;
use App\Http\Support\WaitingChanges;
use App\Http\Support\Words;
use App\Jobs\ReevaluateAfterChange;
use App\Models\Jurisdiction;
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
 * or an advisor comes back with its values or with `•••`. {@see EntityRecords} applies it, for this
 * page and for every other one that shows the same rows.
 */
class LegalEntityController extends Controller
{
    /**
     * What this list leaves out for somebody from outside. It is how they choose which business they are
     * working for, and the rest is the business's own file, which is given by its name.
     */
    private const KEPT_FROM_ADVISERS = [
        'registration_number' => null, 'tax_identification_number' => null, 'formation_date' => null, 'dissolution_date' => null, 'notes' => null,
        'fact_count' => null, 'establishment_count' => null, 'registration_count' => null,
    ];

    public function __construct(
        private readonly LegalEntityContext $entities,
        private readonly CompanyContext $companies,
        private readonly LegalEntityDirectory $directory,
        private readonly IdentityRegister $identity,
        private readonly AuditLogger $audit,
        private readonly CapabilityStates $parts,
        private readonly RegistrationChanges $registrations,
        private readonly WaitingChanges $waiting,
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
        $outside = $request->user()?->isFromOutside() === true;
        $query = LegalEntity::query()
            ->with(['jurisdiction:id,code,level,name,name_ar,country_code'])
            ->withCount(['facts' => fn ($facts) => $facts->aboutTheEntity(), 'establishments', 'registrations']);

        if ($request->string('kind')->isNotEmpty()) {
            $query->where('kind', $request->string('kind')->value());
        }

        if ($request->string('country')->isNotEmpty()) {
            $query->where('country_code', strtoupper($request->string('country')->value()));
        }

        if ($request->integer('jurisdiction_id') > 0) {
            $query->whereIn('jurisdiction_id', Jurisdiction::idsWithin($request->integer('jurisdiction_id')));
        }

        if ($request->string('legal_form')->trim()->isNotEmpty()) {
            $query->ofForm($request->string('legal_form')->value());
        }

        if ($request->string('search')->trim()->isNotEmpty()) {
            $term = '%'.$request->string('search')->trim()->value().'%';
            $query->where(fn ($inner) => $inner->where('name', 'ilike', $term)
                ->orWhere('name_ar', 'ilike', $term)
                ->orWhere('short_name', 'ilike', $term)
                ->when(! $outside, static fn ($also) => $also->orWhere('registration_number', 'ilike', $term)));
        }

        $entities = $query->orderBy('name')->get();

        $links = LegalEntityCompany::query()
            ->with(['company:id,name,display_name_override,odoo_connection_id', 'connection:id,name'])
            ->whereIn('legal_entity_id', $entities->pluck('id'))
            ->get()
            ->groupBy('legal_entity_id');

        $ids = $entities->pluck('id')->map(intval(...))->all();
        $taxes = RegistrationDisclosure::visibleTo($request->user());
        [$off, $resting] = [$this->parts->offForEach($ids), $this->parts->offForEach($ids, resting: true)];
        $own = ReadableBooks::ownOf($ids);

        return response()->json([
            'data' => $entities->map(fn (LegalEntity $entity): array => ($outside ? self::KEPT_FROM_ADVISERS : []) + $this->present(
                $entity,
                $links->get($entity->id)?->all() ?? [],
                $taxes,
                ['parts_off' => $off[(int) $entity->id], 'parts_resting' => $resting[(int) $entity->id], 'own' => $own],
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
                    // Whatever is looked at now: how many a list of all their companies would be of.
                    'may_open' => count($this->entities->grantedIds()),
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

        $facts = LegalEntityFact::query()
            ->where('legal_entity_id', $row->id)
            ->aboutTheEntity()
            ->current()
            ->orderBy('fact_key')
            ->orderByDesc('effective_from')
            ->get();

        $records = EntityRecords::for($request->user());

        return response()->json([
            'data' => $this->present($row, $this->linksOf($row), $records->taxes()) + [
                'facts' => $records->facts($facts),
                'establishments' => $records->places($row->establishments()->orderByRaw('closed_on is not null')->orderBy('name')->get()),
                'registrations' => $records->registrations($row->registrations()->orderBy('kind')->get()),
                'shareholding' => $records->shareholding(OwnershipRegister::on((int) $row->id, (new EntityClock)->today($row)->toDateString())),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $attributes = $request->all();
        $problems = [
            ...$this->directory->problemsWith($attributes),
            ...$this->identity->placeProblems(null, $attributes),
        ];

        if ($problems !== []) {
            return $this->refused($problems, $attributes);
        }

        /** @var User $actor */
        $actor = $request->user();
        self::demandForTheNumber(null, $attributes, $actor);

        $entity = $this->directory->create($attributes, $actor);

        $this->audit->log('legal.entity.created', $entity, [], [
            'kind' => $entity->kind,
            'country_code' => $entity->country_code,
        ], $actor);

        // The scope was resolved before this row existed, so a caller creating an entity and then
        // reading it back in the same request would be refused by their own scope. Re-resolving
        // here keeps the response consistent with what the next request will see.
        $this->entities->resolve($actor);

        return response()->json(['data' => $this->present($entity->fresh(), [], RegistrationDisclosure::visibleTo($actor))], 201);
    }

    /**
     * Change what is recorded about who the entity is.
     *
     * {@see IdentityRegister} decides what each field needs first. A registered company's name is not
     * changed by typing another one. Its tax number takes the permission to manage tax registrations,
     * and another one waits until somebody else agrees to it. What was sent beside it is written now.
     */
    public function update(Request $request, int $entity): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $row = LegalEntity::query()->find($entity);

        if ($row === null) {
            return response()->json(['message' => __('legal.entity_not_found')], 404);
        }

        $taxes = RegistrationDisclosure::visibleTo($actor);
        $given = $taxes->opensAt($entity) ? $request->all() : RegistrationChanges::withoutABlankNumber($request->all());
        self::demandForTheNumber($row, $given, $actor);
        $said = Statement::read($given, (new EntityClock)->today($row)->toDateString(), 'effective_on');
        [$updated, $problems, $moved, $asked] = $this->registrations->change($row, $given, $said, $actor);

        if ($updated === null) {
            return $this->refused($problems, $given, $entity);
        }

        if ($moved !== []) {
            [$values, $fields] = ChangeLog::forTheTrail($moved);
            $this->audit->log('legal.entity.updated', $updated, $values, [
                'fields' => $fields,
                'effective_on' => $said->effectiveOn,
                'correction' => $said->isCorrection,
                'caused_by_act_id' => $said->causedByActId,
            ], $actor);
            // Its place, its form and its standing are read by the rules as its facts are.
            ReevaluateAfterChange::ask($entity);
        }

        $shown = ['data' => $this->present($updated->load('jurisdiction'), $this->linksOf($updated), $taxes)];

        return $asked === null ? response()->json($shown) : response()->json([
            ...$shown, 'meta' => ['waits' => Words::text('company_tax.waits'), 'waiting' => $this->waiting->of([$asked], $actor)],
        ], 202);
    }

    /**
     * The number a tax authority gave it is written by whoever manages tax registrations, wherever it is typed.
     *
     * @param  array<string, mixed>  $given
     */
    private static function demandForTheNumber(?LegalEntity $row, array $given, User $by): void
    {
        if (RegistrationChanges::movesTheNumber($row, $given) && ! $by->hasPermission(Permissions::TAX_MANAGE_REGISTRATIONS)) {
            throw MissingPermission::of(Permissions::TAX_MANAGE_REGISTRATIONS, $by);
        }
    }

    /**
     * Who might already be this company, before anybody saves it a second time.
     *
     * Looks at every company the reader may open, whichever are on show, and names no other. That a
     * number is taken by somebody out of their reach is one bit, about a number an authority
     * published.
     */
    public function duplicates(Request $request): JsonResponse
    {
        /** @var User $reader */
        $reader = $request->user();
        $this->entities->resolveAll($reader);

        $given = $request->all();
        $except = $request->filled('except') ? $request->integer('except') : null;

        return response()->json(['data' => [
            'candidates' => IdentityConflicts::for($given, $except),
            'number_is_taken' => $this->numberIsTaken($given, $except),
        ]]);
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
            return self::linkRefused($problems);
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
            return self::linkRefused($problems);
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
            return self::linkRefused($problems);
        }

        $this->audit->log('legal.link.unlinked', $row, [], [
            'legal_entity_id' => (int) $row->legal_entity_id,
            'company_id' => (int) $row->company_id,
        ], $actor);

        return response()->json(['data' => $row]);
    }

    /**
     * Why two companies were not made one, or parted. What is out of reach is not here.
     *
     * @param  list<string>  $problems
     */
    private static function linkRefused(array $problems): JsonResponse
    {
        $isHere = array_filter($problems, static fn (string $problem): bool => str_starts_with($problem, 'unknown:')) === [];

        return Refusal::because($problems, 'legal_entities', $isHere ? 409 : 404);
    }

    /**
     * What a form about an entity may offer: each kind of fact with its fields and their types, and
     * the words the other records take.
     */
    public function factKeys(): JsonResponse
    {
        $keys = [];

        foreach (LegalFactKey::catalogue() as $key => [$sensitive, $required, $optional]) {
            $keys[] = [
                'key' => $key,
                ...Words::name('legal_entities.asked.'.$key),
                'section' => MinimumEvidence::sectionOf($key),
                'evidence' => MinimumEvidence::behind($key),
                'sensitive' => $sensitive,
                'required' => $required,
                'optional' => $optional,
                'fields' => array_map(static fn (string $field): array => [
                    'key' => $field,
                    // One word may mean different things: an identifier is a person's, or an account's.
                    ...Words::name(trans()->has("legal_entities.fields_of.{$key}.{$field}")
                        ? "legal_entities.fields_of.{$key}.{$field}"
                        : 'legal_entities.fields.'.$field),
                    'type' => FactField::typeOf($key, $field),
                    'required' => in_array($field, $required, true),
                    'choices' => array_map(static fn (string $choice): array => [
                        'key' => $choice, ...Words::name('legal_entities.choices.'.$choice),
                    ], FactField::choicesFor($key, $field)),
                ], [...$required, ...$optional]),
                // One row that later rows replace, as opposed to one row for each thing.
                'one_state' => LegalFactKey::recordsOneStateOverTime($key),
                'needs_verification' => LegalFactKey::needsVerification($key),
            ];
        }

        return response()->json([
            'data' => $keys,
            'meta' => [
                'provenances' => LegalFactKey::PROVENANCES,
                'authoritative' => LegalFactKey::AUTHORITATIVE,
                'entity_kinds' => LegalEntity::KINDS,
                'entity_statuses' => LegalEntity::STATUSES,
                'establishment_kinds' => array_map(static fn (string $kind): array => [
                    'key' => $kind, ...Words::name('legal_entities.place_kinds.'.$kind),
                ], LegalEntityEstablishment::KINDS),
                'registration_kinds' => array_map(static fn (string $kind): array => [
                    'key' => $kind,
                    ...Words::name('legal_entities.registration_kinds.'.$kind),
                    'is_tax' => LegalRegistrationKind::isTax($kind),
                ], LegalRegistrationKind::KNOWN),
                'registration_statuses' => array_map(static fn (string $status): array => [
                    'key' => $status, ...Words::name('legal_entities.registration_statuses.'.$status),
                ], LegalEntityRegistration::STATUSES),
                'filing_frequencies' => array_map(static fn (string $every): array => [
                    'key' => $every, ...Words::name('legal_entities.filing_frequencies.'.$every),
                ], array_keys(FilingCycle::MONTHS)),
                // Which decisions a form may offer as what a change came of. A fact's are with its kind.
                'decided_by' => [
                    'establishment' => PlaceRegister::DECISIONS,
                    'registration' => RegistrationRegister::DECISIONS,
                    'particulars' => IdentityRegister::decisions(),
                    'transfer' => ShareTransfers::DECISIONS,
                ],
            ],
        ]);
    }

    /**
     * @param  list<LegalEntityCompany>  $links
     * @param  array{parts_off: list<string>, parts_resting: list<string>, own: array{entries: list<int>, records: list<int>}}|null  $known  the parts of the centre that are off for it and which entities keep books of their own, where that was asked for all of them at once
     * @return array<string, mixed>
     */
    private function present(LegalEntity $entity, array $links, RegistrationDisclosure $taxes, ?array $known = null): array
    {
        $nameable = $this->companies->nameableCompanyIds();
        $named = static fn (LegalEntityCompany $link): bool => in_array((int) $link->company_id, $nameable, true);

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
            'tax_identification_number' => $taxes->opensAt((int) $entity->id) ? $entity->tax_identification_number : null,
            'tax_number_withheld_because' => $taxes->why((int) $entity->id),
            'formation_date' => $entity->formation_date?->toDateString(),
            'dissolution_date' => $entity->dissolution_date?->toDateString(),
            'functional_currency' => $entity->functional_currency,
            'tax_residency_country' => $entity->tax_residency_country,
            'accent_color' => $entity->accent_color,
            'notes' => $entity->notes,
            // The parts that are closed for it, and the registers that are off and still read.
            'parts_off' => $known['parts_off'] ?? $this->parts->offForEach([(int) $entity->id])[(int) $entity->id],
            'parts_resting' => $known['parts_resting'] ?? $this->parts->offForEach([(int) $entity->id], resting: true)[(int) $entity->id],
            'fact_count' => $entity->facts_count ?? null,
            'establishment_count' => $entity->establishments_count ?? null,
            'registration_count' => $entity->registrations_count ?? null,
            // The link history, not only the live one. §5 asks for audit history and a screen that
            // shows only the current state cannot answer "what was this company before". One company
            // of an entity opens the entity, and does not say what the others are called.
            'company_links' => array_map(static fn (LegalEntityCompany $link): array => [
                'id' => (int) $link->id,
                'company_id' => (int) $link->company_id,
                'company_name' => $named($link) ? $link->company?->displayName() : null,
                'odoo_connection_id' => (int) $link->odoo_connection_id,
                'connection_name' => $named($link) ? $link->connection?->name : null,
                'link_state' => $link->link_state,
                'verified_at' => $link->verified_at?->toIso8601String(),
                'unlinked_at' => $link->unlinked_at?->toIso8601String(),
                // Written about the company, and may say its name.
                'reason' => $named($link) ? $link->reason : null,
            ], $links),
            'own_books' => self::ownBooks($entity, $links, $known['own'] ?? ReadableBooks::ownOf([(int) $entity->id])),
            // §5's four kinds of entity, said out loud rather than left for a client to infer from
            // an empty array — "no ERP" and "an ERP nobody has linked yet" are different states and
            // the onboarding screen has to tell them apart.
            'source' => $this->sourceOf($links, $entity),
        ];
    }

    /**
     * The books it keeps itself. Every figure about it is read from them where no company on Odoo is
     * confirmed as its. Once one is, they are only what was recorded over them before. Null where
     * neither is so.
     *
     * @param  list<LegalEntityCompany>  $links
     * @param  array{entries: list<int>, records: list<int>}  $own
     * @return array{are_read: bool, have_entries: bool}|null
     */
    private static function ownBooks(LegalEntity $entity, array $links, array $own): ?array
    {
        $isRead = ! $entity->isPlanned() && array_filter($links, static fn (LegalEntityCompany $link): bool => $link->isVerified()) === [];

        return $isRead || in_array((int) $entity->id, $own['records'], true)
            ? ['are_read' => $isRead, 'have_entries' => in_array((int) $entity->id, $own['entries'], true)]
            : null;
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

    /** @return list<LegalEntityCompany> */
    private function linksOf(LegalEntity $entity): array
    {
        return LegalEntityCompany::query()
            ->with(['company:id,name,display_name_override,odoo_connection_id', 'connection:id,name'])
            ->where('legal_entity_id', $entity->id)
            ->orderByDesc('id')
            ->get()
            ->all();
    }

    /**
     * A refusal that names the entity already holding a number, where the reader may see it.
     *
     * @param  list<string>  $problems
     * @param  array<string, mixed>  $given
     */
    private function refused(array $problems, array $given, ?int $except = null): JsonResponse
    {
        $response = Refusal::because($problems, 'legal_entities');
        $answer = $response->getData(true);

        if (in_array('already_registered_in_that_country:registration_number', $problems, true)) {
            $this->entities->resolveAll(request()->user());
            $answer = self::namingTheOther($answer, IdentityConflicts::holding($given, $except));
        }

        $closing = $except !== null
            && array_intersect(['a_registration_is_still_open:status', 'a_step_of_closing_is_still_open:status'], $problems) !== [];

        return $response->setData([
            ...$answer,
            // Which ones, so that whoever is closing the company knows what is left to close.
            ...($closing ? ['blocking' => EntityLifecycle::for(request()->user())->inTheWay(LifecycleCases::inTheWayOfClosing($except))] : []),
        ]);
    }

    /**
     * The same refusal, saying which company has the number, where the reader may open that company.
     *
     * @param  array<string, mixed>  $answer
     * @param  array{id: int, name: string, name_ar: ?string}|null  $holder
     * @return array<string, mixed>
     */
    private static function namingTheOther(array $answer, ?array $holder): array
    {
        if ($holder !== null) {
            $named = [];

            foreach (['en' => $holder['name'], 'ar' => $holder['name_ar'] ?? $holder['name']] as $language => $name) {
                $named[(string) __('legal_entities.problems.already_registered_in_that_country', locale: $language)]
                    = (string) __('legal_entities.problems.already_registered_by', ['name' => $name], $language);
            }

            array_walk_recursive($answer, static function (mixed &$said) use ($named): void {
                $said = is_string($said) ? $named[$said] ?? $said : $said;
            });
        }

        return $answer + ['existing' => $holder];
    }

    /** @param  array<string, mixed>  $given */
    private function numberIsTaken(array $given, ?int $except): bool
    {
        $existing = $except === null ? null : LegalEntity::query()->whereKey($except)->first();

        return in_array(
            'already_registered_in_that_country:registration_number',
            $this->directory->problemsWith($given, $existing),
            true,
        );
    }
}
