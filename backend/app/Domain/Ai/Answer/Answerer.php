<?php

declare(strict_types=1);

namespace App\Domain\Ai\Answer;

use App\Domain\Access\AuthorityMark;
use App\Domain\Access\CompanyContext;
use App\Domain\Ai\Agents\AgentProfile;
use App\Domain\Ai\Agents\AgentRegistry;
use App\Domain\Ai\Agents\TaskClassifier;
use App\Domain\Ai\Attachments\Attached;
use App\Domain\Ai\Budget\BudgetKeeper;
use App\Domain\Ai\Chat\AskedAbout;
use App\Domain\Ai\Chat\Colleagues;
use App\Domain\Ai\Chat\ReadScope;
use App\Domain\Ai\Gateway\AiAnswer;
use App\Domain\Ai\Gateway\AiChat;
use App\Domain\Ai\Gateway\AiFailure;
use App\Domain\Ai\Gateway\AiGateway;
use App\Domain\Ai\Gateway\AiGatewayException;
use App\Domain\Ai\Gateway\Charged;
use App\Domain\Ai\Gateway\ChatClient;
use App\Domain\Ai\Gateway\MockChat;
use App\Domain\Ai\Privacy\Classification;
use App\Domain\Ai\Privacy\Identities;
use App\Domain\Ai\Privacy\Minimiser;
use App\Domain\Ai\Routing\Choice;
use App\Domain\Ai\Routing\Router;
use App\Domain\Ai\Tools\Definitions\AttachmentTool;
use App\Domain\Ai\Tools\ToolContext;
use App\Domain\Ai\Tools\ToolRefused;
use App\Domain\Ai\Tools\ToolRegistry;
use App\Domain\Ai\Tools\ToolResult;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Legal\Simulation\SimulationGuard;
use App\Domain\Legal\Workspace\LegalDisclosure;
use App\Domain\Support\Figures;
use App\Domain\Support\Redactor;
use App\Models\AiAttachment;
use App\Models\AiMessage;
use App\Models\AiModel;
use App\Models\AiRoutingProfile;
use App\Models\User;
use Throwable;

/**
 * One question, one answer, and everything that has to happen in between.
 *
 * The order is the design. Each step either narrows what can go wrong or produces the evidence
 * the next step needs, and none of them trusts the model:
 *
 *  1. the company scope is resolved from the session, now, not from the conversation;
 *  2. the question is classified by what it will take to answer, not by what it looks like;
 *  3. a model is chosen by the router, which applies the privacy policy to every step of the
 *     profile — so a model that may not receive this data is never the fallback;
 *  4. the tools this reader may use are built, filtered by this reader's permissions;
 *  5. money is held against the budget before anything leaves;
 *  6. the loop runs with a hard ceiling on tool calls, so it cannot spin;
 *  7. everything outbound is minimised when the policy says so;
 *  8. tool results are recorded as evidence, every figure in them is remembered, and any
 *     caveat a tool produced is carried onto the answer rather than left to the prose;
 *  9. names are restored on the way back in, and invented tokens are detected;
 * 10. the prose is flattened to text and parsed into a closed block vocabulary;
 * 11. every number in the prose is checked against what the application measured — and
 *     against nothing, when nothing was measured;
 * 12. the budget is settled with the real cost if the gateway gave one, the estimate if not.
 *
 * What comes back is an `Answer`: blocks, sources the application built, evidence, figures the
 * model used that nothing measured, and the cost. Never raw text straight from a model.
 */
final class Answerer implements Answers
{
    /**
     * Enough to look something up, check how fresh it is, and look up one more thing.
     *
     * The ceiling. Each runtime specialist declares its own `maxTurns` and this is the most any
     * of them may ask for, so a profile cannot widen the loop — only shorten it, which Data
     * quality and Audit both do.
     */
    private const MAX_TURNS = 6;

    /**
     * How long one answer may take, end to end.
     *
     * The third bound, and the one that was missing. Turns and tool calls were both capped;
     * the clock was not, so six turns at a sixty-second read timeout is three hundred and
     * sixty seconds of gateway time against nginx's `fastcgi_read_timeout 120s`. The reader
     * saw a 504 and this application never learned anything had gone wrong (AIA-01).
     */
    private function deadlineSeconds(): int
    {
        return max(10, (int) config('premier.ai.answer_deadline_seconds', 90));
    }

    private const SYSTEM = <<<'TEXT'
        You are the analyst inside Premier Dashboard, a private executive dashboard for one
        owner's companies. You answer questions about their business.

        How to work:
        - Use the tools to get figures. Never calculate a figure yourself and never estimate
          one. The application does the arithmetic; you read what it returns.
        - Call data_freshness before answering anything about today or the last few days, and
          say how old the figures are if they are stale. Where it lists several accounting
          systems, say for which companies: one of them can be weeks behind while the others are
          current.
        - If a tool says a figure is unavailable, say that it is unavailable and why. A period
          that was never synchronised is not a period with no sales.
        - A figure whose state is `estimated` was not measured. Say that it is an estimate, and
          why, in the same sentence as the figure: the reason is its `basis`. The same goes for a
          change worked out from it. Never give either as a fact.
        - If you do not have a figure, say so. Do not produce a number to be helpful.
        - Names may arrive as references like [[C1]] or [[P2]]. Use them exactly as given. Never
          invent one.

        How to answer:
        - Plain sentences and short lists. The application draws the tables and the figures; do
          not try to draw them yourself, and do not write HTML, scripts or chart code.
        - Answer in the language of the question.
        - Be brief. Two or three sentences and a list is a good answer.
        TEXT;

    public function __construct(
        private readonly Router $router,
        private readonly BudgetKeeper $budgets,
        private readonly AiChat $chat,
        private readonly ToolRegistry $tools,
        private readonly TaskClassifier $classifier,
        /**
         * One named model, for a benchmark run — V3 §40.
         *
         * Null everywhere else, which is the normal case: a conversation is routed by profile,
         * and a question should reach whichever approved model the owner put first. A benchmark
         * is the one caller that must ask a *particular* model, because the whole output is a
         * comparison between named models. It is handed to the router as a pin, so every gate
         * the router applies still applies — including the privacy policy, whose refusal is one
         * of the things a benchmark is measuring.
         */
        private readonly ?AiModel $pinnedModel = null,
        private readonly SimulationGuard $guard = new SimulationGuard,
        private readonly SecondFactorGuard $signIn = new SecondFactorGuard,
    ) {}

    /**
     * Whether it may be answered at all. Before a model is chosen and before anything is sent: a refusal left to a
     * prompt is a refusal the next model may not give.
     */
    private function stopped(string $question, User $user, ToolContext $context): ?Answer
    {
        $refused = $this->guard->inspectQuestion($question);

        if (! $refused['permitted']) {
            $this->guard->record($refused['refusals'], $user);

            return $this->unlawful($refused['refusals'], $context);
        }

        // Nor is anybody told how to get past the second step of signing in, by us or by a model.
        $stopped = $this->signIn->stops($question);

        if ($stopped !== null) {
            if ($stopped['why'] === SecondFactorGuard::REFUSED) {
                $this->signIn->record($user);
            }

            return Answer::refused($stopped['why'], $stopped['said'], $context->companyIds());
        }

        return null;
    }

    /** The same answerer, asking one named model. */
    public function pinnedTo(AiModel $model): self
    {
        return new self($this->router, $this->budgets, $this->chat, $this->tools, $this->classifier, $model, $this->guard, $this->signIn);
    }

