<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Domain\Legal\CrossBorder\ReadableBooks;
use App\Domain\Legal\EntityBooks;
use App\Models\CompanyTaxSetting;
use App\Models\LegalEntity;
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

        return LegalEntityRegistration::query()
            ->where('legal_entity_id', $entity->id)
            ->whereNotNull('tax_domain')
            ->with(['jurisdiction', 'authority'])
            ->orderBy('jurisdiction_id')->orderBy('tax_domain')->orderBy('effective_from')->orderBy('id')
            ->get()
            ->map(static fn (LegalEntityRegistration $row): array => [
                'id' => (int) $row->id,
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
                'evidence' => self::evidence($row, $companies, $held),
            ])
            ->values()
            ->all();
    }

    /**
     * What the owner recorded about each company's own registration, as of the day.
     *
     * @return list<array{company_id: int, company: string, country_code: string|null, state: string, registered: bool|null, from: string|null, until: string|null}>
     */
    public function statedByTheOwner(LegalEntity $entity, CarbonImmutable $on): array
    {
        $companies = DB::table('companies')->whereIn('id', $this->books->of($entity))->orderBy('id')->get(['id', 'name', 'country_code']);

        return $companies->map(static function (\stdClass $company) use ($on): array {
            $settings = CompanyTaxSetting::forCompany((int) $company->id);

            return [
                'company_id' => (int) $company->id,
                'company' => (string) $company->name,
                'country_code' => $company->country_code,
                'state' => (string) $settings->registration_state,
                // Nobody has said is not a no.
                'registered' => $settings->registration_state === CompanyTaxSetting::UNKNOWN ? null : $settings->registeredOn($on->toDateString()),
                'from' => $settings->registered_from?->toDateString(),
                'until' => $settings->registered_until?->toDateString(),
            ];
        })->values()->all();
    }

    /** Whether every company behind the entity is one this reader may open, so that the evidence is whole. */
    public function readsEveryBook(LegalEntity $entity): bool
    {
        return EntityBooks::verifiedCompanies($entity) === [] || $this->books->areWhole($entity);
    }

    public static function standsOn(LegalEntityRegistration $row, CarbonImmutable $on): string
    {
        $day = $on->toDateString();

        return match (true) {
            $row->effective_to !== null && $row->effective_to->toDateString() < $day => self::ENDED,
            $row->status !== 'active' => self::NOT_ACTIVE,
            $row->effective_from !== null && $row->effective_from->toDateString() > $day => self::NOT_YET,
            default => self::IN_FORCE,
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

        return LegalEntityRegistration::query()
            ->where('legal_entity_id', $row->legal_entity_id)
            ->where('jurisdiction_id', $row->jurisdiction_id)
            ->where('tax_domain', $domain)
            ->whereIn('status', ['active', 'suspended'])
            ->when($row->exists, static fn ($q) => $q->whereKeyNot($row->getKey()))
            ->when($row->effective_to !== null, static fn ($q) => $q->where(static fn ($at) => $at
                ->whereNull('effective_from')->orWhereDate('effective_from', '<=', $row->effective_to->toDateString())))
            ->when($row->effective_from !== null, static fn ($q) => $q->where(static fn ($at) => $at
                ->whereNull('effective_to')->orWhereDate('effective_to', '>=', $row->effective_from->toDateString())))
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
     * @param  Collection<string, Collection<int, array{country: string, number: string, company_id: int, company: string, where: string, name: string|null}>>  $held
     * @return array{state: string, held_by: list<array{company_id: int, company: string, where: string, name: string|null}>}
     */
    private static function evidence(LegalEntityRegistration $row, array $companies, Collection $held): array
    {
        $there = $held->get((string) $row->jurisdiction?->country_code, collect());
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
            'held_by' => $matching->map(static fn (array $one): array => array_diff_key($one, ['country' => true, 'number' => true]))->all(),
        ];
    }

    /**
     * The numbers the companies' own records carry, by the country each is for.
     *
     * @param  list<int>  $companies
     * @return Collection<string, Collection<int, array{country: string, number: string, company_id: int, company: string, where: string, name: string|null}>>
     */
    private static function numbersHeld(array $companies): Collection
    {
        $own = DB::table('companies')
            ->whereIn('id', $companies)->whereNotNull('vat')->whereNotNull('country_code')
            ->orderBy('id')->get(['id', 'name', 'country_code', 'vat'])
            ->map(static fn (\stdClass $row): array => [
                'country' => (string) $row->country_code, 'number' => (string) $row->vat,
                'company_id' => (int) $row->id, 'company' => (string) $row->name, 'where' => 'company', 'name' => null,
            ]);

        $abroad = DB::table('fiscal_positions as p')
            ->join('companies as c', 'c.id', '=', 'p.company_id')
            ->whereIn('p.company_id', $companies)
            ->whereNull('p.removed_at')->where('p.active', true)
            ->whereNotNull('p.foreign_vat')->whereNotNull('p.country_code')
            ->orderBy('p.id')->get(['p.company_id', 'c.name as company', 'p.name', 'p.country_code', 'p.foreign_vat'])
            ->map(static fn (\stdClass $row): array => [
                'country' => (string) $row->country_code, 'number' => (string) $row->foreign_vat,
                'company_id' => (int) $row->company_id, 'company' => (string) $row->company, 'where' => 'fiscal_position', 'name' => (string) $row->name,
            ]);

        return $own->concat($abroad)
            ->filter(static fn (array $one): bool => self::normalised($one['number']) !== '')
            ->groupBy(static fn (array $one): string => strtoupper($one['country']));
    }
}
