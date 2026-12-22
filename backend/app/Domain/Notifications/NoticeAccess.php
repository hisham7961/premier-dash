<?php

declare(strict_types=1);

namespace App\Domain\Notifications;

use App\Domain\Access\LegalEntityContext;
use App\Models\Notification;
use App\Models\User;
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
        return Notification::query()->visibleTo(
            $user,
            $companies,
            self::typesWithheldFrom($user),
            LegalEntityContext::grantedTo($user),
            $user->grantedPermissionKeys(),
        );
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
