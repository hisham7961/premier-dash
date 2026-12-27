<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Access\MissingPermission;
use App\Domain\Access\Permissions;
use App\Domain\Enterprise\Center\EnterpriseScope;
use App\Domain\Enterprise\Center\EnterpriseSwitch;
use App\Domain\Enterprise\Center\NamedCompanies;
use App\Domain\Enterprise\Center\OpenCompanies;
use App\Domain\Strategy\Center\CompaniesInReach;
use App\Models\LegalEntity;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;

/**
 * What stands in front of the addresses of the connectivity center, for one company and for several.
 *
 * In this order: a company the reader may not know of is not there, whoever may not view the center is told that,
 * whoever holds only part of a company's books is told why it is closed to them, and last that it is off.
 */
final readonly class EnterpriseDoor
{
    public function __construct(private StrategyDoor $door, private EnterpriseSwitch $switch, private EnterpriseScope $scope) {}

    /**
     * @param  non-empty-list<int>  $asked
     * @param  bool  $evenIfOff  for the address that turns it on
     * @return array<int, string> why each of them that is closed is closed
     *
     * @throws ModelNotFoundException<LegalEntity>
     * @throws MissingPermission where they may view it for none of them
     */
    public function whyNot(User $reader, array $asked, bool $evenIfOff = false): array
    {
        $why = [];

        foreach ($asked as $id) {
            $why[$id] = OpenCompanies::whyNot($reader, $id);

            if ($why[$id] === CompaniesInReach::NOT_THERE) {
                throw (new ModelNotFoundException)->setModel(LegalEntity::class, [$id]);
            }
        }

        if (! $reader->hasPermission(Permissions::ENTERPRISE_VIEW) && array_all($why, static fn (?string $one): bool => $one !== null && $one !== EnterpriseSwitch::OFF)) {
            throw MissingPermission::of(Permissions::ENTERPRISE_VIEW, $reader);
        }

        return array_filter($why, static fn (?string $one): bool => $one !== null && ! ($evenIfOff && $one === EnterpriseSwitch::OFF));
    }

    /**
     * From here on the request is about the companies that are open and no other, whatever is chosen at the top of the
     * page. The number of somebody else's record is then no record at all.
     *
     * @param  non-empty-list<int>  $asked
     * @param  array<int, string>  $why
     */
    public function enter(User $reader, array $asked, array $why): void
    {
        $open = array_values(array_diff($asked, array_keys($why)));

        // Named while all of them are in scope, and out of it before anything is read of them.
        $this->door->narrowTo($reader, $asked);
        $named = NamedCompanies::of($asked);
        $why === [] || $this->door->narrowTo($reader, $open);

        $this->scope->companies = $named->only($open)->values();
        $this->scope->leftOut = array_map(static fn (int $id): array => ['company' => $named[$id], 'why' => $why[$id]], array_keys($why));
    }

    /** @param  string  $why  its sentence is in `enterprise_base.closed` */
    public static function closed(string $why, int $status = 403): JsonResponse
    {
        return response()->json([
            'error' => $why === EnterpriseSwitch::OFF ? 'enterprise_is_off' : $why,
            'message' => (string) __('enterprise_base.closed.'.$why, [], 'en'),
            'message_ar' => (string) __('enterprise_base.closed.'.$why, [], 'ar'),
        ], $status);
    }
}
