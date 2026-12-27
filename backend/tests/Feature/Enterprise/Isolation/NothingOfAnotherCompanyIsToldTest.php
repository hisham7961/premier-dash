<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Isolation;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Ai\Tools\ToolContext;
use App\Domain\Ai\Tools\ToolRefused;
use App\Domain\Ai\Tools\ToolRegistry;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Enterprise\Metrics\Dictionary;
use App\Domain\Enterprise\Views\Views;
use App\Domain\Strategy\Center\InsideOneCompany;
use App\Domain\Strategy\Contracts\AsksForAGuardian;
use App\Domain\Strategy\Guard\Questions;
use App\Models\LegalEntity;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route as Router;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\EverythingOfACompany;
use Tests\Support\FillsEveryCompany;
use Tests\TestCase;

/**
 * What a reader is told of their company is the same, letter by letter, whether another company has nothing or everything.
 *
 * All of them have the same orders, articles, customers, amounts and days, so a row counted for the wrong one does not
 * stand out by its name but by its number. What is asked comes from the registers: a view, a figure, a question, a tool or
 * a page that is added is asked by itself.
 */
final class NothingOfAnotherCompanyIsToldTest extends TestCase
{
    use EverythingOfACompany;
    use FillsEveryCompany;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->travelTo('2027-06-15 09:00:00');
        $this->openTheEnterpriseToEveryRight();
        $this->everything($this->ours);
        $this->likeANewProcess();
    }

    #[Test]
    public function no_page_of_the_center_or_of_the_rest_moves_for_a_reader_of_one_company(): void
    {
        $this->signIn($this->ofOne);
        $pages = function (): array {
            Cache::flush();

            return $this->pagesOfOurs() + $this->everyPageBut('enterprise', 'companies=all&entities=all', ['entity' => (int) $this->ours->id, 'legalEntity' => (int) $this->ours->id, 'company' => (int) $this->books['ours']->id, 'user' => (int) $this->insider->id]);
        };
        $pages();
        $before = $pages();
        self::assertSame([], self::brokenIn($before));
        $this->othersHaveEverything();

        self::assertSame([], self::movedIn($before, $pages()));
        $opened = array_filter($before, static fn (array $answer): bool => $answer[0] === 200);
        self::assertGreaterThan(300, count($opened));
    }

    /** An answer that is kept, and the file of it, asked for by the other owner first and by ours right after. */
    #[Test]
    public function what_is_kept_of_a_view_and_its_file_are_told_to_nobody_else(): void
    {
        $views = array_keys(app(Views::class)->all());
        $told = function (User $reader, LegalEntity $company) use ($views): array {
            $this->signIn($reader);
            $said = [];

            foreach ($views as $view) {
                $said[$view] = [200, $this->ask('GET', "/api/v1/enterprise/views/{$view}?companies={$company->id}")->json('data')];
            }

            return $said;
        };
        $before = $told($this->ofOne, $this->ours);
        $this->everything($this->theirs);
        $this->likeANewProcess();
        $theirs = $told($this->stranger, $this->theirs);

        self::assertSame([], self::movedIn($before, $told($this->ofOne, $this->ours)));
        self::assertGreaterThan(50, count(array_filter($theirs, static fn (array $one): bool => ($one[1]['blocks'] ?? []) !== [])));
        // And the other way: an address that names the other company gives its reader nothing, kept or not.
        $this->signIn($this->ofOne);

        foreach ($views as $view) {
            $this->ask('GET', "/api/v1/enterprise/views/{$view}?companies={$this->theirs->id}")->assertNotFound();
            $this->ask('POST', "/api/v1/enterprise/views/{$view}/file?companies={$this->theirs->id}", ['format' => 'csv'])->assertNotFound();
        }

        $export = $this->ask('POST', '/api/v1/enterprise/views/integrations.connected/file?companies='.$this->ours->id, ['format' => 'csv'])->assertSuccessful();
        $file = (string) parse_url((string) $export->json('data.download_url'), PHP_URL_PATH);
        $this->ask('GET', $file)->assertOk();
        $this->ofOne->companies()->detach();
        $this->signIn($this->ofOne->fresh());
        self::assertContains($this->ask('GET', $file)->status(), [403, 404, 410]);
    }

    #[Test]
    public function no_figure_no_question_of_a_guardian_and_no_tool_counts_a_row_of_another_company(): void
    {
        $ask = function (): array {
            Cache::flush();

            return $this->figuresOfOurs() + $this->questionsOfOurs() + $this->toolsOfOurs();
        };
        $before = $ask();
        self::assertSame([], self::brokenIn($before));
        $this->othersHaveEverything();

        self::assertSame([], self::movedIn($before, $ask()));
        self::assertGreaterThan(100, count(array_filter($before, static fn (array $one): bool => $one[0] === 200)));
    }

    /**
     * @param  array<string, array{0: int, 1: mixed}>  $answers
     * @return array<string, mixed>
     */
    private static function brokenIn(array $answers): array
    {
        return array_map(static fn (array $answer): mixed => $answer[1]['debug'] ?? null, array_filter($answers, static fn (array $answer): bool => $answer[0] >= 500));
    }

    private function othersHaveEverything(): void
    {
        $this->everything($this->ownBooks);
        $this->everything($this->theirs);
        $this->likeANewProcess();
    }

    /** The router keeps the controllers it made, and with them whom the last question was about. */
    private function likeANewProcess(): void
    {
        app('auth')->forgetGuards();
        $this->app->forgetScopedInstances();

        foreach (Router::getRoutes() as $route) {
            $route->flushController();
        }
    }

    /** @return array<string, array{0: int, 1: mixed}> every page about one company, at the first record of ours that opens */
    private function pagesOfOurs(): array
    {
        $answers = [];

        foreach (self::everyAddress() as [$verb, , $route, $names]) {
            $numbers = $verb === 'GET' ? $this->numbersOfOurs($route, $names) : null;

            if ($numbers !== null) {
                DB::beginTransaction();
                [$answer] = $this->askInFull('GET', $this->hereAt($route, $numbers), 1);
                DB::rollBack();
                $answers[$route->uri()] = [$answer->status(), str_contains((string) $answer->headers->get('Content-Type'), 'json') ? $answer->json() : null];
            }
        }

        foreach (array_keys(app(Views::class)->all()) as $view) {
            DB::beginTransaction();
            $answer = $this->ask('GET', "/api/v1/enterprise/views/{$view}?companies={$this->ours->id}");
            DB::rollBack();
            $answers[$view] = [$answer->status(), $answer->json('data')];
        }

        return $answers;
    }

    /**
     * @param  list<string>  $names
     * @return array<string, int>|null null where there is no record of ours to ask for
     */
    private function numbersOfOurs(Route $route, array $names): ?array
    {
        [$class, $does] = [...explode('@', $route->getActionName()), '__invoke'];
        $found = [];

        foreach ((new \ReflectionMethod($class, $does))->getParameters() as $parameter) {
            if (! in_array($parameter->getName(), $names, true)) {
                continue;
            }

            $type = (string) $parameter->getType();
            $found[$parameter->getName()] = is_subclass_of($type, Model::class)
                ? (int) $type::query()->withoutGlobalScopes()->where('legal_entity_id', $this->ours->id)->min('id')
                : (int) DB::table('connect_sources')->where('legal_entity_id', $this->ours->id)->min('id');
        }

        return in_array(0, $found, true) || count($found) < count($names) ? null : $found;
    }

    /** @return array<string, array{0: int, 1: mixed}> */
    private function figuresOfOurs(): array
    {
        $this->signIn($this->ofOne);
        $told = [];

        foreach (array_keys(Dictionary::openTo($this->ofOne)) as $figure) {
            foreach (['', '/trace'] as $of) {
                DB::beginTransaction();
                $answer = $this->ask('GET', "/api/v1/enterprise/views/figures/{$figure}{$of}?companies={$this->ours->id}&start=2027-04-01&end=2027-06-15&currency=KWD");
                DB::rollBack();
                $told[$figure.$of] = [$answer->status(), $answer->json()];
            }

            DB::beginTransaction();
            $answer = $this->ask('GET', "/api/v1/enterprise/views/facts?figure={$figure}&companies={$this->ours->id}&start=2027-04-01&end=2027-06-15&currency=KWD");
            DB::rollBack();
            $told[$figure.' facts'] = [$answer->status(), $answer->json()];
        }

        return $told;
    }

    /** @return array<string, array{0: int, 1: mixed}> */
    private function questionsOfOurs(): array
    {
        $told = [];

        foreach (app()->tagged(AsksForAGuardian::TAG) as $asks) {
            foreach ($asks->questions() as $question) {
                DB::beginTransaction();
                $said = app(InsideOneCompany::class)->run($this->ours, static fn (): mixed => app(Questions::class)->detector($question->key)->detect(
                    MetricContext::from(app(CompanyContext::class), DateRange::of('2027-05-18', '2027-06-14'), 'KWD'), null,
                ));
                DB::rollBack();
                $told['asks '.$question->key] = [200, json_decode((string) json_encode($said), true)];
            }
        }

        return $told;
    }

    /** @return array<string, array{0: int, 1: mixed}> every tool of the assistant and of an employee that asks for nothing */
    private function toolsOfOurs(): array
    {
        $told = [];
        $reader = User::query()->findOrFail($this->ofOne->id);

        foreach (app(ToolRegistry::class)->keys() as $tool) {
            DB::beginTransaction();
            $this->actingAs($reader);
            app(CompanyContext::class)->resolve($reader);
            app(LegalEntityContext::class)->resolve($reader, [(int) $this->ours->id]);

            try {
                $told['tool '.$tool] = [200, json_decode((string) json_encode(app()->make(ToolRegistry::class)->invoke($tool, [], new ToolContext($reader, app(CompanyContext::class), 'en'))), true)];
            } catch (ToolRefused $why) {
                $told['tool '.$tool] = [422, $why->getMessage()];
            } catch (\Throwable $why) {
                $told['tool '.$tool] = [500, ['debug' => $why->getMessage()]];
            }

            DB::rollBack();
        }

        return $told;
    }
}
