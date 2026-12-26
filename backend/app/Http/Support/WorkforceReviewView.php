<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Access\Permissions;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Domain\Workforce\Orders\WhyItStands;
use App\Domain\Workforce\Quality\CheckList;
use App\Domain\Workforce\Quality\Contradictions;
use App\Domain\Workforce\Quality\Inspection;
use App\Domain\Workforce\Quality\Issues;
use App\Domain\Workforce\Quality\Severity;
use App\Domain\Workforce\Quality\WhoMayReview;
use App\Domain\Workforce\Who;
use App\Domain\Workforce\Work\WorkResult;
use App\Models\User;
use App\Models\WorkforceCheck;
use App\Models\WorkforceDeliverable;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use App\Models\WorkforceReview;
use Illuminate\Support\Collection;

/** A review as its reader is told of it: as a line of a list, and as the one page on which it is given. */
final class WorkforceReviewView
{
    private const WORDS = 'workforce_quality.';

    /** What a result says, as its own page has it. */
    private const CONTENT = ['asked', 'answer', 'parts', 'figures', 'tables', 'findings', 'sources', 'coverage', 'unknown', 'assumptions', 'advice', 'made', 'words'];

    /** @var array<string, array<string, string>> by language: the same dozen measures are explained beside each of three hundred employees */
    private static array $said = [];

    public const WITH = ['reviewer:id,name', 'reviewingEmployee.employee', 'reviewingEmployee.department', 'worker.employee', 'worker.department', 'reportsTo:id,name'];

    /**
     * @param  iterable<WorkforceReview>  $reviews
     * @return list<array<string, mixed>>
     */
    public static function lines(iterable $reviews): array
    {
        $reviews = collect($reviews);
        $titles = self::titles($reviews->pluck('order_id'));

        return $reviews->map(static fn (WorkforceReview $one): array => self::line($one, $titles))->values()->all();
    }

    /** @return array<string, mixed> */
    public static function whole(WorkforceReview $review, WorkforceOffice $office, User $reader): array
    {
        $made = WorkforceDeliverable::query()->findOrFail($review->deliverable_id);
        $order = WorkforceOrder::query()->findOrFail($review->order_id);
        // The other of the two may rest on something this reader does not hold, and then it is not shown.
        $beside = $review->beside_id === null ? null : WorkforceDeliverable::query()->with(['deployment.employee', 'deployment.department'])->find($review->beside_id);
        $result = WorkResult::read($made->content);
        $why = self::whyNot($review, $made, $order, $office, $reader);
        $faults = array_column(array_filter($made->checks, static fn (array $one): bool => ! $one['passed']), 'key');
        $mayPutAside = array_values(array_filter(array_diff($faults, $review->set_aside), CheckList::mayBeSetAside(...)));
        $isOpen = $review->state === WorkforceReview::WAITING && $why === [];

        return self::line($review, self::titles(collect([$review->order_id]))) + [
            'may' => array_keys(array_filter(['give' => $isOpen, 'set_aside' => $isOpen && $review->kind === WorkforceReview::DUE && $mayPutAside !== [] && OfficesInReach::holdsFor($reader, Permissions::WORKFORCE_GOVERN, $office)])),
            'why_not' => $review->state === WorkforceReview::WAITING ? Refusal::sentences($why, 'workforce_quality') : [],
            'verdicts' => self::named('verdicts', WorkforceReview::VERDICTS[$review->kind]),
            'choices' => ['issues' => self::named('issues', Issues::ALL), 'severities' => self::named('severities', array_column(Severity::cases(), 'value'))],
            'result' => self::result($made, $reader),
            'beside' => $beside === null ? null : self::result($beside, $reader) + ['made_by' => Who::employee($beside->deployment), 'order' => self::orderOf((int) $beside->order_id, (int) $office->id, self::titles(collect([$beside->order_id])))],
            'beside_is_hidden' => $review->beside_id !== null && $beside === null,
            'differences' => $beside === null ? [] : Contradictions::sideBySide($result, WorkResult::read($beside->content)),
            'checks' => self::checks(WorkforceCheck::query()->where('deliverable_id', $made->id)->orderByDesc('id')->get()->unique('key')),
            'may_be_set_aside' => $mayPutAside,
            'before' => self::lines(WorkforceReview::query()->with(self::WITH)->where('order_id', $review->order_id)->whereKeyNot($review->id)->orderBy('id')->limit(50)->get()),
        ];
    }

