<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Access\EntityAuthorityDesk;
use App\Domain\Access\Permissions;
use App\Domain\Business\LedgerDisclosure;
use App\Domain\Legal\Books\AccountsClosed;
use App\Domain\Legal\Derived\OwnBooks;
use App\Http\Controllers\Api\V1\Legal\EntityEntriesController;
use App\Models\LegalBookSensitiveAccount;
use App\Models\LegalEntity;
use App\Models\User;

/**
 * Which accounts take a permission of their own, whichever books they are in.
 *
 * Two different things are on record, and both are asked about here. An account that comes from Odoo has
 * a role, and the role says which kind of entry it is and so which permission opens it. An account of
 * books kept here has nothing but what somebody typed, so it is marked by itself and one permission for
 * those books opens all that are marked.
 */
final readonly class SensitiveAccounts
{
    public function __construct(private EntityAuthorityDesk $desk) {}

    /**
     * What opens the entries on an account of Odoo that has this role, or null where the role changes nothing.
     *
     * @return array{kind: string, kind_ar: string, permission: string, name: string, name_ar: string}|null
     */
    public static function opensWith(string $role): ?array
    {
        $kind = LedgerDisclosure::kindOfRole($role);

        if ($kind === null) {
            return null;
        }

        $segment = LedgerDisclosure::segments()[$kind];
        $said = Permissions::catalogue()[$segment['permission']];

        return ['kind' => $segment['label'], 'kind_ar' => $segment['label_ar'], 'permission' => $segment['permission'], 'name' => $said[1], 'name_ar' => $said[2]];
    }

    /** @return list<string> the accounts of these books this reader may not see, named as the books tell them apart */
    public static function closedTo(User $reader, int $entityId): array
    {
        return OwnBooksDoor::seesTheClosed($reader, $entityId) ? [] : AccountsClosed::of($entityId);
    }

    /** @return list<array{id: int, code: ?string, name: string, marked_by: ?string, marked_at: ?string}>|null null where the reader may not see which they are */
    public static function markedIn(User $reader, int $entityId): ?array
    {
        return ! OwnBooksDoor::seesTheClosed($reader, $entityId) ? null
            : LegalBookSensitiveAccount::query()->with('markedBy')->where('legal_entity_id', $entityId)->whereNull('unmarked_at')->orderBy('name')->get()
                ->map(static fn (LegalBookSensitiveAccount $one): array => [
                    'id' => (int) $one->id, 'code' => $one->by_code ? $one->account : null, 'name' => $one->name,
                    'marked_by' => $one->markedBy?->name, 'marked_at' => $one->marked_at?->toIso8601String(),
                ])->values()->all();
    }

    /**
     * The books kept here in which this reader may say it, each with what is marked and what could be.
     *
     * @return list<array{entity_id: int, entity_name: string, closed_accounts: list<array<string, mixed>>, accounts: list<array<string, mixed>>}>
     */
    public function booksKeptHere(User $reader): array
    {
        $books = [];

        foreach (LegalEntity::query()->orderBy('name')->get() as $entity) {
            $marked = OwnBooks::areKept($entity) && $this->desk->mayGive($reader, $entity) !== [] ? self::markedIn($reader, (int) $entity->id) : null;

            if ($marked !== null) {
                $books[] = [
                    'entity_id' => (int) $entity->id, 'entity_name' => (string) $entity->name, 'closed_accounts' => $marked,
                    'accounts' => EntityEntriesController::accountsFor($reader, $entity)['accounts'],
                ];
            }
        }

        return $books;
    }
}
