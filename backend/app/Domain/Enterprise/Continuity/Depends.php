<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Continuity;

use App\Domain\Strategy\Said;
use App\Models\EnterpriseDependency;
use App\Models\EnterpriseEssential;

/** The things a company hangs on and what is between them, read once: those that stand are weighed, those proposed are asked about. */
final readonly class Depends
{
    /**
     * @param  array<int, EnterpriseEssential>  $things  that were not dropped
     * @param  list<EnterpriseDependency>  $ties  of which neither they nor one of their sides was dropped
     */
    private function __construct(public int $company, public array $things, public array $ties, public Web $web) {}

    /**
     * @param  list<int>  $companies
     * @return array<int, self> by company
     */
    public static function of(array $companies): array
    {
        $things = EnterpriseEssential::query()->whereIn('legal_entity_id', $companies)->where('state', '<>', EnterpriseEssential::DROPPED)->with(['connectSource:id,name,state', 'shareSaidBy:id,name'])->orderBy('id')->get()->groupBy('legal_entity_id');
        $ties = EnterpriseDependency::query()->whereIn('legal_entity_id', $companies)->where('state', '<>', EnterpriseEssential::DROPPED)->orderBy('id')->get()->groupBy('legal_entity_id');
        $its = [];

        foreach ($companies as $company) {
            $mine = ($things[$company] ?? collect())->keyBy('id')->all();
            $between = ($ties[$company] ?? collect())->filter(static fn (EnterpriseDependency $one): bool => isset($mine[$one->essential_id], $mine[$one->on_essential_id]))->values()->all();
            $standing = array_keys(array_filter($mine, static fn (EnterpriseEssential $one): bool => $one->state === EnterpriseEssential::STANDS));
            $pairs = static fn (string $how): array => array_values(array_map(
                static fn (EnterpriseDependency $one): array => [(int) $one->essential_id, (int) $one->on_essential_id],
                array_filter($between, static fn (EnterpriseDependency $one): bool => $one->how === $how && $one->state === EnterpriseEssential::STANDS),
            ));
            $its[$company] = new self($company, $mine, $between, new Web($standing, $pairs(EnterpriseDependency::NEEDS), $pairs(EnterpriseDependency::INSTEAD)));
        }

        return $its;
    }

    /** What a thing is called. The usual work of a company has its name in both languages, everything else the one it was given. */
    public static function named(EnterpriseEssential $one): Said
    {
        $work = str_starts_with($one->key, 'work:') ? substr($one->key, 5) : null;

        return in_array($work, UsualWork::ALL, true) ? Said::of('enterprise_keep.work.'.$work) : Said::of('enterprise_keep.as_told', ['what' => $one->name]);
    }

    /**
     * @param  list<int>  $ids
     * @return list<Said>
     */
    public function names(array $ids): array
    {
        return array_map(fn (int $id): Said => self::named($this->things[$id]), array_values(array_filter($ids, fn (int $id): bool => isset($this->things[$id]))));
    }

    /**
     * Several of them in one line, and how many more there are.
     *
     * @param  list<int>  $ids
     */
    public function inOneLine(array $ids, int $most = 3): ?Said
    {
        $names = $this->names($ids);
        $shown = array_slice($names, 0, $most);
        $line = ['en' => implode(', ', array_map(static fn (Said $one): string => $one->in('en'), $shown)), 'ar' => implode('، ', array_map(static fn (Said $one): string => $one->in('ar'), $shown))];

        return match (true) {
            $names === [] => null,
            count($names) > $most => Said::of('enterprise_keep.and_more', ['what' => $line, 'n' => count($names) - $most]),
            default => Said::of('enterprise_keep.as_told', ['what' => $line]),
        };
    }
}
