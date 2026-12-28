<?php

declare(strict_types=1);

namespace App\Domain\Ai\Tools;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Ai\Privacy\Classification;
use App\Domain\Ai\Privacy\Minimiser;
use App\Domain\Ai\Tools\Enterprise\EnterpriseGround;
use App\Domain\Ai\Tools\Enterprise\EnterpriseTool;
use App\Domain\Ai\Tools\Strategy\StrategyTool;
use App\Domain\Support\ReadOnce;
use App\Domain\Support\Redactor;
use App\Models\User;
use Illuminate\Support\Facades\Log;

/**
 * Every tool a model may reach, and the only way to reach one.
 *
 * Nothing calls a tool directly. An invocation goes through `invoke()`, which does six things
 * in a fixed order, and each of them is a line the brief draws:
 *
 * 1. **Is there such a tool?** An unrecognised name is refused by name, not guessed at. A
 *    model that asks for `run_sql` gets told there is no such tool.
 * 2. **Is the allowance spent?** Tool calls are bounded per answer. An agent that can call
 *    tools without limit is an agent that can loop, and *"prevent recursive or infinite agent
 *    loops"* is not a thing to hope for.
 * 3. **May this user do it?** Re-read from the context's own user, on every invocation. A
 *    permission revoked mid-conversation stops the next call, not the next sign-in.
 * 4. **Are the arguments valid?** Checked against the tool's own schema, and anything the
 *    schema does not declare is **dropped** rather than passed through. A model-supplied
 *    `company_id` never reaches a tool, because no tool declares one: company scope comes from
 *    the context the server built.
 * 5. **Does a policy hold or refuse it?** Asked of the guard, last, and only about something
 *    this reader could otherwise have read.
 * 6. **Run it, then minimise what came back.** Identities are tokenised by id, from the
 *    entities the tool reported, before anything goes near a model.
 */
final class ToolRegistry
{
    /** How many lookups one answer may make before it has to answer with what it has. */
    public const CALL_CEILING = 12;

    /** @var array<string, AiTool> */
    private array $tools = [];

    private int $calls = 0;

    /** @param iterable<AiTool> $tools */
    public function __construct(iterable $tools = [], private readonly ?ToolGuard $guard = null)
    {
        foreach ($tools as $tool) {
            $this->add($tool);
        }
    }

    public function add(AiTool $tool): self
    {
        $this->tools[$tool->key()] = $tool;

        return $this;
    }

    public function has(string $key): bool
    {
        return isset($this->tools[$key]);
    }

    /** @return list<string> */
    public function keys(): array
    {
        return array_keys($this->tools);
    }

    /**
     * Every registered tool's schema, whoever is asking.
     *
     * Not `definitions()`, which is what one reader may see and therefore changes with the reader.
     * This is the surface itself, and it exists so a benchmark run can record a digest of the
     * schemas it was taken against: §40 asks for *"versioned ... tool schemas"*, because a model
     * that scored well on one argument shape has not been shown to score well on another.
     *
     * @return array<string, array<string, mixed>>
     */
    public function schemas(): array
    {
        $out = [];

        foreach ($this->tools as $tool) {
            $out[$tool->key()] = [
                'purpose' => $tool->purpose(),
                'permission' => $tool->permission(),
                'ceiling' => $tool->ceiling(),
                'schema' => $tool->schema(),
            ];
        }

        ksort($out);

        return $out;
    }

    /**
     * The permission one tool requires, or null when it requires none or does not exist.
     *
     * Read when an answer is stored, so the turn records what it rested on: §42 asks that
     * historical content be re-authorised against *current* permissions, and that check needs
     * the requirement written down at the time rather than looked up later against a registry
     * that may have been renamed since.
     */
    public function permissionOf(string $key): ?string
    {
        return isset($this->tools[$key]) ? $this->tools[$key]->permission() : null;
    }

    /**
     * What an answer of this tool rested on for this reader: the tool's own permission, and each other
     * that opened something of it.
     *
     * @param  array<string, mixed>  $arguments
     * @return list<string>
     */
    public function restedOn(string $key, array $arguments, User $reader): array
    {
        $tool = $this->tools[$key] ?? null;
        // Half of what an amount of tax takes opened none of it, and an answer that kept it would be closed to
        // the very person it was given to.
        $more = $tool instanceof OpensMore ? CompanyAuthority::whatOpened($reader, $tool->opens($arguments), app(CompanyContext::class)->ids()) : [];

        // What a center told rests on rights over the company it is about, whether or not Odoo has books of it.
        if ($tool instanceof StrategyTool || $tool instanceof EnterpriseTool) {
            $more = array_filter($tool->opens($arguments), static fn (string $one): bool => $reader->mayReadFiguresOf($one));
        }

        return array_values(array_unique(array_filter([$tool?->permission(), ...$more])));
    }

