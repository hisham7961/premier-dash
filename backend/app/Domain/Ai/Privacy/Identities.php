<?php

declare(strict_types=1);

namespace App\Domain\Ai\Privacy;

use App\Models\Company;

/**
 * Names as the minimiser has to learn them, for whoever hands words about somebody to a model.
 *
 * One record can be called by two names: what Odoo says and what the owner chose to see. A payload may
 * carry either, so both are taught under the one id. The name on the screens goes last, because the
 * last one learned is the one put back into the answer.
 */
final class Identities
{
    /**
     * @param  iterable<Company>  $companies
     * @return list<array{kind: string, id: int, name: string}>
     */
    public static function ofCompanies(iterable $companies): array
    {
        $out = [];

        foreach ($companies as $company) {
            foreach (array_unique([(string) $company->name, $company->displayName()]) as $name) {
                $out[] = ['kind' => 'company', 'id' => (int) $company->id, 'name' => $name];
            }
        }

        return $out;
    }

    /**
     * @param  list<int>  $ids
     * @return list<array{kind: string, id: int, name: string}>
     */
    public static function ofCompaniesNumbered(array $ids): array
    {
        return $ids === [] ? [] : self::ofCompanies(Company::query()->whereKey($ids)->orderBy('id')->get());
    }

    /**
     * Those of a list that a text really calls by name, each once.
     *
     * What is kept beside an answer is for reading that answer again, and is no list of everybody a
     * lookup came across.
     *
     * @param  list<array{kind: string, id: int|string, name: ?string}>  $known
     * @return list<array{kind: string, id: int|string, name: string}>
     */
    public static function standingIn(string $text, array $known): array
    {
        $said = [];

        foreach ($known as $one) {
            $name = trim((string) ($one['name'] ?? ''));

            if ($name === '' || isset($said[$one['kind'].':'.$one['id'].':'.$name])) {
                continue;
            }

            $alone = new Minimiser;
            $alone->learn($one['kind'], $one['id'], $name);

            if ($alone->surviving($text) !== []) {
                $said[$one['kind'].':'.$one['id'].':'.$name] = ['kind' => $one['kind'], 'id' => $one['id'], 'name' => $name];
            }
        }

        return array_values($said);
    }
}
