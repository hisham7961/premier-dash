<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Office;

use App\Domain\Access\AuditLogger;
use App\Domain\Strategy\Contracts\Waiting;
use App\Domain\Strategy\Said;
use App\Models\AiConversation;
use App\Models\ReportExport;
use App\Models\StrategyBrief;
use App\Models\StrategyMeeting;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * The morning meeting: one person, one brief, and the questions of the owner answered out of it before anybody
 * asks further.
 *
 * Every answer here is what the brief and the parts hold, put to the voice that answers for it. A model says
 * nothing in it. Whoever asks on does so in a conversation of the assistant, and this keeps only which one.
 */
final readonly class MeetingDesk
{
    /** The questions, and which voice answers for each. */
    public const QUESTIONS = [
        'why' => 'finance', 'today' => 'officer', 'competitors' => 'market', 'opportunities' => 'growth', 'plans' => 'operations', 'missing' => 'review',
    ];

    private const MATTERS = [
        'why' => WhereItBelongs::PERFORMANCE, 'competitors' => WhereItBelongs::COMPETITORS, 'opportunities' => WhereItBelongs::OPPORTUNITIES, 'plans' => WhereItBelongs::PLANS,
    ];

    private const FIRST = 5;

    private const REPORTS = 10;

    public function __construct(private AuditLogger $audit) {}

    /** The meeting of this person over this brief. Opened twice it is one. */
    public function open(StrategyBrief $brief, User $person, string $language): StrategyMeeting
    {
        $meeting = StrategyMeeting::query()->createOrFirst(
            ['user_id' => $person->id, 'brief_id' => $brief->id],
            ['legal_entity_id' => $brief->legal_entity_id, 'language' => $language, 'reports' => [], 'opened_at' => now()],
        );

        if ($meeting->wasRecentlyCreated) {
            $this->audit->log('strategy.meeting.opened', $meeting, [], ['brief_id' => (int) $brief->id], actor: $person);
        } elseif ($meeting->ended_at !== null) {
            $meeting->forceFill(['ended_at' => null])->save();
            $this->audit->log('strategy.meeting.opened', $meeting, [], ['brief_id' => (int) $brief->id], actor: $person);
        }

        return $meeting;
    }

    /**
     * @param  list<Waiting>  $waiting  for this reader, the most pressing first
     * @param  int  $free  critical events nobody has taken on
     * @param  bool  $isLookedFor  whether it is known if there are any
     * @return list<array<string, mixed>>
     */
    public function answers(BriefRead $read, array $waiting, int $couldNotSay, int $free, bool $isLookedFor): array
    {
        $facts = $read->facts();
        $answers = [];

        foreach (self::QUESTIONS as $question => $voice) {
            $of = match ($question) {
                'today' => array_values(array_filter($facts, static fn (array $one): bool => BriefMaker::rank($one['severity']) <= 1)),
                'missing' => array_values(array_filter($facts, static fn (array $one): bool => $one['stale'] !== null || $one['is_unknown'])),
                default => array_values(array_filter($facts, static fn (array $one): bool => ! $one['is_unknown'] && self::matterOf($one) === self::MATTERS[$question])),
            };

            $answers[] = [
                'key' => $question, 'question' => Said::of("strategy_office.questions.{$question}.asked"), 'voice' => $voice, 'voice_name' => Said::of('strategy_office.voices.'.$voice),
                ...$question === 'today' ? ['waiting' => array_slice($waiting, 0, self::FIRST), 'waiting_count' => count($waiting), 'parts_that_could_not_say' => $couldNotSay] : [],
                ...$question === 'missing' ? ['not_known' => [...$read->notKnown(), 'lines_with_gaps' => $read->linesWithGaps(), 'sources' => array_map(BriefRead::sourceInWords(...), $read->sourcesNotRead())]] : [],
                'facts' => array_slice($of, 0, self::FIRST), 'more' => max(0, count($of) - self::FIRST),
                'said' => $question === 'today' && $free > 0 ? Said::of('strategy_office.questions.today.grave', ['count' => (string) $free]) : self::said($question, $of, $read, $waiting, $couldNotSay, $isLookedFor),
            ];
        }

        return $answers;
    }

    /**
     * Which conversation of the assistant this meeting is held in. Only one of this person's own.
     *
     * @return list<string>
     */
    public function heldIn(StrategyMeeting $meeting, User $person, int $conversation): array
    {
        if ($meeting->ai_conversation_id === $conversation) {
            return [];
        }

        $its = AiConversation::query()->where('user_id', $person->id)->find($conversation);
        // What was said in it is about this company and no other, or it is a conversation of its own.
        $isAboutIt = $its !== null && $its->messages()->where('role', 'user')->where(static fn ($asked) => $asked
            ->whereNull('asked_about')->orWhereRaw("coalesce(asked_about->>'kind', '') <> 'strategy_company'")
            ->orWhereRaw("coalesce(asked_about->>'id', '') <> ?", [(string) $meeting->legal_entity_id]))->doesntExist() && $its->messages()->exists();

        if (! $isAboutIt) {
            return ['no_such_conversation'];
        }

        $meeting->forceFill(['ai_conversation_id' => $its->id, 'conversation_gone_at' => null])->save();
        $this->audit->log('strategy.meeting.held_in', $meeting, [], ['conversation_id' => (int) $its->id], actor: $person);

        return [];
    }

    /**
     * Lay a report beside the meeting: a file this person had made and may still open.
     *
     * @return list<string>
     */
    public function layBeside(StrategyMeeting $meeting, User $person, int $report): array
    {
        if (! ReportExport::query()->whereKey($report)->where('user_id', $person->id)->exists()) {
            return ['no_such_report'];
        }

        return DB::transaction(function () use ($meeting, $person, $report): array {
            $held = StrategyMeeting::query()->whereKey($meeting->id)->lockForUpdate()->firstOrFail();
            $all = array_values(array_unique([...$held->reports, $report]));

            if (count($all) > self::REPORTS) {
                return ['too_many_reports'];
            }

            if ($all !== $held->reports) {
                $held->forceFill(['reports' => $all])->save();
                $this->audit->log('strategy.meeting.report_added', $held, [], ['export_id' => $report], actor: $person);
            }

            return [];
        });
    }

    public function end(StrategyMeeting $meeting, User $person): void
    {
        if ($meeting->ended_at === null) {
            $meeting->forceFill(['ended_at' => now()])->save();
            $this->audit->log('strategy.meeting.ended', $meeting, [], [], actor: $person);
        }
    }

    /** @param  array<string, mixed>  $fact  what the books say is about performance, wherever it leads */
    private static function matterOf(array $fact): string
    {
        return $fact['section'] === FiguresOfTheDays::SECTION ? WhereItBelongs::PERFORMANCE : WhereItBelongs::matter($fact['link']);
    }

    /**
     * @param  list<array<string, mixed>>  $facts
     * @param  list<Waiting>  $waiting
     */
    private static function said(string $question, array $facts, BriefRead $read, array $waiting, int $couldNotSay, bool $isLookedFor): Said
    {
        $isAllKnown = $read->isAllKnown();
        $line = match ($question) {
            'today' => match (true) {
                $facts !== [] || $waiting !== [] => 'some',
                $couldNotSay > 0 || $read->withheld || ! $isAllKnown || ! $isLookedFor => 'not_known',
                default => 'none',
            },
            'missing' => $isAllKnown && $facts === [] && ! $read->withheld && $read->more() === 0 && $read->linesWithGaps() === [] && $read->sourcesNotRead() === [] ? 'none' : 'some',
            // A part that says nothing about a matter is not a part that looked and found nothing.
            default => $facts !== [] ? 'some' : ($read->withheld || ! $isAllKnown ? 'not_known' : 'none'),
        };

        return Said::of("strategy_office.questions.{$question}.{$line}");
    }
}
