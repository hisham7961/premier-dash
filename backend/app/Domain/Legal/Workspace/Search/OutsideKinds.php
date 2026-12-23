<?php

declare(strict_types=1);

namespace App\Domain\Legal\Workspace\Search;

use App\Domain\Access\OutsideAdvisers;
use App\Domain\Access\Permissions;
use App\Domain\Legal\Capabilities\CapabilityRegister;
use App\Domain\Legal\RecordPage;
use App\Models\LegalDataRoom;
use App\Models\User;
use App\Models\UserLegalEntityAccess;
use Illuminate\Database\Eloquent\Builder;

/**
 * Who was let in from outside, what for, and what was put together for them.
 *
 * All of it is open to whoever may give such a thing. Nobody else is told that it is there, so each
 * kind says which permission opens its page.
 */
final class OutsideKinds
{
    /** @return array<string, array<string, mixed>> */
    public function kinds(User $reader): array
    {
        $theirs = [
            'permission' => Permissions::LEGAL_MANAGE_ADVISORS,
            'opens' => Permissions::LEGAL_MANAGE_ADVISORS,
            'order' => 'desc',
        ];

        return [
            'legal_adviser' => [
                ...$theirs,
                'part' => CapabilityRegister::ADVISORS,
                'of' => PartsInSearch::NOBODY,
                'route' => '/legal/advisors',
                'named' => ['name'],
                'recency' => 'name',
                'order' => 'asc',
                'query' => static fn (string $like): Builder => OutsideAdvisers::visibleTo($reader)
                    ->with('role')
                    ->where('name', 'ilike', $like),
                'present' => static fn ($rows): array => $rows->map(static fn (User $adviser): array => SearchHit::of(
                    $adviser,
                    $adviser->name,
                    [SearchHit::named($adviser->role)],
                ))->all(),
            ],
            // Known by who was engaged and by what for.
            'legal_engagement' => [
                ...$theirs,
                'part' => CapabilityRegister::ADVISORS,
                'route' => '/legal/advisors',
                'named' => ['(select u.name from users u where u.id = user_legal_entity_access.user_id)', 'purpose'],
                'recency' => 'starts_at',
                'query' => static fn (string $like): Builder => OutsideAdvisers::engagementsReachedBy($reader)
                    ->with(['user:id,name', 'legalEntity:id,name,name_ar,short_name'])
                    ->where(static fn (Builder $q): Builder => $q
                        ->where('purpose', 'ilike', $like)
                        ->orWhereIn('user_id', User::query()->withTrashed()
                            ->where('name', 'ilike', $like)
                            ->select('id'))),
                'present' => static fn ($rows): array => $rows->map(static fn (UserLegalEntityAccess $given): array => SearchHit::of(
                    $given,
                    $given->user?->name,
                    [$given->purpose, $given->legalEntity?->displayName(app()->getLocale() === 'ar' ? 'ar' : 'en')],
                    $given->starts_at?->toDateString(),
                    null,
                    (int) $given->legal_entity_id,
                    to: RecordPage::engagement((int) $given->legal_entity_id, (int) $given->id),
                ))->all(),
            ],
            'legal_data_room' => [
                ...$theirs,
                'part' => CapabilityRegister::DATA_ROOM,
                'route' => '/legal/data-room',
                'named' => ['name'],
                'recency' => 'closes_at',
                'query' => static fn (string $like): Builder => LegalDataRoom::query()
                    ->with('legalEntity:id,name,name_ar,short_name')
                    ->where(static fn (Builder $q): Builder => $q
                        ->where('name', 'ilike', $like)
                        ->orWhere('recipient', 'ilike', $like)
                        ->orWhere('purpose', 'ilike', $like)),
                'present' => static fn ($rows): array => $rows->map(static fn (LegalDataRoom $room): array => SearchHit::of(
                    $room,
                    $room->name,
                    [$room->recipient, $room->legalEntity?->displayName(app()->getLocale() === 'ar' ? 'ar' : 'en')],
                    $room->closes_at?->toDateString(),
                    $room->state(),
                    (int) $room->legal_entity_id,
                ))->all(),
            ],
        ];
    }
}
