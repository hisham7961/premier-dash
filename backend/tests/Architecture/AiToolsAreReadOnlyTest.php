<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Access\Permissions;
use App\Domain\Ai\Tools\AiTool;
use App\Domain\Ai\Tools\OpensMore;
use App\Domain\Ai\Tools\ToolRegistry;
use App\Domain\Ai\Tools\ToolResult;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use ReflectionClass;
use ReflectionMethod;
use Tests\TestCase;

/**
 * No AI tool writes anything, measured rather than promised.
 *
 * §27's R27.23 and §30's R30.10 both rest on one property: *"no AI tool holds authority to
 * activate a legal rule, submit a filing, send correspondence or take any official action."*
 * Until V4 that property was carried by the `AiTool` interface's docblock, the fact that all
 * fifteen implementations happened to return `ToolResult`, and one test that no tool takes SQL or
 * a shell command. The owner's autonomy level 3 — *the officer proposes and a human decides* —
 * now depends on it, so it is measured from the tree.
 *
 * ## What each assertion catches that the others do not
 *
 * The **method surface** catches the most likely way this erodes: a sixth method on one tool,
 * `apply()` or `submit()`, added because one feature needed it and the interface could not be
 * changed without touching every implementation. A tool with a method the registry never calls is
 * a tool with an entry point the registry never gates.
 *
 * The **return type** catches the subtler version, where `run()` still exists but hands back
 * something a caller is expected to execute.
 *
 * The **write vocabulary** catches a tool that writes inside `run()` while looking read-only from
 * the outside. It is read from source text rather than from behaviour, which is a real limit —
 * a write reached through a service the tool calls is not visible here — and it is why the legal
 * readings this covers return plain arrays and hold no writing dependency.
 *
 * The **action key** catches a tool whose very name is an act, which is the version of this that
 * a reviewer would most likely wave through: `file_vat_return` reads like a feature request.
 */
final class AiToolsAreReadOnlyTest extends TestCase
{
    /**
     * Words that only appear in code that changes something.
     *
     * Chosen so that an ordinary read cannot trip them. `->get(` and `->first(` are absent for
     * the obvious reason; `Log::` is absent because a tool that logs is not a tool that writes
     * business data, and the registry's own backstop logs a failure on every tool's behalf.
     *
     * @var list<string>
     */
    private const WRITES = [
        '->save(', '->saveQuietly(', '->update(', '->updateOrCreate(', '->firstOrCreate(',
        '->delete(', '->forceDelete(', '->insert(', '->insertGetId(', '->upsert(',
        '->increment(', '->decrement(', '->push(', '->associate(', '->attach(', '->detach(',
        '->sync(', 'DB::statement(', 'DB::unprepared(', 'DB::insert(', 'DB::update(',
        'DB::delete(', 'Schema::', 'dispatch(', '::dispatch(', 'file_put_contents(', 'unlink(',
    ];

    /**
     * Argument names that would hand a model control of the scope it reads under.
     *
     * The scope comes from the request's resolved context and from nothing else. An argument
     * naming a company, a user or a legal entity would be an authorisation claim arriving from
     * the model, and an Odoo id is unique only inside its own account, so accepting one is how a
     * tool comes to read another account's records.
     *
     * @var list<string>
     */
    private const FORBIDDEN_ARGUMENTS = [
        'company', 'company_id', 'companies', 'company_ids', 'user', 'user_id',
        'legal_entity_id', 'legal_entity_ids', 'entity_id', 'odoo_connection_id', 'connection_id',
        'sql', 'query', 'table', 'raw',
    ];

    /** @var list<string> */
    private const ACTION_WORDS = [
        'activate', 'submit', 'file_', 'send', 'create', 'approve', 'delete', 'write', 'post_',
        'schedule', 'assign', 'execute', 'run_sql', 'shell',
    ];

    /** @return iterable<string, array{class-string<AiTool>}> */
    public static function tools(): iterable
    {
        /*
         * `dirname(__DIR__, 2)` and not `app_path()`. A PHPUnit data provider runs before any
         * test boots an application, so `app_path()` resolves against whatever instance happens
         * to exist — which, in a git worktree whose `vendor` is a symlink, is another checkout
         * entirely. This guard found fifteen tools instead of eighteen that way and reported a
         * pass for three it never looked at.
         */
        /** @var iterable<\SplFileInfo> $files */
        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator(dirname(__DIR__, 2).'/app/Domain/Ai/Tools/Definitions'),
        );

        $found = [];

        foreach ($files as $file) {
            if (! $file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }

            $class = 'App\\Domain\\Ai\\Tools\\Definitions\\'.$file->getBasename('.php');

            if (is_a($class, AiTool::class, true)) {
                $found[$file->getBasename('.php')] = $class;
            }
        }

        ksort($found);