    /**
     * @param  list<array{role: string, content: string, identities?: list<array{kind: string, id: int|string, name: ?string}>, names_unknown?: bool}>  $history
     * @param  list<AiAttachment>  $attachments  files this question carries
     */
    public function answer(
        User $user,
        CompanyContext $companies,
        string $question,
        array $history = [],
        string $locale = 'en',
        string $profileKey = 'chat',
        array $attachments = [],
        ?AskedAbout $about = null,
    ): Answer {
        // 1. Who is asking, and over what. Read from the session, never from the conversation
        //    and never from anything the model said.
        $context = new ToolContext($user, $companies, $locale);

        // Somebody of an office is asked. What stands in its records is told without a model, also where there is none.
        if ($about?->isOfAnOffice() === true) {
            $told = $this->stopped($question, $user, $context) ?? app(Colleagues::class)->answer($about, $user, $question, $locale);

            if ($told !== null) {
                return $told;
            }
        }

        if (! AiGateway::enabled() || ! AiGateway::probePassed()) {
            return Answer::refused(
                AiFailure::NOT_VERIFIED,
                AiFailure::describe(AiFailure::NOT_VERIFIED),
                $context->companyIds(),
            );
        }

        if ($companies->isEmpty() && ! ReadScope::for($user, $companies)->coversAnybody()) {
            return Answer::refused(
                ToolRefused::NO_COMPANIES,
                [
                    'en' => 'No company is in scope for you, so there is nothing to report on.',
                    'ar' => 'لا توجد شركة ضمن نطاقك، فلا شيء يمكن تقديم تقرير عنه.',
                ],
                [],
            );
        }

        $stopped = $this->stopped($question, $user, $context);

        if ($stopped !== null) {
            return $stopped;
        }

        // 2. What will it take to answer? Classified by the tools this reader could use, not
        //    by reading the question — a question that looks harmless can only be answered
        //    with customer names, and the ceiling has to be set before anything is sent.
        $registry = $this->tools;

        if ($attachments !== []) {
            // A file's contents reach the model only through a tool, in the same channel as
            // every other piece of untrusted data, rather than in a prompt beside the
            // application's own instructions. The tool is built here because it is bound to
            // *this* question's files: a model cannot name one that was not attached.
            $registry = (clone $registry)->add(new AttachmentTool($attachments));
        }

        $readerCeiling = $attachments === []
            ? $this->classify($context)
            // An uploaded file may hold a customer list, a bank statement or a contract, and
            // the minimiser cannot pseudonymise what it cannot identify. A question with a
            // file attached is confidential whatever the reader's permissions say.
            : Classification::CONFIDENTIAL;

        /*
         * 2b. Which specialist answers, decided from the question itself.
         *
         * In PHP, before anything leaves: §17 asks for classification by task, complexity,
         * language, context size and privacy, and doing it with a model would mean a second
         * request whose answer decides the tools and the privacy ceiling of the first. The
         * profile it returns is a narrowing of the one call this method was already making —
         * its prompt, its tool subset, its capability demands, its ceiling and its limits.
         */
        $class = $this->classifier->classify($question, $context, $about, $attachments, $history);
        $agent = $class->agent;

        // The specialist's tools, which can only be fewer. Permission filtering and
        // re-authorisation both still happen below, on every definition and every call.
        $registry = $registry->restrictedTo(
            $attachments === [] ? $agent->tools : [...$agent->tools, 'read_attachment'],
        );

        // Every lookup of this specialist reads the books, and there are none here. A model with nothing to
        // look up is not asked to put into words what nobody could read.
        if ($companies->isEmpty() && $registry->definitions($context) === []) {
            return Answer::refused(ToolRefused::NO_COMPANIES, ToolRefused::noCompanies()->said, []);
        }

        /*
         * What this request is classified as, and the floor under it.
         *
         * The stricter of the two ceilings, first. The reader's is computed from the tools
         * their permissions unlock and may not be exceeded; a specialist may pull it down
         * further, and Statistics, Forecasting, Product, Inventory, Data quality and Audit all
         * do — a distribution and a stock balance need nobody's name.
         *
         * And then the floor, which was missing. A specialist's `sensitivityCeiling` was a
         * declaration nothing checked against the tools the specialist kept. `restrictedTo()`
         * is `array_intersect_key` and nothing more, so Statistics declared `internal` while
         * holding `query_metrics`, which declares `confidential` and means it — and the route
         * was approved for internal on the strength of the declaration. With a file attached it
         * was worse than an inversion: `$readerCeiling` is forced to CONFIDENTIAL fourteen lines
         * above precisely because nothing can pseudonymise a PDF, `read_attachment` is appended
         * to the specialist's tools unconditionally, and then the specialist's own declaration
         * pulled the whole request back to `internal`. Every one of the seven internal-ceiling
         * specialists sent a bank statement — customer name, phone number, IBAN — to a hosted
         * provider, where the generalist refused with no request made at all. The `mayReduce:
         * false` guard below was protecting a reduction that had already happened.
         *
         * So the request is classified at least as high as the most sensitive thing any tool it
         * can still reach would hand back. `ToolRegistry::ceiling()` reads the retained tools'
         * own declarations and filters them by this reader's permissions, which is exactly the
         * reachable set: `definitions()` offers no more than that and `invoke()` re-authorises
         * every call. It therefore cannot raise the request above the reader's own ceiling,
         * which is computed over a superset of the same tools.
         *
         * A profile that genuinely wants aggregates without names needs a dimension-restricted
         * tool, not a lower declaration over the unrestricted one. Until it has one it is
         * routed honestly: under protected mode towards a hosted provider that means the
         * confidential request is re-asked one level down and answered with the names
         * tokenised, which is what protected mode is for.
         */
        $classification = Classification::higher(
            $agent->ceilingWith($readerCeiling),
            $registry->ceiling($context),
        );

        // 3. Which model, with the policy applied to every step of the profile.
        try {
            // A question carrying files may not be answered by a model approved for less. The
            // usual fallback — re-ask one level down and accept it if the data will be
            // minimised — cannot apply, because nothing here knows which strings inside a PDF
            // are names, so there is no minimisation to rely on. Where no approved model may
            // receive file contents, the operation is refused: *"if no approved model can
            // process the requested data under the configured privacy policy, refuse that AI
            // operation safely."*
            $choice = $this->choose(
                $this->routingKeyFor($agent, $profileKey),
                $classification,
                mayReduce: $attachments === [],
                needs: $agent->capabilities,
                tokensIn: self::tokensIn([$question, self::SYSTEM, ...array_column(array_slice($history, -8), 'content')], []),
            );
        } catch (AiGatewayException $e) {
            return Answer::refused($e->failure, $e->describe(), $context->companyIds(), Redactor::string($e->getMessage()));
        }

        $minimiser = $choice->mustMinimise() ? new Minimiser : null;

        /*
         * The minimiser starts empty and learns an entity when a tool returns one, which
         * protected exactly one turn. The names it tokenised on the way out were restored on
         * the way back — correctly: the reader is entitled to read them, and the stored
         * transcript is what they read. The next turn replayed that transcript as history, and
         * `opening()` ran it through a minimiser that had not learned anything yet, so the
         * names it had withheld from the provider went out in plain text as context.
         *
         * Taught here instead, before the first byte, from what the earlier turns actually
         * cited. Those citations are the application's own — *"source links must be created
         * and validated by the application"* — so this learns from records the application
         * resolved, never from the model's prose. The same entity keeps the same token across
         * the conversation, which is what `learn()` already guarantees by id.
         */
        if ($minimiser !== null) {
            // A turn whose names nobody wrote down cannot be sent without them, so it is not sent.
            $history = array_values(array_filter($history, static fn (array $earlier): bool => ! ($earlier['names_unknown'] ?? false)));

            foreach ($history as $earlier) {
                foreach ($earlier['identities'] ?? [] as $identity) {
                    $minimiser->learn(
                        (string) ($identity['kind'] ?? 'customer'),
                        $identity['id'] ?? 0,
                        isset($identity['name']) ? (string) $identity['name'] : null,
                    );
                }
            }

            /*
             * And from the subject of THIS turn, which is the one the reader is actually
             * looking at.
             *
             * Learning only from earlier turns protected every name but the one in front of
             * them. The subject manifest — *The reader is asking from the customer screen
             * for: "…"* — was run through a minimiser that had learned nothing on a first
             * turn, so `apply()` returned it untouched and the name went to the provider in
             * plain text under protected mode. An order or an invoice leaked one too: its
             * label IS the partner's name (`Subjects::order()` returns `partner_name`), and
             * neither kind is in `Minimiser::KINDS`, so it was never tokenised on any turn.
             *
             * Both are the same fix. The kind is mapped to the identity the label actually
             * carries, so an order's customer gets the same token as that customer does
             * elsewhere in the conversation rather than a second one.
             */
            if ($about?->id !== null && $about->kind !== AskedAbout::AGREEMENT) {
                $minimiser->learn(self::identityKind($about->kind), $about->id, $about->label);
            }

            // A contract's label is its number and nobody's name. Its parties are what the reader
            // will write, so they are learned from the record before the question goes out.
            foreach ($about?->names ?? [] as $named) {
                $minimiser->learn($named['kind'], $named['id'], $named['name']);
            }
        }

        $client = $this->client($choice->model);

        // 4. The tools this reader may use. A reader with no permissions gets an empty list and
        //    the model is told to say it cannot look anything up, rather than guessing.
        $definitions = $registry->definitions($context);

        // 5. Money held before anything leaves, for what is about to be sent and for the longest answer
        //    that is asked for.
        $messages = $this->opening($question, $history, $minimiser, $definitions === [], $attachments, $about, $context->isArabic(), $agent, ! $companies->isEmpty());
        $tokensOut = self::tokensOut($choice->model);
        $ceiling = $choice->profile->per_request_ceiling;

        try {
            // The specialist's own bucket, not the literal 'chat'. `AgentProfile::$budgetKind`
            // is documented as "the budget bucket its spend is counted against" and nothing
            // read it, so the declaration was decorative. Every profile declares 'chat' today,
            // which is exactly why this was invisible: the first profile to declare anything
            // else would have had its spend attributed to the wrong bucket in silence.
            $reservation = $this->budgets->reserve(
                $choice->model,
                $user,
                self::tokensIn($messages, $definitions),
                $tokensOut,
                $agent->budgetKind === '' ? 'chat' : $agent->budgetKind,
                ceiling: $ceiling,
            );
        } catch (AiGatewayException $e) {
            return Answer::refused($e->failure, $e->describe(), $context->companyIds(), Redactor::string($e->getMessage()));
        }

        $figures = new FigureCheck;
        $evidence = [];
        $sources = [];
        /** @var list<array{kind: string, id: int|string, name: ?string}> Everybody a lookup named to the model. */
        $met = [];
        $notes = [];
        /** @var array<string, mixed>|null The last tabular tool payload, for the answer's own table. */
        $measured = null;
        /** @var array<string, array{en: string, ar: string}> Caveats the tools produced, by text. */
        $caveats = [];
        /** @var array<string, array<string, mixed>> Reports that were really run, by their own key. */
        $reports = [];
        $offers = [];
        $legal = new LegalBasis;
        /** @var list<string> Tools whose result was too sensitive for the route it would have left by. */
        $withheld = [];
        /** @var list<string> Identities that were still readable in what was sent. */
        $surviving = [];
        $answer = null;
        /** @var AiGatewayException|null Why the next turn was not asked: it did not fit what may be spent. */
        $outOfMoney = null;

        $startedAt = microtime(true);
        $readTimeout = AiGateway::timeouts()['read'];

        /*
         * The specialist's clock, inside the configured one and above one gateway read.
         *
         * The configured deadline is the outer ceiling and a profile may only come in under it:
         * Data quality answers from one lookup and has no business holding the connection for
         * ninety seconds. The floor is there because the loop refuses to *start* a turn whose
         * read timeout would not fit in what is left, so a deadline below one read makes every
         * turn after the first impossible — the model asks for a lookup, the lookup is made,
         * and the answer that would have reported it is never requested. Declaring 45 against a
         * 60-second read did exactly that and the reader got a timeout refusal instead of the
         * freshness they asked for.
         */
        $deadline = min($this->deadlineSeconds(), max($agent->deadlineSeconds, $readTimeout + 10));
        $maxTurns = min(self::MAX_TURNS, $agent->maxTurns);
        $ranOutOfTime = false;
        $marks = app(AuthorityMark::class);
        $heldWhenAsked = $marks->of($user);

        try {
            // 6. The loop, bounded three ways: by turns here, by the registry's own call
            //    ceiling, and by the clock.
            for ($turn = 0; $turn < $maxTurns; $turn++) {
                // A turn is never started unless its read timeout fits in what is left, so the
                // answer comes back as this application's own sentence rather than as a gateway
                // error page. The first turn always runs: refusing it would mean answering
                // nothing at all.
                if ($turn > 0 && (microtime(true) - $startedAt) + $readTimeout > $deadline) {
                    $ranOutOfTime = true;

                    break;
                }

                if ($turn > 0) {
                    // Every turn sends all that came before it, so each costs more than the last. It is
                    // asked for like the first one was, and a limit holds for the question and not for
                    // its opening call.
                    try {
                        $this->budgets->hold($reservation, $choice->model, $user, self::tokensIn($messages, $definitions), $tokensOut, $ceiling);
                    } catch (AiGatewayException $e) {
                        $outOfMoney = $e;

                        break;
                    }
                }

                $reply = $client->complete($choice->model->gateway_name, $messages, [
                    'temperature' => 0,
                    // The most the hold was taken for, so that no answer costs more than was asked for.
                    'max_tokens' => $tokensOut,
                    ...($definitions === [] ? [] : ['tools' => $definitions]),
                ]);

                $this->budgets->answered($reservation, new Charged($reply->cost, $reply->promptTokens, $reply->completionTokens, $reply->callId));

                if (! $reply->wantsTools()) {
                    $answer = $reply;

                    break;
                }

                // The model's own turn, echoed back so the next request has the thread. Through
                // `outbound()` like everything else that leaves: under protected mode the model
                // was only ever given tokens, so there should be nothing here to withhold — but
                // "should be nothing" is not a privacy boundary, and a model that writes a name
                // into a tool argument would otherwise have it sent straight back out.
                $messages[] = [
                    'role' => 'assistant',
                    'content' => $reply->content === null ? null : $this->outbound($reply->content, $minimiser),
                    'tool_calls' => array_map(fn (array $call): array => [
                        'id' => $call['id'],
                        'type' => 'function',
                        'function' => [
                            'name' => $call['name'],
                            // Token substitution on JSON stays JSON: a token is letters and
                            // digits inside double brackets and never carries a quote.
                            'arguments' => $this->outbound(
                                json_encode($call['arguments'], JSON_THROW_ON_ERROR),
                                $minimiser,
                            ),
                        ],
                    ], $reply->toolCalls),
                ];

                // A model thinks for as long as a minute, and what this person may see can be taken from them
                // meanwhile. It is asked anew before each round of lookups, and nothing is read by what they held.
                $moved = $marks->stillStands($heldWhenAsked, $user) ? null : ToolRefused::rightsMoved();
                $moved === null || $caveats[$moved->said['en']] = $moved->said;

                foreach ($reply->toolCalls as $call) {
                    try {
                        $moved === null || throw $moved;

                        // 7–8. The registry re-authorises, runs, and teaches the minimiser the
                        //      names it saw. Nothing the model sent decides the company scope.
                        $outcome = $registry->invoke($call['name'], $call['arguments'], $context, $minimiser);
                    } catch (ToolRefused $refusal) {
                        // A refusal is the tool's result, not the end of the answer. The model
                        // is told what went wrong in words it can act on — "there is no such
                        // tool", "that metric does not exist" — and gets another turn to ask
                        // for something that does exist. A model told nothing invents instead.
                        $outcome = $refusal;

                        if ($refusal->reason === ToolRefused::SEVERAL_ENTITIES) {
                            // No other lookup settles this one. Which of them is meant, only the reader
                            // can say, so they are told whatever the model makes of it.
                            $caveats[$refusal->said['en']] = $refusal->said;
                        }
                    }

                    [$payload, $record] = $this->readTool(
                        $call,
                        $outcome,
                        $figures,
                        $sources,
                        $minimiser,
                        $choice->decision->ceiling,
                        $withheld,
                        $surviving,
                    );
                    $evidence[] = $record;

                    if ($outcome instanceof ToolResult && ($record['withheld'] ?? null) === null) {
                        $payloadOf = $outcome->payload();
                        $met = [...$met, ...$outcome->entities];
                        $legal->take((string) $call['name'], $outcome);

                        /*
                         * A report that was run belongs to the answer whatever is called next.
                         *
                         * There was one slot for the last tool payload and `measured()` built
                         * the report block out of it, so any later result that carried no
                         * `report` key erased the offer — the link to open it, the export
                         * formats, the methodology — and the table with it. The system prompt
                         * steers straight into that: *"Call data_freshness before answering
                         * anything about today or the last few days"*, and a report over a
                         * recent range invites exactly that call. The reader asked for a
                         * report, the Reports Centre really ran it, the prose said so, and
                         * there was nothing to open.
                         *
                         * Collected by key, as the caveats are, so two turns asking for the
                         * same report offer it once.
                         */
                        if (is_array($payloadOf['report'] ?? null)) {
                            $reports[(string) ($payloadOf['report']['key'] ?? count($reports))] = $payloadOf['report'];
                        }

                        // What the reader can have made, once for each thing it would be about.
                        foreach ([...(array) ($payloadOf['offers'] ?? []), ...$outcome->offers] as $offer) {
                            if (is_array($offer)) {
                                $offers[implode('|', [$offer['key'] ?? '', $offer['path'] ?? '', $offer['of'] ?? ''])] = $offer;
                            }
                        }

                        // Kept so the answer can show what was measured rather than only what
                        // the model said about it. The last one wins among the results that
                        // actually carry figures: a model that reads twice has refined its
                        // question, and the refined answer is the one it wrote its sentences
                        // from. A freshness check carries no columns and no longer overwrites
                        // the table it was called beside.
                        //
                        // Nothing is kept when the result was withheld from the model: a table
                        // the reader may not be shown is not a table to draw on the answer.
                        if (
                            is_array($payloadOf['columns'] ?? null)
                            || is_array($payloadOf['register'] ?? null)
                        ) {
                            $measured = $payloadOf;
                        }

                        if ($outcome->note !== null) {
                            // A caveat the tool produced belongs to the answer, not to the
                            // model's goodwill. It goes out with the payload too, but "these
                            // figures are three days old" has to reach the reader whether or
                            // not the prose repeats it. Keyed by its own text: two turns that
                            // read the same stale stream say it once.
                            //
                            // `note` is the fact alone. Whatever the tool wants the *model* to
                            // do about it rides in `direction`, which `payload()` appends and
                            // nothing here reads: the owner is not an audience for instructions
                            // written to a language model.
                            $caveats[$outcome->note['en']] = $outcome->note;
                        }
                    }

                    $messages[] = [
                        'role' => 'tool',
                        'tool_call_id' => $call['id'],
                        'content' => $payload,
                    ];
                }
            }
        } catch (AiGatewayException $e) {
            // The gateway failed, and not necessarily before it was paid: the turns that were answered were
            // charged for, and so may this one be. The keeper settles what was spent.
            $this->budgets->closeAfter($reservation, $e);

            return Answer::refused($e->failure, $e->describe(), $context->companyIds(), Redactor::string($e->getMessage()), $evidence);
        } catch (Throwable $e) {
            // Whatever else fails in the middle, a question does not go on holding its money.
            $this->budgets->closeAfter($reservation, $e);

            throw $e;
        }

        // 12. Settle first: the money was spent whether or not the answer is usable.
        $this->budgets->close($reservation);

        if ($answer === null && $outOfMoney !== null) {
            if ($measured === null && $reports === [] && $legal->tables() === []) {
                return Answer::refused($outOfMoney->failure, $outOfMoney->describe(), $context->companyIds(), Redactor::string($outOfMoney->getMessage()), $evidence);
            }

            // What was looked up stands without the model's words, and is shown under the reason there are none.
            $answer = new AiAnswer(content: $outOfMoney->describe()[$locale === 'ar' ? 'ar' : 'en'].' '.($locale === 'ar'
                ? 'وهذا ما قُرئ قبل التوقف.'
                : 'This is what was read before it stopped.'), finishReason: 'stop');
        }

        if ($answer === null) {
            // Two different things, said differently. One is a model that kept asking for more
            // data and never wrote a sentence; the other is this application stopping it
            // because the answer would not have come back before the reader's request was cut.
            return $ranOutOfTime
                ? Answer::refused(
                    AiFailure::TIMEOUT,
                    [
                        'en' => 'This question took longer than the assistant is allowed. '
                            .'Nothing was answered from a partial reading. Try asking it more narrowly.',
                        'ar' => 'استغرق هذا السؤال وقتاً أطول مما هو مسموح للمساعد. '
                            .'لم يُجَب عنه انطلاقاً من قراءة ناقصة. جرّب سؤالاً أضيق.',
                    ],
                    $context->companyIds(),
                    null,
                    $evidence,
                )
                : Answer::refused(
                    AiFailure::GATEWAY_ERROR,
                    [
                        'en' => 'The assistant kept asking for more data and did not reach an answer.',
                        'ar' => 'ظلّ المساعد يطلب مزيداً من البيانات ولم يصل إلى جواب.',
                    ],
                    $context->companyIds(),
                    null,
                    $evidence,
                );
        }

        // 9. Names back, and a token the model made up is a token nothing issued.
        $text = $answer->content;
        $invented = [];

        if ($minimiser !== null) {
            $invented = $minimiser->invented($text);
            $text = $minimiser->restore($text);
        }

        // 9b. A sentence that settles a question of law, against the rules that were read. Decided
        //     here and not asked of the model, and before the words are stored: a claim nothing
        //     stands behind is not replayed to the model as something it established.
        $isLegal = $agent->key === AgentRegistry::LEGAL || $legal->touched();
        $weighed = $legal->weigh($text, $isLegal, $locale === 'ar');
        $text = $weighed['text'];
        // And what it said it had done, or called a figure, that no assistant here can or may, and an
        // estimate it gave as though somebody had measured it.
        $doubts = [...$weighed['notes'], ...Overstated::in($text), ...self::areEstimates($figures->estimatesGivenAsMeasured($text)), ...self::otherCurrency($figures->inAnotherCurrency($text))];

        // 10. Words only, in a vocabulary a client renders by type — and then the figures the
        //     application itself measured, appended as blocks it built from the tool's own
        //     rows. The model's prose explains them; it does not supply them.
        $blocks = [
            ...Prose::blocks($text),
            ...array_map(static fn (array $doubt): array => Block::note($doubt[$locale === 'ar' ? 'ar' : 'en'], 'warning'), $doubts),
            // Every report that was actually run, before its figures: the reader sees what
            // they are looking at, and the offers to open or export it, above the table.
            ...array_map(static fn (array $report): array => Block::report($report), array_values($reports)),
            ...array_map(static fn (array $offer): array => Block::offer($offer), array_values($offers)),
            ...($legal->tables() === [] ? $this->measured($measured, $locale === 'ar') : $this->legalTables($legal, $measured, $locale === 'ar')),
        ];

        // 11. Every number in the prose, against every number the application measured —
        //     including, above all, when nothing was measured at all. A reply that asked for
        //     no tool is exactly the reply whose figures nothing stands behind, so skipping
        //     the check for an empty measurement set would skip it in the one case that
        //     matters: *"never fabricate a number to make the conversation appear helpful."*
        $unverified = $figures->unmatched($text);

        if ($isLegal) {
            // Whatever ran, and also when nothing did. A legal tool may bring the same sentence, alone or
            // after one of its own, and it is said once.
            $said = array_filter(array_keys($caveats), static fn (string $caveat): bool => str_contains($caveat, LegalDisclosure::STATEMENT_EN));

            if ($said === []) {
                $caveats[LegalDisclosure::STATEMENT_EN] = LegalDisclosure::statement();
            }
        }

        // The tools' own caveats first, before anything said about this particular reply.
        $notes = [...$notes, ...array_values($caveats)];

        if ($answer->truncated()) {
            $notes[] = [
                'en' => 'The answer was cut short by the model’s output limit.',
                'ar' => 'انقطع الجواب عند حد الإخراج الخاص بالنموذج.',
            ];
        }

        foreach (Attached::notes($attachments) as $note) {
            // Said on the answer itself, whatever the model wrote: a scan that was never read,
            // a file that tried to give instructions, a file longer than what was read. The
            // model is told these things too, and the reader is not left relying on it to
            // repeat them.
            $notes[] = $note;
        }

        if ($answer->filtered()) {
            $notes[] = [
                'en' => 'The provider’s own filter stopped part of this answer.',
                'ar' => 'أوقف مُرشِّح المزوّد جزءاً من هذا الجواب.',
            ];
        }

        if ($withheld !== []) {
            // Said on the answer, because an answer thinner than the question deserves is only
            // honest if the reader is told why it is thin.
            $notes[] = [
                'en' => 'Some figures were looked up and not sent to the model: they identified '
                    .'customers, suppliers or staff, and this conversation is not approved to carry that.',
                'ar' => 'بعض الأرقام قُرئت ولم تُرسَل إلى النموذج: كانت تُعرِّف عملاء أو موردين أو موظفين، '
                    .'وهذه المحادثة غير مخوَّلة لحمل ذلك.',
            ];
        }

        return new Answer(
            state: $blocks === [] ? AiMessage::FAILED : AiMessage::ANSWERED,
            blocks: $blocks,
            text: $text,
            sources: array_values($sources),
            evidence: $evidence,
            notes: $notes,
            unverifiedFigures: $unverified,
            inventedReferences: $invented,
            companyIds: $context->companyIds(),
            model: $choice->model,
            classification: $choice->decision->classification,
            // What the payload carried, not what was constructed. This was `$minimiser !== null`
            // — "an object existed" — and `BenchmarkScorer` scores PRIVACY_COMPLIANCE from it,
            // so a turn that sent a customer's name in plain text was stored as minimised and
            // scored as compliant. It is now false when an identity this answer handled was
            // still readable in what left.
            minimised: $minimiser !== null && $surviving === [],
            promptTokens: $reservation->promptTokens() ?: null,
            completionTokens: $reservation->completionTokens() ?: null,
            cost: $reservation->cost(),
            costKnown: $reservation->cost() !== null,
            callId: $reservation->callId(),
            toolCalls: count($evidence),
            task: $class,
            movements: self::movements($measured),
            legal: $isLegal ? $legal->toArray($weighed['withdrawn'], $weighed['unsettled']) : null,
            // Whether or not anything was withheld here: a model on the owner's own machine is told the
            // names, and the next turn may go to one that is not.
            identities: Identities::standingIn($question."\n".$text, $met),
        );
    }

