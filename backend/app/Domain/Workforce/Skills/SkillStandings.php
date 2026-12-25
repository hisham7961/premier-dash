<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Skills;

use App\Domain\Access\Permissions;
use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Contracts\Purses;
use App\Domain\Workforce\Contracts\SaysWhatIsLeft;
use App\Domain\Workforce\Contracts\Skill;
use App\Domain\Workforce\Contracts\SkillCatalogue;
use App\Domain\Workforce\Costs\Amounts;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Models\User;
use App\Models\WorkforceOffice;

/**
 * How every skill stands in one office for one reader: ready, or why not, what is missing and which others are ready in
 * its place. For a page and for whoever puts a team together; the desk asks again at every use.
 */
final readonly class SkillStandings
{
    public function __construct(private SkillCatalogue $catalogue, private SkillRegister $register, private OfficeNeeds $there) {}

    /**
     * @return array<string, array{ready: bool, why: string|null, missing: list<string>, lacks: list<string>, instead: list<string>}> by key
     */
    public function in(WorkforceOffice $office, User $reader): array
    {
        $all = $this->catalogue->all();
        $off = $this->register->whyEachIsOff();
        $held = OfficesInReach::heldAt($reader, (int) $office->id);
        // Each need is looked up once, whichever skills have it.
        $notThere = $this->there->missing(array_values(array_unique(array_merge(...array_values(array_map(static fn (Skill $one): array => $one->definition()->needs, $all)), ...[[]]))), $office);
        $standings = [];

        foreach ($all as $key => $skill) {
            $stands = $skill instanceof Ability ? $skill->standingWithout($notThere, $office) : $skill->standing($office);
            $lacks = array_values(array_diff($skill->definition()->permissions, $held));
            $why = $off[$key] ?? $stands->why ?? ($lacks === [] ? null : 'not_permitted');
            $isOutOfMoney = $why === null && ! $this->canBePaidFor($skill, $office, $reader);
            $why ??= $isOutOfMoney ? 'budget' : null;
            $standings[$key] = ['ready' => $why === null, 'why' => $why, 'missing' => $isOutOfMoney ? ['budget'] : $stands->missing, 'lacks' => $lacks, 'instead' => []];
        }

        foreach ($all as $key => $skill) {
            if (! $standings[$key]['ready'] && $skill instanceof Ability) {
                $standings[$key]['instead'] = array_values(array_filter($skill->instead, static fn (string $other): bool => $standings[$other]['ready'] ?? false));
            }
        }

        return $standings;
    }

    /** Whether the most it may take is there now for this person. The desk asks the purse again at each use. */
    private function canBePaidFor(Skill $skill, WorkforceOffice $office, User $reader): bool
    {
        if ($skill->definition()->cost === 'none') {
            return true;
        }

        $purses = app(Purses::class);

        return ! $purses instanceof SaysWhatIsLeft || $purses->hasRoomFor(ActingFor::person($reader, $office), $skill instanceof Ability ? $skill->atMost() : new Amounts);
    }

    /** @return array{key: string, name: string, name_ar: string} what a right is called */
    public static function right(string $key): array
    {
        [, $name, $arabic] = Permissions::catalogue()[$key];

        return ['key' => $key, 'name' => $name, 'name_ar' => $arabic];
    }
}
