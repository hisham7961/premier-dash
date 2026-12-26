<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Rhythm;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Work\Assignee;
use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Contracts\Capabilities;
use App\Domain\Workforce\Contracts\SkillCatalogue;
use App\Domain\Workforce\Offices\OfficeContext;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Domain\Workforce\Offices\WorkforceSwitch;
use App\Domain\Workforce\Orders\Given;
use App\Domain\Workforce\Orders\OrderBoard;
use App\Domain\Workforce\Orders\OrderDraft;
use App\Domain\Workforce\Orders\OrderStanding;
use App\Domain\Workforce\Skills\SkillDesk;
use App\Domain\Workforce\Staff\Terms;
use App\Domain\Workforce\Work\Methods;
use App\Models\User;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;

/**
 * Gives an employee work that nobody asked for at that moment. Being due or having been heard of gives no right: the
 * person it is for, the employee, its terms, its level and whatever holds are asked now, as for any other work, and
 * from there on it is a piece of work like all the others.
 */
final readonly class Waking
{
    public const LEFT = 'the_employee_has_left';

    public const SCHEDULE = 'schedule';

    public const HEARD = 'heard';

    /** What passes by itself or by somebody's hand. The time waits for it as long as it makes sense. @var list<string> */
    private const PASSES = [OrderStanding::OFFICE_RESTS, OrderStanding::HELD, OrderStanding::NOT_AT_WORK, 'research_is_paused', 'money_is_stopped', 'nobody_decides', 'skills_are_not_there'];

    /** With these the schedule stops, until a person turns it on again. @var list<string> */
    public const STOPS = [OrderStanding::PERSON_IS_GONE, 'not_yours_to_give'];

    public function __construct(private OfficeContext $offices, private WorkforceSwitch $switch, private Capabilities $capabilities, private SkillCatalogue $skills, private OrderBoard $board) {}

    /** Whether this only has to be waited for. */
    public static function passes(string $why): bool
    {
        return in_array($why, self::PASSES, true);
    }

    /** For what was heard there is no next hour, so it waits for room among the projects as well. @return list<string> */
    public static function whatWasHeardWaitsFor(): array
    {
        return [...self::PASSES, 'too_many_open_projects'];
    }

    /**
     * Why it may not begin now, or null. Asked in no office yet.
     *
     * @param  string|null  $skill  what it does, and `method` where that is a kind of work of several
     */
    public function whyNot(WorkforceOffice $office, WorkforceDeployment $who, ?int $person, string $cameFrom, int $id, ?string $skill, ?string $method = null): ?string
    {
        $for = $person === null ? null : OfficesInReach::person($person, (int) $office->id);
        $terms = $who->version === null ? null : Terms::read($who->version->terms);
        $needs = match (true) {
            $method !== null => Methods::all()[$method]?->needs() ?? [],
            default => array_filter([$skill]),
        };

        return match (true) {
            $who->state === WorkforceDeployment::RETIRED => self::LEFT,
            ! $this->switch->worksFor($office) => OrderStanding::OFFICE_RESTS,
            $for === null => OrderStanding::PERSON_IS_GONE,
            ! OfficesInReach::holdsFor($for, Permissions::WORKFORCE_ASSIGN, $office) => 'not_yours_to_give',
            $terms === null, ! $who->isAtWork() => OrderStanding::NOT_AT_WORK,
            $terms->level < 2 => 'level_too_low',
            array_diff($needs, array_keys($terms->skills)) !== [] => 'not_among_its_skills',
            default => $this->whyNotItsSkills($office, $who, $for, $terms, $cameFrom, $id, $needs),
        };
    }

    /**
     * Called after {@see self::whyNot()} said nothing.
     *
     * @param  array{en: string, ar: string}  $title
     * @param  array{en: string, ar: string}  $purpose
     * @param  array{en: string, ar: string}  $result
     * @param  array<string, mixed>  $as  what else the draft says
     */
    public function give(WorkforceOffice $office, WorkforceDeployment $who, int $person, string $cameFrom, int $id, array $title, array $purpose, array $result, array $as): Given
    {
        $in = Terms::read($who->version->terms)->language === 'en' ? 'en' : 'ar';

        return $this->offices->within((int) $office->id, $person, fn (WorkforceOffice $office, User $for): Given => $this->board->give(new OrderDraft(...$as + [
            'title' => mb_substr($title[$in], 0, 255), 'purpose' => mb_substr($purpose[$in], 0, 2000), 'to' => Assignee::employee($who), 'kind' => $cameFrom === self::SCHEDULE ? 'scheduled' : 'event',
            'expects' => ['result' => mb_substr($result[$in], 0, 1000), 'language' => $in], 'cameFrom' => $cameFrom, 'cameFromId' => $id,
        ]), ActingFor::person($for, $office)));
    }

    /** @param  list<string>  $needs */
    private function whyNotItsSkills(WorkforceOffice $office, WorkforceDeployment $who, User $for, Terms $terms, string $cameFrom, int $id, array $needs): ?string
    {
        // Not a piece of work yet: it says what would begin, so that the levels and the holds are asked for just that.
        $wouldBe = new WorkforceOrder(['office_id' => $office->id, 'kind' => $cameFrom === self::SCHEDULE ? 'scheduled' : 'event', 'on_behalf_of' => $for->id, 'deployment_id' => $who->id, 'came_from' => $cameFrom, 'came_from_id' => $id]);
        $acting = ActingFor::employee($who, $for, $office, $terms->permissions, $wouldBe);

        foreach ($needs === [] ? [null] : $needs as $key) {
            $skill = $key === null ? null : $this->skills->get($key);

            if ($key !== null && $skill === null) {
                return 'skills_are_not_there';
            }

            $verdict = $this->capabilities->of($acting, $skill === null ? 'read_records' : SkillDesk::actOf($skill), $skill?->definition());

            // What takes a yes begins: it is asked for out of the work, where somebody can read what it is about.
            if (! $verdict->allowed && ! $verdict->needsAnApproval()) {
                return match (true) {
                    str_starts_with((string) $verdict->why, 'held_') => OrderStanding::HELD,
                    $verdict->why === 'office_does_not_work' => OrderStanding::OFFICE_RESTS,
                    $verdict->why === 'employee_not_at_work' => OrderStanding::NOT_AT_WORK,
                    $verdict->why === 'person_has_lost_the_office' => OrderStanding::PERSON_IS_GONE,
                    default => (string) $verdict->why,
                };
            }
        }

        return null;
    }
}
