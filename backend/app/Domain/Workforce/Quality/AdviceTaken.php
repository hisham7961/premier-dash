<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Quality;

use App\Domain\Access\Permissions as P;
use App\Domain\Workforce\Actor;
use App\Domain\Workforce\Events\EventType;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Domain\Workforce\Orders\OrderList;
use App\Domain\Workforce\Orders\OrderRights;
use App\Domain\Workforce\Orders\Stage;
use App\Models\AuditLog;
use App\Models\User;
use App\Models\WorkforceAdviceTaken;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceDeploymentVersion;
use App\Models\WorkforceEmployee;
use App\Models\WorkforceEvent;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use App\Models\WorkforceTrial;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use JsonException;

/**
 * From an advice to the form it means, and from what was carried out there back to the advice. The form is the one of
 * the Studio, of the employee or of the Academy, and it decides and refuses as ever: here it is only filled in.
 *
 * An advice is counted anew each time and is gone once it was followed. So whoever opens the form takes a sealed note
 * with them, which says what was advised, to whom and when. The note does nothing by itself: what was carried out is
 * looked for in the records of the office, and only what this person did there since they opened the form is kept, once
 * however many notes they took.
 */
final readonly class AdviceTaken
{
    /** Older than so many hours, a note is no more what stood when it was done. */
    public const NOTE_HOURS = 24;

    /** What the act behind each takes. The rest takes the right to change the staff. */
    private const TAKES = ['move_work' => P::WORKFORCE_ASSIGN, 'hold' => P::WORKFORCE_APPOINT, 'retire' => P::WORKFORCE_APPOINT, 'join' => P::WORKFORCE_APPOINT];

    public function __construct(private Advice $advice) {}

    /** The same as long as it is the same advice, whatever its counts are today. */
    public static function keyOf(array $one): string
    {
        return substr(hash('sha256', implode('|', [$one['kind'], $one['deployment'] ?? $one['role'], $one['with'] ?? '', $one['because'][0]['issue'] ?? ''])), 0, 20);
    }

    public static function mayFollow(array $one, User $reader, WorkforceOffice $office): bool
    {
        return OfficesInReach::holdsFor($reader, self::TAKES[$one['kind']] ?? P::WORKFORCE_STAFF, $office);
    }

    /** The page it is decided on, with the name of the advice, by which the page fills itself in. */
    public static function formOf(array $one, ?int $office = null): string
    {
        $key = 'advice='.self::keyOf($one);

        return match ($one['kind']) {
            'train' => "/workforce/academy/employees/{$one['deployment']}?{$key}",
            'specialise' => "/workforce/studio?change={$one['deployment']}&{$key}",
            // The one that is there longer stays, the other hands over what it has and retires.
            'join' => "/workforce/employees/{$one['with']}?act=retired&{$key}",
            'move_work' => "/workforce/employees/{$one['deployment']}?act=hand_over&{$key}",
            'hold' => "/workforce/employees/{$one['deployment']}?act=suspended&{$key}",
            'retire' => "/workforce/employees/{$one['deployment']}?act=retired&{$key}",
            'share' => "/workforce/studio/new?from=role:{$one['role']}&kind=".WorkforceEmployee::SHARED."&{$key}".($office === null ? '' : '&office='.$office),
        };
    }

    /** @return array<string, mixed>|null the advice as it stands now, or null where nothing speaks for it any more */
    public function find(WorkforceOffice $office, string $key): ?array
    {
        return array_find($this->advice->for($office), static fn (array $one): bool => hash_equals(self::keyOf($one), $key));
    }

    /**
     * What the form has in it when it opens.
     *
     * @return array<string, mixed>
     */
    public function filledIn(array $one, User $reader, WorkforceOffice $office): array
    {
        return match ($one['kind']) {
            'specialise' => ['terms' => ['skills' => $this->skillsLeft($one)], 'without' => $one['because'][1]['work']],
            'join' => ['successor' => 'd'.$one['deployment'], 'heir' => 'd'.$one['deployment']],
            'move_work' => ['to' => 'd'.$one['with'], 'orders' => $this->someOf($one, $reader, $office)],
            'train' => ['issue' => $one['because'][0]['issue'], 'work' => $one['because'][0]['work']],
            default => [],
        };
    }

    public function noteOf(array $one, User $reader, WorkforceOffice $office): string
    {
        // What is kept is read by everybody in this office, so it says nothing of how much is done in the others.
        $one['because'] = $one['kind'] === 'share' ? [['key' => 'little_work_here', 'count' => $one['by_office'][(int) $office->id] ?? 0, 'of' => null, 'share' => null, 'issue' => null, 'work' => null]] : $one['because'];

        return Crypt::encryptString(json_encode(['office' => (int) $office->id, 'by' => (int) $reader->id, 'at' => now()->toIso8601String(), 'nonce' => bin2hex(random_bytes(8))]
            + array_intersect_key($one, array_flip(['kind', 'deployment', 'with', 'because', 'role'])), JSON_THROW_ON_ERROR));
    }

    /**
     * Keeps what this person did about the advice since they opened its form.
     *
     * @return array{0: WorkforceAdviceTaken|null, 1: list<string>}
     */
    public function carriedOut(WorkforceOffice $office, User $by, string $note): array
    {
        try {
            $one = json_decode(Crypt::decryptString($note), true, 8, JSON_THROW_ON_ERROR);
        } catch (DecryptException|JsonException) {
            return [null, ['no_such_advice']];
        }

        if (($one['office'] ?? null) !== (int) $office->id || ($one['by'] ?? null) !== (int) $by->id || now()->subHours(self::NOTE_HOURS)->gt($one['at'])) {
            return [null, ['no_such_advice']];
        }

        return DB::transaction(function () use ($one, $office, $by, $note): array {
            // One at a time in an office: of two notes about one act the second finds what the first left.
            WorkforceOffice::query()->whereKey($office->id)->lockForUpdate()->first();
            $its = ['office_id' => $office->id, 'note' => hash('sha256', $note)];
            $mine = WorkforceAdviceTaken::query()->where(['office_id' => $office->id, 'kind' => $one['kind'], 'by_user_id' => $by->id]);

            if (($kept = WorkforceAdviceTaken::query()->where($its)->first()) !== null) {
                return [$kept, []];
            }

            // Pieces of work that were moved have no one event: those moved after the last ones that were kept are new.
            $last = $one['kind'] === 'move_work' ? (clone $mine)->where(['deployment_id' => $one['deployment'], 'with_id' => $one['with']])->where('at', '>=', $one['at'])->orderByDesc('id')->first() : null;
            $did = $this->lookFor($one, $office, $by, $last?->at);

            if ($did === null) {
                return $last === null ? [null, ['nothing_was_carried_out']] : [$last, []];
            }

            $kept = $one['kind'] === 'move_work' ? null : $mine->where($did)->first();

            return [$kept ?? WorkforceAdviceTaken::query()->create($its + [
                'kind' => $one['kind'], 'deployment_id' => $one['deployment'] ?? $did['done_to_id'], 'with_id' => $one['with'] ?? null, 'because' => $one['because'],
                'by_user_id' => $by->id, 'advised_at' => $one['at'], 'at' => now(),
            ] + $did), []];
        });
    }

    /**
     * What led to the acts of a history, by their numbers.
     *
     * @param  Collection<int, int>  $seqs
     * @return Collection<int, WorkforceAdviceTaken>
     */
    public static function behind(WorkforceDeployment $deployment, Collection $seqs): Collection
    {
        return WorkforceAdviceTaken::query()->where('office_id', $deployment->office_id)->where('done_to_id', $deployment->id)->whereIn('event_seq', $seqs)->get()->keyBy('event_seq');
    }

    /** @return array{did: string, done_to_id: int, event_seq: int|null, count: int|null}|null */
    private function lookFor(array $one, WorkforceOffice $office, User $by, ?CarbonImmutable $after): ?array
    {
        $told = static fn (EventType $type): Builder => WorkforceEvent::query()->where('office_id', $office->id)->where('type', $type->value)
            ->where('actor_kind', Actor::PERSON)->where('actor_id', $by->id)->where('at', '>=', $one['at'])->orderByDesc('seq');
        $came = static function (int $to, string $state, string $did) use ($told): ?array {
            $event = $told(EventType::DeploymentStage)->where('deployment_id', $to)->where('facts->to', $state)->first();

            return $event === null ? null : ['did' => $did, 'done_to_id' => $to, 'event_seq' => $event->seq, 'count' => null];
        };

        return match ($one['kind']) {
            'hold' => $came($one['deployment'], WorkforceDeployment::SUSPENDED, 'paused'),
            'retire' => $came($one['deployment'], WorkforceDeployment::RETIRED, 'retired'),
            'join' => $came($one['with'], WorkforceDeployment::RETIRED, 'retired'),
            'move_work' => ($moved = $this->movedSince($one, $office, $by, $after)) === 0 ? null : ['did' => 'work_moved', 'done_to_id' => $one['deployment'], 'event_seq' => null, 'count' => $moved],
            // The test of the Academy, or a version that was begun after it.
            'train' => ($trial = WorkforceTrial::query()->where('deployment_id', $one['deployment'])->where('asked_by', $by->id)->where('asked_at', '>=', $one['at'])->orderByDesc('id')->value('id')) === null ? $this->versionSince($one, $by, $told)
                : ['did' => 'trial_begun', 'done_to_id' => $one['deployment'], 'event_seq' => null, 'count' => (int) $trial],
            'specialise' => $this->versionSince($one, $by, $told),
            'share' => ($made = WorkforceDeployment::query()->where('office_id', $office->id)->where('created_at', '>=', $one['at'])->whereHas('employee', static fn (Builder $who): Builder => $who->where('kind', WorkforceEmployee::SHARED)->where('template_key', $one['role'])->where('created_by', $by->id))->orderByDesc('id')->first()) === null ? null
                : ['did' => 'shared_begun', 'done_to_id' => (int) $made->id, 'event_seq' => $told(EventType::DeploymentStage)->where('deployment_id', $made->id)->reorder('seq')->first()?->seq, 'count' => null],
            default => null,
        };
    }

    /** @param Closure(EventType): Builder<WorkforceEvent> $told @return array{did: string, done_to_id: int, event_seq: int|null, count: int|null}|null */
    private function versionSince(array $one, User $by, Closure $told): ?array
    {
        $version = WorkforceDeploymentVersion::query()->where('deployment_id', $one['deployment'])->where('made_by', $by->id)->where('created_at', '>=', $one['at'])->orderByDesc('number')->first();

        return $version === null ? null : ['did' => 'version_begun', 'done_to_id' => $one['deployment'], 'event_seq' => $told(EventType::VersionStage)->where('deployment_id', $one['deployment'])->where('facts->number', $version->number)->reorder('seq')->first()?->seq, 'count' => $version->number];
    }

    /** The advice a test of the Academy was begun for, or null. */
    public static function ofTrial(WorkforceTrial $trial): ?WorkforceAdviceTaken
    {
        return WorkforceAdviceTaken::query()->where(['office_id' => $trial->office_id, 'did' => 'trial_begun', 'count' => $trial->id])->first();
    }

    /** What this person handed from the one to the other, by the trail, which names who had it before, and what is still there. */
    private function movedSince(array $one, WorkforceOffice $office, User $by, ?CarbonImmutable $after): int
    {
        $moved = AuditLog::query()->where('action', 'workforce.order.handed_on')->where('subject_type', (new WorkforceOrder)->getMorphClass())->where('user_id', $by->id)
            ->where('created_at', '>=', CarbonImmutable::parse($one['at'])->utc())->when($after !== null, static fn (Builder $trail): Builder => $trail->where('created_at', '>', $after->utc()))
            ->where('changes->deployment_id->before', $one['deployment'])->where('changes->deployment_id->after', $one['with']);

        return WorkforceOrder::query()->whateverItNeeds()->where('office_id', $office->id)->where('deployment_id', $one['with'])->whereIn('id', $moved->pluck('subject_id')->unique()->all())->count();
    }

    /** All it is let use but what it is weak at. The Studio, its tests and its approvers judge the rest. @return list<array<string, mixed>> */
    private function skillsLeft(array $one): array
    {
        $terms = WorkforceDeployment::query()->with('version')->findOrFail($one['deployment'])->version?->terms ?? [];

        return array_values(array_filter($terms['skills'] ?? [], static fn (array $skill): bool => $skill['key'] !== $one['because'][1]['work']));
    }

    /**
     * Its open work the reader may hand on, and half of what it has too much ticked: the newest that nobody began.
     *
     * @return list<array{order: WorkforceOrder, ticked: bool}>
     */
    private function someOf(array $one, User $reader, WorkforceOffice $office): array
    {
        $open = WorkforceOrder::query()->with([...OrderList::WITH, 'task.assignee:id,name'])->where('office_id', $office->id)->where('deployment_id', $one['deployment'])->whereNotIn('stage', [Stage::Completed, Stage::Closed, Stage::Cancelled])->workOfTheOffice($reader)->orderByDesc('id')->limit(100)->get()
            ->filter(static fn (WorkforceOrder $order): bool => OrderRights::of($order, $reader, $office)->whyNot('reassign') === null);
        $most = intdiv($one['because'][0]['count'] - $one['because'][1]['count'], 2);
        $ticked = $open->filter(static fn (WorkforceOrder $order): bool => in_array($order->stage, [Stage::Requested, Stage::Draft, Stage::Planned, Stage::Queued], true))->take($most)->modelKeys();

        return $open->map(static fn (WorkforceOrder $order): array => ['order' => $order, 'ticked' => in_array($order->id, $ticked, true)])->values()->all();
    }
}
