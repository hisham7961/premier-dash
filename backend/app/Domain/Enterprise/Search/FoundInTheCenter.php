<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Search;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Enterprise\Center\OpenCompanies;
use App\Domain\Enterprise\Contracts\CanBeFound;
use App\Models\LegalEntity;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Throwable;

/** What the connectivity center holds and the search of the platform finds, among the companies whose books are in view and nowhere else. */
final readonly class FoundInTheCenter
{
    /** @param  iterable<CanBeFound>  $kinds */
    public function __construct(private iterable $kinds, private CompanyContext $books, private LegalEntityContext $entities) {}

    /** @return list<array<string, mixed>> groups as the search answers them */
    public function find(User $reader, string $words, int $ofEach): array
    {
        $groups = [];

        foreach ($this->kinds as $kind) {
            $inView = $this->books->ids();
            $companies = array_values(array_filter(array_map(intval(...), OpenCompanies::of($reader, $kind->permission())), static fn (int $id): bool => array_diff(CompanyAuthority::companiesBehind($id), $inView) === []));

            if ($companies === []) {
                continue;
            }

            try {
                [$found, $names] = $this->entities->runOverThese($reader, $companies, static function () use ($kind, $reader, $companies, $words, $ofEach): array {
                    $its = LegalEntity::query()->whereKey($companies)->orderBy('id')->get();

                    return [DB::transaction(static fn (): array => $kind->find($reader, $its->all(), $words, $ofEach)), $its->mapWithKeys(static fn (LegalEntity $one): array => [(int) $one->id => $one->displayName(app()->getLocale())])->all()];
                });
            } catch (Throwable $e) {
                // One kind that fails leaves the rest of the search standing.
                report($e);

                continue;
            }

            if ($found['total'] > 0) {
                $groups[] = [
                    'type' => 'enterprise.'.$kind->type(), 'label' => $kind->label()->in('en'), 'label_ar' => $kind->label()->in('ar'), 'total' => $found['total'],
                    'results' => array_map(static fn (array $one): array => ['subtitle' => implode(', ', array_filter([$names[$one['company']], $one['subtitle']]))] + array_diff_key($one, ['company' => true]), $found['results']),
                ];
            }
        }

        return $groups;
    }
}
