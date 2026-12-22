<?php

declare(strict_types=1);

namespace App\Domain\Legal;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Models\Company;
use App\Models\LegalEntity;
use App\Models\LegalEntityCompany;
use App\Models\LegalEntityFact;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Creating, editing and linking V4 §5's legal entities.
 *
 * Every method takes the resolved scopes and refuses anything outside them, the way
 * `PlanningAssumptionLog` (in `Domain\Intelligence\CashFlow`) does for cash-flow assumptions and
 * for the same reason V3 §58 gave: a request body naming an id is a request, not an authority, and
 * the one place that knows what a caller may reach is the context the middleware resolved. Putting
 * the check here rather than in the controller means an import, a console command and a future AI
 * proposal all pass through it.
 *
 * ## Linking needs both scopes at once, which is why it lives here
 *
 * A link joins a legal entity to an Odoo company. The entity is in `LegalEntityContext`, the company
 * is in `CompanyContext`, and a writer must hold **both** — §29: "Intercompany links require access
 * to both sides." A controller holding one context could check only half, and the half it could not
 * check is the one that matters: linking somebody else's company to an entity you control would
 * hand you their mirrored financial evidence as your own legal evidence.
 *
 * ## Nothing here verifies its own link
 *
 * `propose()` records a claim; `verify()` is a separate act by a person holding
 * `legal.manage_entities` and carrying recent re-authentication. §5 asks for "explicit verified
 * linking/unlinking", and the two-step shape is what makes the AI's proposal in §7 safe to allow:
 * a model may write the claim and can never write the confirmation, because `verified_by` is a user
 * id and a model does not have one.
 */
final class LegalEntityDirectory
{
    public function __construct(
        private readonly LegalEntityContext $entities,
        private readonly CompanyContext $companies,
    ) {}

    /**
     * What is wrong with a proposed entity, or an empty list.
     *
     * Problems rather than an exception, so a form shows all of them at once and an import reports
     * every bad row instead of stopping at the first — the same shape as the handset's
     * `draftUserProblems()` and {@see LegalFactKey::problemsWith()}.
     *
     * @param  array<string, mixed>  $attributes
     * @return list<string>
     */
    public function problemsWith(array $attributes, ?LegalEntity $existing = null): array
    {
        $problems = [];

        $name = trim((string) ($attributes['name'] ?? $existing?->name ?? ''));

        if ($name === '') {
            $problems[] = 'missing:name';
        }

        $country = (string) ($attributes['country_code'] ?? $existing?->country_code ?? '');

        if ($country === '') {
            $problems[] = 'missing:country_code';
        } elseif (preg_match('/^[A-Za-z]{2}$/', trim($country)) !== 1) {
            // Case-insensitive, because `writable()` uppercases on the way in. Checking for
            // uppercase here would have refused `us` from a client that lets somebody type the
            // country — a rejection the owner could do nothing about, since the field the form
            // shows is the one this refuses.
            $problems[] = 'not_a_country_code:country_code';
        }

        $kind = (string) ($attributes['kind'] ?? $existing?->kind ?? LegalEntity::KIND_REGISTERED);

        if (! in_array($kind, LegalEntity::KINDS, true)) {
            $problems[] = 'unknown:kind';
        }

        $status = (string) ($attributes['status'] ?? $existing?->status ?? 'active');

        if (! in_array($status, LegalEntity::STATUSES, true)) {
            $problems[] = 'unknown:status';
        }

        // §5 forbids dummy identifiers, and the database refuses this too. Reported here as well so
        // the owner is told what is wrong rather than meeting a constraint violation.
        if ($kind === LegalEntity::KIND_PLANNED) {
            foreach (['registration_number', 'tax_identification_number'] as $field) {
                $value = $attributes[$field] ?? $existing?->{$field} ?? null;

                if ($value !== null && $value !== '') {
                    $problems[] = 'planned_entity_cannot_be_registered:'.$field;
                }
            }
        }

        // §30: "detect identity conflicts". `legal_entities_registration_unique` already refuses two
        // registered entities sharing a registration number in one country, and a unique-index
        // violation reaches the owner as a 500 with a constraint name in it. Reported here so the
        // answer is a sentence instead.
        //
        // The query is **unscoped on purpose**, because the index is: the conflicting entity is
        // often one this reader cannot see, and that is precisely the case a 500 would have hidden.
        // The problem key names no entity and the message says nothing about which one — only that
        // this number is already claimed. A registration number is a government-issued public
        // identifier, and that this installation already holds it is what the owner needs in order
        // to resolve a genuine duplicate; who holds it is not.
        $registration = $attributes['registration_number'] ?? $existing?->registration_number ?? null;

        if ($registration !== null && trim((string) $registration) !== '' && $country !== '') {
            $taken = LegalEntity::query()
                ->withoutLegalEntityScope()
                ->where('country_code', '=', mb_strtoupper(trim($country)))
                ->where('registration_number', '=', trim((string) $registration))
                ->when($existing !== null, fn ($q) => $q->whereKeyNot($existing?->id))
                ->exists();

            if ($taken) {
                $problems[] = 'already_registered_in_that_country:registration_number';
            }
        }

        // The two halves of dissolution. The database holds this as well; both say so because a
        // constraint violation is not a message anybody can act on.
        $dissolved = $status === 'dissolved';
        $dissolutionDate = $attributes['dissolution_date'] ?? $existing?->dissolution_date;

        if ($dissolved && ($dissolutionDate === null || $dissolutionDate === '')) {
            $problems[] = 'missing:dissolution_date';
        }

        if (! $dissolved && $dissolutionDate !== null && $dissolutionDate !== '') {
            $problems[] = 'not_dissolved_but_dated:dissolution_date';
        }

        foreach (['functional_currency' => 3, 'tax_residency_country' => 2] as $field => $length) {
            $value = $attributes[$field] ?? null;

            if ($value === null || $value === '') {
                continue;
            }

            if (preg_match('/^[A-Za-z]{'.$length.'}$/', trim((string) $value)) !== 1) {
                $problems[] = 'malformed:'.$field;
            }
        }

        return array_values(array_unique($problems));
    }

