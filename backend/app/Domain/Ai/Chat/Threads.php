<?php

declare(strict_types=1);

namespace App\Domain\Ai\Chat;

use App\Domain\Access\CompanyContext;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\User;
use Closure;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;

/**
 * One question begins one conversation, and one conversation answers one question at a time.
 *
 * Whoever leaves before the first answer has no number to go on with, on any device. What they ask next about the
 * same thing goes into the conversation that still waits for its first answer, unless they said that they want
 * another. A question put while the one before it is being answered waits for that answer, so that it is asked
 * with it in view; the very same question is not asked again, but given the answer the first one got.
 */
final readonly class Threads
{
    /** How long a conversation may wait for its first answer. After that whoever answered it has stopped. */
    private const FIRST_ANSWER_MINUTES = 10;

    /** Longer than any answer takes, so that a stopped worker does not hold a conversation for good. */
    private const HELD_SECONDS = 420;

    public function __construct(private Conversations $conversations) {}

    /** The conversation this question begins, or the one that waits for its first answer about the same thing. */
    public function begin(User $user, CompanyContext $companies, ?AskedAbout $about, string $locale, bool $apart = false): AiConversation
    {
        $about = self::keyOf($companies, $about);
        $waiting = AiConversation::query()->where('user_id', $user->id)->where('waiting_for', $about);
        $cutOff = now()->utc()->subMinutes(self::FIRST_ANSWER_MINUTES);
        // Its own answer still goes into it. It only takes in nothing further by itself.
        ($apart ? $waiting : $waiting->where('created_at', '<', $cutOff))->update(['waiting_for' => null]);

        return $this->conversations->start($user, $companies, $locale, waitingFor: $about);
    }

    /**
     * Ask, when it is this question's turn. One that was told to wait for this conversation and is put again takes
     * the answer that came to the same question meanwhile.
     *
     * @param  list<int>  $files
     * @param  Closure(): AskedTurn  $ask
     *
     * @throws StillAnswering
     */
    public function inTurn(AiConversation $conversation, CompanyContext $companies, string $question, ?AskedAbout $about, array $files, ReadScope $scope, Closure $ask, bool $waited = false): AskedTurn
    {
        $lock = Cache::lock('ai-conversation:'.$conversation->id, self::HELD_SECONDS);
        // Whether a question stood before this one that had no answer when this one came.
        $stood = $waited || ! $conversation->wasRecentlyCreated && ($conversation->waiting_for !== null
            || $conversation->messages()->reorder('id', 'desc')->value('role') === AiMessage::USER);

        if (! $lock->get()) {
            $stood = true;

            try {
                $lock->block(max(1, (int) config('premier.ai.turn_wait_seconds', 20)));
            } catch (LockTimeoutException) {
                throw new StillAnswering((int) $conversation->id);
            }
        }

        try {
            return ($stood ? $this->answered($conversation, $companies, $question, $about, $files, $scope) : null) ?? $ask();
        } finally {
            $lock->release();
        }
    }

    /**
     * The answer the same question got while this one waited.
     *
     * @param  list<int>  $files
     */
    private function answered(AiConversation $conversation, CompanyContext $companies, string $question, ?AskedAbout $about, array $files, ReadScope $scope): ?AskedTurn
    {
        [$reply, $asked] = $conversation->messages()->reorder('id', 'desc')->with('sources', 'model', 'attachments')->limit(2)->get()->pad(2, null)->all();

        $isTheSame = $asked?->role === AiMessage::USER && $reply->role === AiMessage::ASSISTANT && $reply->state === AiMessage::ANSWERED
            && trim((string) $asked->content) === trim($question)
            && self::subject($asked->asked_about) === self::subject($about?->toArray())
            && self::sorted($asked->attachments->modelKeys()) === self::sorted($files)
            && ($files !== [] || self::sorted($asked->companyIds()) === self::sorted($companies->ids()))
            && $scope->permits($asked) && $scope->permits($reply);

        return $isTheSame ? new AskedTurn($asked, $reply) : null;
    }

    /** Who asks about what: the record, the days in view, and the companies. */
    private static function keyOf(CompanyContext $companies, ?AskedAbout $about): string
    {
        return hash('sha256', (string) json_encode([
            self::sorted($companies->ids()), $about?->kind, $about?->id, $about === null || ! $about->isOfAnOffice() ? $about?->legalEntityId : $about->legalEntityIds,
            $about?->range->start->toDateString(), $about?->range->end->toDateString(),
        ]));
    }

    /**
     * @param  array<string, mixed>|null  $about
     * @return array<string, mixed>
     */
    private static function subject(?array $about): array
    {
        return ['kind' => $about['kind'] ?? null, 'id' => $about['id'] ?? null, 'from' => $about['range']['start'] ?? null, 'to' => $about['range']['end'] ?? null];
    }

    /**
     * @param  array<int, int|string>  $ids
     * @return list<int>
     */
    private static function sorted(array $ids): array
    {
        $ids = array_map(intval(...), $ids);
        sort($ids);

        return $ids;
    }
}
