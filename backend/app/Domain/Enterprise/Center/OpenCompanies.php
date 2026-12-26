<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Center;

use App\Domain\Access\AuthorityCeiling;
use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Strategy\Center\CompaniesInReach;
use App\Models\User;

/**
 * For which companies the connectivity center is open to somebody: they hold every book of the company, may view the
 * center for it, and it is on for it.
 *
 * It is asked at the door, by every job when it begins and before it hands anything over, and by whatever tells
 * somebody of the center without standing in it: a file, a task, an approval, a kept answer. An answer of yesterday
 * is no answer: rights are taken away while work waits.
 */
final readonly class OpenCompanies
{
    public const NOT_PERMITTED = 'not_permitted';

    /**
     * Why it is closed to them, or null where it is open.
     *
     * @param  string  $permission  what they want to do, where that is more than looking; the view right is asked with it
     */
    public static function whyNot(User $reader, int $company, string $permission = Permissions::ENTERPRISE_VIEW): ?string
    {
        return CompaniesInReach::whyNot($reader, $company) ?? match (true) {
            ! CompanyAuthority::holdsForEntity($reader, Permissions::ENTERPRISE_VIEW, $company),
            ! CompanyAuthority::holdsForEntity($reader, $permission, $company) => self::NOT_PERMITTED,
            ! app(EnterpriseSwitch::class)->isOnFor($company) => EnterpriseSwitch::OFF,
            default => null,
        };
    }

    /** @return list<int> asked in one go; off, it costs nothing */
    public static function of(User $reader, string $permission = Permissions::ENTERPRISE_VIEW): array
    {
        $switch = app(EnterpriseSwitch::class);

        if (! $switch->isOn() || $reader->isFromOutside()) {
            return [];
        }

        $granted = array_values(array_filter(LegalEntityContext::grantedTo($reader), static fn (int $one): bool => array_all(
            array_unique([Permissions::ENTERPRISE_VIEW, $permission]),
            static fn (string $each): bool => CompanyAuthority::holdsForEntity($reader, $each, $one),
        )));

        return $switch->among(CompanyAuthority::withAllTheirBooks($reader, $granted));
    }

    /**
     * Where what the center wrote may be read in what is being asked now. Null is wherever the work reaches: it is
     * done for nobody, and no ceiling keeps it from the center.
     *
     * @return list<int>|null
     */
    public static function whereItIsRead(?User $reader): ?array
    {
        return match (true) {
            $reader !== null => self::of($reader),
            app(AuthorityCeiling::class)->allows(Permissions::ENTERPRISE_VIEW) => null,
            default => [],
        };
    }
}
