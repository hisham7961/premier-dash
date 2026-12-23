<?php

declare(strict_types=1);

namespace App\Domain\Ai\Chat;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Legal\Workspace\Memory\MemoryEntry;
use App\Domain\Legal\Workspace\Memory\MemoryStore;
use App\Models\AiMessage;
use App\Models\LegalEntity;
use App\Models\User;

/**
 * What this reader asked the assistant about the entity, and how it was answered.
 *
 * Their own and nobody else's: a conversation belongs to the person who had it, and that somebody
 * asked is in the audit trail for whoever may read that. An answer belongs to an entity's history if
 * it cites the entity or was asked about it alone. One given to a whole group of them that says
 * nothing about this one is no part of this one's history.
 */
final readonly class ConsultationsInMemory implements MemoryStore
{
    public function __construct(private CompanyContext $companies) {}

    public function kind(): string
    {
        return self::CONSULTATION;
    }

    public function events(LegalEntity $entity, User $reader, string $zone): array
    {
        return ['assistant_asked' => AiMessage::query()
            ->join('ai_conversations', 'ai_conversations.id', '=', 'ai_messages.ai_conversation_id')
            ->where('ai_conversations.user_id', $reader->id)
            ->where('ai_messages.role', AiMessage::ASSISTANT)
            ->where('ai_messages.state', AiMessage::ANSWERED)
            ->whereNotNull('ai_messages.legal_basis')
            ->where(static fn ($about) => $about
                ->whereRaw('ai_messages.legal_entity_ids = ?::jsonb', [json_encode([(int) $entity->id])])
                ->orWhereExists(static fn ($cited) => $cited->selectRaw('1')->from('ai_message_sources')
                    ->whereColumn('ai_message_sources.ai_message_id', 'ai_messages.id')
                    ->where('ai_message_sources.legal_entity_id', $entity->id)))
            ->selectRaw(
                "ai_messages.id as id, (coalesce(ai_messages.created_at, ai_conversations.created_at) at time zone 'UTC' at time zone ?)::date as day, "
                ."(coalesce(ai_messages.created_at, ai_conversations.created_at) at time zone 'UTC') as moment, true as stated",
                [$zone],
            )];
    }

    public function read(string $event, array $ids, LegalEntity $entity, User $reader): array
    {
        if (! $reader->hasPermission(Permissions::AI_USE)) {
            return [];
        }

        // By everything they hold today and not by what happens to be picked at the top of the page:
        // this is the entity's history, and which company is on show has no part in it.
        $held = ReadScope::heldBy($reader, $this->companies);
        $questions = $this->questionsBefore($ids);
        $out = [];

        foreach (AiMessage::query()->with('sources')->whereKey($ids)->get() as $answer) {
            $question = $questions[(int) $answer->id] ?? null;

            if (! $held->permits($answer) || ($question !== null && ! $held->permits($question))) {
                continue;
            }

            $standing = (string) ($answer->legal_basis['standing'] ?? '');
            $asked = (string) $question?->content;
            $out[(int) $answer->id] = MemoryEntry::of(
                title: $asked === '' ? null : ['en' => $asked, 'ar' => $asked],
                state: $standing === '' ? null : MemoryEntry::state($standing, MemoryEntry::words('answer.'.$standing)),
                by: $reader->name,
                href: '/legal/workspace?entity='.$entity->id.'&conversation='.$answer->ai_conversation_id,
            );
        }

        return $out;
    }

    /**
     * @param  list<int>  $answers
     * @return array<int, AiMessage> by the answer it was put before
     */
    private function questionsBefore(array $answers): array
    {
        $before = AiMessage::query()->from('ai_messages as answer')->whereIn('answer.id', $answers)
            ->selectRaw('answer.id as answer_id')
            ->selectSub(
                AiMessage::query()->from('ai_messages as question')->selectRaw('max(question.id)')
                    ->whereColumn('question.ai_conversation_id', 'answer.ai_conversation_id')
                    ->whereColumn('question.id', '<', 'answer.id')
                    ->where('question.role', AiMessage::USER),
                'question_id',
            )->toBase()->pluck('question_id', 'answer_id');
        $asked = AiMessage::query()->with('sources')->whereKey($before->filter()->values()->all())->get()->keyBy('id');

        return $before->map(static fn ($id): ?AiMessage => $id === null ? null : $asked->get((int) $id))->filter()->all();
    }
}