    /**
     * The tools this user may actually use, in the shape the gateway wants.
     *
     * Filtered by permission before the model ever sees them: a reader who cannot export does
     * not get told an export tool exists, which is both less confusing and less of a map.
     *
     * @return list<array<string, mixed>>
     */
    public function definitions(ToolContext $context): array
    {
        // Nine of them stand on the same companies of the same center, and each would otherwise ask the
        // database whose they are again. Nothing here writes, so one answer holds for the whole pass.
        return ReadOnce::during(function () use ($context): array {
            $out = [];

            foreach ($this->tools as $tool) {
                if (! $this->isOpenIn($context, $tool)) {
                    continue;
                }

                $out[] = [
                    'type' => 'function',
                    'function' => [
                        'name' => $tool->key(),
                        'description' => $tool->purpose(),
                        'parameters' => $tool->schema(),
                    ],
                ];
            }

            return $out;
        });
    }

    /**
     * The most sensitive thing any tool this reader may use could hand back.
     *
     * Read from the tools' own declarations rather than from the question. The question does
     * not say which tool the model will reach for, and by the time it reaches for one the
     * model has already been chosen — so the ceiling has to be set from what is *reachable*,
     * which is the set of tools this reader's permissions unlock.
     *
     * A reader with no tools at all gets `none`: there is nothing to look up, so there is
     * nothing of the business in the request beyond the words the reader typed.
     *
     * @return Classification::*
     */
    public function ceiling(ToolContext $context): string
    {
        return ReadOnce::during(function () use ($context): string {
            $levels = [];

            foreach ($this->tools as $tool) {
                if ($this->isOpenIn($context, $tool)) {
                    $levels[] = $tool->ceiling();
                }
            }

            return $levels === [] ? Classification::NONE : Classification::highest($levels);
        });
    }

    /** Whether this reader holds what it asks for, and it has anything to read in this scope. */
    private function isOpenIn(ToolContext $context, AiTool $tool): bool
    {
        $permission = $tool->permission();

        return ($permission === null || $context->user->hasPermission($permission))
            && ! self::hasNothingToRead($context, $tool);
    }

    /**
     * Whether there is nothing at all for it to read here, whatever the question.
     *
     * Two kinds of nothing. A tool of the books has nothing without a company from Odoo in scope.
     *
     * Every tool of the connectivity center reads a company **of that center** and has nothing whatever to
     * say without one: its answer is a page of the center, its coverage and the sources behind it. Its
     * permission is one of a legal person's records, so by that name alone it would look like something a
     * reader with no books at all could still use, and it is not — a legal person the center is off for
     * has no page there whether or not Odoo has its books. So the center is asked whose it is open to, by
     * {@see EnterpriseGround::anyOpenTo()}, which is the one place that knows. Which of those the question
     * reaches is asked again when the tool runs, and that is where several in view, one turned off and
     * books only half held are told apart.
     */
    private static function hasNothingToRead(ToolContext $context, AiTool $tool): bool
    {
        if ($tool instanceof EnterpriseTool) {
            return ! app(EnterpriseGround::class)->anyOpenTo($context->user);
        }

        return $context->companies->isEmpty() && self::readsTheBooks($tool);
    }

    /**
     * Whether what it reads belongs to a company from Odoo.
     *
     * The records of a legal entity do not: it can have no company at all. Nor does a file the reader put
     * on the question themselves, which is the one thing that asks for no permission.
     */
    private static function readsTheBooks(AiTool $tool): bool
    {
        return $tool->permission() !== null && ! self::readsLegalRecords($tool);
    }

    private static function readsLegalRecords(AiTool $tool): bool
    {
        return self::isOfACompanysRecords((string) $tool->permission());
    }

    /** Records are read by the legal person they are about, and not by the books of a company in Odoo. */
    public static function isOfACompanysRecords(string $permission): bool
    {
        return str_starts_with($permission, 'legal.') || str_starts_with($permission, 'strategy.') || str_starts_with($permission, 'enterprise.');
    }

    /**
     * Could an answer for this reader end up containing somebody's name?
     *
     * This is the question the privacy policy actually turns on, and it is deliberately
     * answered pessimistically: a reader who *can* group by customer is treated as one who
     * *will*, because the alternative is discovering otherwise after the name has left.
     */
    public function couldReturnIdentities(ToolContext $context): bool
    {
        return Classification::exceeds($this->ceiling($context), Classification::INTERNAL);
    }

