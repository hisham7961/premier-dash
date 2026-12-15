<?php

declare(strict_types=1);

namespace App\Domain\Ai\Chat;

use App\Domain\Access\CompanyContext;
use App\Domain\Ai\Answer\Answer;
use App\Domain\Ai\Answer\Answers;
use App\Domain\Ai\Answer\Block;
use App\Domain\Ai\Privacy\Minimiser;
use App\Models\AiAttachment;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Conversations: stored, read back, and re-authorised every time.
 *
 * The store is Premier's own database and nothing else. *"Store conversation history in
 * Premier's own database"* — not the gateway's, not a provider's, and not a vector service
 * somebody will have to remember to purge.
 *
 * The part worth reading twice is `readable()`. A message records the companies that were in
 * scope when it was written, and a read checks that set against the reader's grants **now**:
 *
 *     *"If company access is revoked, prevent the user from recovering restricted data
 *     through old conversations, summaries, attachments, embeddings, cached responses, or
 *     reports."*
 *
 * A conversation does not become a back door to figures the reader has since lost. The turn is
 * not deleted — deleting it would be a different lie, and the owner may well regain the access
 * tomorrow — it is replaced, on the way out, with a sentence saying it is no longer readable.
 *
 * Conversations are per user and are not shareable. There is no endpoint that hands one to
 * somebody else, because *"isolated per user"* is simpler to hold than any sharing rule.
 */
final class Conversations
{
    /** How many earlier turns are given to the model as context. */
    public const CONTEXT_TURNS = 8;

    /** Nobody types a question longer than this; a prompt-stuffing attempt is longer still. */
    public const MAX_QUESTION = 4000;

    public function __construct(private readonly Answers $answerer) {}

    /**
     * Ask, record both turns, and return the stored answer.
     *
     * The user's own message is written **before** the model is called, inside its own
     * statement, so a question that crashes the gateway still appears in the conversation. A
     * reader who asked something and sees nothing assumes the application lost it.
     *
     * @param  list<AiAttachment>  $attachments  files this question carries, already checked
     *                                           for ownership and for today's company scope
     * @param  ?AskedAbout  $about  the screen it was asked from, already resolved against this
     *                              reader's own companies and permissions
     */
    public function ask(
        User $user,
        CompanyContext $companies,
        AiConversation $conversation,
        string $question,
        string $locale = 'en',
        string $profileKey = 'chat',
        array $attachments = [],
        ?AskedAbout $about = null,
    ): AskedTurn {
        $asked = $this->record($conversation, [
            'role' => AiMessage::USER,
            'content' => $question,
            'company_ids' => $companies->ids(),
            'state' => AiMessage::ANSWERED,
            // Stored on the turn, not the conversation: a conversation that starts on a
            // product screen may carry on about the brand, and reading it back should show
            // which screen each question came from.
            'asked_about' => $about?->toArray(),
        ]);

        if ($attachments !== []) {
            // Recorded on the question, not on the conversation. A conversation may hold ten
            // files and a question be about one of them; without this the read-back cannot say
            // which, and an audit of how an answer was reached cannot either.
            $asked->attachments()->sync(array_map(
                static fn (AiAttachment $attachment): int => $attachment->id,
                $attachments,
            ));
        }

        $answer = $this->answerer->answer(
            $user,
            $companies,
            $question,
            $this->context($conversation, $asked, $companies->ids()),
            $locale,
            $profileKey,
            $attachments,
            $about,
        );

        $reply = $this->record($conversation, [
            'role' => AiMessage::ASSISTANT,
            'content' => $answer->text,
            'blocks' => $answer->rendered($locale === 'ar'),
            'state' => $answer->state,
            'failure' => $answer->failure,
            'company_ids' => $answer->companyIds,
            'ai_model_id' => $answer->model?->id,
            'prompt_tokens' => $answer->promptTokens,
            'completion_tokens' => $answer->completionTokens,
            'cost' => $answer->cost,
            'cost_known' => $answer->costKnown,
            'call_id' => $answer->callId,
            'tool_calls' => $answer->toolCalls,
            'evidence' => $this->evidence($answer),
        ]);

        foreach ($answer->sources as $source) {
            $reply->sources()->create([
                'kind' => (string) ($source['kind'] ?? 'record'),
                'record_id' => isset($source['record_id']) ? (string) $source['record_id'] : null,
                'label' => (string) ($source['label'] ?? ''),
                'href' => isset($source['href']) ? (string) $source['href'] : null,
                'company_id' => isset($source['company_id']) ? (int) $source['company_id'] : null,
            ]);
        }

        if ($conversation->title === null || $conversation->title === '') {
            $conversation->title = $this->titleFrom($question);
            // Stamped with the scope this question was asked under, not the conversation's.
            // The title is the question's own words, so it has to be judged on the question's
            // access — a reader who gained a company and asked about it here would otherwise
            // have the title checked against a scope the question was never asked under.
            $conversation->title_company_ids = $companies->ids();
        }

        $conversation->forceFill([
            'message_count' => $conversation->messages()->count(),
            'last_message_at' => now(),
            'locale' => $locale,
            'profile_key' => $profileKey,
        ])->save();

        return new AskedTurn(
            $asked->load('attachments'),
            $reply->load('sources', 'model', 'attachments'),
        );
    }