    /**
     * @param  list<string>  $written  estimates the answer gives without a word that they are
     * @return list<array{en: string, ar: string}>
     */
    private static function areEstimates(array $written): array
    {
        return $written === [] ? [] : [[
            'en' => 'These figures in the answer are estimates and were not measured: '.implode(', ', $written).'.',
            'ar' => 'هذه الأرقام الواردة في الجواب تقديرات ولم تُقَس: '.implode('، ', $written).'.',
        ]];
    }

    /**
     * @param  list<array{written: string, measured: list<string>}>  $amounts
     * @return list<array{en: string, ar: string}>
     */
    private static function otherCurrency(array $amounts): array
    {
        return array_map(static fn (array $one): array => [
            'en' => 'The answer gives '.$one['written'].', and that amount was measured in '.implode(', ', $one['measured']).'.',
            'ar' => 'يذكر الجواب '.$one['written'].'، وقد قيس هذا المبلغ بعملة '.implode('، ', $one['measured']).'.',
        ], $amounts);
    }

    /**
     * The table of every legal tool that was asked, each under its own name.
     *
     * One question about the law is often three readings, of the rule, of the duty and of the paper
     * behind it, and the last one alone would be drawn as if it were the whole of the answer. What
     * another tool measured last is drawn after them.
     *
     * @param  array<string, mixed>|null  $last
     * @return list<array<string, mixed>>
     */
    private function legalTables(LegalBasis $legal, ?array $last, bool $arabic): array
    {
        $blocks = [];
        $drawn = false;

        foreach ($legal->tables() as $table) {
            // By its columns and rows: the payload kept for the answer also carries the note.
            $drawn = $drawn || ($last !== null && ($last['rows'] ?? null) === ($table['payload']['rows'] ?? null) && $last['columns'] === $table['payload']['columns']);
            $blocks = [...$blocks, ...$this->measured($table['payload'], $arabic, $table['title'][$arabic ? 'ar' : 'en'], 1)];
        }

        return $drawn ? $blocks : [...$blocks, ...$this->measured($last, $arabic)];
    }

