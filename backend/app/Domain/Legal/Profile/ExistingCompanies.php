<?php

declare(strict_types=1);

namespace App\Domain\Legal\Profile;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Legal\LegalEntityDirectory;
use App\Models\Company;
use App\Models\LegalEntity;
use App\Models\LegalEntityCompany;
use App\Models\LegalOnboarding;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * A legal record for each company that was here before there were any.
 *
 * It takes three things from Odoo: what the company is called, the country it says it is in and
 * the currency of its books. Where it is registered, its numbers and who owns it are not taken from
 * there, because Odoo's labels were typed for invoices. That the two are one company is proposed
 * and waits for a person, so no figure moves and no duty follows until somebody has said yes.
 *
 * Nothing about the company, about who may see it or about what anybody chose is written to. What
 * this adds can be taken away again for as long as nobody has worked on it.
 */
final class ExistingCompanies
{
    public const NEW = 'new';

    public const ALREADY_THERE = 'already_there';

    public const NO_COUNTRY = 'no_country';

    /** Two companies here with one tax number, or one that a record here already carries. */
    public const SAME_NUMBER = 'same_number';

    /** Somebody ended the link between this company and a record. A command does not make it again. */
    public const TAKEN_APART = 'taken_apart';

    public function __construct(
        private readonly LegalEntityContext $entities,
        private readonly LegalEntityDirectory $directory,
    ) {}

    /**
     * What would be done with each company, and why not where nothing would.
     *
     * @return list<array{company: Company, outcome: string, with: list<string>}>
     */
    public function plan(): array
    {
        $companies = Company::query()->where('is_active', true)->orderBy('id')->get();
        $links = LegalEntityCompany::query()->whereIn('company_id', $companies->modelKeys())->get()->groupBy('company_id');
        $byNumber = $companies->filter(static fn (Company $company): bool => self::numberOf($company) !== null)
            ->groupBy(static fn (Company $company): string => (string) self::numberOf($company));
        $onRecord = LegalEntity::query()->whereNotNull('tax_identification_number')->get(['id', 'name', 'country_code', 'tax_identification_number'])
            ->groupBy(static fn (LegalEntity $entity): string => self::key((string) $entity->country_code, (string) $entity->tax_identification_number));

        return $companies->toBase()->map(static function (Company $company) use ($links, $byNumber, $onRecord): array {
            $held = $links->get($company->id, new Collection);
            $number = self::numberOf($company);
            $same = $number === null ? [] : [
                ...$byNumber->get($number, new Collection)->reject(static fn (Company $other): bool => $other->is($company))->pluck('name')->all(),
                ...$onRecord->get($number, new Collection)->pluck('name')->all(),
            ];

            $outcome = match (true) {
                $held->contains(static fn (LegalEntityCompany $link): bool => in_array($link->link_state, LegalEntityCompany::LIVE, true)) => self::ALREADY_THERE,
                $held->isNotEmpty() => self::TAKEN_APART,
                trim((string) $company->country_code) === '' => self::NO_COUNTRY,
                $same !== [] => self::SAME_NUMBER,
                default => self::NEW,
            };

            return ['company' => $company, 'outcome' => $outcome, 'with' => $outcome === self::SAME_NUMBER ? $same : []];
        })->values()->all();
    }

    /**
     * Bring in the ones that are new, in the name of a person who may.
     *
     * @return list<LegalEntity>
     */
    public function bringIn(User $by): array
    {
        return DB::transaction(function () use ($by): array {
            // Two of these at once would each find the same companies new.
            DB::statement('LOCK TABLE legal_entity_companies IN SHARE ROW EXCLUSIVE MODE');
            $made = [];

            foreach ($this->plan() as ['company' => $company, 'outcome' => $outcome]) {
                if ($outcome !== self::NEW) {
                    continue;
                }

                $entity = $this->directory->create([
                    'kind' => LegalEntity::KIND_REGISTERED,
                    'status' => 'active',
                    'name' => trim((string) $company->legal_name) === '' ? $company->name : $company->legal_name,
                    'country_code' => strtoupper((string) $company->country_code),
                    'functional_currency' => $company->currency_code,
                ], $by);

                LegalEntityCompany::query()->create([
                    'legal_entity_id' => $entity->id,
                    'company_id' => $company->id,
                    'odoo_connection_id' => $company->odoo_connection_id,
                    'link_state' => LegalEntityCompany::PROPOSED,
                    'proposed_by' => $by->id,
                    'proposed_at' => now(),
                ]);
                LegalOnboarding::query()->create([
                    'legal_entity_id' => $entity->id, 'way_in' => LegalOnboarding::BROUGHT_IN, 'steps' => (object) [], 'started_by' => $by->id,
                ]);

                $made[] = $entity;
            }

            return $made;
        });
    }

    /**
     * Take away what was brought in, where nobody has worked on it since.
     *
     * One that somebody confirmed, added to or went through is theirs now. It stays and is named.
     *
     * @return array{gone: list<int>, kept: list<string>} the numbers they had, and the names of those that stay
     */
    public function takeAway(): array
    {
        return DB::transaction(function (): array {
            $gone = $kept = [];

            foreach (LegalOnboarding::query()->with('legalEntity')->where('way_in', LegalOnboarding::BROUGHT_IN)->orderBy('id')->get() as $onboarding) {
                $entity = $onboarding->legalEntity;

                if ($entity === null) {
                    continue;
                }

                if ($this->isWorkedOn($entity, $onboarding)) {
                    $kept[] = $entity->name;

                    continue;
                }

                $gone[] = (int) $entity->id;
                $entity->delete();
            }

            return ['gone' => $gone, 'kept' => $kept];
        });
    }

    /** Whether anything about it was written after it was brought in, wherever it was written. */
    private function isWorkedOn(LegalEntity $entity, LegalOnboarding $onboarding): bool
    {
        if (($onboarding->steps ?? []) !== [] || $onboarding->finished_at !== null || $entity->updated_at?->ne($entity->created_at) === true) {
            return true;
        }

        if (LegalEntityCompany::query()->where('legal_entity_id', $entity->id)->where('link_state', '!=', LegalEntityCompany::PROPOSED)->exists()
            // Somebody other than whoever ran this was let into it, and would lose it unasked.
            || DB::table('user_legal_entity_access')->where('legal_entity_id', $entity->id)->where('user_id', '!=', $onboarding->started_by)->exists()) {
            return true;
        }

        // Every table that keeps something of a company's, found by its column, so that one added
        // later is asked too. The audit trail says that it was brought in, and is never taken back.
        $tables = DB::table('information_schema.columns')
            ->join('information_schema.tables', static fn ($join) => $join
                ->on('tables.table_name', '=', 'columns.table_name')->on('tables.table_schema', '=', 'columns.table_schema'))
            ->where('columns.table_schema', 'public')->where('tables.table_type', 'BASE TABLE')
            ->where('columns.column_name', 'legal_entity_id')
            ->whereNotIn('columns.table_name', ['legal_entity_companies', 'legal_onboardings', 'user_legal_entity_access', 'audit_logs'])
            ->pluck('columns.table_name');

        return $tables->contains(static fn (string $table): bool => DB::table($table)->where('legal_entity_id', $entity->id)->exists());
    }

    private static function numberOf(Company $company): ?string
    {
        $number = trim((string) $company->vat);

        return $number === '' ? null : self::key((string) $company->country_code, $number);
    }

    private static function key(string $country, string $number): string
    {
        return strtoupper(trim($country)).':'.strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $number));
    }
}
