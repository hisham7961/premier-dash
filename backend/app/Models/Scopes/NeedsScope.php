<?php

declare(strict_types=1);

namespace App\Models\Scopes;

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

        if ($context->isUnscoped() || $reader === null || $reader->is_owner) {
            return;
        }

        $table = $model->getTable();
        $held = [];

        foreach ($context->ids() as $entityId) {
            $held[json_encode(self::heldAt($reader, $entityId), JSON_THROW_ON_ERROR)][] = $entityId;
        }

        $builder->where(static function (Builder $any) use ($held, $table): void {
            $any->whereRaw('1 = 0');

            foreach ($held as $keys => $entityIds) {
                $any->orWhere(static fn (Builder $one) => $one->whereIn($table.'.legal_entity_id', $entityIds)->whereRaw($table.'.needs <@ ?::jsonb', [$keys]));
            }
        });
    }

    /** @return list<string> */
    private static function heldAt(User $reader, int $entityId): array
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