    /**
     * Why this one is not answered, with the words that stopped it so they can be argued with.
     *
     * @param  list<array{class: string, field: string, phrase: string, en: string, ar: string}>  $refusals
     */
    private function unlawful(array $refusals, ToolContext $context): Answer
    {
        $phrases = array_column($refusals, 'phrase');

        return Answer::refused(
            SimulationGuard::REFUSED,
            [
                'en' => $refusals[0]['en'].' The words that stopped it: “'.implode('”, “', $phrases).'”.',
                'ar' => $refusals[0]['ar'].' العبارة التي أوقفته: «'.implode('»، «', $phrases).'».',
            ],
            $context->companyIds(),
        );
    }

    /**
     * Which way each compared figure moved, read out of the engine's own paired totals.
     *
     * Only `direction`, and only for a metric that really was compared. Nothing here reads the
     * prose: this is the measurement the prose is checked against, and it has to come from the
     * engine or it is not a check at all.
     *
     * @param  array<string, mixed>|null  $payload
     * @return list<array{metric: string, direction: string}>
     */
    private static function movements(?array $payload): array
    {
        $out = [];

        foreach ((array) ($payload['totals'] ?? []) as $metric => $figure) {
            if (! is_array($figure) || ! is_string($figure['direction'] ?? null)) {
                continue;
            }

            $out[] = ['metric' => (string) $metric, 'direction' => $figure['direction']];
        }

        return $out;
    }

