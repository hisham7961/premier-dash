<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Legal\Outward\OutwardActs;
use App\Domain\Legal\Registry\LegalRecords;
use App\Domain\Legal\Workspace\LegalSearch;
use App\Models\ComplianceRecord;
use App\Models\LegalEntity;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * The records of one entity an outside act can be about, found by a word in their names.
 *
 * It asks the search of the center, which leaves out a kind whose words are kept from this reader, and
 * looks through the newest besides: a duty under a contract is called by the clause it comes from, and
 * no column says that.
 */
final class OutwardRecords
{
    /** How many are offered, and how many of the newest are looked through by name. */
    private const MOST = 20;

    private const LOOKED_THROUGH = 100;

    /** What the search of the center calls each kind. */
    private const SEARCHED_AS = [
        'duty' => 'legal_obligation',
        'filing' => 'legal_filing',
        'letter' => 'legal_correspondence',
        'document' => 'legal_document',
    ];

    public function __construct(
        private readonly LegalSearch $search,
        private readonly RecordNames $names,
    ) {}

    /** @return list<string> the kinds that are chosen from a list. The entity itself is not. */
    public static function kinds(): array
    {
        return array_values(array_diff(array_unique(array_merge(...array_values(OutwardActs::about()))), ['entity']));
    }

    /** @return array{data: list<array{id: int, title: string, title_ar: string}>, meta: array{more: bool}} */
    public function of(LegalEntity $entity, string $kind, string $words, User $reader): array
    {
        $words = trim($words);
        $found = $words === '' ? [] : self::idsOf($this->called($kind, $words, $reader), $entity);
        $seen = [...$found, ...self::idsOf($this->everyOne($kind), $entity)];

        $offered = collect($this->names->of($kind, $seen, $reader))
            // One whose name is kept back could only be chosen by its number, which nobody knows.
            ->filter(static fn (array $name, int $id): bool => $name['title'] !== null
                && (in_array($id, $found, true) || $words === ''
                    || mb_stripos($name['title'], $words) !== false || mb_stripos((string) $name['title_ar'], $words) !== false))
            ->sortKeysDesc();

        return [
            'data' => $offered->take(self::MOST)->map(static fn (array $name, int $id): array => [
                'id' => $id, 'title' => (string) $name['title'], 'title_ar' => (string) $name['title_ar'],
            ])->values()->all(),
            'meta' => ['more' => $offered->count() > self::MOST],
        ];
    }

    /** @return Builder<covariant Model>|null null where this reader may not search that kind */
    private function called(string $kind, string $words, User $reader): ?Builder
    {
        $like = '%'.addcslashes($words, '%_\\').'%';

        if ($kind === 'record') {
            return $this->everyOne($kind)->where(static fn (Builder $either): Builder => $either
                ->where('label', 'ilike', $like)
                ->orWhere('label_ar', 'ilike', $like)
                ->orWhere('reference', 'ilike', $like));
        }

        $asked = $this->search->definitions($reader)[self::SEARCHED_AS[$kind] ?? ''] ?? null;

        return $asked === null || ! $reader->hasPermission($asked['permission']) ? null : $asked['query']($like);
    }

    /** @return Builder<covariant Model> */
    private function everyOne(string $kind): Builder
    {
        // Of the registers, only a contract can be put up to be signed, and only as it stands now.
        return $kind === 'record'
            ? ComplianceRecord::query()->where('kind', '=', 'contract')->whereNull('superseded_at')
            : LegalRecords::get($kind)->model::query();
    }

    /**
     * @param  Builder<covariant Model>|null  $rows
     * @return list<int>
     */
    private static function idsOf(?Builder $rows, LegalEntity $entity): array
    {
        return $rows === null ? [] : $rows->where('legal_entity_id', '=', $entity->id)
            ->reorder()->latest('id')->limit(self::LOOKED_THROUGH)->pluck('id')
            ->map(static fn (mixed $id): int => (int) $id)->all();
    }
}
