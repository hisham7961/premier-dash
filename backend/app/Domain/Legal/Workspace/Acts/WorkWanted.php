<?php

declare(strict_types=1);

namespace App\Domain\Legal\Workspace\Acts;

use App\Domain\Legal\Officer\OfficerProposals;
use App\Domain\Legal\Officer\OfficerWords;
use App\Domain\Legal\Rules\RuleCitation;
use App\Domain\Legal\Work\TaskBoard;
use App\Domain\Legal\Work\TaskTrail;
use App\Domain\Legal\Work\WorkHolder;
use App\Models\LegalEntity;
use App\Models\LegalObligation;
use App\Models\Task;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

/**
 * The work inside the business that an entity's duties call for, on the one task list.
 *
 * A duty that falls due gets the task to meet it, and a rule nobody could apply gets the task to look
 * at why. One task for one duty, ever: somebody who closed it closed it.
 */
final readonly class WorkWanted
{
    public function __construct(private TaskBoard $board, private TaskTrail $trail) {}

    /**
     * @param  array<string, mixed>  $about  what the trail says it came out of
     * @return array{made: list<array{task: Task, duty: LegalObligation, new: bool}>, problems: list<string>}
     */
    public function open(LegalEntity $entity, string $until, User $by, string $origin, ?int $officerRunId, array $about): array
    {
        $made = [];
        $problems = [];

        foreach ([Task::OBLIGATION_FILING => $this->due($entity, $until), Task::OBLIGATION_REVIEW => $this->undecided($entity, $until)] as $kind => $duties) {
            foreach ($duties as $duty) {
                $had = Task::query()->forSubject($duty)->where('kind', $kind)->latest('id')->first();

                if ($had instanceof Task) {
                    $made[] = ['task' => $had, 'duty' => $duty, 'new' => false];

                    continue;
                }

                [$task, $why] = $this->one($entity, $duty, $kind, $by, $origin, $officerRunId);

                if ($task === null) {
                    $problems = [...$problems, ...$why];

                    continue;
                }

                $this->trail->opened($task, $by, $about);
                $made[] = ['task' => $task, 'duty' => $duty, 'new' => true];
            }
        }

        return ['made' => $made, 'problems' => array_values(array_unique($problems))];
    }

    /** @return array{0: ?Task, 1: list<string>} */
    private function one(LegalEntity $entity, LegalObligation $duty, string $kind, User $by, string $origin, ?int $officerRunId): array
    {
        $owner = $duty->owner;
        $holder = $owner !== null && WorkHolder::problems($owner, (int) $entity->id) === [] ? $owner : $by;
        $locale = OfficerProposals::localeOf($holder);

        return $this->board->openFor($duty, $kind, [
            'title' => self::called($duty, $kind)[$locale],
            'detail' => (string) __('legal_acts.work.'.self::words($duty, $kind).'.detail', [], $locale),
            'target_on' => $duty->due_on?->toDateString(),
            'origin' => $origin,
            'legal_officer_run_id' => $officerRunId,
        ], $by, WorkHolder::problems($holder, (int) $entity->id) === [] ? $holder : null);
    }

    /**
     * What the work of a duty is called. It is kept in the language of whoever it is given to, and other
     * people read of it too.
     *
     * @return array{en: string, ar: string}
     */
    public static function called(LegalObligation $duty, string $kind): array
    {
        $topic = (string) $duty->topic;
        $what = RuleCitation::topics()[$topic] ?? ['en' => $topic, 'ar' => $topic];
        $place = $duty->jurisdiction;
        $say = static fn (string $locale, ?string $where): string => (string) __('legal_acts.work.'.self::words($duty, $kind).'.title', [
            'what' => $what[$locale],
            'period' => (string) $duty->period_key,
            'place' => $place === null ? OfficerWords::plain('nowhere_stated', $locale) : (string) $where,
        ], $locale);

        return ['en' => $say('en', $place?->name), 'ar' => $say('ar', $place?->name_ar ?: $place?->name)];
    }

    private static function words(LegalObligation $duty, string $kind): string
    {
        return match (true) {
            $kind !== Task::OBLIGATION_FILING => 'undecided',
            $duty->isToRegister() => 'to_register',
            default => 'due',
        };
    }

    /** @return Collection<int, LegalObligation> */
    private function due(LegalEntity $entity, string $until): Collection
    {
        return LegalObligation::query()->with(['jurisdiction', 'owner', 'rule:id,kind'])
            ->where('legal_entity_id', $entity->id)
            ->where('applicability', 'yes')
            ->whereIn('lifecycle_state', ActsWanted::UNFINISHED)
            // One question for the company, on its page, and not a piece of work for each.
            ->exceptUntold()
            ->whereDate('due_on', '<=', $until)
            ->orderBy('due_on')->orderBy('id')
            ->limit(200)->get();
    }

    /**
     * One for each rule nobody could apply, on the first day it would matter. Not one for every month
     * the rule comes round.
     *
     * @return Collection<int, LegalObligation>
     */
    private function undecided(LegalEntity $entity, string $until): Collection
    {
        return LegalObligation::query()->with(['jurisdiction', 'owner'])
            ->where('legal_entity_id', $entity->id)
            ->where('applicability', 'unknown')
            ->whereNotIn('lifecycle_state', [LegalObligation::CLOSED, LegalObligation::ACCEPTED])
            ->where(static fn ($when) => $when->whereNull('due_on')->orWhereDate('due_on', '<=', $until))
            ->orderBy('due_on')->orderBy('id')
            ->get()
            ->unique(static fn (LegalObligation $duty): string => $duty->jurisdiction_id.'|'.$duty->legal_rule_id.'|'.$duty->topic)
            ->values();
    }
}