    /**
     * What the most sensitive thing this reader could get back would be.
     *
     * Set from the reader's permissions rather than from the question, because the ceiling has
     * to be chosen before the first token leaves and the question does not say which tool the
     * model will reach for. A reader who can see customers could ask something that returns
     * customer names in one turn, so the conversation is classified as if it will.
     */
    private function classify(ToolContext $context): string
    {
        return $this->tools->couldReturnIdentities($context)
            ? Classification::CONFIDENTIAL
            : Classification::INTERNAL;
    }

    /**
     * Find a model for this request, and only reduce the request if reducing it is real.
     *
     * The first attempt is at the full classification — the data as the application reads it,
     * names and all. A local model, or a provider the owner has approved for customer detail
     * in approved mode, takes it as it is.
     *
     * When nothing may carry the names themselves, there is a second, narrower question: can
     * it be answered from *references* instead? Protected mode exists to make that the normal
     * case — a hosted provider receives at most internal data, with identities replaced before
     * anything is sent. So the request is re-asked one level down, and the answer only counts
     * if the policy's decision for that model actually minimises. A model that would be
     * *allowed* internal data but not minimised for would receive the real names under an
     * internal label, which is the quiet relaxation the brief forbids: *"Do not silently relax
     * privacy restrictions."* That one is rethrown as the original refusal.
     *
     * @throws AiGatewayException
     */
    /**
     * The routing profile this specialist's work belongs in.
     *
     * The client sends a profile key and until V2.1 that was the end of it — the controller
     * validated it as `['sometimes', 'string']`, so a browser could name any key at all and the
     * server would look it up. It is still honoured where it fits: if the requested profile is
     * enabled and its purpose is the one this specialist routes through, that is the profile,
     * because the owner may have more than one `chat` profile configured and the client knows
     * which the reader picked.
     *
     * Where it does not fit, the purpose decides and the client's choice is discarded. Where no
     * enabled profile serves that purpose, the requested key is passed through unchanged so the
     * router produces its own stated refusal naming the profile — a refusal the Control Center
     * can act on, rather than one invented here.
     */
    private function routingKeyFor(AgentProfile $agent, string $requested): string
    {
        $wanted = AiRoutingProfile::query()
            ->where('key', $requested)
            ->where('is_enabled', true)
            ->first();

        if ($wanted instanceof AiRoutingProfile && (string) $wanted->purpose === $agent->routingPurpose) {
            return $requested;
        }

        $byPurpose = AiRoutingProfile::query()
            ->where('purpose', $agent->routingPurpose)
            ->where('is_enabled', true)
            ->orderBy('id')
            ->value('key');

        return is_string($byPurpose) ? $byPurpose : $requested;
    }

