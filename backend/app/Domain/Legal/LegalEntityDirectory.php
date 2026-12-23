<?php

declare(strict_types=1);

namespace App\Domain\Legal;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Models\Company;
use App\Models\LegalEntity;
use App\Models\LegalEntityCompany;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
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
        // registered entities sharing a number on one register, and a unique-index violation reaches
        // the owner as a 500 with a constraint name in it. Reported here so the answer is a sentence
        // instead.
        //
        // One register, and not one country: two free zones each number their own companies from one.
        // Where either entity does not say which register it is on, the same number in the same
        // country is taken to be the same company until somebody says otherwise.
        //
        // The query is **unscoped on purpose**, because the index is: the conflicting entity is
        // often one this reader cannot see, and that is precisely the case a 500 would have hidden.
        // The problem key names no entity and the message says nothing about which one — only that
        // this number is already claimed. A registration number is a government-issued public
        // identifier, and that this installation already holds it is what the owner needs in order
        // to resolve a genuine duplicate; who holds it is not.
        $registration = $attributes['registration_number'] ?? $existing?->registration_number ?? null;
        $register = $attributes['jurisdiction_id'] ?? $existing?->jurisdiction_id ?? null;

        if ($registration !== null && trim((string) $registration) !== '' && $country !== '') {
            $taken = LegalEntity::query()
                ->withoutLegalEntityScope()
                ->where('country_code', '=', mb_strtoupper(trim($country)))
                ->where('registration_number', '=', trim((string) $registration))
                ->when(is_numeric($register), fn ($q) => $q->where(
                    fn ($same) => $same->whereNull('jurisdiction_id')->orWhere('jurisdiction_id', (int) $register),
                ))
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
     * Those of these Odoo companies that the reader holds and nobody has claimed for an entity.
     *
     * Asked of every entity, as `propose()` asks it: a page that is narrowed to one company would
     * otherwise offer the companies of all the others, and each would be refused.
     *
     * @param  list<int>  $companyIds
     * @return list<int>
     */
    public function unclaimed(array $companyIds): array
    {
        $held = array_filter($companyIds, fn (int $id): bool => $this->companies->isGranted($id));
        $claimed = LegalEntityCompany::query()->withoutLegalEntityScope()
            ->whereIn('company_id', $held)->live()
            ->pluck('company_id')->map(intval(...))->all();

        return array_values(array_diff($held, $claimed));
    }

    /** @return Collection<int, Company> the active companies on Odoo that nobody has made a record for, by name */
    public function unclaimedCompanies(): Collection
    {
        $active = Company::query()->where('is_active', true)->pluck('id')->map(intval(...))->all();

        return Company::query()->whereKey($this->unclaimed($active))->orderBy('name')->get();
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
     * That legal person's link, where the caller reaches it and its company, or null.
     *
     * Both numbers, because verifying a link hands every reader of the company the legal person's
     * records. Somebody who holds two of them and has one open must not grant the other by a number.
     *
     * And the company, because ending a link takes the legal person away from everybody who reads
     * it through that company, and one of its companies is enough to open the legal person. A
     * company the owner closed or took out of view is still theirs to take off.
     */
    private function reachableLink(int $entityId, int $linkId): ?LegalEntityCompany
    {
        /** @var LegalEntityCompany|null $link */
        $link = LegalEntityCompany::query()->whereKey($linkId)->where('legal_entity_id', $entityId)
            ->whereIn('company_id', $this->companies->nameableCompanyIds())
            ->first();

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
    public function writable(array $attributes): array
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