    /**
     * Start one. The title comes from the first question, not from the model: naming a
     * conversation is not worth a paid call, and a model asked to name it would be given the
     * question again for no reason.
     */
    public function start(User $user, CompanyContext $companies, string $locale = 'en', ?string $title = null): AiConversation
    {
        return AiConversation::query()->create([
            'user_id' => $user->id,
            'title' => $title,
            'locale' => $locale,
            'company_ids' => $companies->ids(),
        ]);
    }

    /**
     * The turns this reader may see right now, in order, with the rest replaced.
     *
     * @param  list<int>  $allowed  the companies the reader may see at this moment
     * @return list<AiMessage>
     */
    public function readable(AiConversation $conversation, array $allowed, bool $arabic = false): array
    {
        $out = [];

        foreach ($conversation->messages()->with('sources', 'model', 'attachments')->get() as $message) {
            $out[] = $message->stillReadableBy($allowed) ? $message : $this->withhold($message, $arabic);
        }

        return $out;
    }

    /**
     * Replace a turn the reader may no longer see.
     *
     * Not saved: the stored row is untouched and stays correct. What changes is the copy
     * handed to this reader on this request, which carries no content, no blocks, no figures
     * and no sources — and says why.
     */
    private function withhold(AiMessage $message, bool $arabic): AiMessage
    {
        // Built from the fields that are safe to keep rather than copied and then emptied, so
        // a column added later is absent by default instead of leaking by default.
        $copy = new AiMessage;
        $copy->forceFill([
            'id' => $message->id,
            'ai_conversation_id' => $message->ai_conversation_id,
            'role' => $message->role,
            'state' => AiMessage::WITHHELD,
            'content' => null,
            'evidence' => null,
            'failure' => $message->failure,
            'company_ids' => $message->company_ids,
            // Named explicitly rather than left out: the subject of a withheld question is
            // the name of a customer, product or order belonging to the company the reader
            // has lost. The chips go with the answer.
            'asked_about' => null,
            'tool_calls' => $message->tool_calls,
            'created_at' => $message->created_at,
            'blocks' => [Block::note($arabic
                ? 'هذا الجزء من المحادثة يخصّ شركة لم تعد ضمن صلاحيتك، فلا يمكن عرضه.'
                : 'This part of the conversation covers a company you no longer have access to, so it cannot be shown.',
                'warning')],
        ]);
        $copy->exists = true;
        $copy->setRelation('sources', collect());
        $copy->setRelation('attachments', collect());
        $copy->setRelation('model', null);
        $copy->syncOriginal();

        return $copy;
    }