        foreach ($found as $name => $class) {
            yield $name => [$class];
        }
    }

    /** The enumeration itself is worth asserting: a provider that finds nothing passes silently. */
    #[Test]
    public function the_tool_tree_is_not_empty(): void
    {
        $count = iterator_count(self::tools());

        self::assertGreaterThanOrEqual(
            16,
            $count,
            'this guard found only '.$count.' tools, so it is not covering the tree',
        );
    }

    #[Test]
    #[DataProvider('tools')]
    public function a_tool_exposes_nothing_beyond_the_interface(string $class): void
    {
        $allowed = ['key', 'purpose', 'schema', 'permission', 'ceiling', 'run', '__construct'];

        // The one interface beside it. The registry asks it what a kept answer closes with.
        if (is_a($class, OpensMore::class, true)) {
            $allowed[] = 'opens';
        }

        $extra = [];

        foreach ((new ReflectionClass($class))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            if (! in_array($method->getName(), $allowed, true)) {
                $extra[] = $method->getName().'()';
            }
        }

        self::assertSame(
            [],
            $extra,
            $class.' exposes '.implode(', ', $extra).' beyond AiTool. A public method the '
            ."registry never calls is an entry point the registry never gates:\nmake it private, "
            .'or argue for a new interface beside AiTool in the documentation first.',
        );
    }

    /**
     * What stands beside the interface says names of permissions and does nothing.
     *
     * A tool that says more to a reader who holds more names what opened it, and an answer kept from it
     * closes with the first of them that goes. A name the catalogue does not hold is held by nobody: it
     * would never be written down, and what it opened would stay open.
     */
    #[Test]
    public function what_a_tool_adds_to_the_interface_is_a_list_of_permissions(): void
    {
        self::assertSame(['opens'], get_class_methods(OpensMore::class));

        $asked = 0;

        foreach (self::tools() as [$class]) {
            $tool = $this->toolInstance($class);

            if (! $tool instanceof OpensMore) {
                continue;
            }

            $asked++;
            // As a model might send them: every name it could give, and none of them right.
            $wrong = array_fill_keys(array_keys((array) ($tool->schema()['properties'] ?? [])), 'no such thing');

            foreach ([[], $wrong] as $arguments) {
                self::assertSame([], array_values(array_diff($tool->opens($arguments), array_keys(Permissions::catalogue()))), $class);
            }
        }

        self::assertGreaterThan(0, $asked);
    }

    #[Test]
    #[DataProvider('tools')]
    public function a_tool_hands_back_a_result_and_never_something_to_execute(string $class): void
    {
        $run = (new ReflectionClass($class))->getMethod('run');

        self::assertSame(
            ToolResult::class,
            (string) $run->getReturnType(),
            $class.'::run() must return a ToolResult',
        );
    }

    #[Test]
    #[DataProvider('tools')]
    public function a_tool_contains_no_write(string $class): void
    {
        $source = (string) file_get_contents((string) (new ReflectionClass($class))->getFileName());

        $found = [];

        foreach (self::WRITES as $write) {
            if (str_contains($source, $write)) {
                $found[] = $write;
            }
        }

        self::assertSame(
            [],
            $found,
            $class.' contains '.implode(', ', $found).'. An AI tool is read-only by contract; '
            .'autonomy level 3 means the officer proposes and a person decides.',
        );
    }

    #[Test]
    #[DataProvider('tools')]
    public function a_tool_takes_no_argument_that_decides_its_own_scope(string $class): void
    {
        $tool = $this->toolInstance($class);
        $declared = array_keys((array) ($tool->schema()['properties'] ?? []));

        self::assertSame(
            [],
            array_values(array_intersect($declared, self::FORBIDDEN_ARGUMENTS)),
            $class.' declares an argument that would let a model choose the scope it reads under.',
        );

        self::assertSame(
            false,
            $tool->schema()['additionalProperties'] ?? null,
            $class.' must declare a closed schema',
        );
    }

    #[Test]
    #[DataProvider('tools')]
    public function a_tool_is_not_named_after_an_act(string $class): void
    {
        $key = $this->toolInstance($class)->key();

        foreach (self::ACTION_WORDS as $word) {
            self::assertStringNotContainsString(
                $word,
                $key,
                $class.' is called "'.$key.'", which names an act rather than a reading.',
            );
        }
    }

    /**
     * Every tool the container actually registers is one of the read-only classes above.
     *
     * The provider walks the tree; this walks the registry. A tool bound into the registry from
     * somewhere else — a package, a test double left in a provider — would be reachable by a
     * model without ever having been measured by the rest of this file.
     */
    #[Test]
    public function every_registered_tool_is_one_of_the_measured_classes(): void
    {
        $registered = array_keys(app(ToolRegistry::class)->schemas());

        self::assertNotSame([], $registered);

        $keys = [];

        foreach (self::tools() as [$class]) {
            $keys[] = $this->toolInstance($class)->key();
        }

        self::assertSame(
            [],
            array_values(array_diff($registered, $keys)),
            'the registry holds a tool that is not a class under Domain/Ai/Tools/Definitions',
        );
    }

    /**
     * The legal tools are registered, which is what makes the rest of this file about them.
     *
     * Stated by name because a guard that measures an empty set passes: if the legal tools were
     * dropped from the provider during a merge, every assertion above would still be green.
     */
    #[Test]
    public function the_legal_readings_are_registered_and_read_only(): void
    {
        $registered = array_keys(app(ToolRegistry::class)->schemas());

        foreach (['legal_standing', 'legal_obligations', 'legal_remediation_proposals'] as $key) {
            self::assertContains($key, $registered, $key.' is not registered');
        }
    }

    /**
     * One of each tool, however it is built.
     *
     * `AttachmentTool` takes a list of readers rather than an injectable service, so the
     * container cannot build it; it is constructed here with an empty list, exactly as
     * `AgentRegistryTest` does. Declaring a schema does not need a reader.
     */
    private function toolInstance(string $class): AiTool
    {
        try {
            /** @var AiTool $tool */
            $tool = app($class);

            return $tool;
        } catch (\Throwable) {
            $constructor = (new ReflectionClass($class))->getConstructor();
            $arguments = [];

            foreach ($constructor?->getParameters() ?? [] as $parameter) {
                $type = $parameter->getType();

                $arguments[] = $type instanceof \ReflectionNamedType && ! $type->isBuiltin()
                    ? app($type->getName())
                    : [];
            }

            /** @var AiTool $tool */
            $tool = new $class(...$arguments);

            return $tool;
        }
    }
}
