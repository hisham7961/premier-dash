<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Ai\Agents\AgentRegistry;
use App\Domain\Ai\Answer\Answerer;
use App\Domain\Ai\Benchmark\BenchmarkRunner;
use App\Domain\Ai\Chat\Conversations;
use App\Domain\Ai\Chat\Threads;
use App\Domain\Ai\Executives\SpecialistWords;
use App\Domain\Ai\Research\ChangeExplainer;
use App\Domain\Ai\Research\ClauseWriter;
use App\Domain\Ai\Research\PublicPageTranslator;
use App\Domain\Ai\Research\PublicWebSearch;
use App\Domain\Ai\Research\RuleDrafter;
use App\Domain\Ai\Verification\ModelVerifier;
use App\Domain\Ai\Wording\StrategyWriter;
use App\Domain\Navigation\PageRegistry;
use App\Http\Controllers\Api\V1\AiChatController;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\ReadsTheLegalCode;
use Tests\TestCase;

/**
 * There is one assistant, and the legal workspace is a page of it.
 *
 * A second address, a second engine or a second list of specialists works on the day it is written,
 * and answers without what the first does on the way: the floor under how sensitive a question is, the
 * check of each result before it leaves, the figures held against what was measured, the names taken
 * out, the budget and the limits.
 *
 * Who may speak to the gateway at all, and that the assistant keeps no table for the legal centre, is
 * `SharedServicesAreNotCopiedTest`'s to hold.
 */
final class OneAssistantTest extends TestCase
{
    use ReadsTheLegalCode;

    #[Test]
    public function one_address_takes_a_question_and_both_clients_send_theirs_there(): void
    {
        $addresses = array_values(array_map(
            static fn (RoutingRoute $route): string => implode('|', $route->methods()).' '.$route->uri(),
            array_filter(Route::getRoutes()->getRoutes(), static fn (RoutingRoute $route): bool => $route->getActionName() === AiChatController::class.'@ask'),
        ));
        self::assertSame(['POST api/v1/ai/conversations/ask'], $addresses);

        // The other one is a review of the executives, whose specialists say something in the same conversation store.
        // `Threads` holds back a question until the one before it is answered, and hands it on.
        self::assertSame([Threads::class, SpecialistWords::class, AiChatController::class], self::whereCodeSays('/\bConversations \$/'));
        self::assertSame([AiChatController::class], self::whereCodeSays('/\bThreads \$/'));

        foreach (['backend/resources/js/api' => 'js', 'mobile/lib' => 'dart'] as $client => $kind) {
            $asking = 0;

            foreach (self::filesOf(dirname(__DIR__, 3).'/'.$client, $kind) as $code) {
                // A statement that nobody can prove yet is asked of a person, and so is whether a budget may hold. No model hears of either.
                preg_match_all('#^(?!\s*(?:\*|//)).*[\'"`]((?!facts/|budgets/)[^\'"`]*/(?:ask|chat))[\'"`]#m', $code, $found);
                // Where a page has such a name, a reader goes to it and nothing is sent.
                $asking += count(array_filter($found[1], static fn (string $address): bool => PageRegistry::at($address) === null));
            }

            self::assertSame(1, $asking, "{$client} asks at an address of its own");
        }
    }

    #[Test]
    public function one_engine_answers_whoever_asks(): void
    {
        self::assertSame([Answerer::class], self::whereCodeSays('/\bimplements\b[^{]*\bAnswers\b/'));
        self::assertSame(['App\Providers\AppServiceProvider'], self::whereCodeSays('/\b(?:bind|singleton|scoped|instance)\(\s*Answers::class/'));
        // The benchmark names the engine and not the interface: it asks one model where a reader's question is routed.
        self::assertSame([BenchmarkRunner::class, Conversations::class], self::whereCodeSays('/\bAnswer(?:s|er) \$/'));
    }

    #[Test]
    public function one_list_holds_every_specialist(): void
    {
        self::assertSame([AgentRegistry::class], self::whereCodeSays('/\bnew AgentProfile\(|\bextends Agent(?:Profile|Registry)\b/'));
        self::assertSame([], array_values(array_filter(
            self::whereCodeSays('/\bclass \w*(?:Agent|AgentProfile|AgentRegistry|Orchestrator)\b/'),
            static fn (string $class): bool => ! str_starts_with($class, 'App\Domain\Ai\Agents\\'),
        )));
    }

    /** Six of them are no conversation: a model tried once, a changed text explained, a clause worded, a finished record of the strategic center worded, a rule drafted and the web searched for where a law is published, each with a prompt of its own. */
    #[Test]
    public function nobody_else_writes_what_a_model_is_sent(): void
    {
        self::assertSame(
            [Answerer::class, ChangeExplainer::class, ClauseWriter::class, PublicPageTranslator::class, PublicWebSearch::class, RuleDrafter::class, ModelVerifier::class, StrategyWriter::class],
            self::whereCodeSays('/[\'"]role[\'"]\s*=>\s*[\'"](?:system|assistant|user|tool)[\'"]/'),
        );
    }

    /** The legal history is read from where each thing is kept. `AiMemoryIsolationTest` looks for a table that would hold it. */
    #[Test]
    public function the_legal_history_keeps_nothing_of_its_own(): void
    {
        $stores = self::whereCodeSays('/\bimplements\b[^{]*\bMemoryStore\b/');
        self::assertGreaterThanOrEqual(6, count($stores));

        foreach ([...$stores, 'App\Domain\Legal\Workspace\Memory\CorporateMemory'] as $store) {
            self::assertDoesNotMatchRegularExpression(
                '/(?:->|::)(?:save|create|insert|update|upsert|delete|firstOrCreate|updateOrCreate|forceFill)\(/',
                self::withoutItsComments((string) file_get_contents(self::app().str_replace(['App\\', '\\'], ['', '/'], $store).'.php')),
                $store.' writes',
            );
        }

        $conversations = [];

        foreach (glob(dirname(__DIR__, 2).'/database/migrations/*.php') ?: [] as $migration) {
            preg_match_all('/Schema::create\(\s*[\'"](\w*(?:conversation|chat|transcript|dialog|memor)\w*)[\'"]/', (string) file_get_contents($migration), $made);
            $conversations = [...$conversations, ...$made[1]];
        }

        self::assertSame(['ai_conversations'], $conversations);
    }

    /** @return list<string> the classes under app/ whose code says it, in the order of their files */
    private static function whereCodeSays(string $pattern): array
    {
        $found = [];

        foreach (self::filesOf(rtrim(self::app(), '/'), 'php') as $path => $source) {
            if (preg_match($pattern, self::withoutItsComments($source)) === 1) {
                $found[] = 'App\\'.str_replace(['/', '.php'], ['\\', ''], $path);
            }
        }

        return $found;
    }

    /** @return iterable<string, string> what each file says, by its path from the folder */
    private static function filesOf(string $folder, string $kind): iterable
    {
        $files = [];

        /** @var \SplFileInfo $file */
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($folder, \FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() === $kind) {
                $files[] = $file->getPathname();
            }
        }

        sort($files);

        foreach ($files as $path) {
            yield substr($path, strlen($folder) + 1) => (string) file_get_contents($path);
        }
    }

    private static function app(): string
    {
        return dirname(__DIR__, 2).'/app/';
    }
}