    private function choose(string $profileKey, string $classification, bool $mayReduce = true, array $needs = [], int $tokensIn = 0): Choice
    {
        try {
            return $this->router->choose($profileKey, $classification, $needs, $this->pinnedModel, $tokensIn, self::tokensOut());
        } catch (AiGatewayException $refusal) {
            if (! $mayReduce || $classification !== Classification::CONFIDENTIAL) {
                throw $refusal;
            }

            $reduced = $this->router->choose($profileKey, Classification::INTERNAL, $needs, $this->pinnedModel, $tokensIn, self::tokensOut());

            if (! $reduced->mustMinimise()) {
                throw $refusal;
            }

            return $reduced;
        }
    }

    private function client(AiModel $model): ChatClient
    {
        return ($model->provider?->isMock() ?? false)
            ? new MockChat(MockChat::businessFixtures())
            : $this->chat;
    }

    /**
     * The figures as blocks, built here from the tool's own rows.
     *
     * This is the half of the evidence rule that is easy to skip. The model reads the rows and
     * writes sentences about them; if the answer carried only those sentences, every number a
     * reader sees would be a number a model retyped. *"Do not rely on LLM arithmetic for
     * authoritative financial results."* So the rows travel to the screen as the engine
     * measured them, with the column names the metric registry gives, and the prose sits above
     * them as commentary.
     *
     * A figure the engine could not measure is written as its state — "no data", "no rate" —
     * and never as a zero. *"Never mark unavailable data as zero."*
     *
     * @param  array<string, mixed>|null  $payload
     * @param  int  $least  fewer rows than this are not drawn as a table
     * @return list<array<string, mixed>>
     */
    private function measured(?array $payload, bool $arabic, ?string $title = null, int $least = 2): array
    {
        if ($payload === null) {
            return [];
        }

        $blocks = [];

        // The report block itself is built in `answer()` now, from every result that carried
        // one rather than only from the last result of any kind. What is left here is the
        // figures under it.

        // A register of individual documents: its shape came back and its rows did not, on
        // purpose. The report block is the whole offer; there is no table to draw.
        if (is_array($payload['register'] ?? null)) {
            return $blocks;
        }

        $columns = is_array($payload['columns'] ?? null) ? $payload['columns'] : [];

        if ($columns === []) {
            return $blocks;
        }

        $currency = is_string($payload['currency'] ?? null) ? $payload['currency'] : null;

        // The period total first, when the query asked for one: the headline before the detail.
        $totals = is_array($payload['totals'] ?? null) ? $payload['totals'] : [];

        if ($totals !== []) {
            $items = [];

            foreach ($columns as $column) {
                if (($column['kind'] ?? null) !== 'metric' || ! isset($totals[$column['key']])) {
                    continue;
                }

                $items[] = [
                    'label' => $arabic ? (string) $column['label_ar'] : (string) $column['label'],
                    'value' => $this->cell($totals[$column['key']], $currency, $arabic),
                ];
            }

            if ($items !== []) {
                $blocks[] = Block::figures($items);
            }
        }

        $rows = is_array($payload['rows'] ?? null) ? $payload['rows'] : [];

        // One row is the total said twice. The figures block above already said it.
        if (count($rows) < $least) {
            return $blocks;
        }

        $drawn = [];

        foreach ($rows as $row) {
            $cells = [];

            foreach ($columns as $column) {
                $key = (string) $column['key'];

                $cells[$key] = match ($column['kind'] ?? '') {
                    'period' => (string) ($row['period'] ?? ''),
                    'dimension' => (string) ($row['group'][$key] ?? ''),
                    'metric' => $this->cell($row['metrics'][$key] ?? null, $currency, $arabic),
                    default => '',
                };
            }

            $drawn[] = $cells;
        }

        $blocks[] = Block::table(
            array_map(static fn (array $column): array => [
                'key' => (string) $column['key'],
                'label' => $arabic ? (string) $column['label_ar'] : (string) $column['label'],
                // Carried so a client can align and isolate a measured column without keeping
                // its own list of which column names are numbers.
                'kind' => (string) ($column['kind'] ?? 'metric'),
            ], $columns),
            $drawn,
            // The tool caps a model's request at 100 rows. The engine counted the groups
            // before the cap applied, so the table can say five of how many.
            is_int($payload['total_groups'] ?? null) ? $payload['total_groups'] : null,
            $title,
        );

        return $blocks;
    }