    /**
     * How one piece of work went through the checks and who looked at it: every result it had, why one was sent back,
     * and what came after.
     *
     * @return array<string, mixed>
     */
    public static function ofOrder(WorkforceOrder $order, WorkforceOffice $office, User $reader): array
    {
        $results = WorkforceDeliverable::query()->where('order_id', $order->id)->orderBy('number')->get();
        $checks = WorkforceCheck::query()->where('order_id', $order->id)->orderBy('id')->get();
        $reviews = WorkforceReview::query()->with(self::WITH)->where('order_id', $order->id)->orderBy('id')->get();
        $before = $checks->where('moment', 'before');
        $mayFollow = app(WhoMayReview::class)->askedForIt($reader, $order) || (int) $order->responsible_user_id === (int) $reader->id || OfficesInReach::holdsFor($reader, Permissions::WORKFORCE_REVIEW, $office);

        return [
            'order' => self::orderOf((int) $order->id, (int) $office->id, self::titles(collect([$order->id]))) + ['stage' => $order->stage->value, 'look_on' => $order->look_on?->toDateString(), 'expected_outcome' => $order->expected_outcome],
            'before' => self::checks($before->where('gate', $before->last()?->gate)),
            'results' => $results->map(static fn (WorkforceDeliverable $one): array => self::result($one) + [
                'checks' => self::checks($checks->where('deliverable_id', $one->id)->sortByDesc('id')->unique('key')),
                'reviews' => self::lines($reviews->where('deliverable_id', $one->id)),
            ])->all(),
            'outcomes' => self::named('verdicts', WorkforceReview::VERDICTS[WorkforceReview::OUTCOME]),
            'may' => array_keys(array_filter([
                'say_outcome' => $mayFollow && in_array($order->stage->value, ['completed', 'closed'], true) && $results->contains('state', WorkforceDeliverable::PASSED),
                'ask_for_a_look' => OfficesInReach::holdsFor($reader, Permissions::WORKFORCE_REVIEW, $office) && $results->contains('state', WorkforceDeliverable::PASSED),
            ])),
        ];
    }

    /**
     * @param  Collection<int, WorkforceCheck>  $checks
     * @return list<array<string, mixed>>
     */
    public static function checks(Collection $checks): array
    {
        $order = array_flip(array_column(CheckList::all(), 'key'));

        return $checks->sortBy(static fn (WorkforceCheck $one): int => $order[$one->key] ?? 99)->map(static fn (WorkforceCheck $one): array => [
            'key' => $one->key, ...self::check($one->key), 'moment' => self::word('moments', $one->moment), 'state' => self::word('check_states', $one->state), 'severity' => $one->severity === null ? null : self::word('severities', $one->severity),
            'why' => $one->why === null ? null : ['code' => $one->why, 'en' => WhyItStands::said($one->why, 'en'), 'ar' => WhyItStands::said($one->why, 'ar')],
            'saw' => (object) $one->saw, 'at' => $one->created_at?->toIso8601String(), 'may_be_set_aside' => CheckList::mayBeSetAside($one->key),
        ])->values()->all();
    }

    /** @return array{name: string, name_ar: string, how: string, how_ar: string} */
    public static function check(string $key): array
    {
        return ['name' => self::say('checks.'.$key.'.name', 'en'), 'name_ar' => self::say('checks.'.$key.'.name', 'ar'), 'how' => self::say('checks.'.$key.'.how', 'en'), 'how_ar' => self::say('checks.'.$key.'.how', 'ar')];
    }

    /** @return array{code: string, en: string, ar: string} */
    public static function word(string $list, string $code): array
    {
        return ['code' => $code, 'en' => self::say($list.'.'.$code, 'en'), 'ar' => self::say($list.'.'.$code, 'ar')];
    }

    /**
     * @param  list<string>  $codes
     * @return list<array{code: string, en: string, ar: string}>
     */
    public static function named(string $list, array $codes): array
    {
        return array_map(static fn (string $one): array => self::word($list, $one), $codes);
    }

    public static function say(string $key, string $locale, array $with = []): string
    {
        $say = static fn (): string => (string) __(self::WORDS.$key, $with, $locale);

        return $with === [] ? self::$said[$locale][$key] ??= $say() : $say();
    }

    /** @return list<string> */
    private static function whyNot(WorkforceReview $review, WorkforceDeliverable $made, WorkforceOrder $order, WorkforceOffice $office, User $reader): array
    {
        $kind = app(Inspection::class)->ofResult($made, $order, $office, askAgain: false)->about;

        return app(WhoMayReview::class)->keepsFrom($review, $reader, $made, $order, $office, $kind);
    }

