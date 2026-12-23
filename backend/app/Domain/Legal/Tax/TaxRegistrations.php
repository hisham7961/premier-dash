<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Domain\Legal\CrossBorder\ReadableBooks;
use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Profile\RecordHistory;
use App\Models\CompanyTaxSetting;
use App\Models\CompanyTaxSettingVersion;
use App\Models\LegalEntity;
use App\Models\LegalEntityChange;
use App\Models\LegalEntityRegistration;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Where an entity is registered for which tax on a day, and whether Odoo's own record bears it out.
 *
 * The register is the one onboarding writes. This reads the rows of it that are about a tax, and
 * sets each beside the numbers the entity's companies keep: the company's own number for its own
 * country, and the number a fiscal position carries for another. A number that is not found there is
 * said and corrected nowhere, because which of the two is mistyped is not something to guess.
 *
 * Whether a *company* was registered on a day is what its owner recorded about it, and only
 * `CompanyTaxSetting::registeredOn()` answers that. It is shown beside this and never worked out
 * again from it.
 */
final readonly class TaxRegistrations
{
    /** Where a registration stands on the day asked about. */
    public const IN_FORCE = 'in_force';

    public const NOT_YET = 'not_yet';

    public const ENDED = 'ended';

    /** Applied for, suspended or taken off, and the dates do not say when. */
    public const NOT_ACTIVE = 'not_active';

    /** Whether the number is one Odoo holds. */
    public const BORNE_OUT = 'borne_out';

    public const ANOTHER_IS_HELD = 'another_number_is_held';

    public const NONE_IS_HELD = 'no_number_is_held';

    public const NO_NUMBER = 'no_number_recorded';

    public const NO_BOOKS = 'no_books_to_check';

    public function __construct(private ReadableBooks $books) {}

    /** @return list<array<string, mixed>> */
    public function of(LegalEntity $entity, CarbonImmutable $on): array
    {
        $companies = $this->books->of($entity);
        $held = self::numbersHeld($companies);

        // A row says what is true today. What was changed after the day asked about is put back.
        $then = RecordHistory::differencesForAll((int) $entity->id, LegalEntityChange::REGISTRATION, $on->toDateString());

        return LegalEntityRegistration::query()
            ->where('legal_entity_id', $entity->id)
            ->whereNotNull('tax_domain')
            ->with(['jurisdiction', 'authority'])
            ->orderBy('jurisdiction_id')->orderBy('tax_domain')->orderBy('effective_from')->orderBy('id')
            ->get()
            ->each(static fn (LegalEntityRegistration $row) => $row->forceFill($then[(int) $row->id] ?? []))
            ->map(static fn (LegalEntityRegistration $row): array => [
                'id' => (int) $row->id,
                'kind' => TaxRecordKind::named(TaxRecordKind::ofRegistration(self::standsOn($row, $on))),
                'domain' => $row->tax_domain,
                'label' => TaxDomain::label((string) $row->tax_domain),
                'label_ar' => TaxDomain::labelAr((string) $row->tax_domain),
                'jurisdiction' => $row->jurisdiction === null ? null : [
                    'id' => (int) $row->jurisdiction->id, 'code' => $row->jurisdiction->code, 'level' => $row->jurisdiction->level,
                    'name' => $row->jurisdiction->name, 'name_ar' => $row->jurisdiction->name_ar,
                ],
                'authority' => $row->authority === null ? null : [
                    'id' => (int) $row->authority->id, 'name' => $row->authority->name, 'name_ar' => $row->authority->name_ar,
                ],
                'number' => $row->number,
                'status' => $row->status,
                'stands' => self::standsOn($row, $on),
                'registered_on' => $row->registered_on?->toDateString(),
                'effective_from' => $row->effective_from?->toDateString(),
                'effective_to' => $row->effective_to?->toDateString(),
                'filing_period_days' => $row->filing_period_days,
                'filing_frequency' => $row->filing_frequency,
                'filing_periods_from' => $row->filing_periods_from?->toDateString(),
                'verified' => $row->provenance === LegalFactKey::VERIFIED,
                'files_as_a_group' => (bool) $row->group_registration,
                'evidence' => self::evidence($row, $companies, $held),
            ])
            ->values()
            ->all();
    }

    /**
     * What the owner recorded about each company's own registration, as of the day, and the
     * registrations they had recorded before and wrote over.
     *
     * @return list<array{company_id: int, company: string, country_code: string|null, state: string, registered: bool|null, kind: array<string, string>|null, from: string|null, until: string|null, before: list<array<string, mixed>>}>
     */
    public function statedByTheOwner(LegalEntity $entity, CarbonImmutable $on): array
    {
        $companies = DB::table('companies')->whereIn('id', $this->books->of($entity))->orderBy('id')->get(['id', 'name', 'country_code']);

        return $companies->map(static function (\stdClass $company) use ($on): array {
            $settings = CompanyTaxSetting::forCompany((int) $company->id);
            $registered = $settings->registeredOn($on->toDateString());

            return [
                'company_id' => (int) $company->id,
                'company' => (string) $company->name,
                'country_code' => $company->country_code,
                'state' => (string) $settings->registration_state,
                // Nobody has said is not a no.
                'registered' => $settings->registration_state === CompanyTaxSetting::UNKNOWN ? null : $registered,
                'kind' => $settings->registration_state !== CompanyTaxSetting::REGISTERED ? null
                    : TaxRecordKind::named($registered ? TaxRecordKind::ACTIVE_REGISTRATION : TaxRecordKind::INACTIVE_REGISTRATION),
                'from' => $settings->registered_from?->toDateString(),
                'until' => $settings->registered_until?->toDateString(),
                'before' => array_map(static fn (array $one): array => [
                    'kind' => TaxRecordKind::named(TaxRecordKind::INACTIVE_REGISTRATION), ...$one,
                ], CompanyTaxSettingVersion::registrationsBefore((int) $company->id, $settings)),
            ];
        })->values()->all();
    }

    /** Whether every company behind the entity is one this reader may open, so that the evidence is whole. */
    public function readsEveryBook(LegalEntity $entity): bool
    {
        return EntityBooks::verifiedCompanies($entity) === [] || $this->books->areWhole($entity);
    }

    /** Given the row as it stood that day, which is what its status is of. */
    public static function standsOn(LegalEntityRegistration $row, CarbonImmutable $on): string
    {
        $day = $on->toDateString();

        return match (true) {
            $row->effective_to !== null && $row->effective_to->toDateString() < $day => self::ENDED,
            in_array($row->status, ['pending', 'suspended'], true) => self::NOT_ACTIVE,
            // Taken off the register with no day given, so no day can be said to be inside it.
            $row->status !== 'active' && $row->effective_to === null => self::NOT_ACTIVE,
            $row->coveredOn($day) => self::IN_FORCE,
            default => self::NOT_YET,
        };
    }

    /**
     * Another registration of the same entity for the same tax in the same place that shares a day
     * with this one. The database refuses the second; this says so first, in time to be told.
     */
    public static function overlapping(LegalEntityRegistration $row): ?LegalEntityRegistration
    {
        $domain = $row->tax_domain ?? TaxDomain::ofRegistration((string) $row->kind);

        if ($domain === null || $row->jurisdiction_id === null || ! in_array($row->status ?? 'active', ['active', 'suspended'], true)) {
            return null;
        }

        $from = ($row->effective_from ?? $row->registered_on)?->toDateString();
        $until = $row->effective_to?->toDateString();

        return LegalEntityRegistration::query()
            ->where('legal_entity_id', $row->legal_entity_id)
            ->where('jurisdiction_id', $row->jurisdiction_id)
            ->where('tax_domain', $domain)
            ->whereIn('status', ['active', 'suspended'])
            ->when($row->exists, static fn ($q) => $q->whereKeyNot($row->getKey()))
            ->when($until !== null, static fn ($q) => $q
                ->whereRaw('coalesce(effective_from, registered_on, ?::date) <= ?', [$until, $until]))
            ->when($from !== null, static fn ($q) => $q
                ->where(static fn ($at) => $at->whereNull('effective_to')->orWhereDate('effective_to', '>=', $from)))
            ->orderBy('id')
            ->first();
    }

    /** One number, however somebody spaced it. */
    public static function normalised(?string $number): string
    {
        return strtoupper((string) preg_replace('/[^\p{L}\p{N}]+/u', '', (string) $number));
    }

    /**
     * @param  list<int>  $companies
     * @param  Collection<string, Collection<int, array{country: string, number: string, company_id: int, company: string, where: string, name: string|null, position_id: int|null}>>  $held
     * @return array{state: string, held_by: list<array{company_id: int, company: string, where: string, name: string|null}>}
     */
    private static function evidence(LegalEntityRegistration $row, array $companies, Collection $held): array
    {
        $there = $held->get((string) $row->jurisdiction?->country_code, collect());
        // Where somebody said which fiscal position bears it out, that one is asked and no other.
        $named = $there->where('position_id', $row->fiscal_position_id)->values();
        $there = $row->fiscal_position_id === null || $named->isEmpty() ? $there : $named;
        $number = self::normalised($row->number);
        $matching = $there->filter(static fn (array $one): bool => $number !== '' && self::normalised($one['number']) === $number)->values();

        return [
            'state' => match (true) {
                $number === '' => self::NO_NUMBER,
                $companies === [] => self::NO_BOOKS,
                $matching->isNotEmpty() => self::BORNE_OUT,
                $there->isNotEmpty() => self::ANOTHER_IS_HELD,
                default => self::NONE_IS_HELD,
            },
            'held_by' => $matching->map(static fn (array $one): array => array_diff_key($one, ['country' => true, 'number' => true, 'position_id' => true]))->all(),
        ];
    }

    /**
     * The numbers the companies' own records carry, by the country each is for.
     *
     * @param  list<int>  $companies
     * @return Collection<string, Collection<int, array{country: string, number: string, company_id: int, company: string, where: string, name: string|null, position_id: int|null}>>
     */
    private static function numbersHeld(array $companies): Collection
    {
        $own = DB::table('companies')
            ->whereIn('id', $companies)->whereNotNull('vat')->whereNotNull('country_code')
            ->orderBy('id')->get(['id', 'name', 'country_code', 'vat'])
            ->map(static fn (\stdClass $row): array => [
                'country' => (string) $row->country_code, 'number' => (string) $row->vat,
                'company_id' => (int) $row->id, 'company' => (string) $row->name, 'where' => 'company', 'name' => null, 'position_id' => null,
            ]);

        $abroad = DB::table('fiscal_positions as p')
            ->join('companies as c', 'c.id', '=', 'p.company_id')
            ->whereIn('p.company_id', $companies)
            ->whereNull('p.removed_at')->where('p.active', true)
            ->whereNotNull('p.foreign_vat')->whereNotNull('p.country_code')
            ->orderBy('p.id')->get(['p.id', 'p.company_id', 'c.name as company', 'p.name', 'p.country_code', 'p.foreign_vat'])
            ->map(static fn (\stdClass $row): array => [
                'country' => (string) $row->country_code, 'number' => (string) $row->foreign_vat,
                'company_id' => (int) $row->company_id, 'company' => (string) $row->company, 'where' => 'fiscal_position', 'name' => (string) $row->name,
                'position_id' => (int) $row->id,
            ]);

        return $own->concat($abroad)
            ->filter(static fn (array $one): bool => self::normalised($one['number']) !== '')
            ->groupBy(static fn (array $one): string => strtoupper($one['country']));
    }
}
