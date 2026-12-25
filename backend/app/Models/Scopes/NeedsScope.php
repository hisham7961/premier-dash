<?php

declare(strict_types=1);

namespace App\Models\Scopes;

use App\Domain\Access\AuthorityCeiling;
use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Support\ReadOnce;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Leaves out what the person in the context lacks a permission for.
 *
 * A record keeps in `needs` the permissions of everything it was concluded from, and they are asked when it
 * is read: for the company of the record, because some of them are given company by company. Unattended work
 * has no person and is not narrowed; what it makes says again what a reader has to hold.
 */
final class NeedsScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $context = app(LegalEntityContext::class);
        $reader = $context->user();
        $ceiling = app(AuthorityCeiling::class)->permissions();

        if ($context->isUnscoped()) {
            return;
        }

        if ($reader === null && $ceiling !== null) {
            $builder->whereRaw($model->getTable().'.needs <@ ?::jsonb', [json_encode($ceiling, JSON_THROW_ON_ERROR)]);
        } elseif ($reader !== null && ! $reader->actsAsOwner()) {
            self::onlyWhatIsHeld($builder, $reader, $context->ids());
        }
    }

    /**
     * The records of these companies that this person may read, whoever is asking: to hand somebody work about
     * one of them, or to tell them that there is some.
     *
     * @template T of Model
     *
     * @param  Builder<T>  $records
     * @param  list<int>  $entityIds
     * @return Builder<T>
     */
    public static function openTo(Builder $records, ?User $reader, array $entityIds): Builder
    {
        $records->withoutGlobalScopes([LegalEntityScope::class, self::class]);

        return match (true) {
            $reader === null => $records->whereRaw('1 = 0'),
            $reader->actsAsOwner() => $records->whereIn($records->getModel()->getTable().'.legal_entity_id', $entityIds),
            default => self::onlyWhatIsHeld($records, $reader, $entityIds),
        };
    }

    /**
     * @template T of Model
     *
     * @param  Builder<T>  $builder
     * @param  list<int>  $entityIds
     * @return Builder<T>
     */
    private static function onlyWhatIsHeld(Builder $builder, User $reader, array $entityIds): Builder
    {
        $table = $builder->getModel()->getTable();
        $held = [];

        foreach ($entityIds as $entityId) {
            $held[json_encode(self::heldAt($reader, $entityId), JSON_THROW_ON_ERROR)][] = $entityId;
        }

        return $builder->where(static function (Builder $any) use ($held, $table): void {
            $any->whereRaw('1 = 0');

            foreach ($held as $keys => $entityIds) {
                $any->orWhere(static fn (Builder $one) => $one->whereIn($table.'.legal_entity_id', $entityIds)->whereRaw($table.'.needs <@ ?::jsonb', [$keys]));
            }
        });
    }

    /** @return list<string> what they hold for this one of their companies */
    public static function heldAt(User $reader, int $entityId): array
    {
        return $reader->isFromOutside() ? [] : ReadOnce::of('held by '.$reader->id.' at entity '.$entityId, static function () use ($reader, $entityId): array {
            $some = array_keys($reader->companyPermissions() + $reader->entityPermissions());

            return array_values(array_unique([
                ...$reader->grantedPermissionKeys(),
                ...array_filter($some, static fn (string $key): bool => CompanyAuthority::coversEntity($reader, $key, $entityId)),
            ]));
        });
    }
}
