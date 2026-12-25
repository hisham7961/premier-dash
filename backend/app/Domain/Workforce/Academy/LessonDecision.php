<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Academy;

use App\Domain\Approvals\DecisionRule;
use App\Domain\Approvals\HearsWhenDropped;
use App\Domain\Approvals\HoldsItsRecord;
use App\Domain\Approvals\NamesWhoPrepared;
use App\Domain\Approvals\ToldOnlyToSome;
use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Contracts\Keeper;
use App\Domain\Workforce\Governance\AtTheGate;
use App\Domain\Workforce\Governance\InItsOffice;
use App\Domain\Workforce\Governance\WhatIsAsked;
use App\Domain\Workforce\Knowledge\ToKeep;
use App\Domain\Workforce\Offices\OfficeTrail;
use App\Models\Approval;
use App\Models\User;
use App\Models\WorkforceKnowledge;
use App\Models\WorkforceLesson;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use RuntimeException;

/** A yes makes a lesson of it and has it remembered in its office. It gives no right and changes no employee. */
final readonly class LessonDecision implements DecisionRule, HearsWhenDropped, HoldsItsRecord, NamesWhoPrepared, ToldOnlyToSome
{
    public function __construct(private AtTheGate $gate, private InItsOffice $inside, private OfficeTrail $trail, private Keeper $keeper) {}

    public function entrusts(Approval $request, User $by): bool
    {
        return false;
    }

    public function isKeptFrom(Approval $request, User $reader): bool
    {
        return self::rests($request, $reader);
    }

    /** Whether the lesson, or the work it came of, rests on something this reader may not see. */
    public static function rests(Approval $request, User $reader): bool
    {
        $lesson = self::lesson($request);
        $order = $lesson?->order_id === null ? null : WorkforceOrder::query()->whateverTheOffice()->whateverItNeeds()->find($lesson->order_id);

        return array_any($lesson->needs ?? [], static fn (string $right): bool => ! $reader->hasPermission($right)) || ($order !== null && WhatIsAsked::keepsFrom($order, $reader));
    }

    public function preparers(Approval $request): array
    {
        // Everybody whose words it holds, also those that say what would be better: these are what is remembered.
        return self::lesson($request)?->writers() ?? [];
    }

    public function objections(Approval $request, User $by, string $decision): array
    {
        $lesson = self::lesson($request);

        return match (true) {
            $lesson === null => ['unknown:record'],
            $lesson->state !== WorkforceLesson::PROPOSED || LessonDesk::digest($lesson) !== $request->subject_version => ['state_moved'],
            $decision !== Approval::APPROVED => [],
            default => $this->inside->whyNot($request, $by, static fn (WorkforceOffice $office): array => WorkBehind::among(WorkforceLesson::query()->whereKey($lesson->id), $by)->exists() ? [] : ['unknown:record']),
        };
    }

    public function hold(Approval $request): void
    {
        WorkforceLesson::query()->whateverTheOffice()->whateverItNeeds()->whereKey($request->subject_id)->lockForUpdate()->first();
    }

    public function changedSince(Approval $request, User $by, string $act): array
    {
        return self::lesson($request)?->state === WorkforceLesson::PROPOSED ? [] : ['state_moved'];
    }

    public function decided(Approval $decided, User $by): void
    {
        $yes = $decided->status === Approval::APPROVED;

        $this->inside->do($decided, $by, function (WorkforceOffice $office) use ($decided, $by, $yes): void {
            $lesson = WorkforceLesson::query()->whateverItNeeds()->findOrFail($decided->subject_id);
            $kept = null;
            // It holds before it is remembered: nothing is remembered of a lesson that does not.
            $lesson->fill([
                'state' => $yes ? WorkforceLesson::ADOPTED : WorkforceLesson::REFUSED, 'approval_id' => $decided->id, 'settled_by' => $by->id, 'settled_at' => now(), 'settled_note' => $decided->decision_note, 'lock_version' => $lesson->lock_version + 1,
            ])->save();

            if ($yes) {
                [$kept, $problems] = $this->keeper->remember(ActingFor::person($by, $office), new ToKeep(
                    kind: 'lesson', about: $lesson->title, text: (string) $lesson->better, source: ['kind' => LessonsAdopted::KEY, 'id' => (int) $lesson->id, 'title' => $lesson->title, 'version' => null, 'on' => $lesson->observed_on?->toDateString()],
                    restsOn: $lesson->needs, layer: $lesson->department_id === null ? WorkforceKnowledge::OF_THE_COMPANY : WorkforceKnowledge::OF_THE_WORK, departmentId: $lesson->department_id, language: $lesson->language,
                    confidence: ['sure' => 'high', 'likely' => 'medium'][$lesson->cause] ?? 'low', decisionId: $lesson->decision_id,
                ));
                // An adoption that nobody could remember would be none. The whole decision is taken back with its reason.
                $kept === null && throw new RuntimeException('The lesson could not be kept: '.implode(', ', $problems));
            }

            $lesson->fill(['knowledge_id' => $kept])->save();
            $this->trail->write($yes ? 'workforce.lesson.adopted' : 'workforce.lesson.refused', $office, $lesson, $by, ['number' => (int) $lesson->id]);
            $this->gate->answered($office, $decided, $by, ['deployment' => $lesson->deployment_id, 'order' => $lesson->order_id]);
        });
    }

    /** Taken back, it is what it was before it was handed on: looked at, and nobody's lesson yet. */
    public function dropped(Approval $request, ?User $by): void
    {
        $lesson = self::lesson($request);

        if ($lesson?->state === WorkforceLesson::PROPOSED) {
            $lesson->fill(['state' => WorkforceLesson::REVIEWED, 'approval_id' => null, 'lock_version' => $lesson->lock_version + 1])->save();
        }
    }

    private static function lesson(Approval $request): ?WorkforceLesson
    {
        return WorkforceLesson::query()->whateverTheOffice()->whateverItNeeds()->where('office_id', $request->payload['office'] ?? 0)->find($request->subject_id);
    }
}
