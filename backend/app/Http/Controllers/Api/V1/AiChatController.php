<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Access\AuthorityCeiling;
use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Ai\Agents\AgentRegistry;
use App\Domain\Ai\Agents\TaskClass;
use App\Domain\Ai\Answer\DraftsMade;
use App\Domain\Ai\Attachments\AttachmentRefused;
use App\Domain\Ai\Attachments\Attachments;
use App\Domain\Ai\Attachments\AttachmentView;
use App\Domain\Ai\Attachments\Limits;
use App\Domain\Ai\Chat\AskedAbout;
use App\Domain\Ai\Chat\AskedTurn;
use App\Domain\Ai\Chat\Colleagues;
use App\Domain\Ai\Chat\Conversations;
use App\Domain\Ai\Chat\ConversationsKept;
use App\Domain\Ai\Chat\Intents;
use App\Domain\Ai\Chat\ReadScope;
use App\Domain\Ai\Chat\StillAnswering;
use App\Domain\Ai\Chat\SubjectRefused;
use App\Domain\Ai\Chat\Subjects;
use App\Domain\Ai\Chat\Threads;
use App\Domain\Ai\Gateway\AiFailure;
use App\Domain\Ai\Gateway\AiGatewayException;
use App\Domain\Ai\Voice\RecordingRefused;
use App\Domain\Ai\Voice\Recordings;
use App\Domain\Support\Redactor;
use App\Http\Controllers\Controller;
use App\Http\Support\Refusal;
use App\Http\Support\StoredFile;
use App\Models\AiAttachment;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\AiRoutingProfile;
use App\Models\LegalEntity;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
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
    /** @var array<int, array{id: int, name: string, name_ar: string}> the entities already named in this request */
    private array $names = [];

    public function __construct(
        private readonly Conversations $conversations,
        private readonly Threads $threads,
        private readonly ConversationsKept $kept,
        private readonly CompanyContext $companies,
        private readonly Attachments $attachments,
        private readonly Recordings $recordings,
        private readonly Subjects $subjects,
        private readonly LegalEntityContext $entities,
        private readonly DraftsMade $drafts,
        private readonly Colleagues $colleagues,
    ) {}

    /** This reader's conversations, newest activity first. */
    public function index(Request $request): JsonResponse
    {
        // One history. A page that is about one record shows the part of it that was asked about that record.
        $asked = $request->validate(['about' => ['sometimes', 'string', 'max:64', 'regex:/^('.implode('|', [...AskedAbout::kinds(), ...AskedAbout::OF_AN_OFFICE]).'):[A-Za-z0-9_.-]+$/D']]);
        $about = isset($asked['about']) ? explode(':', $asked['about'], 2) : null;

        $allowed = $this->scope($request)->ids();

        $rows = AiConversation::query()
            ->with('firstQuestion.sources')
            ->where('user_id', $request->user()->id)
            ->where('is_archived', $request->boolean('archived'))
            ->when($about !== null, static fn ($some) => $some->whereHas('messages', static fn ($its) => $its
                ->where('asked_about->kind', $about[0])->where('asked_about->id', $about[1])))
            ->orderByDesc('last_message_at')
            ->orderByDesc('id')
            ->limit(100)
            ->get();

        $needed = $this->kept->days() === null ? [] : ConversationsKept::neededFor($rows->modelKeys());

        return response()->json([
            'data' => $rows->map(
                fn (AiConversation $row): array => [
                    ...$this->summary($row, $allowed),
                    // The day it goes if nobody writes in it again, and what keeps it beyond that.
                    'goes_on' => $this->kept->goesOn($row, isset($needed[(int) $row->id])),
                    'needed_for' => $needed[(int) $row->id] ?? null,
                ],
            )->all(),
            'meta' => ['total' => $rows->count(), 'archived' => $request->boolean('archived'), 'kept_days' => $this->kept->days()],
        ]);
    }

    /** One conversation and its turns, each re-authorised against today's access. */
    public function show(Request $request, AiConversation $conversation): JsonResponse
    {
        $this->mine($request, $conversation);

        $locale = $this->locale($request);
        $companies = $this->scope($request);
        $allowed = $companies->ids();
        // Every turn is re-authorised against the companies, the connections and the
        // permissions the reader holds *now* — see `ReadScope`, and §42's *"Revalidate current
        // permissions when retrieving historical content."*
        $readScope = ReadScope::for($request->user(), $companies);
        $messages = $this->conversations->readable($conversation, $readScope, $locale === 'ar');

        $files = $this->attachments->listFor($conversation, $readScope);

        return response()->json([
            'data' => [
                ...$this->summary($conversation, $allowed),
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
                'connections' => $companies->connectionIds(),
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
            // Required unless the reader pressed one of the module's own buttons, in which
            // case the server writes the question and the client sends only which button.
            'question' => ['required_without:intent', 'nullable', 'string', 'min:2', 'max:'.Conversations::MAX_QUESTION],
            'conversation_id' => ['sometimes', 'nullable', 'integer'],
            // A routing profile the owner actually configured, or one of the five purposes the
            // server resolves by itself. Anything else is refused here rather than carried
            // down to the router: `Answerer` already ignores a key whose purpose does not
            // match the specialist answering, but a client should not be able to name a
            // profile that does not exist and have the request reach the gateway at all.
            'profile' => ['sometimes', 'string', 'max:64', function (string $attribute, mixed $value, Closure $fail): void {
                if (in_array($value, AiRoutingProfile::PURPOSES, true)) {
                    return;
                }

                if (AiRoutingProfile::query()->where('key', $value)->exists()) {
                    return;
                }

                $fail('validation.profile_not_here')->translate();
            }],
            // The screen the question came from. Shape-checked here; resolved, re-authorised
            // and read off the record in `Subjects`, which is where the real work is.
            'context' => ['sometimes', 'nullable', 'array'],
            'context.kind' => ['required_with:context', 'string'],
            'context.id' => ['sometimes', 'nullable', 'string', 'max:64'],
            'context.range' => ['sometimes', 'array'],
            'context.currency' => ['sometimes', 'nullable', 'string', 'max:3'],
            'context.tax' => ['sometimes', 'string', 'max:16'],
            'intent' => ['sometimes', 'string', Rule::in(array_keys(Intents::labels()))],
            // Which of this conversation's files the question is about. Validated as integers
            // here and as *this reader's files on this conversation* below, because a list of
            // integers from a client says nothing about whose files they are.
            'attachment_ids' => ['sometimes', 'array', 'max:'.Limits::perQuestion()],
            'attachment_ids.*' => ['integer'],
            // Said by a reader who began another on purpose while the first answer was still coming.
            'apart' => ['sometimes', 'boolean'],
            // Said with a question that was told to wait for the conversation it names, and is put again.
            'waited' => ['sometimes', 'boolean'],
        ]);

        $user = $request->user();
        $companies = $this->scope($request);
        $locale = $this->locale($request);

        $isOfAnOffice = in_array($validated['context']['kind'] ?? null, AskedAbout::OF_AN_OFFICE, true);

        // An office is of legal entities, and one of them may have no company here. Whom they may speak with is asked below.
        if (! $isOfAnOffice && ! ReadScope::for($user, $companies)->coversAnybody()) {
            // Said here as well as inside the Answerer, because this is the one case where the
            // reader is better served by a 422 than by a stored refusal in a new conversation.
            throw ValidationException::withMessages([
                'question' => $locale === 'ar'
                    ? 'لا توجد شركة ضمن نطاقك، فلا شيء يمكن سؤاله عنه.'
                    : 'No company is in scope for you, so there is nothing to ask about.',
            ]);
        }

        /*
         * The screen the question came from. Resolved before the conversation is started, so
         * a refused subject does not leave an empty conversation behind — and resolved on
         * *every* ask rather than once, because a reader whose company access is withdrawn
         * mid-conversation must stop being able to ask about its records at the next question.
         */
        $about = null;

        if (is_array($validated['context'] ?? null) && $validated['context'] !== []) {
            try {
                $about = $isOfAnOffice
                    ? $this->colleagues->subject((string) $validated['context']['kind'], (string) ($validated['context']['id'] ?? ''), $user) ?? throw new SubjectRefused('not somebody they may speak with')
                    : $this->subjects->resolve($validated['context'], $user, $companies);
            } catch (SubjectRefused $refused) {
                throw $refused->asValidation($locale);
            }
        }

        if ($about !== null && $about->belongsTo() !== []) {
            // Asked from one entity's page, so it is about that entity, however many this reader has.
            $this->entities->resolve($user, $about->belongsTo());
        }

        // What was said and attached before is judged by every company in view, whatever this question is about.
        $inView = ReadScope::for($user, $companies);

        $question = $this->questionFrom($validated, $about, $locale);

        $conversation = isset($validated['conversation_id'])
            ? $this->mine($request, AiConversation::query()->findOrFail($validated['conversation_id']))
            : $this->threads->begin($user, $companies, $about, $locale, (bool) ($validated['apart'] ?? false));
        $waited = isset($validated['conversation_id']) && ($validated['waited'] ?? false);
        $wasThere = ! $conversation->wasRecentlyCreated && ($waited || ! isset($validated['conversation_id']));

        try {
            // Ownership, conversation and today's company scope, all re-checked here. A file
            // uploaded under a company the reader has since lost is refused rather than read:
            // *"if company access is revoked, prevent the user from recovering restricted data
            // through old conversations, summaries, attachments, …"*
            $attached = $this->attachments->forQuestion(
                $conversation,
                $user,
                array_map(intval(...), $validated['attachment_ids'] ?? []),
                $inView,
            );
        } catch (AttachmentRefused $refused) {
            throw $refused->asValidation($locale);
        }

        // The books it may be answered from are that entity's own. One that has none is not answered about
        // with the sales of whichever company happens to be chosen at the top of the page.
        $others = $about === null || $about->belongsTo() === [] ? [] : array_values(array_diff($companies->ids(), $about->companyIds));

        try {
            $ask = fn (): AskedTurn => $companies->runWithout($others, fn (): AskedTurn => $this->threads->inTurn(
                $conversation, $companies, $question, $about, array_map(static fn (AiAttachment $file): int => (int) $file->id, $attached), $inView,
                fn (): AskedTurn => $this->conversations->ask(
                    $user,
                    $companies,
                    $conversation->refresh(),
                    $question,
                    $locale,
                    (string) ($validated['profile'] ?? 'chat'),
                    $attached,
                    $about,
                    $inView,
                ),
                $waited,
            ));
            // Whoever answers may read less than the reader may. Nothing on the way to the answer is read past that.
            $turn = $about?->ceiling === null ? $ask() : app(AuthorityCeiling::class)->within($about->ceiling, $ask);
        } catch (StillAnswering $first) {
            $refusal = Refusal::because(['still_answering'], 'ai_conversations', 409);

            // Put again without it, the question would begin a conversation of its own once the answer is there.
            return $refusal->setData([...$refusal->getData(true), 'conversation_id' => $first->conversation]);
        }

        return response()->json([
            'data' => [
                'conversation' => $this->summary($conversation->fresh(), $companies->ids()),
                // It went into a conversation the client did not begin or go on with, whose turns it may not have on the screen.
                'joined' => $wasThere,
                // Both halves of the exchange. The question is the server's record of it, so
                // the client draws the subject that was actually resolved and the wording that
                // was actually sent, rather than the text it happened to have locally.
                'question' => $this->message($turn->question),
                'message' => $this->message($turn->reply),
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

        $conversation->fill($validated);

        // A rename is new words about the same business, typed under whatever access the
        // reader holds now — so the stamp moves with them. Without this a reader could rename
        // a conversation and have the new title judged against the old question's scope.
        if (array_key_exists('title', $validated)) {
            $named = $validated['title'] !== null && $validated['title'] !== '';
            $conversation->title_company_ids = $named ? $this->scope($request)->ids() : null;
            // Where the conversation reached the legal centre, the new words are about its entities.
            $conversation->title_entity_ids = $named && $conversation->legalEntityIds() !== [] ? $this->entities->ids() : null;
        }

        $conversation->save();

        return response()->json(['data' => $this->summary($conversation->fresh(), $this->scope($request)->ids())]);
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

        if (! ReadScope::for($user, $companies)->coversAnybody()) {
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
                'conversation' => $this->summary($conversation->fresh(), $companies->ids()),
                'attachment' => AttachmentView::present($attachment, $locale === 'ar'),
            ],
        ], 201);
    }

    /**
     * Turn a spoken question into words the reader can check.
     *
     * This does not ask the question. It hands back a transcript, and the client puts it in
     * the composer where the reader reads it and presses Ask. A recogniser that hears "Gulf"
     * as "Gold" would otherwise produce a confident answer about a different customer with no
     * moment at which anyone could notice — and the whole point of the application is that a
     * figure can be trusted.
     *
     * Nothing is stored. The recording goes from the request's own temporary file to the
     * gateway and the temporary file is gone at the end of the request, so §33's *minimal
     * retention* is none at all.
     */
    public function transcribe(Request $request): JsonResponse
    {
        $locale = $this->locale($request);

        $request->validate([
            // A ceiling in kilobytes so PHP refuses an oversized body before this runs, and a
            // second check inside the service for the case where it does not.
            'recording' => ['required', 'file', 'max:'.(int) ceil(Recordings::maxBytes() / 1024)],
            // A hint for the recogniser, and the language the refusal is written in. Not the
            // language of the answer: that follows the question.
            'language' => ['sometimes', 'nullable', 'string', 'in:ar,en'],
            // What the client measured while recording. Checked here because a browser knows
            // the duration and the server would otherwise have to decode audio to learn it.
            'seconds' => ['sometimes', 'nullable', 'numeric', 'min:0'],
        ]);

        if ($request->filled('seconds') && (float) $request->input('seconds') > Recordings::maxSeconds()) {
            throw RecordingRefused::tooLong()->asValidation($locale);
        }

        try {
            $transcript = $this->recordings->hear(
                $request->file('recording'),
                $request->user(),
                $request->input('language') ?: $locale,
            );
        } catch (RecordingRefused $refused) {
            throw $refused->asValidation($locale);
        } catch (AiGatewayException $refusal) {
            // A refusal with its reason, not a bare failure. NO_APPROVED_MODEL here means the
            // owner has approved no model that may hear confidential audio, which is a setting
            // to change rather than a thing to retry — and the sentence says so.
            return response()->json([
                'message' => $refusal->describe()[$locale] ?? $refusal->describe()['en'],
                'data' => [
                    'failure' => $refusal->failure,
                    'retryable' => $refusal->worthRetrying(),
                    'detail' => Redactor::string($refusal->getMessage()),
                ],
            ], $refusal->failure === AiFailure::NO_APPROVED_MODEL ? 409 : 502);
        }

        return response()->json([
            'data' => [
                'text' => $transcript->text,
                // What the model says it heard, which is not always what was asked for. The
                // client shows it when it differs, because a question transcribed into the
                // wrong language is the reader's clue that it misheard.
                'language' => $transcript->language,
                'seconds' => $transcript->seconds,
                'model' => $transcript->model,
            ],
        ]);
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
        $attachment->letGo();

        return response()->json(['data' => ['deleted' => true]]);
    }

    /**
     * Give the reader their own file back.
     *
     * Streamed from the private disk rather than served from a public path: there is no URL
     * that reaches an uploaded file without passing through this method, and this method
     * checks ownership and today's company scope before it opens anything.
     */
    public function download(Request $request, AiAttachment $attachment): StreamedResponse|JsonResponse
    {
        $this->myFile($request, $attachment);

        // The conversation says that such a file cannot be downloaded, and so it cannot.
        if ($attachment->isQuarantined() || $attachment->awaitsAScan()) {
            throw ($attachment->isQuarantined() ? AttachmentRefused::quarantined() : AttachmentRefused::awaitsItsScan())->asValidation($this->locale($request));
        }

        abort_if($attachment->path === null, 404);

        // Compared with the hash it was recorded under, like every other original. One that lies on the
        // disk and is not the one that arrived is refused, and says so.
        [$bytes, $problem] = $attachment->toHandOver();

        abort_if($problem === 'integrity:file_missing', 404);

        return $bytes === null ? StoredFile::refused((string) $problem) : StoredFile::stream($attachment, $bytes);
    }

    /**
     * This reader's own file on a conversation, still inside their own scope.
     *
     * The same store holds the originals of legal documents, of published texts and of a close.
     * Those answer to their own registers, with their own permission, audit row and retention, and
     * having uploaded one is no way round them: here such a file is not found.
     *
     * A file belonging to somebody else is a 404 rather than a 403, like a conversation: the
     * existence of it is not theirs to learn. A file inside a company scope they have lost is
     * a 403, because they know perfectly well that they uploaded it — what has changed is
     * their access, and saying so is the honest answer.
     */
    private function myFile(Request $request, AiAttachment $attachment): AiAttachment
    {
        abort_unless($attachment->ai_conversation_id !== null && $attachment->user_id === $request->user()->id, 404);
        abort_unless(ReadScope::for($request->user(), $this->scope($request))->permitsFile($attachment), 403);

        return $attachment;
    }

    /** Scoped to the reader, every time, by ownership and not by permission. */
    private function mine(Request $request, AiConversation $conversation): AiConversation
    {
        abort_unless($conversation->user_id === $request->user()->id, 404);

        return $conversation;
    }

    /**
     * The companies this request is about.
     *
     * The already-resolved context, not a fresh resolution. `ResolveCompanyContext` has
     * already applied §7 — one company when the request named none, the remembered choice
     * when there is one, a combined scope only where the reader may combine — and calling
     * `resolve($user)` again with no ids discards all of that and widens the request to every
     * company the reader may see.
     *
     * Which it did, until this was fixed: the assistant answered across every company in the
     * reader's grant whatever the selector said, and reported that as the scope. §41: *"Every
     * answer must use the selected authorized company scope."* §58: *"Never combine companies
     * by default. Never bypass scope through AI, reports, exports, or caching."* Every other
     * surface reads the context this way; the AI surface re-resolved it and quietly became the
     * exception.
     */
    private function scope(Request $request): CompanyContext
    {
        return $this->companies;
    }

    private function locale(Request $request): string
    {
        return $request->header('X-Locale') === 'ar' ? 'ar' : 'en';
    }

    /**
     * The conversation as a row in a list.
     *
     * @param  list<int>  $allowed  the companies the reader may see right now
     * @return array<string, mixed>
     */
    private function summary(AiConversation $conversation, array $allowed): array
    {
        /*
         * The title is the reader's own first question, cut to eighty characters, so it names
         * whatever they asked about — a customer, a product, an order. `show()` already
         * re-authorises every turn and replaces the ones covering a company the reader has
         * lost; returning the title raw beside them announced the subject of the very turns
         * the same response had just refused to show.
         *
         * Replaced rather than removed. A reader looking at a list of conversations needs to
         * see that the row is theirs and when they last used it; what they do not get is what
         * it was about. The flag is there so a client can say so rather than render a blank.
         */
        $readable = $conversation->titleReadableBy($allowed, $this->entities->ids())
            // Asked from the page of a paper this reader can no longer open, it goes with the paper.
            && ReadScope::opens($conversation->firstQuestion?->legalPapers() ?? []);

        return [
            'id' => $conversation->id,
            'title' => $readable ? $conversation->title : null,
            'title_withheld' => ! $readable,
            'locale' => $conversation->locale,
            'profile' => $conversation->profile_key,
            'message_count' => (int) $conversation->message_count,
            'last_message_at' => $conversation->last_message_at?->toIso8601String(),
            'is_archived' => (bool) $conversation->is_archived,
            'created_at' => $conversation->created_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    /**
     * The words that go to the model.
     *
     * Either the reader's own, or — when they pressed one of the module's buttons — the
     * product's, written here in their language. A client sends which button, never the
     * sentence: see `Intents` for why.
     *
     * @param  array<string, mixed>  $validated
     */
    private function questionFrom(array $validated, ?AskedAbout $about, string $locale): string
    {
        $intent = is_string($validated['intent'] ?? null) ? $validated['intent'] : null;

        if ($intent === null) {
            return (string) $validated['question'];
        }

        if ($about === null) {
            throw ValidationException::withMessages([
                'intent' => $locale === 'ar'
                    ? 'هذا السؤال يحتاج إلى الشاشة التي سُئل منها.'
                    : 'That question needs the screen it was asked from.',
            ]);
        }

        if (! Intents::offeredFor($about->kind, $intent)) {
            // A button this subject does not offer. Refused rather than answered, because an
            // intent the catalogue never showed for this kind did not come from a reader
            // pressing anything.
            throw ValidationException::withMessages([
                'intent' => $locale === 'ar'
                    ? 'لا يُطرح هذا السؤال على هذا النوع.'
                    : 'That question is not offered for this kind of record.',
            ]);
        }

        return Intents::question($intent, $about, $locale === 'ar');
    }

    private function message(AiMessage $message): array
    {
        return [
            'id' => $message->id,
            'role' => $message->role,
            'state' => $message->state,
            'failure' => $message->failure,
            // What has to be known of it today stands before what it said then.
            'blocks' => [...($message->remark === null ? [] : [$message->remark]), ...$this->drafts->shownIn($message)],
            // The user's own words go back verbatim; an assistant turn is read from its blocks,
            // so the raw model text never has to be rendered by anything.
            'content' => $message->role === AiMessage::USER ? $message->content : null,
            'sources' => $message->relationLoaded('sources')
                ? $message->sources->map(static fn ($source): array => [
                    'kind' => $source->kind,
                    'record_id' => $source->record_id,
                    'label' => $source->label,
                    'href' => $source->href,
                    'legal_entity_id' => $source->legal_entity_id,
                ])->all()
                : [],
            // What an answer about the law stands on, as the application recorded it, and the names of
            // the entities its figures and citations belong to. Null for an answer about anything else.
            'legal' => $message->legal_basis === null ? null : [
                // A turn from before it was written down was a draft all the same.
                'draft' => ! ($message->legal_basis['withdrawn'] ?? false),
                ...$message->legal_basis,
                'entities' => $this->named($message),
            ],
            'attachments' => $message->relationLoaded('attachments')
                ? $message->attachments->map(static fn (AiAttachment $a): array => [
                    'id' => $a->id,
                    'name' => $a->original_name,
                    'extension' => $a->extension,
                    'state' => $a->standing(),
                    'readable' => $a->hasText(),
                ])->all()
                : [],
            // What the reader was looking at, so the client can draw the chips over the
            // question rather than guess from the text — and so a conversation read back
            // tomorrow still says which screen each question came from.
            'asked_about' => $message->asked_about,
            // The scope this turn was answered under, and whether it differs from the turn
            // before. A conversation that changed company mid-way reads as one continuous
            // answer unless the client can draw the break, and §42 asks that the change be
            // visible rather than merely enforced.
            'companies' => $message->companyIds(),
            'scope_changed' => $message->scopeChanged,
            'model' => $message->relationLoaded('model') ? $message->model?->name : null,
            'answered_by' => $this->answeredBy($message),
            'tool_calls' => (int) $message->tool_calls,
            'created_at' => $message->created_at?->toIso8601String(),
        ];
    }

    /**
     * The legal entities an answer covered, by the names they have today.
     *
     * Only ever asked for a turn this reader may see, which is one whose entities are all theirs.
     *
     * @return list<array{id: int, name: string, name_ar: string}>
     */
    private function named(AiMessage $message): array
    {
        $ids = array_intersect($message->legalEntityIds() ?? [], $this->entities->ids());

        return array_values(array_map(fn (int $id): array => $this->names[$id] ??= self::nameOf($id), $ids));
    }

    /** @return array{id: int, name: string, name_ar: string} */
    private static function nameOf(int $id): array
    {
        $entity = LegalEntity::query()->find($id);

        return ['id' => $id, 'name' => $entity?->displayName('en') ?? '', 'name_ar' => $entity?->displayName('ar') ?? ''];
    }

    /**
     * Which specialist answered this turn, as what, and why it was sent there.
     *
     * Null where nothing routed it: a question, a refusal that reached no specialist, a turn from
     * before this was recorded, a turn withheld from this reader. Null is not "the generalist".
     *
     * @return array{agent: string, label: string, label_ar: string, task: string|null, why: string|null, why_ar: string|null}|null
     */
    private function answeredBy(AiMessage $message): ?array
    {
        $key = (string) $message->agent_key;

        if ($key === '') {
            return null;
        }

        // A specialist renamed or retired since still names itself by the key it answered under.
        $profile = AgentRegistry::has($key) ? AgentRegistry::get($key) : null;

        return [
            'agent' => $key,
            'label' => $profile->label ?? $key,
            'label_ar' => $profile->labelAr ?? $key,
            'task' => $message->task,
            'why' => $message->routed_why,
            'why_ar' => TaskClass::REASONS_AR[(string) $message->routed_why] ?? null,
        ];
    }
}
