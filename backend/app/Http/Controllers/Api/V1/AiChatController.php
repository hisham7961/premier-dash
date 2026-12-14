<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Access\CompanyContext;
use App\Domain\Ai\Attachments\AttachmentRefused;
use App\Domain\Ai\Attachments\Attachments;
use App\Domain\Ai\Attachments\AttachmentView;
use App\Domain\Ai\Attachments\Limits;
use App\Domain\Ai\Chat\Conversations;
use App\Http\Controllers\Controller;
use App\Models\AiAttachment;
use App\Models\AiConversation;
use App\Models\AiMessage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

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
        private readonly Attachments $attachments,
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

        $files = $this->attachments->listFor($conversation, $allowed);

        return response()->json([
            'data' => [
                ...$this->summary($conversation),
                'messages' => array_map($this->message(...), $messages),
                // Every file on the conversation, whichever question carried it, so the
                // composer can offer them again and the reader can delete one.
                'attachments' => array_map(
                    static fn (AiAttachment $a): array => AttachmentView::present($a, $locale === 'ar'),
                    $files,
                ),
            ],
            'meta' => [
                'companies' => $allowed,
                'withheld' => count(array_filter(
                    $messages,
                    static fn (AiMessage $m): bool => $m->state === AiMessage::WITHHELD,
                )),
                'attachments' => [
                    'count' => count($files),
                    'limit' => Limits::perConversation(),
                    'per_question' => Limits::perQuestion(),
                ],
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
            // Which of this conversation's files the question is about. Validated as integers
            // here and as *this reader's files on this conversation* below, because a list of
            // integers from a client says nothing about whose files they are.
            'attachment_ids' => ['sometimes', 'array', 'max:'.Limits::perQuestion()],
            'attachment_ids.*' => ['integer'],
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

        try {
            // Ownership, conversation and today's company scope, all re-checked here. A file
            // uploaded under a company the reader has since lost is refused rather than read:
            // *"if company access is revoked, prevent the user from recovering restricted data
            // through old conversations, summaries, attachments, …"*
            $attached = $this->attachments->forQuestion(
                $conversation,
                $user,
                array_map(intval(...), $validated['attachment_ids'] ?? []),
                $companies->ids(),
            );
        } catch (AttachmentRefused $refused) {
            throw $refused->asValidation($locale);
        }

        $reply = $this->conversations->ask(
            $user,
            $companies,
            $conversation,
            $validated['question'],
            $locale,
            (string) ($validated['profile'] ?? 'chat'),
            $attached,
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

    /**
     * Attach a file to a conversation.
     *
     * Creates the conversation when none is named, the same way `ask` does, so attaching
     * before typing is one request rather than two.
     *
     * The validation here is deliberately thin — presence, and a hard byte ceiling the web
     * server enforces anyway. Everything that decides whether the file is *acceptable* lives
     * in `Attachments::store()`, which reads the bytes rather than the request: the client's
     * claimed content type is consulted nowhere, because a client's word on what a file is
     * decides nothing.
     */
    public function attach(Request $request): JsonResponse
    {
        $locale = $this->locale($request);

        $request->validate([
            'file' => ['required', 'file', 'max:'.(int) ceil(Limits::bytes() / 1024)],
            'conversation_id' => ['sometimes', 'nullable', 'integer'],
        ]);

        $user = $request->user();
        $companies = $this->scope($request);

        if ($companies->isEmpty()) {
            throw ValidationException::withMessages([
                'file' => $locale === 'ar'
                    ? 'لا توجد شركة ضمن نطاقك، فلا شيء يمكن تحليل الملف مقابله.'
                    : 'No company is in scope for you, so there is nothing to analyse a file against.',
            ]);
        }

        $conversation = $request->filled('conversation_id')
            ? $this->mine($request, AiConversation::query()->findOrFail($request->integer('conversation_id')))
            : $this->conversations->start($user, $companies, $locale);

        try {
            $attachment = $this->attachments->store($conversation, $user, $companies, $request->file('file'));
        } catch (AttachmentRefused $refused) {
            throw $refused->asValidation($locale);
        }

        return response()->json([
            'data' => [
                'conversation' => $this->summary($conversation->fresh()),
                'attachment' => AttachmentView::present($attachment, $locale === 'ar'),
            ],
        ], 201);
    }

    /**
     * Remove a file from a conversation.
     *
     * The row goes and the bytes go with it, through the model's own deleting hook. A question
     * that carried it keeps its own record that it did — the pivot row cascades, so the answer
     * no longer lists the file, which is correct: it is gone.
     */
    public function detach(Request $request, AiAttachment $attachment): JsonResponse
    {
        $this->myFile($request, $attachment);
        $attachment->delete();

        return response()->json(['data' => ['deleted' => true]]);
    }

    /**
     * Give the reader their own file back.
     *
     * Streamed from the private disk rather than served from a public path: there is no URL
     * that reaches an uploaded file without passing through this method, and this method
     * checks ownership and today's company scope before it opens anything.
     */
    public function download(Request $request, AiAttachment $attachment): StreamedResponse
    {
        $this->myFile($request, $attachment);

        abort_if($attachment->path === null, 404);

        $disk = Storage::disk($attachment->disk());

        abort_unless($disk->exists($attachment->path), 404);

        // `download()` sets the disposition to `attachment` with the reader's own file name,
        // so nothing here opens in place: a `.pdf` or a `.docx` rendered by the browser is a
        // document rendered by something other than this application, and nothing needs that.
        return $disk->download($attachment->path, $attachment->original_name, [
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * This reader's own file, still inside their own scope.
     *
     * A file belonging to somebody else is a 404 rather than a 403, like a conversation: the
     * existence of it is not theirs to learn. A file inside a company scope they have lost is
     * a 403, because they know perfectly well that they uploaded it — what has changed is
     * their access, and saying so is the honest answer.
     */
    private function myFile(Request $request, AiAttachment $attachment): AiAttachment
    {
        abort_unless($attachment->user_id === $request->user()->id, 404);
        abort_unless($attachment->stillReadableBy($this->scope($request)->ids()), 403);

        return $attachment;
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
            'attachments' => $message->relationLoaded('attachments')
                ? $message->attachments->map(static fn (AiAttachment $a): array => [
                    'id' => $a->id,
                    'name' => $a->original_name,
                    'extension' => $a->extension,
                    'state' => $a->state,
                    'readable' => $a->hasText(),
                ])->all()
                : [],
            'model' => $message->relationLoaded('model') ? $message->model?->name : null,
            'tool_calls' => (int) $message->tool_calls,
            'created_at' => $message->created_at?->toIso8601String(),
        ];
    }
}
