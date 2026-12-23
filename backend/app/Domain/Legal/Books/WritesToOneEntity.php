<?php

declare(strict_types=1);

namespace App\Domain\Legal\Books;

use App\Models\LegalEntity;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * Work on the books of the one entity a request names, one at a time: two people who book at once
 * each see what the other has just booked.
 */
trait WritesToOneEntity
{
    /**
     * @template T
     *
     * @param  Closure(LegalEntity): array{0: ?T, 1: list<string>}  $work
     * @return array{0: ?T, 1: list<string>}
     */
    private function onEntity(int $entityId, Closure $work): array
    {
        if (! $this->entities->allows($entityId)) {
            return [null, ['unknown:legal_entity']];
        }

        return DB::transaction(static function () use ($entityId, $work): array {
            $entity = LegalEntity::query()->whereKey($entityId)->lockForUpdate()->first();

            return $entity instanceof LegalEntity ? $work($entity) : [null, ['unknown:legal_entity']];
        });
    }
}
