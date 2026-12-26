<?php

declare(strict_types=1);

namespace App\Domain\Legal;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\CompanyAuthority;
use App\Domain\Analytics\Support\Recurrence;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Legal\Calendar\Dates\ApprovalDates;
use App\Domain\Legal\Monitoring\Watch\ExplainsChanges;
use App\Domain\Legal\Monitoring\Watch\MonitoringSubjects;
use App\Domain\Legal\Monitoring\Watch\PaidResearch;
use App\Models\AppSetting;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * How this business runs its compliance centre: which decisions take two people, how often each
 * subject is looked at, and whether a look may spend money.
 *
 * None of it is law and none of it changes a rule. What the catalogue of decisions already demands two
 * people for is not on offer here, because a setting may ask for more and never for less.
 */
final class LegalSettings
{
    public const UNKNOWN_DECISION = 'there_is_no_such_decision';

    public const NOBODY_ELSE = 'nobody_else_could_decide_it';

    public const NOT_A_SUBJECT = 'there_is_no_such_subject';

    public const NOT_A_RHYTHM = 'there_is_no_such_rhythm';

    public const NOTHING_TO_PAY_WITH = 'paid_research_needs_a_model_and_a_spending_limit';

    public function __construct(private readonly ExplainsChanges $explains, private readonly AuditLogger $audit) {}

    /** @return array<string, mixed> */
    public function shownTo(User $reader): array
    {
        $payer = PaidResearch::switchedOnBy();
        $everybody = self::everybody();

        return [
            'decisions' => array_map(static fn (string $operation): array => [
                'code' => $operation,
                ...ApprovalDates::called($operation),
                'needs_two' => ApprovalOperation::needsASecondPerson($operation),
                // Written into what the decision is, and not a preference anybody holds.
                'always_needs_two' => ApprovalOperation::catalogue()[$operation]['second_person'],
                'who_may_decide' => self::whoMayDecide($operation, $everybody),
            ], ApprovalOperation::keys()),
            'subjects' => array_map(static fn (string $subject): array => [
                'subject' => Worded::of('subject', $subject),
                'cadence' => Worded::of('cadence', MonitoringSubjects::cadenceOf($subject)),
                'default' => Worded::of('cadence', MonitoringSubjects::DEFAULTS[$subject]),
            ], MonitoringSubjects::all()),
            'cadences' => Worded::all('cadence', Recurrence::ALL),
            'paid_research' => [
                'on' => $payer !== null,
                'answered_for_by' => $payer === null ? null : User::query()->find($payer)?->only(['id', 'name']),
                'could_be_turned_on' => $this->explains->canBePaidForBy($reader),
            ],
        ];
    }

    /**
     * @param  array{two_people_for?: list<string>, cadences?: array<string, string>, paid_research?: bool}  $wanted
     * @param  list<string>  $unnamed  decisions its page did not show this person, which stay as they are
     * @return list<string> why nothing was changed, or none
     */
    public function change(User $by, array $wanted, array $unnamed = []): array
    {
        $problems = $this->problemsWith($by, $wanted);

        if ($problems !== []) {
            return $problems;
        }

        $changes = [];

        DB::transaction(function () use ($by, $wanted, $unnamed, &$changes): void {
            if (isset($wanted['two_people_for'])) {
                $was = array_values((array) AppSetting::get(ApprovalOperation::SECOND_PERSON_SETTING, []));
                $now = array_values(array_filter(
                    ApprovalOperation::keys(),
                    static fn (string $key): bool => in_array($key, in_array($key, $unnamed, true) ? $was : $wanted['two_people_for'], true)
                        && ! ApprovalOperation::catalogue()[$key]['second_person'],
                ));

                if ($was !== $now) {
                    AppSetting::set(ApprovalOperation::SECOND_PERSON_SETTING, $now, 'legal', false, (int) $by->id);
                    $changes['two_people_for'] = ['from' => $was, 'to' => $now];
                }
            }

            foreach ($wanted['cadences'] ?? [] as $subject => $cadence) {
                $was = MonitoringSubjects::cadenceOf($subject);

                if ($was !== $cadence) {
                    MonitoringSubjects::change($subject, $cadence, (int) $by->id);
                    $changes['cadence.'.$subject] = ['from' => $was, 'to' => $cadence];
                }
            }

            if (isset($wanted['paid_research']) && $wanted['paid_research'] !== PaidResearch::isOn()) {
                PaidResearch::turn($wanted['paid_research'], (int) $by->id);
                $changes['paid_research'] = ['from' => ! $wanted['paid_research'], 'to' => $wanted['paid_research']];
            }

            if ($changes !== []) {
                $this->audit->log('legal.settings_changed', null, $changes, [], $by);
            }
        });

        return [];
    }

    /**
     * @param  array{two_people_for?: list<string>, cadences?: array<string, string>, paid_research?: bool}  $wanted
     * @return list<string>
     */
    private function problemsWith(User $by, array $wanted): array
    {
        $problems = [];
        $everybody = ($wanted['two_people_for'] ?? []) === [] ? new Collection : self::everybody();

        foreach ($wanted['two_people_for'] ?? [] as $operation) {
            if (! ApprovalOperation::exists($operation)) {
                $problems[] = self::UNKNOWN_DECISION;
            } elseif (self::whoMayDecide($operation, $everybody) < 2) {
                // Asking for a second person where there is only one leaves a decision nobody can take.
                $problems[] = self::NOBODY_ELSE;
            }
        }

        foreach ($wanted['cadences'] ?? [] as $subject => $cadence) {
            if (! MonitoringSubjects::exists((string) $subject)) {
                $problems[] = self::NOT_A_SUBJECT;
            }

            if (! Recurrence::exists($cadence)) {
                $problems[] = self::NOT_A_RHYTHM;
            }
        }

        if (($wanted['paid_research'] ?? false) && ! PaidResearch::isOn() && ! $this->explains->canBePaidForBy($by)) {
            $problems[] = self::NOTHING_TO_PAY_WITH;
        }

        return array_values(array_unique($problems));
    }

    /** @return Collection<int, User> */
    private static function everybody(): Collection
    {
        return User::query()->where('is_active', true)->with(['role.permissions', 'permissionOverrides'])->orderBy('id')->get();
    }

    /**
     * Everybody who could, for every company or for some.
     *
     * @param  Collection<int, User>  $everybody
     */
    private static function whoMayDecide(string $operation, Collection $everybody): int
    {
        $needed = (string) ApprovalOperation::permissionFor($operation);

        return $everybody->filter(static fn (User $person): bool => CompanyAuthority::holdsSomewhere($person, $needed))->count();
    }
}
