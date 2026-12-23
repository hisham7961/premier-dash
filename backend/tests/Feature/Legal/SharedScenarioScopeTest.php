<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Simulation\LegalScenarioType;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\Permission;
use App\Models\User;
use App\Models\UserLegalEntityAccess;
use App\Models\WhatIfScenario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Sharing a scenario is not sharing the entity it is about.
 *
 * What somebody supposed about a legal entity, and the name they gave it, say something about that
 * entity to whoever can open them.
 */
final class SharedScenarioScopeTest extends TestCase
{
    use RefreshDatabase;

    private const PAGE = '/api/v1/legal/simulations';

    private LegalEntity $entity;

    private LegalEntity $other;

    private User $author;

    private User $colleague;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPermissions();
        $this->entity = $this->entityNamed('Falconry Holding');
        $this->other = $this->entityNamed('Saltmarsh Holding');
        $this->author = $this->planner();
        $this->colleague = $this->planner();
        $this->allow($this->author, $this->entity);
    }

    #[Test]
    public function a_shared_scenario_about_an_entity_is_not_there_for_whoever_does_not_reach_it(): void
    {
        $scenario = $this->scenario('Closing the free zone branch', $this->entity);
        $open = $this->scenario('A larger market', null);

        self::assertSame([$open->id], $this->listed($this->colleague));
        $refused = $this->actingAs($this->colleague)->getJson(self::PAGE."/{$scenario->id}")->assertNotFound();
        self::assertSame($this->getJson(self::PAGE.'/2000000000')->json(), $refused->json(), 'the refusal tells a scenario that is there from one that is not');
        $this->getJson(self::PAGE."/{$scenario->id}/outcome")->assertNotFound();

        $this->allow($this->colleague, $this->entity);
        self::assertEqualsCanonicalizing([$scenario->id, $open->id], $this->listed($this->colleague));
        $this->getJson(self::PAGE."/{$scenario->id}")->assertOk();
    }

    #[Test]
    public function a_question_that_names_two_entities_opens_only_for_a_reader_of_both(): void
    {
        $this->allow($this->colleague, $this->entity);
        $move = $this->scenario('Moving the lease', $this->entity, ['from_legal_entity_id' => $this->entity->id, 'to_legal_entity_id' => (string) $this->other->id]);
        self::assertSame([], $this->listed($this->colleague));

        $this->allow($this->colleague, $this->other);
        $this->actingAs($this->colleague->fresh())->getJson(self::PAGE.'?entities=all')->assertJsonPath('error', 'combined_scope_forbidden');
        $this->colleague->role->permissions()->syncWithoutDetaching(Permission::query()->where('key', Permissions::REPORTS_VIEW_COMBINED)->pluck('id'));
        $listed = $this->actingAs($this->colleague->fresh())->getJson(self::PAGE.'?entities=all')->assertOk()->json('data');
        self::assertSame([$move->id], array_column($listed, 'id'));
    }

    #[Test]
    public function the_author_loses_it_with_the_access_and_is_told_that_the_name_is_taken(): void
    {
        $scenario = $this->scenario('Closing the free zone branch', $this->entity);
        self::assertSame([$scenario->id], $this->listed($this->author));

        UserLegalEntityAccess::query()->update(['revoked_at' => now(), 'revoked_by' => $this->author->id, 'revoked_reason' => 'The review is finished']);
        self::assertSame([], $this->listed($this->author));

        $this->seedCompanies();
        $place = Jurisdiction::query()->create(['code' => 'AE', 'name' => 'United Arab Emirates', 'name_ar' => 'الإمارات العربية المتحدة', 'level' => 'country', 'country_code' => 'AE', 'coverage_status' => Jurisdiction::COVERAGE_UNKNOWN]);
        $this->actingAs($this->author->fresh())->postJson(self::PAGE, [
            'name' => $scenario->name, 'scenario_type' => LegalScenarioType::THRESHOLD_CROSSING,
            'legal_definition' => ['as_of' => '2026-12-01', 'jurisdiction_ids' => [$place->id], 'supposed_turnover' => '400000', 'currency' => 'KWD'],
        ])->assertUnprocessable()->assertJsonValidationErrorFor('name');
        self::assertSame($this->entity->id, (int) $scenario->newQueryWithoutScopes()->sole()->legal_entity_id, 'the scenario they can no longer open was overwritten');
    }

    /** @return list<int> */
    private function listed(User $reader): array
    {
        return array_column($this->actingAs($reader->fresh())->getJson(self::PAGE)->assertOk()->json('data'), 'id');
    }

    /** @param  array<string, mixed>  $asks */
    private function scenario(string $name, ?LegalEntity $about, array $asks = []): WhatIfScenario
    {
        return WhatIfScenario::query()->create([
            'user_id' => $this->author->id, 'name' => $name, 'shared' => true, 'definition' => ['base' => [], 'levers' => []], 'legal_scenario_type' => 'growth',
            'legal_definition' => ['as_of' => '2026-12-01', 'jurisdiction_ids' => [], ...$asks], 'legal_definition_version' => 1, 'legal_entity_id' => $about?->id,
        ]);
    }

    private function planner(): User
    {
        return $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_ENTITIES, Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE, Permissions::TAX_VIEW_EXPOSURE, Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_SIMULATIONS], []);
    }

    private function entityNamed(string $name): LegalEntity
    {
        return LegalEntity::query()->withoutLegalEntityScope()->create(['name' => $name, 'country_code' => 'KW']);
    }

    private function allow(User $user, LegalEntity $entity): void
    {
        UserLegalEntityAccess::query()->create([
            'user_id' => $user->id, 'legal_entity_id' => $entity->id, 'granted_by' => $user->id, 'kind' => 'advisor',
            'purpose' => 'To plan the coming year with the group', 'expires_at' => now()->addMonth(),
        ]);
    }
}
