<?php

declare(strict_types=1);

namespace App\Domain\Ai\Chat;

use App\Domain\Access\AuditLogger;
use App\Domain\Ai\Gateway\AiSettings;
use App\Models\AiConversation;
use App\Models\AppSetting;
use App\Models\LegalExecutiveRun;
use App\Models\StrategyDecision;
use App\Models\StrategyMeeting;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\DeadlockException;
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
 *
 * A night works in pieces. Each piece reads the period anew and holds it, so that a period somebody lifts is lifted
 * once they are told so, and puts what it took on the trail in the same breath as it takes it.
 */
final readonly class ConversationsKept
{
    public const LEAST_DAYS = 30;

    public const MOST_DAYS = 3650;

    /** How many one night takes. What is past its day beyond that goes the next night. */
    public const A_NIGHT = 5000;

    private const PIECE = 200;

    /** When the night begins, by the clock of the installation. The schedule says the same. */
    public const AT = '02:40';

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
        return self::meant(AiSettings::int(self::KEY, 0, 0, self::MOST_DAYS));
    }

    /**
     * What a period would do if it held from now on: what goes from its first night on, by the boundary of that
     * night. Counts only.
     *
     * @return array{days: int|null, before: string|null, would_go: int, still_needed: int, first_night: string|null, a_night: int}
     */
    public function outlook(?int $days): array
    {
        if ($days === null) {
            return ['days' => null, 'before' => null, 'would_go' => 0, 'still_needed' => 0, 'first_night' => null, 'a_night' => self::A_NIGHT];
        }

        $night = self::nextNight();
        $before = self::before($days, $night);

        return [
            'days' => $days, 'before' => $before->setTimezone(self::zone())->toDateString(), ...self::counted($before),
            'first_night' => $night->toDateString(), 'a_night' => self::A_NIGHT,
        ];
    }

    /**
     * What a run at this moment would find.
     *
     * @return array{would_go: int, still_needed: int}
     */
    public function dueNow(int $days): array
    {
        return self::counted(self::before($days, CarbonImmutable::now(self::zone())));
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
     * Take away what is past its day, piece by piece. Run again it goes on where it stopped.
     *
     * @return array{gone: int, could_not: int, left: int}
     */
    public function takeAway(int $most = self::A_NIGHT): array
    {
        [$gone, $failed, $after] = [0, 0, 0];

        while ($gone + $failed < $most) {
            $piece = DB::transaction(fn (): ?array => $this->piece($after, min(self::PIECE, $most - $gone - $failed)), 3);

            if ($piece === null) {
                break;
            }

            $gone += $piece['gone'];
            $failed += $piece['could_not'];
            $after = $piece['last'];
        }

        $days = $this->days();

        return ['gone' => $gone, 'could_not' => $failed, 'left' => $days === null ? 0 : self::due(self::before($days, CarbonImmutable::now(self::zone())))->where('id', '>', $after)->count()];
    }

    /**
     * The day a conversation goes, if nobody writes in it again. Null where there is no end. One that is past its
     * day goes the coming night, unless something holds it.
     */
    public function goesOn(AiConversation $conversation, bool $isHeld = false): ?string
    {
        $last = $conversation->last_message_at ?? $conversation->created_at;
        $days = $this->days();

        if ($days === null || $last === null) {
            return null;
        }

        $day = CarbonImmutable::instance($last)->setTimezone(self::zone())->startOfDay()->addDays($days + 1)->toDateString();

        return $isHeld ? $day : max($day, self::nextNight()->toDateString());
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

    /**
     * One piece of a night: whole with its entry on the trail, or not at all. Null where nothing is left to do.
     *
     * @return array{gone: int, could_not: int, last: int}|null
     */
    private function piece(int $after, int $most): ?array
    {
        // Read from the record and not from the copy in memory. Whoever changes it waits for this piece, and is heard by the next.
        $days = self::meant((int) (AppSetting::query()->where('key', self::KEY)->sharedLock()->first()?->value['v'] ?? 0));

        if ($days === null) {
            return null;
        }

        $before = self::before($days, CarbonImmutable::now(self::zone()));
        $ids = self::due($before)->where('id', '>', $after)->orderBy('id')->limit($most)->pluck('id')->map(intval(...))->all();

        if ($ids === []) {
            return null;
        }

        [$gone, $failed, $level] = [0, 0, DB::transactionLevel()];

        foreach ($ids as $id) {
            try {
                $gone += DB::transaction(static fn (): int => self::take($id, $before));
            } catch (DeadlockException $again) {
                throw $again;
            } catch (Throwable $refused) {
                if (DB::transactionLevel() < $level) {
                    // The connection went, and the piece with it.
                    throw $refused;
                }

                // One file under a legal hold keeps its conversation, and not the others of the night.
                report($refused);
                $failed++;
            }
        }

        if ($gone + $failed > 0) {
            $this->audit->log(self::TAKEN, null, [], ['days' => $days, 'gone' => $gone, 'could_not' => $failed]);
        }

        return ['gone' => $gone, 'could_not' => $failed, 'last' => $ids[count($ids) - 1]];
    }

    /**
     * Whoever writes in a conversation or rests something on it holds its row until they are done. So the row is
     * waited for first, by its number alone, and what they left is asked after that.
     */
    private static function take(int $id, CarbonImmutable $before): int
    {
        $one = AiConversation::query()->whereKey($id)->lockForUpdate()->first();

        return $one !== null && self::due($before)->whereKey($id)->exists() ? (int) $one->delete() : 0;
    }

    /** Fewer days than anybody may set were not set by anybody, and nothing is deleted on them. */
    private static function meant(int $days): ?int
    {
        return $days < self::LEAST_DAYS ? null : min($days, self::MOST_DAYS);
    }

    /** @return array{would_go: int, still_needed: int} */
    private static function counted(CarbonImmutable $before): array
    {
        $go = self::due($before)->count();

        return ['would_go' => $go, 'still_needed' => self::past($before)->count() - $go];
    }

    /** The next time a night begins, on the clock of the installation. */
    private static function nextNight(): CarbonImmutable
    {
        $now = CarbonImmutable::now(self::zone());

        return $now->format('H:i') < self::AT ? $now : $now->addDay();
    }

    /** The first moment that is kept on that day: the beginning of a day of the installation, told in UTC. */
    private static function before(int $days, CarbonImmutable $on): CarbonImmutable
    {
        return $on->startOfDay()->subDays($days)->utc();
    }

    /** @return Builder<AiConversation> what is past its day and needed by nothing */
    private static function due(CarbonImmutable $before): Builder
    {
        return self::past($before)->whereNotIn('id', self::stillNeeded());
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
