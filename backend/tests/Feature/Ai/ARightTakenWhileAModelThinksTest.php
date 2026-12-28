<?php

declare(strict_types=1);

namespace Tests\Feature\Ai;

use App\Domain\Access\Permissions as P;
use App\Domain\Ai\Agents\TaskClassifier;
use App\Domain\Ai\Answer\Answerer;
use App\Domain\Ai\Answer\Answers;
use App\Domain\Ai\Budget\BudgetKeeper;
use App\Domain\Ai\Gateway\AiChat;
use App\Domain\Ai\Routing\Router;
use App\Domain\Ai\Tools\ToolRegistry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AsksTheAssistant;
use Tests\TestCase;

/** A model thinks between two lookups of one answer, and meanwhile what its reader may see is changed by somebody else. */
final class ARightTakenWhileAModelThinksTest extends TestCase
{
    use AsksTheAssistant;
    use RefreshDatabase;

    /** @return array<string, array{0: string}> */
    public static function whatIsTaken(): array
    {
        return ['nothing' => ['nothing'], 'every right' => ['rights'], 'the company' => ['company'], 'the account' => ['account']];
    }

    #[Test]
    #[DataProvider('whatIsTaken')]
    public function what_was_taken_away_between_two_lookups_ends_the_second(string $what): void
    {
        $this->seedPermissions();
        [, $alpha] = $this->seedCompanies();
        $this->switchTheAssistantOn();
        $reader = $this->userWith([P::AI_USE, P::DASHBOARD_VIEW, P::SALES_VIEW], [$alpha->id]);
        [$tools, $answer] = $this->askedWhile($reader, static fn (): mixed => match ($what) {
            'nothing' => null,
            'rights' => [DB::table('permission_user')->where('user_id', $reader->id)->delete(), DB::table('users')->where('id', $reader->id)->update(['role_id' => null])],
            'company' => DB::table('user_company_access')->where('user_id', $reader->id)->delete(),
            'account' => DB::table('users')->where('id', $reader->id)->update(['is_active' => false]),
        });

        self::assertCount(2, $tools);
        self::assertStringNotContainsString('not_permitted', $tools[0]);
        self::assertSame($what !== 'nothing', str_contains($tools[1], 'not_permitted'));
        // The reader is told why no more was looked up.
        self::assertSame($what !== 'nothing', str_contains($answer, 'was changed while'));
    }

    /** @return array{0: list<string>, 1: string} what each lookup told the model, and the whole answer */
    private function askedWhile(User $reader, callable $changes): array
    {
        $asks = $this->modelCalls('query_metrics', ['metrics' => ['revenue'], 'range' => 'last_month']);
        $gateway = $this->gateway = new Factory;
        $turn = 0;
        $gateway->fake(['127.0.0.1:4000/*' => function () use (&$turn, $gateway, $asks, $changes) {
            ++$turn === 2 && $changes();

            return $gateway->response($turn < 3 ? $asks : $this->modelSays('Done.'));
        }]);
        $this->instance(Answers::class, new Answerer(new Router, app(BudgetKeeper::class), new AiChat($gateway), app(ToolRegistry::class), new TaskClassifier));
        $answer = $this->actingAs($reader)->postJson('/api/v1/ai/conversations/ask', ['question' => 'What were our sales last month?'])->assertCreated();
        $sent = $this->sentToTheModel();

        return [
            array_map(static fn (array $one): string => (string) $one['content'], array_values(array_filter(end($sent)['messages'], static fn (array $one): bool => $one['role'] === 'tool'))),
            (string) $answer->getContent(),
        ];
    }
}