    /**
     * The same registry holding only these tools.
     *
     * A runtime specialist declares the tools it may reach and this is how that declaration is
     * applied: a copy, so the shared registry is untouched, and intersection rather than
     * assignment, so a profile naming a tool that does not exist gains nothing. It only ever
     * narrows — `definitions()` still filters by permission afterwards and `invoke()` still
     * re-authorises every call, so a profile cannot hand a reader a tool their permissions do
     * not already unlock. The call counter carries over, because the allowance is per answer
     * and an answer that narrows its tools mid-flight has not earned a fresh twelve.
     *
     * @param  list<string>  $keys
     */
    public function restrictedTo(array $keys): self
    {
        $copy = clone $this;
        $copy->tools = array_intersect_key($this->tools, array_flip($keys));

        return $copy;
    }

    public function callsMade(): int
    {
        return $this->calls;
    }

    public function allowanceLeft(): int
    {
        return max(0, self::CALL_CEILING - $this->calls);
    }

    /**
     * Run one tool call.
     *
     * @param  array<string, mixed>  $arguments  As the model wrote them. Untrusted.
     *
     * @throws ToolRefused
     */
    public function invoke(string $name, array $arguments, ToolContext $context, ?Minimiser $minimiser = null): ToolResult
    {
        /*
         * The allowance first, and the increment with it — before the tool is even looked up.
         *
         * The unknown-tool refusal used to be thrown above this, so a call that named nothing
         * cost nothing: a model asking for `run_sql` thirty-six times made thirty-six requests
         * through the gateway and still had its whole twelve lookups in hand. The ceiling
         * exists because *"an agent that can call tools without limit is an agent that can
         * loop"*, and a loop made of names that do not exist is a loop.
         */
        if ($this->allowanceLeft() === 0) {
            throw ToolRefused::budgetSpent();
        }

        $this->calls++;

        $tool = $this->tools[$name] ?? null;

        if ($tool === null) {
            throw ToolRefused::unknownTool($name);
        }

        $permission = $tool->permission();

        // Re-read now, from the server's own user, not from anything carried in the
        // conversation and not from anything the model said.
        if ($permission !== null && ! $context->user->hasPermission($permission)) {
            throw ToolRefused::notPermitted($permission, $context->user);
        }

        if (self::hasNothingToRead($context, $tool)) {
            throw $tool instanceof EnterpriseTool ? app(EnterpriseGround::class)->whyNone($context->user) : ToolRefused::noCompanies();
        }

        $lookup = fn (): ToolResult => $tool->run($this->onlyDeclared($arguments, $tool->schema()), $context);
        // Whose business it is, for a policy. A legal entity can have no company to be known by.
        $entities = $context->companies->isEmpty() || self::readsLegalRecords($tool) ? app(LegalEntityContext::class)->ids() : [];

        try {
            $result = $this->guard === null ? $lookup() : $this->guard->around($name, $context, $entities, $lookup);
        } catch (ToolRefused $refusal) {
            throw $refusal;
        } catch (\Throwable $e) {
            // The backstop. A tool is expected to refuse in words; one that throws anything else
            // would otherwise pass straight through here and out of `Answerer::answer()`, which
            // catches only `ToolRefused` and `AiGatewayException` — ending the turn with no
            // assistant message written and the budget reservation taken for it still held. §30
            // requires bounded execution, and "bounded" has to include the failure.
            //
            // Logged in full, here, so the bug is not lost; reported to the orchestrator as a
            // typed refusal, so the conversation can continue or stop deliberately. This is a
            // floor under every tool, not a substitute for a tool validating its own arguments.
            Log::error('An AI tool failed while running.', [
                'tool' => $name,
                'exception' => $e::class,
                'message' => Redactor::string($e->getMessage()),
            ]);

            throw ToolRefused::failed($name);
        }

        if ($minimiser !== null) {
            foreach ($result->entities as $entity) {
                $minimiser->learn(
                    (string) ($entity['kind'] ?? 'customer'),
                    $entity['id'] ?? 0,
                    isset($entity['name']) ? (string) $entity['name'] : null,
                );
            }
        }

        return $result;
    }

    /**
     * Keep only the arguments the tool's schema declares.
     *
     * Dropping rather than refusing, because a model adding a stray key is ordinary and
     * failing the call over it helps nobody. What matters is that the stray key does not
     * arrive: `company_id`, `user_id`, `sql`, `limit_override` — none of these is declared by
     * any tool, so none of them is ever seen by one. The scope a tool runs in comes from the
     * context, and there is no argument that can change it.
     *
     * @param  array<string, mixed>  $arguments
     * @param  array<string, mixed>  $schema
     * @return array<string, mixed>
     */
    private function onlyDeclared(array $arguments, array $schema): array
    {
        $declared = array_keys((array) ($schema['properties'] ?? []));

        return array_intersect_key($arguments, array_flip($declared));
    }
}