    /**
     * The turns handed to the model as context.
     *
     * Only turns this reader may see **right now**, only the last few, and never a refusal:
     * replaying "I cannot answer that" teaches the model the shape of a refusal rather than
     * the shape of an answer. The question just recorded is excluded — the Answerer appends it
     * itself.
     *
     * @param  list<int>  $allowed  the companies the reader may see at this moment
     * @return list<array{role: string, content: string, identities?: list<array{kind: string, id: int|string, name: ?string}>}>
     */
    private function context(AiConversation $conversation, AiMessage $exclude, array $allowed): array
    {
        $turns = $conversation->messages()
            ->with('sources')
            ->whereKeyNot($exclude->getKey())
            ->whereIn('state', [AiMessage::ANSWERED])
            ->whereNotNull('content')
            ->orderByDesc('id')
            ->limit(self::CONTEXT_TURNS * 2)
            ->get()
            // The same authorisation the read path applies, applied here too. Withholding a
            // turn from the screen and then replaying it to a model would hand back, through
            // the next answer, exactly what the screen refused to show.
            ->filter(static fn (AiMessage $message): bool => $message->stillReadableBy($allowed))
            ->take(self::CONTEXT_TURNS)
            ->reverse()
            ->values();

        return $turns->map(static fn (AiMessage $message): array => [
            'role' => $message->role,
            'content' => (string) $message->content,
            // Who this turn was about, so a minimised request can tokenise the names in it
            // instead of replaying them. Taken from the citations the application itself built
            // out of the records a tool returned, never from the model's prose, and narrowed
            // to the kinds that name a party rather than a metric, a period or a report.
            'identities' => self::identitiesIn($message),
        ])->all();
    }

    /**
     * The parties an earlier turn named, from its own citations and the screen it was asked
     * from.
     *
     * `Minimiser::KINDS` is the only definition of what counts as an identity here, so a kind
     * added to the minimiser is covered without a second list to keep in step — and a source
     * citing a metric, a period or a dataset is left alone, because tokenising "Revenue by
     * customer" would corrupt the history rather than protect anyone.
     *
     * @return list<array{kind: string, id: int|string, name: ?string}>
     */
    private static function identitiesIn(AiMessage $message): array
    {
        $out = [];

        foreach ($message->sources as $source) {
            if ($source->record_id === null || ! array_key_exists((string) $source->kind, Minimiser::KINDS)) {
                continue;
            }

            $out[] = ['kind' => (string) $source->kind, 'id' => (string) $source->record_id, 'name' => (string) $source->label];
        }

        // A question asked from a customer's own screen names that customer in the manifest
        // the application wrote above it. `Subjects` resolved and re-authorised it, so it is
        // as trustworthy as a citation and leaks the same way if it is replayed.
        $about = $message->asked_about;

        if (is_array($about)
            && is_string($about['kind'] ?? null)
            && array_key_exists($about['kind'], Minimiser::KINDS)
            && ($about['id'] ?? null) !== null) {
            $out[] = [
                'kind' => $about['kind'],
                'id' => (string) $about['id'],
                'name' => isset($about['label']) ? (string) $about['label'] : null,
            ];
        }

        return $out;
    }

    /**
     * What ran, kept for the reader and for the audit — never the figures themselves.
     *
     * The evidence is which tool was called with which arguments and how many rows came back.
     * Storing the payloads would mean a conversation row holding a second copy of the
     * business data, outside the scoping that produced it.
     *
     * @return array<string, mixed>
     */
    private function evidence(Answer $answer): array
    {
        return [
            'calls' => $answer->evidence,
            'classification' => $answer->classification,
            'minimised' => $answer->minimised,
            'unverified_figures' => $answer->unverifiedFigures,
            'invented_references' => $answer->inventedReferences,
        ];
    }

    /** @param array<string, mixed> $attributes */
    private function record(AiConversation $conversation, array $attributes): AiMessage
    {
        return DB::transaction(static fn (): AiMessage => $conversation->messages()->create([
            ...$attributes,
            'created_at' => now(),
        ]));
    }

    private function titleFrom(string $question): string
    {
        $words = trim(preg_replace('/\s+/u', ' ', $question) ?? '');

        return mb_strimwidth($words === '' ? 'Conversation' : $words, 0, 80, '…');
    }
}
