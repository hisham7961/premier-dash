<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Tower;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\EntityClock;
use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Enterprise\Center\EnterpriseSwitch;
use App\Domain\Legal\Officer\OnBehalfOf;
use App\Domain\Strategy\Contracts\TakesATurn;
use App\Domain\Strategy\Contracts\Turn;
use App\Domain\Strategy\Contracts\TurnTold;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Said;
use App\Domain\Strategy\Scoring\ScoreDesk;
use App\Models\LegalEntity;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * Once a day how a company does is worked out and kept, so that the first page has it at once and its course can be
 * drawn. It is asked in the name of somebody who may see every part of it, and is read only by whoever holds the rights
 * that stand behind it. Where nobody sees all of it nothing is kept: a score that leaves something out is another one.
 */
final readonly class HealthKeptDaily implements TakesATurn
{
    private const DAYS = 30;

    private const NEEDS = [P::ENTERPRISE_VIEW, P::ENTERPRISE_VIEW_OPERATIONS, P::ENTERPRISE_VIEW_TREASURY, P::ENTERPRISE_VIEW_MARKETING, P::ENTERPRISE_VIEW_COMMERCE, P::ENTERPRISE_VIEW_TECHNOLOGY, P::LEGAL_VIEW, P::STRATEGY_VIEW, P::FINANCE_VIEW_PROFIT];

    public function __construct(private EnterpriseSwitch $switch, private EnterpriseHealth $health, private OnBehalfOf $behalf, private ScoreDesk $desk, private CompanyKnowledge $knowledge, private EntityClock $clock) {}

    public function name(): string
    {
        return 'enterprise.tower.health';
    }

    public function queue(): string
    {
        return 'strategy';
    }

    public function dueSlot(LegalEntity $company, CarbonImmutable $now): ?string
    {
        return $now->hour >= 5 && $this->switch->worksFor($company) ? $now->toDateString() : null;
    }

    public function take(Turn $turn): TurnTold
    {
        $company = $turn->company;
        $reader = User::query()->with(['role.permissions', 'permissionOverrides', 'companies', 'companyAccess'])->where('is_active', true)->orderBy('id')->get()->first(static fn (User $one): bool => array_all(self::NEEDS, static fn (string $right): bool => CompanyAuthority::holdsForEntity($one, $right, (int) $company->id)));

        if ($reader === null) {
            return new TurnTold(TurnTold::PARTLY, [], [Said::of('enterprise_tower.turn.nobody_sees_all')]);
        }

        [$kept] = $this->behalf->run((int) $reader->id, (int) $company->id, self::NEEDS, function (User $as) use ($company): ?bool {
            $today = CarbonImmutable::parse($this->clock->today($company)->toDateString());
            $told = $this->health->of($company, DateRange::of($today->subDays(self::DAYS), $today->subDay()), $as);

            if ($told === null || ! $told->isWhole) {
                return false;
            }

            $this->desk->keep($told->score, $this->knowledge->of($company), null, $told->needs);

            return true;
        });

        return $kept === true ? new TurnTold(TurnTold::DONE, [Said::of('enterprise_tower.turn.kept')], [], ['kept' => 1]) : new TurnTold(TurnTold::PARTLY, [], [Said::of('enterprise_tower.turn.not_told')]);
    }
}
