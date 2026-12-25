<?php

declare(strict_types=1);

namespace App\Http\Resources\Workforce;

use App\Domain\Access\Permissions;
use App\Domain\Workforce\Knowledge\Bearings;
use App\Domain\Workforce\Knowledge\Known;
use App\Domain\Workforce\Knowledge\Recalling;
use App\Domain\Workforce\Knowledge\Sight;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Models\User;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceKnowledge;
use App\Models\WorkforceOffice;

/** An item of an office for one reader. Where its source is closed to them, its words are not told either. */
final readonly class KnowledgeView
{
    public const WITH = ['department', 'deployment.employee', 'saidByEmployee.employee', 'saidBy', 'decider', 'forgetter', 'holder'];

    private bool $mayHold;

    public function __construct(private WorkforceOffice $office, private User $reader, private Sight $sight, private string $today)
    {
        $this->mayHold = OfficesInReach::holdsFor($reader, Permissions::LEGAL_MANAGE_SETTINGS, $office);
    }

    /** @return array<string, mixed> */
    public function of(WorkforceKnowledge $one, Bearings $stands): array
    {
        $told = ! $stands->isGone && $one->forgotten_at === null;
        $isOver = $one->isOver($this->today);

        return [
            'id' => (int) $one->id,
            'layer' => $one->layer,
            'department' => $one->department === null ? null : ['id' => (int) $one->department->id, 'name' => $one->department->name_en, 'name_ar' => $one->department->name_ar],
            'employee' => self::employee($one->deployment),
            'visibility' => $one->visibility,
            'kind' => $one->kind,
            // Why there are no words: the source is closed to this reader or gone, or they were taken away.
            'withheld' => $told ? null : ($one->forgotten_at !== null ? 'forgotten' : 'source_is_closed'),
            'about' => $told ? $one->about : null,
            'text' => $told ? $one->text : null,
            'language' => $one->language,
            'known_as' => $told ? $one->known_as : [],
            'applies_to' => $told ? $one->applies_to : null,
            'source' => $one->source_kind === null || ! $told ? null : [
                'kind' => $one->source_kind, 'id' => $one->source_id, 'title' => $one->source_title, 'version' => $one->source_version, 'on' => $one->source_on?->toDateString(),
                'version_now' => $stands->source?->version, 'link' => $stands->source?->link,
            ],
            'out_of_date' => $isOver ? 'is_over' : $stands->outOfDate,
            'authority' => $one->authority,
            'standing' => Recalling::standing($one),
            'confidence' => $one->confidence,
            'observed_on' => $one->observed_on->toDateString(),
            'valid_from' => $one->valid_from?->toDateString(),
            'valid_until' => $one->valid_until?->toDateString(),
            'state' => match (true) {
                $isOver && in_array($one->state, [WorkforceKnowledge::PROPOSED, WorkforceKnowledge::APPROVED], true) => WorkforceKnowledge::EXPIRED,
                // Agreed on, and told to nobody before its first day.
                $one->state === WorkforceKnowledge::APPROVED && $one->beginsLater($this->today) => 'coming',
                default => $one->state,
            },
            'needs' => array_map(static fn (string $key): array => ['key' => $key] + (Permissions::namesOf([$key])[$key] ?? []), $one->needs),
            'flags' => $one->flags,
            'order_id' => $one->order_id === null ? null : (int) $one->order_id,
            'decision_id' => $one->decision_id === null ? null : (int) $one->decision_id,
            'replaces_id' => $one->replaces_id === null ? null : (int) $one->replaces_id,
            'replaced_by_id' => $one->replaced_by_id === null ? null : (int) $one->replaced_by_id,
            'said_by' => $one->said_by_deployment_id !== null ? ['kind' => 'employee', ...(self::employee($one->saidByEmployee) ?? [])] : ['kind' => 'person', ...self::person($one->saidBy)],
            'said_at' => $one->created_at?->toIso8601String(),
            'decided' => $one->decided_at === null ? null : ['at' => $one->decided_at->toIso8601String(), 'by' => $one->decided_by_rule ? null : self::person($one->decider), 'by_rule' => $one->decided_by_rule, 'note' => $told ? $one->decision_note : null],
            'ended' => $one->ended_at === null ? null : ['at' => $one->ended_at->toIso8601String(), 'why' => $told ? $one->ended_why : null],
            'forgotten' => $one->forgotten_at === null ? null : ['at' => $one->forgotten_at->toIso8601String(), 'by' => $one->forgotten_by === null ? null : self::person($one->forgetter), 'why' => $one->forgotten_why],
            'hold' => $one->held_at === null ? null : ['at' => $one->held_at->toIso8601String(), 'by' => self::person($one->holder), 'why' => $this->mayHold || $this->sight->keeps ? $one->held_why : null],
            'may' => $this->may($one, $told, $isOver),
        ];
    }

    /** @return array<string, mixed> something recalled, from a source or kept here */
    public static function known(Known $one): array
    {
        return [
            'key' => $one->key, 'id' => $one->id, 'layer' => $one->layer, 'kind' => $one->kind, 'about' => $one->about, 'about_ar' => $one->aboutAr, 'text' => $one->text, 'text_ar' => $one->textAr,
            'source' => $one->source, 'link' => $one->link, 'standing' => $one->standing, 'authority' => $one->authority, 'confidence' => $one->confidence, 'applies_to' => $one->appliesTo, 'as_of' => $one->asOf, 'until' => $one->until,
            'out_of_date' => $one->outOfDate, 'says_otherwise' => $one->saysOtherwise, 'legal_entity_id' => $one->companyId, 'is_cut' => $one->isCut,
        ];
    }

    /** @return array{id: int, name: string, name_ar: string}|null */
    public static function employee(?WorkforceDeployment $one): ?array
    {
        return $one?->employee === null ? null : ['id' => (int) $one->id, 'name' => $one->employee->name_en, 'name_ar' => $one->employee->name_ar];
    }

    /** @return array{id: int|null, name: string|null} */
    public static function person(?User $one): array
    {
        return ['id' => $one === null ? null : (int) $one->id, 'name' => $one?->name];
    }

    /** @return list<string> */
    private function may(WorkforceKnowledge $one, bool $told, bool $isOver): array
    {
        $isOwn = $one->said_by_user_id === (int) $this->reader->id;
        $waits = $one->state === WorkforceKnowledge::PROPOSED;

        return array_keys(array_filter([
            'approve' => $waits && $told && ! $isOver && $this->sight->keeps && (! $isOwn || $this->reader->actsAsOwner()),
            'refuse' => $waits && ($this->sight->keeps || $isOwn),
            'correct' => $one->state === WorkforceKnowledge::APPROVED && $told && ! $isOver,
            'end' => $one->state === WorkforceKnowledge::APPROVED && $this->sight->keeps,
            'forget' => $one->forgotten_at === null && $one->held_at === null && $this->sight->keeps,
            'hold' => $one->forgotten_at === null && $one->held_at === null && $this->mayHold,
            'release' => $one->held_at !== null && $this->mayHold,
        ]));
    }
}
