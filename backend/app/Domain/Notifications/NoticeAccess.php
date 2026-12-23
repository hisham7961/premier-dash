<?php

declare(strict_types=1);

namespace App\Domain\Notifications;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\CompanyContext;
use App\Domain\Access\Engagement;
use App\Domain\Access\EngagementInForce;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Models\Notification;
use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Builder;

/**
 * Which of a person's notices they may still read, asked again at every reading.
 *
 * The dispatcher asks once, when it decides who to tell. Between then and the moment the notice is
 * opened a permission can be taken away, a company withdrawn or a legal entity's grant revoked, and
 * the row still says what it said. So the list, the count, the act of answering and the push all
 * come through here, and a notice nobody may read any more is absent from all four.
 */
final class NoticeAccess
{
    /**
     * @param  list<int>  $companies  the companies the reader may see right now
     * @return Builder<Notification>
     */
    public static function readableBy(User $user, array $companies): Builder
    {
        $entities = LegalEntityContext::grantedTo($user);
        $everywhere = $user->grantedPermissionKeys();
        $given = $user->companyPermissions();

        // Beside what is held for every company, what was given for one of them or for all behind a legal entity.
        $with = static function (array $ids, Closure $reaches) use ($everywhere, $given): array {
            $opens = [];

            foreach ($given === [] ? [] : $ids as $id) {
                $also = array_filter(array_keys($given), static fn (string $permission): bool => $reaches($permission, $id));

                if ($also !== []) {
                    $opens[$id] = self::readableWith([...$everywhere, ...$also]);
                }
            }

            return $opens;
        };

        $readable = Notification::query()->visibleTo(
            $user,
            $companies,
            self::typesWithheldFrom($user),
            $entities,
            self::readableWith($everywhere),
            $with($companies, static fn (string $permission, int $company): bool => in_array($company, $given[$permission], true)),
            $with($entities, static fn (string $permission, int $entity): bool => CompanyAuthority::coversEntity($user, $permission, $entity)),
        );

        foreach (self::typesOpenForSome($user) as $type => $where) {
            $readable->where(static fn (Builder $one): Builder => $one->where('type', '<>', $type)->orWhereIn('company_id', $where));
        }

        if ($user->isFromOutside()) {
            $readable->where(self::openedTo($user));
        }

        // The alert that names an Odoo account is for whoever may know of that account now.
        if (! $user->is_owner) {
            $readable->where(static fn (Builder $one): Builder => $one
                ->where('type', '<>', NotificationTypes::SYNC_FAILING)
                ->orWhereNull('data->odoo_connection_id')
                ->orWhereIn('data->odoo_connection_id', array_map(strval(...), CompanyContext::accountsKnownTo($user))));
        }

        return $readable;
    }

    /**
     * What an engagement opens to somebody from outside, as {@see Engagement::tells()} says it, asked of what
     * is kept. A kind that is written to one person is on their list because it was theirs, and so is the
     * day of work they were given.
     */
    private static function openedTo(User $adviser): Closure
    {
        $areas = app(EngagementInForce::class)->areasOf($adviser);

        return static function (Builder $one) use ($areas): void {
            $one->where('level', 1)->where(static function (Builder $either) use ($areas): void {
                $either->whereIn('type', Engagement::TELL_WHAT_IS_THEIRS)
                    ->orWhere(static fn (Builder $day): Builder => $day->whereIn('type', Engagement::TELL_OF_A_DAY)->where('data->kind', Engagement::WORK));

                foreach ($areas as $entity => $opened) {
                    $either->orWhere(static fn (Builder $day): Builder => $day->whereIn('type', Engagement::TELL_OF_A_DAY)
                        ->where('legal_entity_id', $entity)
                        ->whereIn('data->kind', Engagement::daysUnder($opened)));
                }
            });
        };
    }

    /**
     * The permissions that open a notice naming them. One about amounts of tax that was written before
     * they had a permission of their own names only the one they were in, so that one alone opens none.
     *
     * @param  list<string>  $held
     * @return list<string>
     */
    private static function readableWith(array $held): array
    {
        return array_values(array_filter($held, static fn (string $one): bool => array_diff(Permissions::figuresNeed($one), $held) === []));
    }

    /**
     * The types whose permission this person does not hold today.
     *
     * Named by what is refused and not by what is allowed, so that a type written outside the
     * catalogue (a finished report, say) keeps reaching the person it was made for.
     *
     * @return list<string>
     */
    public static function typesWithheldFrom(User $user): array
    {
        $withheld = [];

        foreach (NotificationTypes::catalogue() as $type => $meta) {
            if (! self::isFor($user, $meta)) {
                $withheld[] = $type;
            }
        }

        return $withheld;
    }

    /**
     * Whether a person can be told of a kind at all: by its permission, or by one of several where each of
     * the things it tells of has its own.
     *
     * Not asked for the companies in view: an inbox is about every company its reader has.
     *
     * @param  array<string, mixed>  $meta  what the catalogue says of the kind
     */
    public static function isFor(User $user, array $meta): bool
    {
        $opens = $meta['any_of'] ?? array_filter([$meta['permission']]);

        return $opens === []
            || array_filter($opens, static fn (string $one): bool => CompanyAuthority::holdsSomewhere($user, $one)) !== [];
    }

    /**
     * The types whose permission they were given for named companies, and hold nowhere else.
     *
     * @return array<string, list<int>> by type, the companies a notice of it may be about
     */
    private static function typesOpenForSome(User $user): array
    {
        $given = array_diff_key($user->companyPermissions(), array_flip($user->grantedPermissionKeys()));
        $types = [];

        foreach ($given === [] ? [] : NotificationTypes::catalogue() as $type => $meta) {
            if (isset($given[$meta['permission'] ?? ''])) {
                $types[$type] = $given[$meta['permission']];
            }
        }

        return $types;
    }
}
