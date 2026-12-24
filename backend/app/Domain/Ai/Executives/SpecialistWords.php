<?php

declare(strict_types=1);

namespace App\Domain\Ai\Executives;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Ai\Chat\AskedAbout;
use App\Domain\Ai\Chat\Conversations;
use App\Domain\Ai\Chat\SubjectRefused;
use App\Domain\Ai\Chat\Subjects;
use App\Domain\Ai\Gateway\AiFailure;
use App\Domain\Ai\Gateway\AiGateway;
use App\Domain\Legal\Derived\OwnBooks;
use App\Domain\Support\PeriodName;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\LegalEntity;
use App\Models\LegalExecutiveRun;
use App\Models\LegalExecutiveStep;
use App\Models\User;

/**
 * Asks the specialist of a step to put it into words, the way a person would ask.
 *
 * It goes through the one door every question goes through: the same tools under the same permissions,
 * the same privacy, the same budget of that specialist, and a turn in a conversation that belongs to
 * whoever asked for the review. The figures are the step's own whatever comes back, and none of them is
 * in the question. A budget that is spent leaves the figures and says so.
 */
final readonly class SpecialistWords
{
    public const NOT_ASKED = 'not_asked';

    public const SAID = 'said';

    /** Whoever the review runs for may not use the assistant. */
    public const NOT_PERMITTED = 'not_permitted';

    /**
     * There are several sets of books, or none. A question over several would be answered with figures
     * from all of them, and each step here is about one at a time.
     */
    public const NOT_ONE_BOOK = 'not_one_book';

    /** The entity is not on Odoo, and what a specialist is asked here is answered from there. */
    public const OWN_BOOKS = 'own_books';

    public function __construct(
        private Conversations $conversations,
        private Subjects $subjects,
        private CompanyContext $companies,
    ) {}

    /** Called with the companies in scope narrowed to the one book, and the entity to itself. */
    public function ask(LegalExecutiveRun $run, LegalExecutiveStep $step, string $task, User $by, LegalEntity $entity, int $books): void
    {
        $why = match (true) {
            ! $by->hasPermission(Permissions::AI_USE) => self::NOT_PERMITTED,
            ! AiGateway::enabled() => AiFailure::DISABLED,
            $books === 0 && OwnBooks::areRead($entity) => self::OWN_BOOKS,
            $books !== 1 => self::NOT_ONE_BOOK,
            default => null,
        };

        if ($why !== null) {
            $step->forceFill(['words' => $why])->save();

            return;
        }

        $locale = in_array($run->locale, ['en', 'ar'], true) ? (string) $run->locale : 'en';

        try {
            $about = $this->subjects->resolve(['kind' => AskedAbout::LEGAL_ENTITY, 'id' => (string) $entity->id], $by, $this->companies)->forTask($task);
        } catch (SubjectRefused) {
            $step->forceFill(['words' => self::NOT_PERMITTED])->save();

            return;
        }

        $reply = $this->conversations->ask(
            $by, $this->companies, $this->conversation($run, $by, $locale),
            (string) __('executives.ask.'.$step->step, ['days' => (string) $run->days_ahead, 'from' => $run->period_from->toDateString(), 'to' => $run->period_to->toDateString()], $locale),
            $locale, 'chat', [], $about,
        )->reply;

        $step->forceFill([
            'words' => $reply->state === AiMessage::ANSWERED ? self::SAID : mb_substr((string) ($reply->failure ?? AiFailure::GATEWAY_ERROR), 0, 24),
            'ai_message_id' => (int) $reply->id,
        ])->save();
    }

    private function conversation(LegalExecutiveRun $run, User $by, string $locale): AiConversation
    {
        $kept = $run->ai_conversation_id === null ? null : AiConversation::query()->where('user_id', $by->id)->find($run->ai_conversation_id);

        if ($kept instanceof AiConversation) {
            return $kept;
        }

        $started = $this->conversations->start($by, $this->companies, $locale, (string) __('executives.conversation', ['day' => PeriodName::day($run->created_at->toDateString(), $locale)], $locale));
        $run->forceFill(['ai_conversation_id' => (int) $started->id, 'conversation_gone_at' => null])->save();

        return $started;
    }
}
