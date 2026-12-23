<?php

declare(strict_types=1);

namespace App\Domain\Consolidation\Papers;

use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Consolidation\AccountClass;
use App\Domain\Consolidation\CompanyAccounts;
use App\Domain\Consolidation\Governing;
use App\Domain\Reporting\Statements\Accounts;
use App\Models\ConsolidationAccount;
use App\Models\ConsolidationAdjustment;
use App\Models\ConsolidationAdjustmentLine;
use App\Models\ConsolidationChart;
use App\Models\ConsolidationGroup;
use App\Models\ConsolidationMapping;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * The group's accounts while they are drafted: where a draft starts from, and placing the accounts of
 * each company on them, a few at a time.
 */
final readonly class ChartDesk
{
    /** With nothing on it, from an earlier version, or one account for each type Odoo gives an account. */
    public const EMPTY = 'empty';

    public const VERSION = 'version';

    public const TYPES = 'types';

    public const STARTS = [self::EMPTY, self::VERSION, self::TYPES];

    public function __construct(private PaperDesk $desk, private CompanyAccounts $accounts, private Governing $governing) {}

    /**
     * @param  array<string, mixed>  $given
     * @return array{0: Model|null, 1: list<string>}
     */
    public function draft(ConsolidationGroup $group, array $given, User $by, string $start, ?ConsolidationChart $from): array
    {
        if ($start === self::VERSION && $from === null) {
            return [null, ['unknown:version']];
        }

        $given['accounts'] = match ($start) {
            self::VERSION => $from->accounts->map(static fn (ConsolidationAccount $one): array => $one->only(['code', 'name', 'name_ar', 'class']))->all(),
            self::TYPES => $this->oneForEachType($group),
            default => $given['accounts'] ?? [],
        };

        // One that nobody approved brings everybody who wrote it along: copied by somebody else, it is still their work.
        $also = $start === self::VERSION && ! $from->isApproved() ? ['written_by' => $from->preparers($by)] : [];

        return DB::transaction(function () use ($group, $given, $by, $start, $from, $also): array {
            [$chart, $problems] = $this->desk->draft(ConsolidationChart::class, $group, $given, $by, $also);

            if ($chart === null) {
                return [null, $problems];
            }

            /** @var ConsolidationChart $chart */
            match ($start) {
                self::VERSION => $this->copy($chart, $from),
                self::TYPES => $this->placeByType($chart, $group),
                default => null,
            };

            return [$chart->unsetRelations(), []];
        });
    }

    /**
     * Places accounts of the companies, or takes them off again where no group account is named.
     *
     * @param  list<array{company_id: int, account_odoo_id: int, account_code: string|null}>  $placings
     * @return array{0: Model|null, 1: list<string>}
     */
    public function place(ConsolidationChart $chart, array $placings, User $by): array
    {
        return $this->desk->amend($chart, $by, function (Model $chart) use ($placings): array {
            /** @var ConsolidationChart $chart */
            $listed = $chart->group->companyIds();
            $own = $chart->accounts->keyBy('code');
            $problems = [];

            foreach ($placings as $one) {
                $company = (int) $one['company_id'];
                $account = in_array($company, $listed, true) ? $this->accounts->of($company)[(int) $one['account_odoo_id']] ?? null : null;
                $placed = $one['account_code'] === null ? null : $own->get($one['account_code']);
                $problems[] = match (true) {
                    $account === null => 'unknown:account_of_a_company',
                    $one['account_code'] !== null && $placed === null => 'unknown:account',
                    $account['beside'] => 'it_is_kept_beside_the_books',
                    $placed !== null && ! AccountClass::fits($account['class'], $placed->class) => 'placed_where_it_does_not_belong',
                    default => null,
                };
            }

            $problems = array_values(array_unique(array_filter($problems)));

            if ($problems === []) {
                foreach ($placings as $one) {
                    $this->put($chart, (int) $one['company_id'], (int) $one['account_odoo_id'], $one['account_code'] === null ? null : (int) $own[$one['account_code']]->id);
                }
            }

            return $problems;
        });
    }

    private function put(ConsolidationChart $chart, int $company, int $odooId, ?int $account): void
    {
        $where = ['consolidation_chart_id' => $chart->id, 'company_id' => $company, 'account_odoo_id' => $odooId];

        if ($account === null) {
            ConsolidationMapping::query()->where($where)->delete();

            return;
        }

        $read = $this->accounts->of($company)[$odooId] ?? null;
        ConsolidationMapping::query()->updateOrCreate($where, [
            'consolidation_account_id' => $account,
            'account_code' => $read === null || $read['code'] === '' ? null : $read['code'],
            'account_name' => $read === null || $read['name'] === '' ? null : mb_substr($read['name'], 0, 255),
        ]);
    }

    private function copy(ConsolidationChart $chart, ConsolidationChart $from): void
    {
        $codes = $from->accounts->pluck('code', 'id');
        $own = $chart->accounts->pluck('id', 'code');

        foreach ($from->mappings as $one) {
            ConsolidationMapping::query()->create([
                'consolidation_chart_id' => $chart->id,
                'consolidation_account_id' => $own[$codes[$one->consolidation_account_id]],
                ...$one->only(['company_id', 'account_odoo_id', 'account_code', 'account_name']),
            ]);
        }
    }

    /**
     * An account of the group for each type the companies use, in the order of a balance sheet.
     *
     * A starting point and no more: the type is what Odoo says of an account, and whether two companies
     * mean one thing by it is what the person approving it says.
     *
     * A type that has its account already keeps that one, and so does every account that approved entries
     * of the group stand on. What is new takes the next code nobody has.
     *
     * @return list<array{code: string, name: string, name_ar: string, class: string}>
     */
    private function oneForEachType(ConsolidationGroup $group): array
    {
        $used = [];

        foreach ($group->companyIds() as $company) {
            foreach ($this->accounts->of($company) as $account) {
                if ($account['type'] !== null && $account['class'] !== null && ! $account['beside']) {
                    $used[$account['type']] = $account['class'];
                }
            }
        }

        $rank = array_flip(ConsolidationAccount::CLASSES);
        uksort($used, static fn (string $a, string $b): int => [$rank[$used[$a]], $a] <=> [$rank[$used[$b]], $b]);
        $inForce = $this->governing->chart((int) $group->id, BusinessTime::today()->toDateString())?->accounts ?? collect();
        $stoodOn = $this->stoodOn((int) $group->id);
        $taken = array_fill_keys([...$inForce->pluck('code'), ...array_column($stoodOn, 'code')], true);
        $accounts = [];

        foreach ($used as $type => $class) {
            $name = self::typeNamed($type, 'en');
            $has = $inForce->firstWhere('name', $name)?->only(['code', 'name', 'name_ar', 'class']);

            for ($next = ($rank[$class] + 1) * 1000 + 10; $has === null; $next += 10) {
                $has = isset($taken[$next]) ? null : ['code' => (string) $next, 'name' => $name, 'name_ar' => self::typeNamed($type, 'ar'), 'class' => $class];
            }

            $taken[$has['code']] = true;
            $accounts[$has['code']] = $has;
        }

        return array_values($accounts + $stoodOn);
    }

    /**
     * The accounts approved entries of the group stand on, unless they were taken back.
     *
     * @return array<string, array{code: string, name: string, name_ar: string, class: string}> by their codes
     */
    private function stoodOn(int $group): array
    {
        $entries = $this->governing->entries($group);
        $lines = $entries->whereNull('reverses_id')->whereNotIn('id', $entries->pluck('reverses_id')->filter())->flatMap(static fn (ConsolidationAdjustment $one): iterable => $one->lines);

        // One approved before the names were kept says which account it meant by nothing but a code, so it is for a person to look at.
        return $lines->whereNotNull('account_name')->mapWithKeys(static fn (ConsolidationAdjustmentLine $one): array => [
            $one->account_code => ['code' => $one->account_code, 'name' => $one->account_name, 'name_ar' => $one->account_name_ar, 'class' => $one->account_class],
        ])->all();
    }

    private function placeByType(ConsolidationChart $chart, ConsolidationGroup $group): void
    {
        $byName = $chart->accounts->unique('name')->pluck('id', 'name');

        foreach ($group->companyIds() as $company) {
            foreach ($this->accounts->of($company) as $odooId => $account) {
                $placed = $account['type'] === null || $account['beside'] ? null : $byName[self::typeNamed($account['type'], 'en')] ?? null;

                if ($placed !== null) {
                    $this->put($chart, $company, $odooId, (int) $placed);
                }
            }
        }
    }

    /** What a type is called, in one language. One without a name of ours is called by Odoo's. */
    public static function typeNamed(string $type, string $locale): string
    {
        $known = Accounts::balanceTypes()[$type] ?? null;

        if ($known !== null) {
            return $locale === 'ar' ? $known[2] : $known[1];
        }

        $key = 'consolidation.types.'.$type;
        $said = __($key, [], $locale);

        return is_string($said) && $said !== $key ? $said : str_replace('_', ' ', $type);
    }
}
