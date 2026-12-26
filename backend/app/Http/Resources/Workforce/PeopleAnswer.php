<?php

declare(strict_types=1);

namespace App\Http\Resources\Workforce;

use App\Domain\Access\Permissions as P;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Domain\Workforce\Staff\EmployeeHistory;
use App\Domain\Workforce\Staff\Organisation;
use App\Domain\Workforce\Who;
use App\Http\Support\WorkforceReviewView;
use App\Models\User;
use App\Models\WorkforceDepartment;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceEvent;
use App\Models\WorkforceOffice;
use App\Models\WorkforcePerson;

/** The people and employees of an office beside each other: the tree, the story of one, and what a colleague may say yes to. */
final class PeopleAnswer
{
    /** Who somebody is, a person with the title and department they have in this office. @return array<string, mixed> */
    public static function who(User $person, ?WorkforcePerson $as): array
    {
        return [...Who::person($person), 'title' => $as?->title_en ?? $as?->title_ar, 'title_ar' => $as?->title_ar ?? $as?->title_en,
            'department' => $as?->department?->name_en, 'department_ar' => $as?->department?->name_ar, 'look' => (object) ($as->look ?? [])];
    }

    /** @return array<string, mixed> */
    public static function organisation(Organisation $tree, WorkforceOffice $office, User $reader): array
    {
        $names = $tree->departments;
        $nodes = $tree->nodes();
        $who = array_map(static fn (array $one): array => $one['being'] === 'ai' ? Who::employee($one['record']) : self::who($one['record'], $one['colleague']), $nodes);

        return [
            'nodes' => array_values(array_map(static function (string $id, array $one) use ($who, $office): array {
                // A person who is no colleague of the office has no days in it.
                $here = $one['being'] === 'ai' ? $one['record'] : $one['colleague'];

                return [
                    ...$who[$id], 'under' => $one['under'], 'line' => $one['by'], 'reviewer' => $one['reviewer'], 'department_id' => $one['department'],
                    'is_an_owner' => $one['being'] === 'human' && $one['record']->is_owner, 'part' => $one['colleague']?->part, 'reaches_the_office' => $one['here'],
                    // Still named here after their last day, which is another thing than to have lost the company.
                    'has_left' => $one['being'] === 'human' && ! $one['here'] && OfficesInReach::reaches($one['record'], $office),
                    'standing' => $one['colleague']?->standsAs(), 'level' => $one['being'] === 'ai' ? $one['record']->level : null, 'officer' => $one['being'] === 'ai' ? $one['record']->employee?->officer : null,
                    'from_on' => $here?->from_on?->toDateString(), 'until_on' => $here?->until_on?->toDateString(),
                ];
            }, array_keys($nodes), $nodes)),
            'departments' => $names->map(static fn (WorkforceDepartment $one): array => [
                ...StaffAnswer::named($one), 'key' => $one->key, 'under' => $one->parent_id !== null && $names->has($one->parent_id) ? (int) $one->parent_id : null,
                'lead' => $one->lead_deployment_id === null ? null : 'd'.$one->lead_deployment_id, 'manager' => $one->manager_user_id === null ? null : 'u'.$one->manager_user_id,
            ])->values()->all(),
            'empty' => array_map(static fn (array $one): array => ['what' => $one['what'], 'department' => StaffAnswer::named($names->get($one['department'])), 'who' => $one['who'] === null ? null : $who[$one['who']]], $tree->emptyPlaces()),
            'may' => array_keys(array_filter(['staff' => OfficesInReach::holdsFor($reader, P::WORKFORCE_STAFF, $office)])),
        ];
    }

    /** @param  array<string, mixed>  $row  of {@see EmployeeHistory::of()} @return array<string, mixed> */
    public static function happened(array $row): array
    {
        /** @var WorkforceEvent $event */
        $event = $row['event'];

        return [
            'seq' => $event->seq, 'type' => $event->type->value, 'at' => $event->at->toIso8601String(), 'about' => null, 'facts' => (object) $event->facts,
            'who' => $row['by'] instanceof WorkforceDeployment ? Who::employee($row['by']) : Who::person($row['by']),
            // As whoever did it wrote it, or null where nobody was asked why.
            'said' => $row['said'], 'level' => $row['level'],
            'advice' => $row['advice'] === null ? null : ['kind' => WorkforceReviewView::word('advice', $row['advice']->kind), 'to' => "/workforce/performance/advice?done={$row['advice']->id}"],
            'department' => StaffAnswer::named($row['department']), 'department_from' => StaffAnswer::named($row['department_from']),
        ];
    }

    /**
     * What a colleague may say yes to in this office, and what they lack where they may not.
     *
     * @return list<array<string, mixed>>
     */
    public static function mayApprove(User $person, WorkforceOffice $office): array
    {
        $reaches = OfficesInReach::reaches($person, $office);

        return array_map(static function (string $operation) use ($person, $office, $reaches): array {
            $permission = (string) ApprovalOperation::permissionFor($operation);
            $holds = $reaches && OfficesInReach::holdsFor($person, $permission, $office);
            [, $name, $nameAr] = P::catalogue()[$permission] ?? [null, $permission, $permission];

            return ['key' => str_replace('.', '_', $operation), 'may' => $holds, 'why' => $holds ? null : ($reaches ? 'without_the_permission' : 'does_not_reach_the_office'), 'permission' => ['name' => $name, 'name_ar' => $nameAr]];
        }, ApprovalOperation::OF_THE_WORKFORCE);
    }
}