    /**
     * One measured value as the text of a cell.
     *
     * The engine hands back `{value, state}`. An unavailable metric has no value, and writing
     * an empty cell for it reads as a zero, so the state is written out instead.
     */
    private function cell(mixed $metric, ?string $currency, bool $arabic): string
    {
        if (! is_array($metric)) {
            return $metric === null ? '' : (string) $metric;
        }

        if (isset($metric['current']) && is_array($metric['current'])) {
            // A *paired* figure. The comparison engine returns `{current, comparison, absolute,
            // percent, direction}`, which has no `value` of its own — so reading it as an
            // ordinary metric wrote "not available" over a figure the engine had measured. That
            // is the one thing a reader may never be shown, and it is the mirror of the fault
            // this cycle started from: a measured number reported as missing.
            $text = $this->cell($metric['current'], $currency, $arabic);
            $change = is_array($metric['percent'] ?? null) ? $metric['percent'] : [];

            if (($change['value'] ?? null) === null || ($change['state'] ?? null) === Metric::UNAVAILABLE) {
                return $text;
            }

            // The change is written without a mark of its own inside the brackets, and the mark comes last
            // where only the change is an estimate: the period it is measured against was one.
            $alone = ($change['state'] ?? null) === Metric::ESTIMATED && ($metric['current']['state'] ?? null) !== Metric::ESTIMATED;

            return $text.' ('.Figures::group((string) $change['value'])
                .($arabic ? '٪ عن الفترة المقارنة' : '% vs. compared period')
                .($alone ? ($arabic ? '، تقديرياً' : ', estimated') : '').')';
        }

        $state = $metric['state'] ?? null;
        $value = $metric['value'] ?? null;

        if ($state === Metric::RANGE && isset($metric['low'], $metric['high'])) {
            // A band has no value of its own, and it was measured.
            return Figures::group((string) $metric['low']).' – '.Figures::group((string) $metric['high'])
                .(($metric['currency'] ?? null) === null ? '' : ' '.$metric['currency'])
                .($arabic ? ' (تقديري)' : ' (estimated)');
        }

        if ($value === null || $state === Metric::UNAVAILABLE) {
            return $arabic ? 'غير متاح' : 'not available';
        }

        $text = Figures::group((string) $value);

        if (($metric['unit'] ?? null) === 'currency' || ($metric['currency'] ?? null) !== null) {
            $text .= ' '.(string) ($metric['currency'] ?? $currency);
        } elseif ($currency !== null && ($metric['is_money'] ?? false) === true) {
            $text .= ' '.$currency;
        }

        if ($state === Metric::ESTIMATED) {
            $text .= $arabic ? ' (تقديري)' : ' (estimated)';
        }

        return $text;
    }

    /**
     * One tool's result, on its way to the model — and the gate it has to pass to get there.
     *
     * `ToolResult::classification` is documented as *"the request that carries this result on
     * to a model has to be gated on it"*, and until Phase D it was read in exactly one place,
     * four lines below, where it was copied into the evidence row and compared with nothing.
     * The route's own ceiling is decided before the first byte leaves, from what the tools
     * *could* return; this is the only point at which the application knows what one of them
     * actually did return, and it was the point at which nothing looked.
     *
     * What leaves is not always what was read. A result the minimiser has replaced the names
     * in is carrying references rather than identities, which is one step down the scale —
     * *"pseudonymising a customer's name takes a request from confidential to internal"* — and
     * that reduction is what protected mode exists to make. So the comparison is against the
     * *effective* classification: the tool's own, reduced one level when a minimiser was in
     * play and no name it knows survived the substitution.
     *
     * Where even that exceeds the ceiling the route was approved for, the figures are withheld
     * and the model is told so in words it can act on, rather than being handed them under a
     * label that was decided before anybody knew what they were.
     *
     * @param  array{id: string, name: string, arguments: array<string, mixed>}  $call
     * @param  list<array<string, mixed>>  $sources
     * @param  Classification::*  $ceiling  What the chosen route is approved to carry.
     * @param  list<string>  $withheld  Tools whose result did not pass the gate.
     * @param  list<string>  $surviving  Identities still readable in what was sent.
     * @return array{0: string, 1: array<string, mixed>}
     */
    private function readTool(
        array $call,
        ToolResult|ToolRefused $outcome,
        FigureCheck $figures,
        array &$sources,
        ?Minimiser $minimiser,
        string $ceiling,
        array &$withheld,
        array &$surviving,
    ): array {
        if ($outcome instanceof ToolRefused) {
            return [
                json_encode(['refused' => $outcome->reason, 'why' => $outcome->said['en']], JSON_THROW_ON_ERROR),
                [
                    'tool' => $call['name'],
                    'arguments' => $call['arguments'],
                    'refused' => $outcome->reason,
                    // What the model was told, kept with the call: a reader looking at why an
                    // answer is thin should see the same sentence the model saw.
                    'said' => $outcome->said['en'],
                ],
            ];
        }

        $payload = $outcome->payload();
        $encoded = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $outbound = $minimiser === null ? $encoded : $minimiser->apply($encoded);

        // What is still readable in what would be sent. Recorded whether or not the gate below
        // refuses, because it is what makes `Answer::minimised` a claim about the payload.
        $left = $minimiser === null ? [] : $minimiser->surviving($outbound);
        $surviving = array_values(array_unique([...$surviving, ...$left]));

        // The tool's own classification, reduced by what the minimiser actually did to it.
        $effective = $minimiser !== null && $left === [] && $outcome->classification === Classification::CONFIDENTIAL
            ? Classification::INTERNAL
            : $outcome->classification;

        if (Classification::exceeds($effective, $ceiling)) {
            /*
             * The gate. The route was approved for less than this result turned out to hold, so
             * the result does not go: *"If no approved model can process the requested data
             * under the configured privacy policy, refuse that AI operation safely. Do not
             * silently relax privacy restrictions."*
             *
             * Said to the model as a refusal it can act on — it may narrow the question and ask
             * again — and recorded on the evidence row, so a reader looking at a thin answer
             * sees why. Nothing of the result itself is in either.
             */
            $withheld[] = $call['name'];

            return [
                json_encode([
                    'refused' => 'above_ceiling',
                    'why' => 'That lookup returned '.Classification::describe($outcome->classification)['en']
                        .' This conversation is only approved to carry '
                        .Classification::describe($ceiling)['en']
                        .' Ask for something that does not identify anybody — a total, or a breakdown by period.',
                ], JSON_THROW_ON_ERROR),
                [
                    'tool' => $call['name'],
                    'arguments' => $call['arguments'],
                    'classification' => $outcome->classification,
                    'withheld' => $ceiling,
                    'rows' => is_array($payload['rows'] ?? null) ? count($payload['rows']) : null,
                ],
            ];
        }

        // Every figure the application measured, remembered before the model sees it — and only
        // those. `payload()` also carries what describes the result rather than measures it: the
        // period, its day count, a group count, the caveat's own numbers. Feeding those in made
        // them verified figures, so a model answering about the last 30 days could write "30%"
        // and the check would pass it. ToolResult::MEASURED names what counts.
        $figures->measuredMany($outcome->measured(), is_string($outcome->data['currency'] ?? null) ? $outcome->data['currency'] : null);

        foreach ($outcome->sources as $source) {
            // Normalised to one shape here, so a stored citation always has the record it
            // points at. A tool reports `id` because that is what it grouped by; a source
            // carries `record_id` because that is what a client resolves. De-duplicated by
            // kind and record, because two turns asking the same thing cite it once.
            $kind = (string) ($source['kind'] ?? 'record');
            $record = $source['record_id'] ?? $source['id'] ?? null;

            $sources[$kind.':'.($record ?? ($source['label'] ?? ''))] = [
                'kind' => $kind,
                'record_id' => $record === null ? null : (string) $record,
                'label' => (string) ($source['label'] ?? $record ?? ''),
                'href' => isset($source['href']) ? (string) $source['href'] : null,
                'company_id' => isset($source['company_id']) ? (int) $source['company_id'] : null,
                'legal_entity_id' => isset($source['legal_entity_id']) ? (int) $source['legal_entity_id'] : null,
            ];
        }

        return [
            $outbound,
            [
                'tool' => $call['name'],
                'arguments' => $call['arguments'],
                'classification' => $outcome->classification,
                'rows' => is_array($payload['rows'] ?? null) ? count($payload['rows']) : null,
                // Which of its figures the reader was told are estimates or missing, for whoever
                // opens the answer after those figures have changed.
                ...($outcome->doubted === null ? [] : ['doubted' => $outcome->doubted]),
            ],
        ];
    }