    /** @return array<string, mixed> */
    private static function line(WorkforceReview $one, Collection $titles): array
    {
        $byAi = $one->isByAnEmployee();

        return [
            'id' => (int) $one->id, 'kind' => self::word('kinds', $one->kind), 'level' => self::word('levels', $one->level), 'why' => self::word('asked_because', $one->why), 'state' => self::word('states', $one->state),
            'order' => self::orderOf((int) $one->order_id, (int) $one->office_id, $titles), 'made_by' => Who::employee($one->worker), 'reviewer' => $byAi ? Who::employee($one->reviewingEmployee) : Who::person($one->reviewer), 'answers_to' => Who::person($one->reportsTo),
            'verdict' => $one->verdict === null ? null : self::word('verdicts', $one->verdict), 'severity' => $one->severity === null ? null : self::word('severities', $one->severity), 'method' => $one->method === null ? null : self::word('methods', $one->method),
            'findings' => array_map(static fn (array $found): array => ['issue' => self::word('issues', $found['issue']), 'severity' => self::word('severities', $found['severity']), 'said' => $found['said'] ?? null, 'evidence' => $found['evidence'] ?? [],
                'order' => isset($found['order']) ? ['id' => (int) $found['order'], 'to' => self::page('work', (int) $found['order'], (int) $one->office_id)] : null,
                // Why no work came of what was to be followed up.
                'not_given' => ($found['not_given'] ?? null) === null ? null : self::whyNoTask((string) $found['not_given'])], $one->findings),
            'note' => $one->said, 'qualification' => $one->qualification, 'remarks' => self::named('notes', array_keys(array_filter(['an_ai_looked' => $byAi && $one->state === WorkforceReview::GIVEN, 'as_stated' => $one->qualification !== null, 'asked_for_it' => $one->asked_for_it && $one->kind !== WorkforceReview::OUTCOME, 'outcome' => $one->kind === WorkforceReview::OUTCOME]))),
            'set_aside' => $one->set_aside === [] ? null : ['checks' => array_map(static fn (string $key): array => ['key' => $key] + self::check($key), $one->set_aside), 'why' => $one->set_aside_why, 'by' => Who::person(User::query()->find($one->set_aside_by)), 'at' => $one->set_aside_at?->toIso8601String()],
            'asked_at' => $one->created_at?->toIso8601String(), 'given_at' => $one->given_at?->toIso8601String(), 'digest' => $one->digest, 'lock_version' => $one->lock_version, 'to' => self::page('quality/reviews', (int) $one->id, (int) $one->office_id),
        ];
    }

    /** @return array<string, mixed> */
    private static function result(WorkforceDeliverable $made, ?User $reader = null): array
    {
        return ['id' => (int) $made->id, 'number' => $made->number, 'form' => $made->form, 'state' => $made->state, 'made_at' => $made->created_at?->toIso8601String(), 'model' => $made->model, 'to' => self::page('results', (int) $made->id, (int) $made->office_id)] + ($reader !== null ? ['content' => array_intersect_key(WorkforceWorkView::whole($made, $reader), array_flip(self::CONTENT))] : []);
    }

    /** @return array{code: string, en: string|null, ar: string|null} */
    private static function whyNoTask(string $code): array
    {
        $said = static fn (string $locale): ?string => WhyItStands::said($code, $locale) ?? (trans()->has('workforce_board.problems.'.$code, $locale, false) ? (string) __('workforce_board.problems.'.$code, locale: $locale) : null);

        return ['code' => $code, 'en' => $said('en'), 'ar' => $said('ar')];
    }

    private static function page(string $of, int $id, int $office): string
    {
        return '/workforce/'.$of.'/'.$id.'?office='.$office;
    }

    /** @return array{id: int, title: string|null, to: string} */
    private static function orderOf(int $id, int $office, Collection $titles): array
    {
        return ['id' => $id, 'title' => $titles->get($id), 'to' => self::page('work', $id, $office)];
    }

    /** @return Collection<int, string> */
    private static function titles(Collection $orders): Collection
    {
        return WorkforceOrder::query()->toBase()->join('tasks', 'tasks.id', '=', 'workforce_orders.task_id')->whereIn('workforce_orders.id', $orders->unique()->values())->pluck('tasks.title', 'workforce_orders.id');
    }
}
