<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Talk;

use App\Domain\Workforce\Orders\Stage;
use App\Domain\Workforce\Orders\WhyItStands;
use App\Domain\Workforce\Staff\StillHere;
use App\Domain\Workforce\Who;
use App\Models\User;
use App\Models\WorkforceMeeting as M;
use App\Models\WorkforceMeetingItem as Item;
use App\Models\WorkforceMeetingPerson as Part;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use Illuminate\Database\Eloquent\Collection;

/**
 * The minutes of a meeting, drawn from what was done in it and by nobody's memory. Who joined is who pressed to join;
 * what an employee gave is the result of its work; a decision counts with the name of who approved it. No model writes
 * here, and what is not known is not in them.
 */
final readonly class Minutes
{
    /**
     * @param  list<string>  $may  what the reader may do in the meeting, as `MeetingRights` says
     * @return array<string, mixed> as this reader may read them
     */
    public static function of(M $meeting, User $reader, array $may = []): array
    {
        $parts = Part::query()->where('meeting_id', $meeting->id)->with(['user:id,name', 'deployment.employee', 'deployment.department', 'order'])->orderBy('id')->get();
        $items = Item::query()->where('meeting_id', $meeting->id)->with(['byPerson:id,name', 'byEmployee.employee', 'toPerson:id,name', 'toEmployee.employee', 'decidedBy:id,name', 'order'])->orderBy('id')->get();
        $came = WhatCameOut::of([...$parts->pluck('order_id')->filter()->map(intval(...))->all(), ...$items->pluck('order_id')->filter()->map(intval(...))->all()], $reader);
        // How it stands is told of a part whose work asks for more than its reader holds. What it is, and the way to it, are not.
        $over = WorkforceOrder::query()->whateverItNeeds()->whereKey($parts->pluck('order_id')->filter())->whereIn('stage', Stage::settled())->pluck('id')->flip();
        $held = WorkforceOrder::query()->whateverItNeeds()->whereKey($parts->pluck('order_id')->filter())
            ->whereIn('stage', [Stage::NeedsAnswer->value, Stage::NeedsApproval->value, Stage::InReview->value, Stage::Blocked->value])->pluck('stage_reason', 'id');
        $references = app(WhatItPointsTo::class);
        $of = static fn (string $kind): array => array_values(array_map(static fn (Item $one): array => self::item($one, $reader, $references, $may), $items->where('kind', $kind)->all()));

        return [
            'people' => $parts->whereNotNull('user_id')->map(static fn (Part $one): array => [
                'who' => Who::person($one->user), 'did' => $one->did(), 'joined_at' => $one->joined_at?->toIso8601ZuluString(), 'left_at' => $one->left_at?->toIso8601ZuluString(), 'stays' => $one->stays, 'keeps_words' => $meeting->keeps_words && $one->joined_at !== null ? $one->agrees_to_keep : null,
            ])->values()->all(),
            'employees' => $parts->whereNotNull('deployment_id')->map(static fn (Part $one): array => [
                'who' => Who::employee($one->deployment), 'asked_for' => $one->asked_for ?? $meeting->aim, 'did' => self::ofAnEmployee($one, $came, $over->has($one->order_id), $held->has($one->order_id)),
                'why_not' => $one->why_not === null ? self::whyItWaits(isset($came[(int) $one->order_id]) ? null : $held->get($one->order_id)) : TalkWords::both($one->why_not),
                'order' => self::order($one->order), 'gave' => $came[(int) $one->order_id] ?? null,
            ])->values()->all(),
            'evidence' => [...$references->shown($meeting->evidence, $reader), ...$of('evidence')],
            'questions' => $of('question'), 'options' => $of('option'), 'said' => $of('said'),
            // Where two results say otherwise it stands beside what people disagreed on.
            'disagreements' => [...$of('disagreement'), ...array_merge(...array_values(array_map(static fn (array $one): array => array_map(static fn (array $words): array => ['id' => null, 'words' => null, 'found' => $words, 'to' => $one['to']], $one['disagreements']), $came)))],
            'decisions' => $of('decision'),
            'actions' => array_map(static fn (array $one): array => $one + ['came_out' => $came[(int) $items->find($one['id'])?->order_id] ?? null], $of('action')),
            'withheld' => Item::query()->whateverItNeeds()->where('meeting_id', $meeting->id)->count() - $items->count(),
            'digest' => self::digest($meeting),
            'confirmed' => $meeting->confirmed_at === null ? null : ['by' => $meeting->confirmedBy?->name, 'at' => $meeting->confirmed_at->toIso8601ZuluString(), 'still' => $meeting->confirmed_digest === self::digest($meeting)],
        ];
    }

    /**
     * What somebody who was not there has to know, in a few lines, and what of it is theirs.
     *
     * @param  array<string, mixed>  $minutes
     * @return array{was_there: bool, lines: list<array{en: string, ar: string}>, yours: list<array<string, mixed>>}
     */
    public static function inShort(M $meeting, array $minutes, User $reader): array
    {
        $there = array_filter($minutes['people'], static fn (array $one): bool => $one['did'] !== 'invited');
        $approved = array_filter($minutes['decisions'], static fn (array $one): bool => $one['state'] === 'approved' && $one['words'] !== null);
        $open = array_filter($minutes['questions'], static fn (array $one): bool => $one['state'] === 'open' && $one['words'] !== null);
        $gave = array_filter($minutes['employees'], static fn (array $one): bool => $one['did'] === 'gave');
        $elsewhere = array_filter($minutes['decisions'], static fn (array $one): bool => $one['belongs_to'] !== 'here');
        $lines = [TalkWords::say('short.attendance', ['joined' => count($there), 'invited' => count($minutes['people'])])];
        $meeting->outcome === M::WENT_QUIET && $lines[] = TalkWords::say('short.went_quiet');
        $minutes['employees'] === [] || $lines[] = TalkWords::say('short.employees', ['gave' => count($gave), 'asked' => count($minutes['employees'])]);
        $own = array_filter($approved, static fn (array $one): bool => $one['is_ones_own']);
        $lines[] = $approved === [] ? TalkWords::say('short.nothing_decided') : TalkWords::say('short.decided', ['number' => count($approved)]);

        foreach ([['short.decision', array_diff_key($approved, $own)], ['short.decision_of_ones_own', $own], ['short.elsewhere', $elsewhere], ['short.open_question', $open]] as [$key, $all]) {
            foreach (array_slice($all, 0, 5) as $one) {
                $one['words'] === null || $lines[] = TalkWords::say($key, ['words' => mb_strimwidth($one['words'], 0, 300, '…')]);
            }
        }

        $minutes['disagreements'] === [] || $lines[] = TalkWords::say('short.disagreements', ['number' => count($minutes['disagreements'])]);
        $minutes['withheld'] > 0 && $lines[] = TalkWords::say('short.withheld');

        return [
            'was_there' => array_any($there, static fn (array $one): bool => $one['who']['id'] === 'u'.$reader->id), 'lines' => $lines,
            'yours' => array_values(array_filter($minutes['actions'], static fn (array $one): bool => ($one['to']['id'] ?? null) === 'u'.$reader->id)),
        ];
    }

    /** Whether somebody may approve or refuse a decision: not what they proposed themselves, but for the owner, who stands over all of it. */
    public static function mayJudge(Item $decision, User $by): bool
    {
        return $decision->by_user_id !== (int) $by->id || $by->actsAsOwner();
    }

    /**
     * Of what was done and what came out of it, by codes, numbers and words as they stand; the same for every reader.
     * That what was said is forgotten when its time is over changes nothing of it, so its words are not in here.
     */
    public static function digest(M $meeting): string
    {
        $parts = Part::query()->where('meeting_id', $meeting->id)->orderBy('id')->get();
        /** @var Collection<int, Item> $items */
        $items = Item::query()->whateverItNeeds()->where('meeting_id', $meeting->id)->orderBy('id')->get();

        $came = WhatCameOut::marksOf([...$parts->pluck('order_id')->filter()->all(), ...$items->pluck('order_id')->filter()->all()]);

        return hash('sha256', json_encode([
            $meeting->subject, $meeting->aim, $meeting->agenda, $meeting->evidence, $meeting->outcome,
            $parts->map(static fn (Part $one): array => [$one->user_id, $one->deployment_id, $one->stays, $one->asked_for, $one->order_id, $one->why_not, $came[$one->order_id] ?? null])->all(),
            $items->map(static fn (Item $one): array => [$one->id, $one->kind, $one->kind === 'said' ? null : $one->words, $one->state, $one->belongs_to, $one->refs, $one->answers_id, $one->to_user_id, $one->to_deployment_id, $one->due_on?->toDateString(), $one->order_id, $one->decided_by, $one->note, $came[$one->order_id] ?? null])->all(),
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }

    /**
     * @param  list<string>  $may
     * @return array<string, mixed>
     */
    private static function item(Item $one, User $reader, WhatItPointsTo $references, array $may): array
    {
        return [
            'id' => (int) $one->id, 'words' => $one->words, 'words_are_gone' => $one->words_gone_at !== null, 'by' => Who::person($one->byPerson) ?? Who::employee($one->byEmployee), 'at' => $one->created_at?->toIso8601ZuluString(),
            'state' => $one->state, 'answers' => $one->answers_id, 'refs' => $references->shown($one->refs, $reader), 'seen' => $one->lock_version,
            'belongs_to' => $one->belongs_to, 'decided_at_page' => self::PAGES[$one->belongs_to] ?? null, 'decided_by' => $one->decidedBy?->name, 'is_ones_own' => $one->decided_by !== null && $one->decided_by === $one->by_user_id, 'decided_at' => $one->decided_at?->toIso8601ZuluString(), 'note' => $one->note,
            'to' => Who::person($one->toPerson) ?? Who::employee($one->toEmployee), 'due_on' => $one->due_on?->toDateString(), 'order' => self::order($one->order),
            'may' => self::may($one, $reader, $may),
        ];
    }

    /**
     * What this reader may do with one point as it stands now. The desk asks again.
     *
     * @param  list<string>  $may
     * @return list<string>
     */
    private static function may(Item $one, User $reader, array $may): array
    {
        $isOpen = $one->state === 'proposed' && $one->words !== null;

        return array_keys(array_filter([
            'decide' => $isOpen && $one->kind === 'decision' && $one->belongs_to === 'here' && in_array('decide', $may, true) && self::mayJudge($one, $reader),
            'give' => $isOpen && $one->kind === 'action' && in_array('give', $may, true),
            'answer' => $one->kind === 'question' && $one->state === 'open' && in_array('write', $may, true),
            'take_back' => $one->by_user_id === (int) $reader->id ? in_array($one->state, ['noted', 'open', 'proposed'], true) && in_array('take_back', $may, true)
                : in_array($one->state, ['open', 'proposed'], true) && in_array('take_back_for_another', $may, true) && self::isLeftBehind($one),
        ]));
    }

    /** Whether nobody is there who could take a point back as their own. */
    public static function isLeftBehind(Item $one): bool
    {
        return app(StillHere::class)->named($one->by_user_id, WorkforceOffice::query()->whateverTheOffice()->findOrFail($one->office_id)) === null;
    }

    /** Where a decision that is not of the office is decided. */
    private const PAGES = ['strategy' => '/strategy/decisions', 'legal' => '/legal/approvals'];

    /** @return array{id: int, stage: string, to: string}|null */
    private static function order(?WorkforceOrder $order): ?array
    {
        return $order === null ? null : ['id' => (int) $order->id, 'stage' => $order->stage->value, 'to' => Who::pageOfOrder($order)];
    }

    /** @param  array<int, array<string, mixed>>  $came */
    private static function ofAnEmployee(Part $one, array $came, bool $isOver, bool $isHeld): string
    {
        return match (true) {
            isset($came[(int) $one->order_id]) => 'gave',
            $one->order_id === null => $one->why_not === null ? 'not_asked_yet' : 'could_not',
            $isOver => 'gave_nothing',
            $isHeld => 'waits_for_somebody',
            default => 'works_on_it',
        };
    }

    /** @return array{en: string, ar: string}|null */
    private static function whyItWaits(?string $reason): ?array
    {
        $said = $reason === null ? null : WhyItStands::said($reason, 'en');

        return $said === null ? null : ['en' => $said, 'ar' => (string) WhyItStands::said($reason, 'ar')];
    }
}
