<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Access\CompanyContext;
use App\Domain\Ai\Chat\Conversations;
use App\Http\Controllers\Controller;
use App\Models\AiConversation;
use App\Models\AiMessage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * The conversation surface: ask, read back, rename, archive, delete.
 *
 * Three rules hold across every method here and none of them is checked by the model.
 *
 * **A conversation belongs to one reader.** Every lookup is scoped to `user_id`, so another
 * reader's conversation is a 404 rather than a 403: the existence of it is not theirs to
 * learn either.
 *
 * **Company scope is resolved per request.** Not read from the conversation, which records
 * what was true when it was written, and not from anything in the body. A reader whose access
 * narrowed asks the next question inside the narrower scope and reads the earlier turns
 * withheld.
 *
 * **Nothing here renders text.** The reply carries blocks in a closed vocabulary the client
 * draws by type, so *"do not permit arbitrary executable HTML, JavaScript, or untrusted
 * model-generated chart code"* is a property of the payload and not a promise about the
 * frontend.
 */
class AiChatController extends Controller
{
    public function __construct(
        private readonly Conversations $conversations,
        private readonly CompanyContext $companies,
    ) {}

    /** This reader's conversations, newest activity first. */
    public function index(Request $request): JsonResponse
    {
        $rows = AiConversation::query()
            ->where('user_id', $request->user()->id)
            ->where('is_archived', $request->boolean('archived'))
            ->orderByDesc('last_message_at')
            ->orderByDesc('id')
            ->limit(100)
            ->get();

        return response()->json([
            'data' => $rows->map($this->summary(...))->all(),
            'meta' => ['total' => $rows->count(), 'archived' => $request->boolean('archived')],
        ]);
    }

    /** One conversation and its turns, each re-authorised against today's access. */
    public function show(Request $request, AiConversation $conversation): JsonResponse
    {
        $this->mine($request, $conversation);

        $locale = $this->locale($request);
        $allowed = $this->scope($request)->ids();
        $messages = $this->conversations->readable($conversation, $allowed, $locale === 'ar');

        return response()->json([
            'data' => [
                ...$this->summary($conversation),
                'messages' => array_map($this->message(...), $messages),
            ],
            'meta' => [
                'companies' => $allowed,
                'withheld' => count(array_filter(
                    $messages,
                    static fn (AiMessage $m): bool => $m->state === AiMessage::WITHHELD,
                )),
            ],
        ]);
    }

    /**
     * Ask something.
     *
     * Creates the conversation when none is named, so the first question of a session is one
     * request rather than two. The answer is stored before it is returned — a reply the reader
     * sees and the conversation does not hold is a reply they cannot come back to.
     */
    public function ask(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'question' => ['required', 'string', 'min:2', 'max:'.Conversations::MAX_QUESTION],
            'conversation_id' => ['sometimes', 'nullable', 'integer'],
            'profile' => ['sometimes', 'string', 'max:64'],
        ]);

        $user = $request->user();
        $companies = $this->scope($request);
        $locale = $this->locale($request);

        if ($companies->isEmpty()) {
            // Said here as well as inside the Answerer, because this is the one case where the
            // reader is better served by a 422 than by a stored refusal in a new conversation.
            throw ValidationException::withMessages([
                'question' => $locale === 'ar'
                    ? 'لا توجد شركة ضمن نطاقك، فلا شيء يمكن سؤاله عنه.'
                    : 'No company is in scope for you, so there is nothing to ask about.',
            ]);
        }

        $conversation = isset($validated['conversation_id'])
            ? $this->mine($request, AiConversation::query()->findOrFail($validated['conversation_id']))
            : $this->conversations->start($user, $companies, $locale);

        $reply = $this->conversations->ask(
            $user,
            $companies,
            $conversation,
            $validated['question'],
            $locale,
            (string) ($validated['profile'] ?? 'chat'),
        );

        return response()->json([
            'data' => [
                'conversation' => $this->summary($conversation->fresh()),
                'message' => $this->message($reply),
            ],
        ], 201);
    }

    /** Rename or archive. The only two things a reader may change about a stored conversation. */
    public function update(Request $request, AiConversation $conversation): JsonResponse
    {
        $this->mine($request, $conversation);

        $validated = $request->validate([
            'title' => ['sometimes', 'nullable', 'string', 'max:200'],
            'is_archived' => ['sometimes', 'boolean'],
        ]);

        $conversation->fill($validated)->save();

        return response()->json(['data' => $this->summary($conversation->fresh())]);
    }

    /**
     * Delete it, and everything it held.
     *
     * The messages and their sources go with it by foreign key, which is the point: a reader
     * who deletes a conversation has deleted the turns, not hidden them behind a flag that a
     * later feature reads back. There is no endpoint that returns a deleted conversation.
     */
    public function destroy(Request $request, AiConversation $conversation): JsonResponse
    {
        $this->mine($request, $conversation);
        $conversation->delete();

        return response()->json(['data' => ['deleted' => true]]);
    }

    /** Scoped to the reader, every time, by ownership and not by permission. */
    private function mine(Request $request, AiConversation $conversation): AiConversation
    {
        abort_unless($conversation->user_id === $request->user()->id, 404);

        return $conversation;
    }

    private function scope(Request $request): CompanyContext
    {
        return $this->companies->resolve($request->user());
    }

    private function locale(Request $request): string
    {
        return $request->header('X-Locale') === 'ar' ? 'ar' : 'en';
    }

    /** @return array<string, mixed> */
    private function summary(AiConversation $conversation): array
    {
        return [
            'id' => $conversation->id,
            'title' => $conversation->title,
            'locale' => $conversation->locale,
            'profile' => $conversation->profile_key,
            'message_count' => (int) $conversation->message_count,
            'last_message_at' => $conversation->last_message_at?->toIso8601String(),
            'is_archived' => (bool) $conversation->is_archived,
            'created_at' => $conversation->created_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    private function message(AiMessage $message): array
    {
        return [
            'id' => $message->id,
            'role' => $message->role,
            'state' => $message->state,
            'failure' => $message->failure,
            'blocks' => $message->blocks ?? [],
            // The user's own words go back verbatim; an assistant turn is read from its blocks,
            // so the raw model text never has to be rendered by anything.
            'content' => $message->role === AiMessage::USER ? $message->content : null,
            'sources' => $message->relationLoaded('sources')
                ? $message->sources->map(static fn ($source): array => [
                    'kind' => $source->kind,
                    'record_id' => $source->record_id,
                    'label' => $source->label,
                    'href' => $source->href,
                ])->all()
                : [],
            'model' => $message->relationLoaded('model') ? $message->model?->name : null,
            'tool_calls' => (int) $message->tool_calls,
            'created_at' => $message->created_at?->toIso8601String(),
        ];
    }
}
