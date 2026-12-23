<?php

declare(strict_types=1);

namespace App\Domain\Notifications;

use App\Domain\Access\CompanyAuthority;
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

        return Notification::query()->visibleTo(
            $user,
            $companies,
            self::typesWithheldFrom($user),
            $entities,
            self::readableWith($everywhere),
            $with($companies, static fn (string $permission, int $company): bool => in_array($company, $given[$permission], true)),
            $with($entities, static fn (string $permission, int $entity): bool => CompanyAuthority::coversEntity($user, $permission, $entity)),
        );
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
            if ($meta['permission'] !== null && ! $user->hasPermission($meta['permission'])) {
                $withheld[] = $type;
            }
        }

        return $withheld;
    }
}