    /**
     * Create an entity.
     *
     * The creator is granted direct access immediately, even when they are not the owner. Without
     * it a member of staff holding `legal.manage_entities` could create a standalone entity and
     * then not be able to see it: it reaches no company, so no derived grant covers it, and
     * `LegalEntityContext` would exclude the row from the next request. Failing closed is right in
     * general and absurd here, so the grant is part of the act rather than a second step somebody
     * has to remember.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes, User $by): LegalEntity
    {
        return DB::transaction(function () use ($attributes, $by): LegalEntity {
            /** @var LegalEntity $entity */
            $entity = LegalEntity::query()->withoutLegalEntityScope()->create(
                $this->writable($attributes) + ['created_by' => $by->id],
            );

            if (! $by->is_owner) {
                DB::table('user_legal_entity_access')->insertOrIgnore([
                    'user_id' => $by->id,
                    'legal_entity_id' => $entity->id,
                    'granted_by' => $by->id,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            return $entity;
        });
    }

    /**
     * Edit an entity the caller reaches. Null when they do not reach it.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function update(int $entityId, array $attributes, User $by): ?LegalEntity
    {
        if (! $this->entities->allows($entityId)) {
            return null;
        }

        $entity = LegalEntity::query()->whereKey($entityId)->first();

        if ($entity === null) {
            return null;
        }

        $entity->forceFill($this->writable($attributes))->save();

        return $entity->fresh();
    }

    /**
     * Claim that a company and a legal entity are the same legal person.
     *
     * Refuses unless the caller reaches **both** sides, and unless the company is free: the partial
     * unique index would refuse a second live link anyway, and catching it here turns a constraint
     * violation into an answer the screen can show.
     *
     * @return array{0: ?LegalEntityCompany, 1: list<string>}
     */
    public function propose(int $entityId, int $companyId, User $by, ?string $reason = null): array
    {
        if (! $this->entities->allows($entityId)) {
            return [null, ['unknown:legal_entity']];
        }

        if (! $this->companies->isGranted($companyId)) {
            // Phrased as "unknown" rather than "forbidden" on purpose. A refusal that distinguishes
            // a company the caller may not reach from one that does not exist is a disclosure about
            // the other reader's data, which is what §29 means by "Prevent cross-company disclosure
            // via ... error messages".
            return [null, ['unknown:company']];
        }

        // `companies` carries no global scope — it is the table the company scope is derived
        // from — so this is a plain read, and `isGranted()` above is the whole of the check.
        $company = Company::query()->whereKey($companyId)->first();

        if ($company === null) {
            return [null, ['unknown:company']];
        }

        $live = LegalEntityCompany::query()
            ->withoutLegalEntityScope()
            ->where('company_id', $companyId)
            ->live()
            ->first();

        if ($live !== null) {
            return [null, [
                (int) $live->legal_entity_id === $entityId
                    ? 'already_linked'
                    : 'company_belongs_to_another_legal_entity',
            ]];
        }

        /** @var LegalEntityCompany $link */
        $link = LegalEntityCompany::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entityId,
            'company_id' => $companyId,
            'odoo_connection_id' => $company->odoo_connection_id,
            'link_state' => LegalEntityCompany::PROPOSED,
            'proposed_by' => $by->id,
            'proposed_at' => CarbonImmutable::now(),
            'reason' => $reason,
        ]);

        return [$link, []];
    }

    /**
     * Confirm a claim. The act that actually grants anything.
     *
     * @return array{0: ?LegalEntityCompany, 1: list<string>}
     */
    public function verify(int $entityId, int $linkId, User $by): array
    {
        $link = $this->reachableLink($entityId, $linkId);

        if ($link === null) {
            return [null, ['unknown:link']];
        }

        if ($link->link_state !== LegalEntityCompany::PROPOSED) {
            return [null, ['not_proposed']];
        }

        if (! $this->companies->isGranted((int) $link->company_id)) {
            return [null, ['unknown:company']];
        }

        $link->forceFill([
            'link_state' => LegalEntityCompany::VERIFIED,
            'verified_by' => $by->id,
            'verified_at' => CarbonImmutable::now(),
        ])->save();

        return [$link->fresh(), []];
    }

    /**
     * Take a claim back, or end a verified link.
     *
     * The row stays. §5 asks for audit history, and a deleted link is a company that was once
     * somebody else's legal entity with nothing left to say so.
     *
     * @return array{0: ?LegalEntityCompany, 1: list<string>}
     */
    public function unlink(int $entityId, int $linkId, User $by, ?string $reason = null): array
    {
        $link = $this->reachableLink($entityId, $linkId);

        if ($link === null) {
            return [null, ['unknown:link']];
        }

        if (! in_array($link->link_state, LegalEntityCompany::LIVE, true)) {
            return [null, ['not_linked']];
        }

        $link->forceFill([
            'link_state' => LegalEntityCompany::UNLINKED,
            'unlinked_by' => $by->id,
            'unlinked_at' => CarbonImmutable::now(),
            'reason' => $reason ?? $link->reason,
        ])->save();

        return [$link->fresh(), []];
    }

    /**
     * Record a dated fact. Supersedes the row it replaces rather than editing it.
     *
     * @param  array<string, mixed>  $value
     * @return array{0: ?LegalEntityFact, 1: list<string>}
     */
    public function recordFact(
        int $entityId,
        string $key,
        array $value,
        string $provenance,
        string $effectiveFrom,
        User $by,
        ?int $supersedes = null,
        ?string $sourceNote = null,
        ?string $confidence = null,
    ): array {
        if (! $this->entities->allows($entityId)) {
            return [null, ['unknown:legal_entity']];
        }

        $problems = LegalFactKey::problemsWith($key, $value);

        if (! in_array($provenance, LegalFactKey::PROVENANCES, true)) {
            $problems[] = 'unknown:provenance';
        }

        // A person recording a fact through this service is asserting or verifying it. Nothing here
        // may write `ai_proposed`: that provenance means "a model extracted this and no person has
        // looked", and a human-initiated write carrying it would be a false statement about where
        // the fact came from — the one thing §5's four-way split exists to prevent. The extraction
        // pipeline in M7 writes proposals through its own path, with no user attached.
        if ($provenance === LegalFactKey::AI_PROPOSED) {
            $problems[] = 'not_recordable_by_a_person:ai_proposed';
        }

        if ($problems !== []) {
            return [null, array_values(array_unique($problems))];
        }

        return [DB::transaction(function () use (
            $entityId, $key, $value, $provenance, $effectiveFrom, $by, $supersedes, $sourceNote, $confidence
        ): LegalEntityFact {
            $now = CarbonImmutable::now();

            /** @var LegalEntityFact $fact */
            $fact = LegalEntityFact::query()->withoutLegalEntityScope()->create([
                'legal_entity_id' => $entityId,
                'fact_key' => $key,
                'value' => $value,
                'provenance' => $provenance,
                'confidence' => $confidence,
                'effective_from' => $effectiveFrom,
                'recorded_at' => $now,
                'recorded_by' => $by->id,
                'source_note' => $sourceNote,
                'verified_by' => $provenance === LegalFactKey::VERIFIED ? $by->id : null,
                'verified_at' => $provenance === LegalFactKey::VERIFIED ? $now : null,
            ]);

            if ($supersedes !== null) {
                // Scoped to the same entity, so a caller cannot close a fact belonging to another
                // entity by naming its id — the scope on the model would already refuse an entity
                // out of scope, and this refuses one in scope but not the one being written.
                LegalEntityFact::query()
                    ->where('legal_entity_id', $entityId)
                    ->whereKey($supersedes)
                    ->whereNull('superseded_by_id')
                    ->update([
                        'superseded_by_id' => $fact->id,
                        'effective_to' => CarbonImmutable::parse($effectiveFrom)->subDay()->toDateString(),
                        'updated_at' => $now,
                    ]);
            }

            return $fact;
        }), []];
    }

    /**
     * Whether an entity's recorded shareholdings add up, as of a date.
     *
     * §5 asks for "dated ownership percentages", and a cap table summing to 140% is the error that
     * is obvious row by row and invisible in a total. Reported rather than refused: a partial cap
     * table is a legitimate intermediate state during onboarding, and refusing the second
     * shareholder because the first does not yet sum to 100 would make the table unenterable. The
     * Control Tower reads this as a data-completeness signal, which is §4's "data completeness"
     * rather than a validation error.
     *
     * Returns null when the entity records no shareholding at all: nothing to add up is not the
     * same as adding up wrongly, and §9's rule that unknown is not compliant applies here too.
     *
     * @return array{total: string, problem: ?string}|null
     */
    public function shareholdingTotal(int $entityId, ?CarbonImmutable $asOf = null): ?array
    {
        if (! $this->entities->allows($entityId)) {
            return null;
        }

        $on = ($asOf ?? CarbonImmutable::now())->toDateString();

        $rows = LegalEntityFact::query()
            ->where('legal_entity_id', $entityId)
            ->ofKind(LegalFactKey::SHAREHOLDER)
            ->authoritative()
            ->current()
            ->effectiveOn($on)
            ->get();

        if ($rows->isEmpty()) {
            return null;
        }

        // bcmath, not floats. The platform's own rule, and a cap table is exactly where three
        // holdings of 33.33 must not come to 99.99000000000001.
        $total = '0';

        foreach ($rows as $row) {
            $total = bcadd($total, (string) ($row->value['percentage'] ?? '0'), 4);
        }

        $problem = null;

        if (bccomp($total, '100', 4) > 0) {
            $problem = 'over_one_hundred';
        } elseif (bccomp($total, '100', 4) < 0) {
            $problem = 'under_one_hundred';
        }

        return ['total' => $total, 'problem' => $problem];
    }

    /**
     * That legal person's link, where the caller reaches it, or null.
     *
     * Both numbers, because verifying a link hands every reader of the company the legal person's
     * records. Somebody who holds two of them and has one open must not grant the other by a number.
     */
    private function reachableLink(int $entityId, int $linkId): ?LegalEntityCompany
    {
        /** @var LegalEntityCompany|null $link */
        $link = LegalEntityCompany::query()->whereKey($linkId)->where('legal_entity_id', $entityId)->first();

        return $link;
    }

    /**
     * The attributes a caller may set, which is not every column.
     *
     * `created_by` is set once by `create()`. The link-state columns belong to the link table.
     * Whitelisted rather than guarded, because `$guarded = ['id']` on the model means a request
     * body naming any other column would be honoured.
     *
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    private function writable(array $attributes): array
    {
        $allowed = [
            'kind', 'status', 'name', 'name_ar', 'short_name', 'country_code', 'jurisdiction_id',
            'entity_form', 'registration_number', 'tax_identification_number', 'formation_date',
            'dissolution_date', 'functional_currency', 'tax_residency_country', 'accent_color',
            'notes',
        ];

        $writable = array_intersect_key($attributes, array_flip($allowed));

        foreach (['name', 'name_ar', 'short_name', 'entity_form', 'registration_number', 'tax_identification_number', 'notes'] as $text) {
            if (array_key_exists($text, $writable) && is_string($writable[$text])) {
                $trimmed = trim($writable[$text]);
                $writable[$text] = $trimmed === '' ? null : $trimmed;
            }
        }

        foreach (['country_code', 'functional_currency', 'tax_residency_country'] as $code) {
            if (array_key_exists($code, $writable) && is_string($writable[$code])) {
                $writable[$code] = strtoupper(trim($writable[$code])) ?: null;
            }
        }

        return $writable;
    }
}
