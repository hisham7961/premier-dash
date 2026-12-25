<?php

declare(strict_types=1);

namespace App\Domain\Ai\Chat;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Ai\Answer\Answer;
use App\Domain\Ai\Answer\Answers;
use App\Domain\Ai\Answer\Block;
use App\Domain\Ai\Privacy\Identities;
use App\Domain\Ai\Privacy\Minimiser;
use App\Domain\Ai\Tools\LegalGround;
use App\Domain\Ai\Tools\ToolRegistry;
use App\Domain\Legal\Workspace\LegalDisclosure;
use App\Models\AiAttachment;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use App\Models\User;
use Illuminate\Support\Collection;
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

    private const READS_A_FILE = 'read_attachment';

    /**
     * What stands in the place of anything stored that its reader may no longer see.
     *
     * One sentence whatever was lost, because which of them it was is itself something to learn.
     */
    public const WITHHELD = [
        'en' => 'This covers something you no longer have access to, so it cannot be shown.',
        'ar' => 'هذا يخصّ ما لم يعد ضمن صلاحيتك، فلا يمكن عرضه.',
    ];

    public function __construct(
        private readonly Answers $answerer,
        private readonly ToolRegistry $tools,
    ) {}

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
     * @param  ?ReadScope  $earlier  what of this conversation may be read back, where the question is
     *                               about fewer companies than its reader has in view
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
        ?ReadScope $earlier = null,
    ): AskedTurn {
        $askedOf = $this->legalEntitiesAskedOf($about, $companies);
        // A file closes with the companies it came in under, and so does what is said about it.
        $brought = array_merge(...array_map(static fn (AiAttachment $file): array => $file->companyIds(), $attachments));
        $asked = $this->record($conversation, [
            'role' => AiMessage::USER,
            'content' => $question,
            'company_ids' => array_values(array_unique([...$companies->ids(), ...$brought])),
            // §42 lists the connection scope among the things a stored turn must retain. On
            // the question it is the scope the reader asked under; on the answer below it is
            // the scope the answer was actually built from, which can be narrower.
            'connection_ids' => $companies->connectionIds(),
            'legal_entity_ids' => $askedOf ?: null,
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
            $this->context($conversation, $asked, $earlier ?? ReadScope::for($user, $companies)),
            $locale,
            $profileKey,
            $attachments,
            $about,
        );

        $permissions = $this->permissionsBehind($answer, $user);
        $consulted = $this->legalEntitiesBehind($permissions);
        $entities = array_values(array_unique([...$askedOf, ...$consulted]));

        if ($entities !== []) {
            // The question was put to the records of these entities, and it closes with them as it
            // closes with its companies. An entity can have no company to close it by.
            $asked->update(['legal_entity_ids' => $entities]);
        }

        $reply = $this->record($conversation, [
            'role' => AiMessage::ASSISTANT,
            'content' => $answer->text,
            'blocks' => self::offeredHere($answer->rendered($locale === 'ar'), $conversation),
            'state' => $answer->state,
            /*
             * §30's execution history: which specialist answered, as what, and why.
             *
             * `$answer->task` has been set since V3 and read by nothing that outlives the
             * response. The sentence is stored as the classifier wrote it, not as a code,
             * because the owner reading back *why did the Tax specialist answer a question I
             * thought was about sales* needs the sentence; and it is stored on the turn rather
             * than recomputed on read, because re-running the classifier answers what it would
             * decide today, after the vocabulary changed — which is the very change being
             * investigated.
             *
             * Null on a refusal that never reached a specialist, which is the honest value: an
             * answer that was not routed was not routed by anybody.
             */
            'agent_key' => $answer->task?->agent->key,
            'task' => $answer->task?->task,
            'routed_why' => $answer->task?->why,
            // How sensitive the answer was treated as being, as a property of the turn rather
            // than a field inside one tool's evidence row. A later export, retention rule or
            // privacy review starts from this question and should not have to reconstruct it.
            'classification' => $answer->classification,
            'failure' => $answer->failure,
            'company_ids' => array_values(array_unique([...$answer->companyIds, ...$brought])),
            'connection_ids' => $this->connectionsBehind($answer->companyIds, $companies),
            'legal_entity_ids' => $entities,
            'legal_basis' => $answer->legal,
            'required_permissions' => $permissions,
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
                'legal_entity_id' => isset($source['legal_entity_id']) ? (int) $source['legal_entity_id'] : null,
            ]);
        }

        if ($conversation->title === null || $conversation->title === '') {
            $conversation->title = $this->titleFrom($question);
            // Stamped with the scope this question was asked under, not the conversation's.
            // The title is the question's own words, so it has to be judged on the question's
            // access — a reader who gained a company and asked about it here would otherwise
            // have the title checked against a scope the question was never asked under.
            $conversation->title_company_ids = $asked->companyIds();
            $conversation->title_entity_ids = $entities;
        }

        $conversation->forceFill([
            // Every entity any of its turns was about, for whoever has to find what an entity's
            // records were used for. Each turn is still judged by its own.
            'legal_entity_ids' => array_values(array_unique([...$conversation->legalEntityIds(), ...$entities])),
            'message_count' => $conversation->messages()->count(),
            'last_message_at' => now(),
            'waiting_for' => null,
            'locale' => $locale,
            'profile_key' => $profileKey,
        ])->save();

        if ($consulted !== []) {
            // Who consulted the records of which legal person, and through what. Never the question.
            app(AuditLogger::class)->log('ai.legal_consulted', $conversation, [], [
                'legal_entity_ids' => $consulted,
                'tools' => array_values(array_unique(array_column($answer->evidence, 'tool'))),
                'standing' => $answer->legal['standing'] ?? null,
            ] + (count($consulted) === 1 ? ['legal_entity_id' => $consulted[0]] : []), $user);
        }

        return new AskedTurn(
            $asked->load('attachments'),
            $reply->load('sources', 'model', 'attachments'),
        );
    }

    /**
     * A question for the decision board that is offered here takes the number of this conversation with it, so
     * that the decision can lead back to it.
     *
     * @param  list<array<string, mixed>>  $blocks
     * @return list<array<string, mixed>>
     */
    private static function offeredHere(array $blocks, AiConversation $conversation): array
    {
        return array_map(static fn (array $block): array => ($block['type'] ?? null) === Block::OFFER && preg_match('~^/strategy/companies/\d+/decisions$~D', (string) ($block['path'] ?? '')) === 1
            ? [...$block, 'parameters' => [...$block['parameters'], 'conversation_id' => (int) $conversation->id]]
            : $block, $blocks);
    }

    /**
     * Start one. The title comes from the first question, not from the model: naming a
     * conversation is not worth a paid call, and a model asked to name it would be given the
     * question again for no reason.
     *
     * `$waitingFor` names what its first question is about, until that has an answer. Two that begin with the
     * same one are one conversation. See `Threads`.
     */
    public function start(User $user, CompanyContext $companies, string $locale = 'en', ?string $title = null, ?string $waitingFor = null): AiConversation
    {
        $its = [
            'title' => $title,
            'locale' => $locale,
            'company_ids' => $companies->ids(),
            'connection_ids' => $companies->connectionIds(),
        ];

        return $waitingFor === null
            ? AiConversation::query()->create(['user_id' => $user->id, ...$its])
            : AiConversation::query()->createOrFirst(['user_id' => $user->id, 'waiting_for' => $waitingFor], $its);
    }

    /**
     * The turns this reader may see right now, in order, with the rest replaced.
     *
     * Four scopes are revalidated here, not one: the companies, the Odoo connections behind them,
     * the legal entities, and the permissions the answer's tools required. See `ReadScope`.
     *
     * The turns also carry a marker where the company scope changed from the turn before, so a
     * client can draw the break: §42 asks that a change of company *"make the context change
     * visible"*, and a conversation whose second half is about a different company reads as one
     * continuous answer unless something says otherwise.
     *
     * @return list<AiMessage>
     */
    public function readable(AiConversation $conversation, ReadScope $scope, bool $arabic = false): array
    {
        $out = [];
        $previous = null;
        $messages = $conversation->messages()->with('sources', 'model', 'attachments')->get();
        $permitted = $messages->filter($scope->permits(...))->keyBy('id');
        // Of an answer that is withheld nothing is said, least of all that it was about quantities.
        $remarks = QuantitiesSince::remarks($permitted);

        foreach ($messages as $message) {
            $companies = $message->companyIds();
            $row = $permitted->has($message->id) ? $message : $this->withhold($message, $arabic);
            $row->remark = isset($remarks[$row->id]) ? Block::note($remarks[$row->id][$arabic ? 'ar' : 'en'], 'warning') : null;

            // Set on the copy that goes out, never saved: it is a property of the sequence
            // being read, and the sequence changes as turns are withheld.
            $row->scopeChanged = $previous !== null && $companies !== $previous;
            $previous = $companies;

            $out[] = $row;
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
            'connection_ids' => $message->connection_ids,
            // Nor the legal entities: which ones there are is part of what was lost.
            'legal_entity_ids' => null,
            // Nor what the answer stood on, which names the records.
            'legal_basis' => null,
            // Not copied: the classification and the permission list describe what the answer
            // was and what it needed, and a reader who may not see the answer has no business
            // learning that it was confidential or which permission would unlock it.
            'classification' => null,
            'required_permissions' => null,
            // Named explicitly rather than left out: the subject of a withheld question is
            // the name of a customer, product or order belonging to the company the reader
            // has lost. The chips go with the answer.
            'asked_about' => null,
            // And who answered: "the tax specialist, about a filing" says what was asked.
            'agent_key' => null,
            'task' => null,
            'routed_why' => null,
            'tool_calls' => $message->tool_calls,
            'created_at' => $message->created_at,
            'blocks' => [
                Block::note($arabic ? self::WITHHELD['ar'] : self::WITHHELD['en'], 'warning'),
                // What it said is gone and what it was is not: a legal answer carries this wherever
                // it is kept.
                ...($message->restsOnLegalRecords() ? [Block::note(LegalDisclosure::statement()[$arabic ? 'ar' : 'en'])] : []),
            ],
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
     * @return list<array{role: string, content: string, identities?: list<array{kind: string, id: int|string, name: ?string}>, names_unknown?: bool}>
     */
    private function context(AiConversation $conversation, AiMessage $exclude, ReadScope $scope): array
    {
        $turns = $conversation->messages()
            ->with('sources')
            ->whereKeyNot($exclude->getKey())
            ->whereIn('state', [AiMessage::ANSWERED])
            ->whereNotNull('content')
            // In place of the order the relation has, which would take the first turns and not the last.
            ->reorder('id', 'desc')
            ->limit(self::CONTEXT_TURNS * 2)
            ->get()
            // The same authorisation the read path applies, applied here too. Withholding a
            // turn from the screen and then replaying it to a model would hand back, through
            // the next answer, exactly what the screen refused to show. And a paper marked
            // privileged is told to no model, whoever is reading.
            ->filter(static fn (AiMessage $message): bool => $scope->permits($message) && ! self::speaksOfAPrivilegedPaper($message))
            ->take(self::CONTEXT_TURNS)
            ->reverse()
            ->values();

        $remarks = QuantitiesSince::remarks($turns);
        $ours = self::ownNamesBehind($turns);

        return $turns->map(static fn (AiMessage $message): array => [
            'role' => $message->role,
            'content' => $message->content.QuantitiesSince::toTheModel($message, $remarks[$message->id] ?? null),
            // Who this turn was about, so a minimised request can tokenise the names in it
            // instead of replaying them. Taken from what the application itself wrote down of the
            // records a tool returned, never from the model's prose, and narrowed to the kinds that
            // name a party rather than a metric, a period or a report.
            'identities' => [...self::identitiesIn($message), ...$ours],
            'names_unknown' => self::namesNobodyWroteDown($message),
        ])->all();
    }

    /**
     * The parties an earlier turn named, from its own citations and the screen it was asked
     * from. A legal record is cited by its number or its title, so whoever it concerns is read
     * off the record.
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

        // Whoever the lookups of this turn named and its words call by name, cited or not.
        foreach ((array) ($message->evidence['identities'] ?? []) as $one) {
            if (is_array($one) && is_string($one['kind'] ?? null) && is_string($one['name'] ?? null) && ($one['id'] ?? null) !== null) {
                $out[] = ['kind' => $one['kind'], 'id' => (string) $one['id'], 'name' => $one['name']];
            }
        }

        $subjects = app(Subjects::class);

        // Whom a contract names is not kept on the question, so it is read off the contract again.
        // One the reader can no longer open has no turn here to replay.
        if (in_array($about['kind'] ?? null, AskedAbout::OF_A_LEGAL_PERSON, true) && ($about['id'] ?? null) !== null) {
            $out = [...$out, ...$subjects->namedIn((string) $about['kind'], (string) $about['id'])];
        }

        return [...$out, ...$subjects->namedBehind($message->sources)];
    }

    /**
     * The owner's own companies and legal entities these turns were asked over.
     *
     * An answer calls them by name without citing them, and one kept before its names were written
     * down beside it has nothing else to go by.
     *
     * @param  Collection<int, AiMessage>  $turns
     * @return list<array{kind: string, id: int|string, name: ?string}>
     */
    private static function ownNamesBehind(Collection $turns): array
    {
        $companies = $turns->flatMap(static fn (AiMessage $turn): array => $turn->companyIds())->unique()->values()->all();
        $entities = $turns->flatMap(static fn (AiMessage $turn): array => $turn->legalEntityIds() ?? [])->unique()->values()->all();

        return [
            ...Identities::ofCompaniesNumbered($companies),
            ...($entities === [] ? [] : LegalGround::identities(
                LegalEntity::query()->whereKey($entities)->orderBy('id')->get(), app()->getLocale() === 'ar',
            )),
        ];
    }

    /**
     * An answer that looked something up and was kept before whom it names was written down beside it.
     * Nobody can say any more which of its words are a customer, so it does not go where names are withheld.
     */
    private static function namesNobodyWroteDown(AiMessage $message): bool
    {
        $evidence = $message->evidence;

        return is_array($evidence) && ($evidence['calls'] ?? []) !== [] && ! array_key_exists('identities', $evidence);
    }

    private static function speaksOfAPrivilegedPaper(AiMessage $message): bool
    {
        $papers = $message->legalPapers();

        return $papers !== [] && LegalDocument::query()->whereKey($papers)->whereNotNull('privileged_at')->exists();
    }

    /**
     * The connections behind the companies an answer actually covered.
     *
     * Derived from the request's own resolved context, never from the companies table directly:
     * the context has already established which connections this reader may read, so narrowing
     * its connection list by the answer's companies cannot widen it. An answer that covered no
     * company — a refusal — records an empty list, which is true and is checked as true.
     *
     * @param  list<int>  $companyIds
     * @return list<int>
     */
    private function connectionsBehind(array $companyIds, CompanyContext $companies): array
    {
        if ($companyIds === []) {
            return [];
        }

        $wanted = array_map(intval(...), $companyIds);

        $out = $companies->companies()
            ->filter(static fn ($company): bool => in_array((int) $company->id, $wanted, true))
            ->map(static fn ($company): int => (int) $company->odoo_connection_id)
            ->unique()
            ->sort()
            ->values()
            ->all();

        // A company in the answer that the context does not hold would be a scope escape
        // elsewhere, not a gap to paper over here; recording the context's own connections in
        // that case keeps the stored row no wider than the request that produced it.
        return $out === [] ? array_values($companies->connectionIds()) : $out;
    }

    /**
     * The legal entities a question was put about, whatever came of it.
     *
     * The one whose page it was asked from: its name stands over the question even where nothing was
     * read. And every one in scope where no company is, since there is nothing else it could close with.
     *
     * @return list<int>
     */
    private function legalEntitiesAskedOf(?AskedAbout $about, CompanyContext $companies): array
    {
        return match (true) {
            $about !== null && $about->belongsTo() !== [] => $about->belongsTo(),
            $companies->isEmpty() => app(LegalEntityContext::class)->ids(),
            default => [],
        };
    }

    /**
     * The legal entities an answer could have spoken of: every one in scope, if it read any legal
     * record at all.
     *
     * All of them and not the ones a tool named, for the reason the companies are kept that way. An
     * answer that says nothing is open anywhere has spoken of each of them.
     *
     * @param  list<string>  $permissions  what the tools behind the answer required
     * @return list<int>
     */
    private function legalEntitiesBehind(array $permissions): array
    {
        foreach ($permissions as $permission) {
            if (ToolRegistry::isOfACompanysRecords($permission)) {
                return app(LegalEntityContext::class)->ids();
            }
        }

        return [];
    }

    /**
     * The permissions the tools behind this answer required.
     *
     * Read off the evidence — which is the application's own record of what ran, not the
     * model's account of it — and resolved through the registry at write time. §42's
     * *"Revalidate current permissions when retrieving historical content"* needs this list to
     * exist; it cannot be recovered from prose later, and looking it up at read time would ask
     * a registry that may have been renamed in the meantime.
     *
     * @return list<string>
     */
    private function permissionsBehind(Answer $answer, User $reader): array
    {
        $out = array_fill_keys($answer->restsOn, true);

        foreach ($answer->evidence as $row) {
            $tool = is_array($row) ? ($row['tool'] ?? null) : null;

            if (! is_string($tool)) {
                continue;
            }

            // Built for one question out of its files, so the registry has never heard of it. What it
            // costs is what putting a file on a question costs.
            $needed = $tool === self::READS_A_FILE
                ? [Permissions::AI_USE_ATTACHMENTS]
                : $this->tools->restedOn($tool, (array) ($row['arguments'] ?? []), $reader);

            $out += array_fill_keys($needed, true);
        }

        $out = array_keys($out);
        sort($out);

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
            // Whom the turn calls by name. The words of it hold the names already; this says whose they are.
            'identities' => $answer->identities,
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