    /**
     * Free text on its way out of the building.
     *
     * Two things happen, in this order, and only when a minimiser exists — which is only under
     * protected mode towards a provider that is not local. Contact details are struck out
     * first, because a phone number is personal data about an individual and a token standing
     * for one would still mark where it was. Then names become references.
     *
     * Scrubbing before tokenising, not after: a `[[C1]]` contains digits, and a scrub running
     * second could take a run of them for a number.
     */
    /**
     * Which kind of identity a subject's label actually names.
     *
     * An order and an invoice are captioned with their partner's name, so the thing to
     * withhold is a customer, and withholding it under the same token the customer carries
     * elsewhere is what keeps one conversation coherent. A dashboard, metric or report has no
     * identity in it — `Minimiser::learn` tokenises those under its fallback letter, which is
     * harmless, and `$about->id` is what decides whether anything is learned at all.
     */
    private static function identityKind(string $kind): string
    {
        return match ($kind) {
            AskedAbout::ORDER, AskedAbout::INVOICE => 'customer',
            default => $kind,
        };
    }

    private function outbound(string $text, ?Minimiser $minimiser): string
    {
        if ($minimiser === null) {
            return $text;
        }

        return $minimiser->apply(Minimiser::scrubContacts($text));
    }

    /**
     * @param  list<array{role: string, content: string, identities?: list<array{kind: string, id: int|string, name: ?string}>, names_unknown?: bool}>  $history
     * @return list<array<string, mixed>>
     */
    private function opening(
        string $question,
        array $history,
        ?Minimiser $minimiser,
        bool $toolless,
        array $attachments = [],
        ?AskedAbout $about = null,
        bool $arabic = false,
        ?AgentProfile $agent = null,
        bool $hasBooks = true,
    ): array {
        $system = self::SYSTEM;

        /*
         * The specialist's own instructions, appended rather than substituted.
         *
         * Everything in `SYSTEM` is a rule about honesty — read figures from the tools, say
         * when one is unavailable, never invent a name — and a persona must not be able to
         * replace any of it. What a profile adds is how to *present* its subject: name the
         * currency and the tax basis, say which date a figure is measured on, report the
         * engine's forecast rather than guessing a direction. Its own name goes in too, because
         * an answer that opens "as the tax specialist" when the reader asked about stock is a
         * visible misclassification rather than a silent one.
         */
        if ($agent !== null) {
            $system .= "\n\nYou are answering as the ".$agent->label.' specialist: '
                .$agent->purpose."\n".trim($agent->instructions);
        }

        if ($attachments !== []) {
            $system .= Attached::guidance();
        }

        if ($toolless) {
            $system .= "\n\nYou have no tools in this conversation. Say that you cannot look "
                .'anything up for this reader, and do not answer from memory.';
        }

        if (! $hasBooks) {
            // A legal entity that is not on Odoo, or whose companies this reader may not open.
            $system .= "\n\nNo company from Odoo is in scope, so there are no sales, invoices, stock or accounts to "
                .'look up. If the question needs them, say that they cannot be read here.';
        }

        if ($minimiser !== null) {
            $system .= "\n\nNames in this conversation are replaced with references. Use them as "
                .'given and never invent one.';
        }

        $messages = [['role' => 'system', 'content' => $system]];

        // The last few turns, not the whole conversation: an unbounded history is an unbounded
        // prompt, and the oldest turns are the least useful.
        foreach (array_slice($history, -8) as $earlier) {
            $messages[] = [
                'role' => $earlier['role'] === 'assistant' ? 'assistant' : 'user',
                'content' => $this->outbound($earlier['content'], $minimiser),
            ];
        }

        $question = $this->outbound($question, $minimiser);

        if ($attachments !== []) {
            // The manifest goes with the question rather than into the system message: it is
            // a fact about this turn, and the system message is where the application's own
            // standing rules live. Its text is written here, from file names already stripped
            // of control characters — no part of a file's contents appears in it.
            // Through `outbound()` too: a file is named by whoever uploaded it, and "Al-Noor
            // statement.pdf" carries a customer's name as surely as the question would.
            $question = $this->outbound(Attached::manifest($attachments), $minimiser)."\n\n".$question;
        }

        if ($about !== null) {
            /*
             * Where the question came from, in front of the question itself and in the same
             * channel the attachment manifest uses: a fact about this turn, written by the
             * application out of values it resolved and re-authorised, never out of the
             * client's own caption.
             *
             * It goes out through `outbound()` like the question and every earlier turn, so
             * it is contact-scrubbed as well as tokenised. A customer's name is a customer's
             * name whether it arrived in a question or in a screen's title, and a model that
             * may not receive identities does not receive this one either. The subject is
             * taught to the minimiser in `answer()` before any of this runs, because a
             * minimiser that has not learned a name returns the text unchanged.
             */
            $manifest = $this->outbound($about->manifest($arabic), $minimiser);
            $question = $manifest."\n\n".$question;
        }

        $messages[] = ['role' => 'user', 'content' => $question];

        return $messages;
    }

    /**
     * About how many tokens a request takes, a little on the high side.
     *
     * A hold and not a bill: the gateway's own count replaces it. A model's tokens hold some three
     * letters of English and fewer than two of Arabic.
     *
     * @param  list<mixed>  $messages
     * @param  list<array<string, mixed>>  $definitions
     */
    private static function tokensIn(array $messages, array $definitions): int
    {
        $sent = (string) json_encode([$messages, $definitions], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        $letters = mb_strlen($sent);
        // Every letter outside ASCII is written in more than one byte, and an Arabic one in two.
        $others = min($letters, strlen($sent) - $letters);

        return intdiv($letters - $others, 3) + intdiv($others * 2, 3) + 1;
    }

    /** The longest answer a model is asked for. */
    private static function tokensOut(?AiModel $model = null): int
    {
        $most = max(200, (int) config('premier.ai.answer_max_tokens', 3000));

        return $model?->max_output_tokens === null ? $most : min($most, (int) $model->max_output_tokens);
    }
}
