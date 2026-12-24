<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Office;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Strategy\Center\CenterSearch;
use App\Domain\Strategy\Center\CompaniesInReach;
use App\Domain\Strategy\Center\StrategySwitch;
use App\Domain\Strategy\Contracts\IsFoundBySearch;
use App\Models\LegalEntity;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * What the center has for the search of the whole product: the records of each company in view, asked one company
 * at a time and each with its name, since the same word may stand in several.
 */
final readonly class CenterInTheSearch
{
    /** With more companies in view the search says that the center was not searched for all of them. */
    private const COMPANIES = 5;

    /**
     * @param  iterable<IsFoundBySearch>  $parts
     * @param  list<string>  $names
     */
    public function __construct(private iterable $parts, private array $names, private StrategySwitch $switch, private CompanyContext $companies, private LegalEntityContext $entities) {}

    /** @return array{groups: list<array<string, mixed>>, left_out: int} */
    public function find(User $reader, string $words, int $ofEach): array
    {
        $theirs = $this->companiesInView($reader);
        $groups = [];
        $leftOut = max(0, count($theirs) - self::COMPANIES);

        foreach (array_slice($theirs, 0, self::COMPANIES) as $id) {
            try {
                [$company, $found] = $this->entities->runOverThese($reader, [$id], function () use ($id, $reader, $words, $ofEach): array {
                    $company = LegalEntity::query()->findOrFail($id);

                    return [$company, DB::transaction(fn (): array => (new CenterSearch($this->parts, $this->names))->find($company, $reader, $words, $ofEach))];
                });
            } catch (Throwable $e) {
                report($e);
                $leftOut++;

                continue;
            }

            $name = BriefTelling::nameOf($company)[app()->getLocale()] ?? (string) $company->name;

            foreach ($found as $group) {
                $type = 'strategy.'.$group['type'];
                $groups[$type] ??= [...$group, 'type' => $type, 'total' => 0, 'results' => []];
                $groups[$type]['total'] += $group['total'];

                foreach ($group['results'] as $one) {
                    $groups[$type]['results'][] = [
                        ...$one, 'subtitle' => implode(', ', array_filter([$name, $one['subtitle']])),
                        'to' => str_contains($one['to'], 'entity=') ? $one['to'] : $one['to'].(str_contains($one['to'], '?') ? '&' : '?').'entity='.$id,
                    ];
                }
            }
        }

        return ['groups' => array_values(array_map(static fn (array $one): array => [...$one, 'results' => array_slice($one['results'], 0, $ofEach)], $groups)), 'left_out' => $leftOut];
    }

    /** @return list<int> companies the center is open to them for, all of whose books are in view */
    private function companiesInView(User $reader): array
    {
        if (! $reader->hasPermission(Permissions::STRATEGY_VIEW) || ! $this->switch->isOn()) {
            return [];
        }

        $inView = $this->companies->ids();

        return array_values(array_filter(
            $this->switch->among(CompaniesInReach::of($reader)),
            static fn (int $id): bool => array_diff(CompanyAuthority::companiesBehind($id), $inView) === [],
        ));
    }
}
