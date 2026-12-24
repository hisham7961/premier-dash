<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Profile;

use App\Domain\Strategy\Standing;
use App\Models\LegalEntity;
use App\Models\StrategyAsset;
use App\Models\StrategyBrand;
use App\Models\StrategyOffer;
use App\Models\StrategyProfileFact;
use Illuminate\Database\Eloquent\Collection;

/**
 * Whether a word a version may name outside is still one: whether what stands behind it holds, is marked
 * and is called the same at this moment.
 *
 * A version is what was approved on a day. The mark is given and taken back in between, and taken back it is
 * taken back at once. A word nothing stands behind does not leave.
 */
final readonly class PublicNow
{
    private const REGISTERS = [
        Section::BRANDS => StrategyBrand::class, Section::OFFERS => StrategyOffer::class, Section::ASSETS => StrategyAsset::class, Section::ALIASES => StrategyAsset::class,
    ];

    /**
     * @param  list<PublicTerm>  $terms
     * @return list<PublicTerm>
     */
    public function among(LegalEntity $company, array $terms): array
    {
        $by = [];

        foreach ($terms as $term) {
            $by[isset(self::REGISTERS[$term->section]) ? $term->section : ''][] = $term;
        }

        $now = [];

        foreach ($by as $section => $some) {
            $now = [...$now, ...($section === '' ? $this->facts($company, $some) : $this->rows($company, $section, $some))];
        }

        return array_values(array_filter($terms, static fn (PublicTerm $term): bool => array_filter(
            $now[self::place($term->section, $term->statementKey, $term->market)] ?? [], static fn (Statement $one): bool => $one->name($term->language) === $term->term,
        ) !== []));
    }

    /**
     * @param  list<PublicTerm>  $terms
     * @return array<string, list<Statement>>
     */
    private function facts(LegalEntity $company, array $terms): array
    {
        $now = [];

        foreach ($this->open(StrategyProfileFact::query()->whereIn('key', array_column($terms, 'statementKey')), $company) as $one) {
            $now[self::place($one->section, $one->key, $one->market)][] = new Statement($one->key, $one->value, Standing::OWNER_STATED, language: $one->language);
        }

        return $now;
    }

    /**
     * @param  list<PublicTerm>  $terms
     * @return array<string, list<Statement>>
     */
    private function rows(LegalEntity $company, string $section, array $terms): array
    {
        $ids = array_map(static fn (PublicTerm $one): int => (int) substr((string) strrchr($one->statementKey, ':'), 1), $terms);
        $rows = $this->open(self::REGISTERS[$section]::query()->whereKey($ids), $company);
        $now = [];

        foreach ($terms as $at => $term) {
            $one = $rows->find($ids[$at]);

            if ($one !== null && (! $one instanceof StrategyAsset || $one->isAWord() || $one->role === StrategyAsset::OFFICIAL)) {
                $now[self::place($section, $term->statementKey, $term->market)][] = new Statement($term->statementKey, ['name' => $one->name, 'name_ar' => $one->name_ar], Standing::OWNER_STATED);
            }
        }

        return $now;
    }

    /** What holds, is marked, and takes nothing of its reader. */
    private function open(mixed $of, LegalEntity $company): Collection
    {
        return $of->whateverItNeeds()->where('legal_entity_id', $company->id)->where('state', StrategyBrand::CONFIRMED)->where('is_public', true)->whereJsonLength('needs', 0)->get();
    }

    private static function place(string $section, string $key, ?string $market): string
    {
        return $section.'|'.$key.'|'.$market;
    }
}
