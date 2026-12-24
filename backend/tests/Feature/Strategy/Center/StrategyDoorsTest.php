<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Center;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions as P;
use App\Domain\Strategy\Center\GroupInView;
use App\Models\LegalEntity;
use App\Models\Permission;
use App\Models\StrategyCompany;
use App\Models\StrategyParty;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\EngagesAnAdviser;
use Tests\Support\StrategyWorld;
use Tests\TestCase;

/** Which company is open to whom in the strategic center, what the others are told, and in which order. */
final class StrategyDoorsTest extends TestCase
{
    use EngagesAnAdviser;
    use RefreshDatabase;
    use StrategyWorld;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheStrategy([P::STRATEGY_VIEW_PORTFOLIO, P::REPORTS_VIEW_COMBINED]);

        // Every part of the center puts its addresses behind these two doors. Here is one behind each.
        Route::prefix('api/v1/strategy/companies/{entity}')->whereNumber('entity')
            ->middleware(['api', 'auth:sanctum', 'strategy.company', 'permission:'.P::STRATEGY_VIEW])->group(static function (): void {
                Route::get('probe', static fn (LegalEntity $entity) => [
                    'entity' => $entity->id, 'entities' => app(LegalEntityContext::class)->ids(), 'companies' => app(CompanyContext::class)->ids(),
                ]);
                Route::get('probe/parties/{party}', static fn (LegalEntity $entity, StrategyParty $party) => ['party' => $party->id]);
            });
        Route::get('api/v1/strategy/group/probe', static fn (GroupInView $group) => [
            'companies' => $group->companies->pluck('id'),
            'left_out' => array_map(static fn (array $one): array => [$one['company']->id, $one['why']], $group->leftOut),
            'entities' => app(LegalEntityContext::class)->ids(),
        ])->middleware(['api', 'auth:sanctum', 'strategy.group', 'permission:'.P::STRATEGY_VIEW_PORTFOLIO]);
    }

    #[Test]
    public function a_company_of_another_owner_is_answered_as_one_that_never_was(): void
    {
        $strangers = $this->probe($this->insider, $this->theirs->id)->assertNotFound();
        $none = $this->probe($this->insider, 999_999)->assertNotFound();

        $this->assertSame($none->json(), $strangers->json());

        // It is told before anything else, so that being off or being forbidden gives no company away.
        $this->turnFor($this->theirs, false);
        $this->assertSame($none->json(), $this->probe($this->insider, $this->theirs->id)->assertNotFound()->json());
        $this->probe($this->userWith([], [$this->books['ours']->id]), $this->theirs->id)->assertNotFound();
    }

    #[Test]
    public function whoever_may_not_open_the_center_is_told_that_and_not_whether_it_is_on(): void
    {
        $this->turnFor($this->ours, false);
        $answer = $this->probe($this->userWith([P::FINANCE_VIEW], [$this->books['ours']->id]), $this->ours->id)->assertForbidden();

        $this->assertNotSame('strategy_is_off', $answer->json('error'));
        $this->assertStringContainsString('strategic center', (string) $answer->json('message'));
    }

    #[Test]
    public function a_reader_of_one_of_two_books_is_told_why_the_company_is_closed_to_them_also_while_it_is_off(): void
    {
        $half = $this->userWith([P::STRATEGY_VIEW], [$this->books['gulf']->id]);

        $this->probe($half, $this->twoBooks->id)->assertForbidden()->assertJsonPath('error', 'part_of_the_books');

        $this->turnFor($this->twoBooks, false);
        $this->probe($half, $this->twoBooks->id)->assertForbidden()->assertJsonPath('error', 'part_of_the_books');

        // Being let into the legal person by name opens no books of it.
        $this->letInto($half, $this->twoBooks);
        $this->probe($half, $this->twoBooks->id)->assertForbidden()->assertJsonPath('error', 'part_of_the_books');

        $whole = $this->userWith([P::STRATEGY_VIEW], [$this->books['gulf']->id, $this->books['riyadh']->id]);
        $this->turnFor($this->twoBooks, true);
        $this->assertEqualsCanonicalizing(
            [$this->books['gulf']->id, $this->books['riyadh']->id],
            $this->probe($whole, $this->twoBooks->id)->assertOk()->json('companies'),
        );
    }

    #[Test]
    public function a_company_for_which_the_center_is_off_answers_that_in_both_languages(): void
    {
        $this->turnFor($this->ours, false);

        $answer = $this->probe($this->insider, $this->ours->id)->assertForbidden()->assertJsonPath('error', 'strategy_is_off');
        $this->assertNotEmpty($answer->json('message'));
        $this->assertMatchesRegularExpression('/\p{Arabic}/u', (string) $answer->json('message_ar'));

        // The owner as well: nobody works in a center that is off.
        $this->probe($this->owner, $this->ours->id)->assertForbidden()->assertJsonPath('error', 'strategy_is_off');
        $this->probe($this->insider, $this->twoBooks->id)->assertOk();

        $this->turnTheCenter(false);
        $this->probe($this->insider, $this->twoBooks->id)->assertForbidden()->assertJsonPath('error', 'strategy_is_off');
    }

    #[Test]
    public function behind_the_door_the_named_company_is_in_scope_and_no_other_whatever_was_chosen(): void
    {
        $chosen = '?companies='.$this->books['gulf']->id;

        $this->probe($this->insider, $this->ours->id, $chosen)->assertOk()
            ->assertExactJson(['entity' => $this->ours->id, 'entities' => [$this->ours->id], 'companies' => [$this->books['ours']->id]]);

        foreach ([$this->ownBooks, $this->planned] as $withoutOdoo) {
            $this->probe($this->insider, $withoutOdoo->id, $chosen)->assertOk()->assertJsonPath('entities', [$withoutOdoo->id])->assertJsonPath('companies', []);
        }
    }

    #[Test]
    public function the_record_of_another_company_is_not_there_whether_it_is_a_strangers_or_the_readers_own(): void
    {
        $mine = $this->party($this->ours);
        $sisters = $this->party($this->twoBooks);
        $strangers = $this->party($this->theirs);

        $this->probe($this->insider, $this->ours->id, "/parties/{$mine->id}")->assertOk();
        $none = $this->probe($this->insider, $this->ours->id, '/parties/999999')->assertNotFound()->json();

        foreach ([$sisters, $strangers] as $other) {
            $this->assertSame($none, $this->probe($this->insider, $this->ours->id, "/parties/{$other->id}")->assertNotFound()->json());
        }
    }

    #[Test]
    public function several_companies_are_asked_for_by_name_and_cost_two_permissions(): void
    {
        $this->group($this->insider, '')->assertStatus(422)->assertJsonPath('error', 'name_the_companies');
        $this->group($this->insider, '?companies=all')->assertStatus(422);

        $held = [$this->books['ours']->id, $this->books['gulf']->id, $this->books['riyadh']->id];

        foreach ([[P::STRATEGY_VIEW, P::STRATEGY_VIEW_PORTFOLIO], [P::STRATEGY_VIEW, P::REPORTS_VIEW_COMBINED]] as $oneOfTwo) {
            $this->group($this->userWith($oneOfTwo, $held), '?entities='.$this->ours->id)->assertForbidden();
        }

        $this->group($this->insider, "?entities={$this->ours->id},{$this->twoBooks->id}")->assertOk()
            ->assertExactJson(['companies' => [$this->ours->id, $this->twoBooks->id], 'left_out' => [], 'entities' => [$this->ours->id, $this->twoBooks->id]]);
    }

    #[Test]
    public function a_strangers_company_in_a_group_is_not_there_and_one_that_is_closed_is_left_out_and_named(): void
    {
        $this->group($this->insider, "?entities={$this->ours->id},{$this->theirs->id}")->assertNotFound();

        $some = $this->userWith([P::STRATEGY_VIEW, P::STRATEGY_VIEW_PORTFOLIO, P::REPORTS_VIEW_COMBINED], [$this->books['ours']->id, $this->books['gulf']->id]);
        $this->letInto($some, $this->ownBooks);
        $this->turnFor($this->ownBooks, false);

        $this->group($some, '?entities=all')->assertOk()->assertExactJson([
            'companies' => [$this->ours->id],
            'left_out' => [[$this->twoBooks->id, 'part_of_the_books'], [$this->ownBooks->id, 'strategy_is_off']],
            'entities' => [$this->ours->id],
        ]);

        $this->turnTheCenter(false);
        $this->group($some, '?entities=all')->assertForbidden()->assertJsonPath('error', 'strategy_is_off');
    }

    /** An engagement gives papers and questions of a company. What the company thinks of doing is not among them. */
    #[Test]
    public function an_adviser_from_outside_opens_nothing_of_the_center_whatever_they_were_given(): void
    {
        $adviser = $this->adviserFromOutside();
        $this->engage($adviser, $this->ours, ['granted_by' => $this->owner->id]);
        $adviser->permissionOverrides()->syncWithoutDetaching(Permission::query()->where('key', 'like', 'strategy.%')->pluck('id')->mapWithKeys(static fn (int $id): array => [$id => ['granted' => true]])->all());
        $this->party($this->ours);

        $this->assertContains($this->probe($adviser->refresh(), (int) $this->ours->id)->status(), [403, 404]);
        $this->assertContains($this->group($adviser, '?entities[]='.$this->ours->id)->status(), [403, 404]);
        $this->assertContains($this->callAs($adviser, 'GET', '/api/v1/strategy/companies/'.$this->ours->id.'/score-models')->status(), [403, 404]);
        $this->assertSame([0, 0], $this->readingAs($adviser, static fn (): array => [StrategyParty::query()->count(), StrategyCompany::query()->count()]));
        $this->assertSame(1, $this->unattended($this->ours, static fn (): int => StrategyParty::query()->count()));
    }

    private function probe(User $reader, int $entity, string $rest = ''): TestResponse
    {
        return $this->callAs($reader, 'GET', "/api/v1/strategy/companies/{$entity}/probe{$rest}");
    }

    private function group(User $reader, string $query): TestResponse
    {
        return $this->callAs($reader, 'GET', '/api/v1/strategy/group/probe'.$query);
    }

    private function party(LegalEntity $company): StrategyParty
    {
        return StrategyParty::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $company->id, 'name' => 'Harbour Goods', 'found_by' => 'look', 'confidence' => ['level' => 'low', 'because' => []],
        ]);
    }
}
