<?php

namespace Tests\Feature\Strategy\Isolation;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Ai\Answer\Answers;
use App\Domain\Ai\Tools\ToolContext;
use App\Domain\Ai\Tools\ToolRefused;
use App\Domain\Ai\Tools\ToolRegistry;
use App\Models\AiConversation;
use App\Models\LegalEntity;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AsksTheAssistant;
use Tests\Support\FillsTheCenter;
use Tests\TestCase;

/** What the assistant is given of the center: of one company, for whoever holds all of it, and no longer than that. */
final class WhatTheAssistantReadsOfACompanyTest extends TestCase
{
    use AsksTheAssistant, FillsTheCenter {
        AsksTheAssistant::ask as private askTheAssistant;
        FillsTheCenter::ask insteadof AsksTheAssistant;
    }
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Queue::fake();
        $this->travelTo('2027-06-15 09:00:00');
        $this->openTheStrategy();
    }

    /** @return iterable<string, array{0: string}> */
    public static function whoeverIsToldNothing(): iterable
    {
        yield 'somebody who holds other companies' => ['stranger'];
        yield 'an adviser it engaged' => ['adviser'];
        yield 'who holds one of its two sets of books' => ['half'];
        yield 'who may read everything but the center' => ['without'];
        yield 'its owner, while the center is off for it' => ['off'];
    }

    #[Test]
    #[DataProvider('whoeverIsToldNothing')]
    public function no_tool_of_the_center_reads_a_company_for(string $who): void
    {
        $this->fill($this->twoBooks, 200_000);
        $everything = array_keys(Permissions::catalogue());
        $both = [$this->books['gulf']->id, $this->books['riyadh']->id];
        $reader = match ($who) {
            'stranger' => $this->userWith($everything, [$this->books['ours']->id]),
            'adviser' => $this->engaged(),
            'half' => $this->userWith($everything, [$this->books['gulf']->id]),
            'without' => $this->userWith(array_values(array_filter($everything, static fn (string $one): bool => ! str_starts_with($one, 'strategy.'))), $both),
            'off' => $this->owner,
        };
        $who === 'off' && $this->turnFor($this->twoBooks, false);
        $told = [];

        foreach (self::toolsOfTheCenter() as $tool) {
            $answer = $this->toolSays($tool, $reader, $this->twoBooks);
            $answer['refused'] || $told[] = $tool;
        }

        self::assertSame([], $told);
        self::assertGreaterThan(10, count(self::toolsOfTheCenter()));
    }

    #[Test]
    public function what_other_companies_have_moves_no_answer_of_a_tool_and_their_numbers_are_as_numbers_of_nobody(): void
    {
        $reader = $this->letInto($this->userWith(array_keys(Permissions::catalogue()), [$this->books['ours']->id]), $this->planned);
        $this->fill($this->ours, 100_000);
        $this->fill($this->planned, 500_000);
        $all = function (int $number) use ($reader): array {
            $said = [];

            foreach ([$this->ours, $this->planned] as $company) {
                foreach (self::toolsOfTheCenter() as $tool) {
                    $said[$company->id.' '.$tool] = $this->toolSays($tool, $reader, $company);

                    foreach (self::numbersTakenBy($tool) as $name) {
                        $said[$company->id.' '.$tool.' '.$name] = $this->toolSays($tool, $reader, $company, [$name => $number]);
                    }
                }
            }

            return array_map(static fn (array $one): string => str_replace((string) $number, 'N', json_encode($one, JSON_THROW_ON_ERROR)), $said);
        };
        $before = $all(self::NEVER + 1);
        $this->fill($this->twoBooks, 200_000);
        $this->fill($this->theirs, 300_000);

        foreach (range(1, self::FEW) as $one) {
            self::assertSame($before, $all(200_000 + $one));
            self::assertSame($before, $all(300_000 + $one));
        }

        self::assertGreaterThan(20, count(array_filter($before, static fn (string $one): bool => ! str_contains($one, '"refused":true'))));
        self::assertGreaterThan(30, count($before));
    }

    #[Test]
    public function an_answer_on_the_center_stays_only_with_whoever_still_holds_every_set_of_books_of_the_company(): void
    {
        $this->fill($this->twoBooks, 200_000);
        $this->switchTheAssistantOn();
        [$gulf, $riyadh] = [(int) $this->books['gulf']->id, (int) $this->books['riyadh']->id];
        $reader = $this->userWith(array_keys(Permissions::catalogue()), [$gulf, $riyadh]);
        $this->instance(Answers::class, $this->answererWith([$this->modelCalls('strategy_incidents', []), $this->modelSays('Sales of one product fell.')], app(ToolRegistry::class)));
        // One set of books is on show when it is asked. What is told is of the whole company all the same.
        $told = $this->actingAs($reader)->postJson('/api/v1/ai/conversations/ask', [
            'companies' => (string) $gulf,
            'question' => 'What did the guardians find?', 'context' => ['kind' => 'strategy_company', 'id' => (string) $this->twoBooks->id],
        ])->assertCreated()->json('data');
        $mine = fn (): string => (string) $this->actingAs(User::query()->findOrFail($reader->id))->getJson('/api/v1/ai/conversations/'.$told['conversation']['id'].'?companies='.$gulf)->getContent();

        self::assertStringContainsString('Sales of one product fell', $mine());
        self::assertSame(1, AiConversation::query()->count());

        $reader->companies()->detach($riyadh);
        self::assertStringNotContainsString('Sales of one product fell', $mine());

        $reader->companies()->attach($riyadh);
        self::assertStringContainsString('Sales of one product fell', $mine());
    }

    /** @return list<string> every tool that reads the center, as the assistant itself lists them */
    private static function toolsOfTheCenter(): array
    {
        $registry = app(ToolRegistry::class);

        return array_values(array_filter($registry->keys(), static fn (string $one): bool => str_starts_with((string) $registry->permissionOf($one), 'strategy.')));
    }

    /** @return list<string> */
    private static function numbersTakenBy(string $tool): array
    {
        $takes = app(ToolRegistry::class)->schemas()[$tool]['schema']['properties'] ?? [];

        return array_keys(array_filter((array) $takes, static fn (mixed $one, string $name): bool => ((array) $one)['type'] === 'integer' && str_ends_with($name, '_id'), ARRAY_FILTER_USE_BOTH));
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array{refused: bool, says: mixed}
     */
    private function toolSays(string $tool, User $reader, LegalEntity $company, array $arguments = []): array
    {
        $reader = User::query()->findOrFail($reader->id);
        $this->actingAs($reader);
        app(CompanyContext::class)->resolve($reader);

        try {
            app(LegalEntityContext::class)->resolve($reader, [(int) $company->id]);

            return ['refused' => false, 'says' => app()->make(ToolRegistry::class)->invoke($tool, $arguments, new ToolContext($reader, app(CompanyContext::class), 'en'))];
        } catch (ToolRefused $why) {
            return ['refused' => true, 'says' => $why->getMessage()];
        }
    }
}
