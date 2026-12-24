<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Access\Permissions as P;
use App\Domain\Strategy\Board\BoardFollow;
use App\Domain\Strategy\Center\Turns;
use App\Domain\Strategy\Ports\ReadsTheLaw;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Profile\Section;
use App\Domain\Strategy\Profile\Statement;
use App\Domain\Strategy\Standing;
use App\Models\LegalEntity;
use App\Models\StrategyBoardSession;
use App\Models\StrategyDecision;
use App\Models\StrategyProfileVersion;
use App\Models\User;
use App\Models\WorkTurn;
use Carbon\CarbonImmutable;
use Illuminate\Testing\TestResponse;

/** A company with one goal, a country whose law is told, somebody who writes decisions and somebody who approves them. */
trait SitsWithTheBoard
{
    use SignsInAfresh;
    use StrategyWorld;

    private const WRITES = [
        P::STRATEGY_VIEW_FINANCE, P::STRATEGY_PREPARE, P::FINANCE_VIEW, P::FINANCE_VIEW_PROFIT, P::FINANCE_VIEW_EXPENSES, P::FINANCE_VIEW_RECEIVABLES, P::SALES_VIEW, P::LEGAL_VIEW,
    ];

    private LawAsTold $law;

    private User $approver;

    /** @param  list<string>  $approver  what the one who approves holds beside what the writer holds */
    private function theBoardIsReady(array $approver = [P::STRATEGY_APPROVE], array $writer = self::WRITES): void
    {
        $this->travelTo(CarbonImmutable::parse('2027-02-10 09:00:00', 'Asia/Kuwait'));
        $this->law = new LawAsTold;
        $this->app->instance(ReadsTheLaw::class, $this->law);
        $this->openTheStrategy($writer);
        $this->approver = $this->letInto($this->userWith([P::STRATEGY_VIEW, ...$writer, ...$approver], [$this->books['ours']->id]), $this->ownBooks);
        $this->unattended($this->ours, fn () => StrategyProfileVersion::make($this->ours, [
            Section::GOALS => [new Statement('goal:1', ['name' => 'More shops'], Standing::OWNER_STATED, isPublic: false)],
        ], $this->owner));
    }

    private function known(?LegalEntity $company = null): Knowledge
    {
        return $this->unattended($company ?? $this->ours, fn (): Knowledge => app(CompanyKnowledge::class)->of($company ?? $this->ours));
    }

    private function at(string $path, ?LegalEntity $company = null): string
    {
        return '/api/v1/strategy/companies/'.($company ?? $this->ours)->id.'/'.$path;
    }

    /** What a shop in the north comes to: it earns in the bad case too, and never takes more than it brings. @return array<string, mixed> */
    private static function north(array $with = []): array
    {
        return [
            'key' => 'north', 'name' => 'A shop in the north', 'countries' => ['KW'], 'serves' => ['goal:1'], 'ability' => ['state' => 'enough', 'because' => 'The team is there'], 'reaction' => ['state' => 'mild', 'because' => 'Two rivals'],
            'risks' => [['text' => 'The rent goes up', 'likelihood' => 'low', 'effect' => 'low']],
            'project' => [
                'currency' => 'KWD', 'starts_on' => '2027-03-01', 'months' => 4,
                'lines' => [['key' => 'sales', 'kind' => 'revenue', 'basis' => 'quoted', 'currency' => 'KWD', 'from' => 1, 'to' => 4, 'amount' => '400'], ['key' => 'rent', 'kind' => 'fixed_cost', 'basis' => 'quoted', 'currency' => 'KWD', 'from' => 1, 'to' => 4, 'amount' => '100']],
                'cases' => ['worst' => ['changes' => ['revenue' => '-50']]],
            ],
            ...$with,
        ];
    }

    /** @param  array<string, mixed>  $with */
    private function opened(array $with = []): StrategyDecision
    {
        $answer = $this->callAs($this->insider, 'POST', $this->at('decisions'), ['kind' => 'investment', 'language' => 'en', 'question' => 'Do we open a shop in the north?', 'options' => [self::north()], ...$with]);
        $answer->assertCreated();

        return $this->decision((int) $answer->json('data.id'));
    }

    private function decision(int $id): StrategyDecision
    {
        return StrategyDecision::query()->withoutGlobalScopes()->findOrFail($id);
    }

    private function act(StrategyDecision $decision, string $act, array $with = [], ?User $by = null): TestResponse
    {
        return $this->callAs($by ?? $this->insider, 'POST', $this->at("decisions/{$decision->id}/{$act}", LegalEntity::query()->findOrFail($decision->legal_entity_id)), $with);
    }

    /** The queue of the tests works at once, so whoever is called has sat when the answer comes. */
    private function heard(StrategyDecision $decision): StrategyBoardSession
    {
        $answer = $this->act($decision, 'sessions');
        $answer->assertSuccessful();

        return StrategyBoardSession::query()->withoutGlobalScopes()->findOrFail($answer->json('data.id'));
    }

    private function revision(StrategyDecision $decision): int
    {
        return (int) $this->callAs($this->insider, 'GET', $this->at('decisions/'.$decision->id))->assertOk()->json('data.version.revision');
    }

    private function writes(StrategyDecision $decision, array $with): TestResponse
    {
        return $this->callAs($this->insider, 'PUT', $this->at("decisions/{$decision->id}/version"), ['revision' => $this->revision($decision), ...$with]);
    }

    /** Heard, chosen and handed in. @return int the request on the gate */
    private function asked(StrategyDecision $decision, array $with = []): int
    {
        $this->heard($decision);
        $this->writes($decision, [
            'chosen' => 'north', 'because' => 'It earns in the bad case too', 'responsible_id' => $this->insider->id, 'holds_until' => '2027-04-30',
            'measure' => ['metric' => 'own', 'name' => 'Visitors', 'expected' => '100', 'higher_is_better' => true, 'tolerance' => '5', 'from' => '2027-03-01', 'to' => '2027-03-31'], ...$with,
        ])->assertOk();

        return (int) $this->act($decision, 'submit', ['revision' => $this->revision($decision)])->assertOk()->json('data.version.approval_id');
    }

    private function answers(int $request, string $act = 'approve', ?User $by = null, array $with = []): TestResponse
    {
        $by ??= $this->approver;
        $digest = $this->callAs($by, 'GET', $this->at('requests/'.$request))->json('data.digest');

        return $this->callAs($by, 'POST', $this->at("requests/{$request}/{$act}"), ['seen_digest' => $digest ?? str_repeat('0', 64), ...$with]);
    }

    /** The turn the board takes in the morning. */
    private function follow(): ?WorkTurn
    {
        foreach (app(Turns::class)->due($this->ours) as $one) {
            if ($one['part']->name() === BoardFollow::NAME) {
                return app(Turns::class)->take((int) $this->ours->id, BoardFollow::NAME, $one['slot']);
            }
        }

        return null;
    }
}
