<?php

declare(strict_types=1);

namespace App\Domain\Ai\Chat;

use App\Domain\Access\AuditLogger;
use App\Domain\Ai\Gateway\AiSettings;
use App\Models\AiConversation;
use App\Models\LegalExecutiveRun;
use App\Models\StrategyDecision;
use App\Models\StrategyMeeting;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as Rows;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * How long a conversation is kept after its last word.
 *
 * Without an end until somebody who administers the assistant sets one: no period is set by the product. The
 * days are whole days of the installation's calendar, so that what was said this morning never goes a few hours
 * early. What goes, goes whole: turns, sources, kept results, and the files that hang on the conversation alone.
 * A recording was never kept. The ledger of costs and the trail hold no words of it, and stay.
 *
 * One that something still running rests on is not taken: a meeting nobody has ended, a review by the executives
 * under way, a decision that is not over. Nobody is told whose any of them are.
 */
final readonly class ConversationsKept
{
    public const LEAST_DAYS = 30;

    public const MOST_DAYS = 3650;

    /** How many one night takes. What is past its day beyond that goes the next night. */
    public const A_NIGHT = 5000;

    private const PIECE = 200;

    public const MEETING = 'meeting';

    public const REVIEW = 'review';

    public const DECISION = 'decision';

    public const CHANGED = 'ai.conversations_kept_changed';

    public const TAKEN = 'ai.conversations_taken_away';

    private const KEY = 'ai.conversations_kept_days';

    public function __construct(private AuditLogger $audit) {}

    /** The days after the last word, or null where there is no end. */
    public function days(): ?int
    {
        $days = AiSettings::int(self::KEY, 0, 0, self::MOST_DAYS);

        // Fewer than anybody may set was not set by anybody, and nothing is deleted on it.
        return $days < self::LEAST_DAYS ? null : $days;
    }

    /**
     * What a period would do if it held from now on. Counts only.
     *
     * @return array{days: int|null, before: string|null, would_go: int, still_needed: int, first_night: string|null}
     */
    public function outlook(?int $days): array
    {
        if ($days === null) {
            return ['days' => null, 'before' => null, 'would_go' => 0, 'still_needed' => 0, 'first_night' => null];
        }

        $before = self::before($days);
        $past = self::past($before)->count();
        $go = self::past($before)->whereNotIn('id', self::stillNeeded())->count();
        $tonight = CarbonImmutable::now(self::zone());

        return [
            'days' => $days, 'before' => $before->setTimezone(self::zone())->toDateString(), 'would_go' => $go, 'still_needed' => $past - $go,
            'first_night' => ($tonight->format('H:i') < '02:40' ? $tonight : $tonight->addDay())->toDateString(),
        ];
    }

    /** @return list<string> */
    public function set(?int $days, string $because, User $by): array
    {
        $before = $this->days();

        if ($days !== null && ($days < self::LEAST_DAYS || $days > self::MOST_DAYS)) {
            return [$days < self::LEAST_DAYS ? 'too_short' : 'too_long'];
        }

        if ($days === $before) {
            return ['nothing_changes'];
        }

        AiSettings::put(self::KEY, $days ?? 0, userId: (int) $by->id);
        $this->audit->log(self::CHANGED, null, ['days' => ['from' => $before, 'to' => $days]], ['because' => $because], $by);

        return [];
    }

    /**
     * Take away what is past its day, one conversation at a time. Run again it goes on where it stopped.
     *
     * @return array{gone: int, could_not: int, left: int}
     */
    public function takeAway(int $most = self::A_NIGHT): array
    {
        $days = $this->days();

        if ($days === null) {
            return ['gone' => 0, 'could_not' => 0, 'left' => 0];
        }

        $before = self::before($days);
        $due = static fn (): Builder => self::past($before)->whereNotIn('id', self::stillNeeded());
        [$gone, $failed, $after] = [0, 0, 0];

        while ($gone + $failed < $most) {
            $ids = $due()->where('id', '>', $after)->orderBy('id')->limit(min(self::PIECE, $most - $gone - $failed))->pluck('id')->all();

            if ($ids === []) {
                break;
            }

            foreach ($ids as $id) {
                $after = (int) $id;

                try {
                    // Looked at once more behind the lock: somebody may have asked in it a moment ago.
                    $gone += DB::transaction(static fn (): int => (int) ($due()->whereKey($id)->lockForUpdate()->first()?->delete() ?? 0));
                } catch (Throwable $refused) {
                    // One file under a legal hold keeps its conversation, and not the others of the night.
                    report($refused);
                    $failed++;
                }
            }
        }

        if ($gone + $failed > 0) {
            $this->audit->log(self::TAKEN, null, [], ['days' => $days, 'gone' => $gone, 'could_not' => $failed]);
        }

        return ['gone' => $gone, 'could_not' => $failed, 'left' => $due()->where('id', '>', $after)->count()];
    }

    /** The day a conversation goes, if nobody writes in it again. Null where there is no end. */
    public function goesOn(AiConversation $conversation): ?string
    {
        $last = $conversation->last_message_at ?? $conversation->created_at;
        $days = $this->days();

        return $days === null || $last === null ? null
            : CarbonImmutable::instance($last)->setTimezone(self::zone())->startOfDay()->addDays($days + 1)->toDateString();
    }

    /**
     * What each of these is still needed for.
     *
     * @param  list<int>  $ids
     * @return array<int, string>
     */
    public static function neededFor(array $ids): array
    {
        $held = [];

        foreach (self::needs() as $what => $its) {
            foreach ($its->whereIn('ai_conversation_id', $ids)->pluck('ai_conversation_id') as $id) {
                $held[(int) $id] ??= $what;
            }
        }

        return $held;
    }

    /** The first moment that is kept: the beginning of a day of the installation, told in UTC. */
    private static function before(int $days): CarbonImmutable
    {
        return CarbonImmutable::now(self::zone())->startOfDay()->subDays($days)->utc();
    }

    /** @return Builder<AiConversation> the ones whose last word, and last file, came before that moment */
    private static function past(CarbonImmutable $before): Builder
    {
        return AiConversation::query()
            ->whereRaw('coalesce(last_message_at, created_at) < ?', [$before])
            // The time of the conversation is written with the answer. A question may be waiting for its own.
            ->whereDoesntHave('messages', static fn (Builder $turn) => $turn->where('created_at', '>=', $before))
            ->whereDoesntHave('attachments', static fn (Builder $file) => $file->where('created_at', '>=', $before));
    }

    private static function stillNeeded(): Rows
    {
        $all = array_values(array_map(static fn (Builder $its): Rows => $its->select('ai_conversation_id')->toBase(), self::needs()));

        return $all[0]->unionAll($all[1])->unionAll($all[2]);
    }

    /** @return array<string, Builder<StrategyMeeting>|Builder<LegalExecutiveRun>|Builder<StrategyDecision>> */
    private static function needs(): array
    {
        return [
            self::MEETING => StrategyMeeting::query()->withoutGlobalScopes()->whereNotNull('ai_conversation_id')->whereNull('ended_at'),
            self::REVIEW => LegalExecutiveRun::query()->withoutGlobalScopes()->whereNotNull('ai_conversation_id')->whereNull('finished_at'),
            self::DECISION => StrategyDecision::query()->withoutGlobalScopes()->whereNotNull('ai_conversation_id')->whereNotIn('state', StrategyDecision::OVER),
        ];
    }

    private static function zone(): string
    {
        return (string) config('premier.business_timezone', 'Asia/Kuwait');
    }
}
