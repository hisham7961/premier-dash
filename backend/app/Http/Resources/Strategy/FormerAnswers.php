<?php

declare(strict_types=1);

namespace App\Http\Resources\Strategy;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Strategy\Said;
use App\Domain\Support\ReadOnce;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** What was decided about a question before it was asked again, the newest first, of what this reader may still read. */
final class FormerAnswers
{
    /**
     * @param  Model  $record  one that keeps them, `App\Models\Concerns\KeepsFormerAnswers`
     * @param  string  $states  where its states have their words
     * @return list<array{state: array{value: string, label: Said}, by: string|null, at: string|null, because: string|null}>
     */
    public static function of(Model $record, string $states): array
    {
        $reader = auth()->user();
        $may = static fn (array $one): bool => $reader instanceof User
            && array_all($one['needs'] ?? [], static fn (string $permission): bool => CompanyAuthority::holdsForEntity($reader, $permission, (int) $record->getAttribute('legal_entity_id')));

        return array_map(static fn (array $one): array => [
            'state' => ['value' => $one['state'], 'label' => Said::of($states.'.'.$one['state'])],
            'by' => ReadOnce::of('name of a person|'.$one['by'], static fn (): ?string => User::query()->withTrashed()->whereKey($one['by'])->value('name')), 'at' => $one['at'], 'because' => $one['because'],
        ], array_reverse(array_values(array_filter($record->getAttribute('former_answers'), $may))));
    }
}
