<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\GroupView;
use App\Domain\Access\Permissions;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\LegalEntity;
use App\Models\LegalEntityCompany;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\NothingSoldBefore;
use Tests\TestCase;

/**
 * Reading several legal persons together is asked for, allowed and written down.
 *
 * It never reaches one the reader was not granted. What it adds is one answer over companies that
 * keep separate books, which is why it is an authority of its own.
 */
final class GroupViewTest extends TestCase
{
    use RefreshDatabase;

    private const ENTITIES = '/api/v1/legal/entities';

    private LegalEntity $one;

    private LegalEntity $other;

    private Company $first;

    private Company $second;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPermissions();
        [, $this->first, $this->second] = $this->seedCompanies();
        $this->one = $this->entityOf($this->first, 'Northern Entity');
        $this->other = $this->entityOf($this->second, 'Southern Entity');
    }

    #[Test]
    public function naming_several_entities_or_all_of_them_costs_the_permission_to_combine(): void
    {
        $reader = $this->reader([Permissions::LEGAL_VIEW]);
        $asks = [
            'entities=all', 'entities=ALL', 'entities='.$this->one->id.','.$this->other->id,
            'entities[]='.$this->one->id.'&entities[]='.$this->other->id,
            // Numbers nobody ever used are refused in the same words, so the refusal counts nothing.
            'entities=900001,900002',
        ];
        $answers = [];

        foreach ($asks as $ask) {
            $answer = $this->actingAs($reader)->getJson(self::ENTITIES.'?'.$ask);
            $answer->assertForbidden()->assertJsonPath('error', 'combined_scope_forbidden');
            $answers[] = $answer->json();
        }

        self::assertCount(1, array_unique($answers, SORT_REGULAR));
        self::assertSame(0, AuditLog::query()->where('action', GroupView::TAKEN)->count(), 'a refusal is not a view');

        // One at a time costs nothing more than being allowed to look.
        foreach ([$this->one, $this->other] as $entity) {
            $this->actingAs($reader)->getJson(self::ENTITIES.'?entities='.$entity->id)->assertOk()
                ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $entity->id);
        }

        $this->actingAs($reader)->getJson(self::ENTITIES)->assertOk()->assertJsonCount(1, 'data');
    }

    #[Test]
    public function a_group_view_is_written_down_once_with_the_entities_it_covered(): void
    {
        $reader = $this->reader([Permissions::LEGAL_VIEW, Permissions::REPORTS_VIEW_COMBINED]);

        $this->actingAs($reader)->getJson(self::ENTITIES.'?entities=all')->assertOk()->assertJsonCount(2, 'data');
        $this->actingAs($reader)->getJson('/api/v1/legal/obligations?entities='.$this->other->id.','.$this->one->id)->assertOk();

        $row = AuditLog::query()->where('action', GroupView::TAKEN)->sole();
        self::assertSame((int) $reader->id, (int) $row->user_id);
        self::assertSame([(int) $this->one->id, (int) $this->other->id], $row->context['legal_entity_ids']);
        // Several companies' trail at once is nobody's trail in particular.
        self::assertNull($row->company_id);

        // The same look an hour later is another look.
        $this->travel(61)->minutes();
        $this->actingAs($reader)->getJson(self::ENTITIES.'?entities=all')->assertOk();
        self::assertSame(2, AuditLog::query()->where('action', GroupView::TAKEN)->count());
    }

    #[Test]
    public function a_group_view_reaches_nothing_its_reader_was_not_granted_one_by_one(): void
    {
        $reader = $this->userWith([Permissions::LEGAL_VIEW, Permissions::REPORTS_VIEW_COMBINED], [$this->first->id]);

        foreach (['entities=all', 'entities='.$this->one->id.','.$this->other->id] as $ask) {
            $this->actingAs($reader)->getJson(self::ENTITIES.'?'.$ask)->assertOk()
                ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $this->one->id)->assertDontSee('Southern Entity');
        }

        self::assertSame(0, AuditLog::query()->where('action', GroupView::TAKEN)->count(), 'one entity is not a group');
        $this->actingAs($reader)->getJson(self::ENTITIES.'/'.$this->other->id.'?entities=all')->assertNotFound();
    }

    #[Test]
    public function several_companies_selected_in_the_legal_centre_is_a_group_view_as_well(): void
    {
        $reader = $this->reader([Permissions::LEGAL_VIEW, Permissions::REPORTS_VIEW_COMBINED]);

        // About one of them, whatever else is selected.
        $this->actingAs($reader)->getJson(self::ENTITIES.'/'.$this->one->id.'?companies=all')->assertOk();
        self::assertSame(0, AuditLog::query()->where('action', GroupView::TAKEN)->count());

        $this->actingAs($reader)->getJson(self::ENTITIES.'?companies=all')->assertOk()->assertJsonCount(2, 'data');
        self::assertSame(1, AuditLog::query()->where('action', GroupView::TAKEN)->count());
    }

    /** @param  list<string>  $permissions */
    private function reader(array $permissions): User
    {
        return $this->userWith($permissions, [$this->first->id, $this->second->id]);
    }

    private function entityOf(Company $company, string $name): LegalEntity
    {
        /** @var LegalEntity $entity */
        $entity = LegalEntity::query()->withoutLegalEntityScope()->create(['name' => $name, 'country_code' => 'KW']);

        LegalEntityCompany::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id, 'company_id' => $company->id, 'odoo_connection_id' => $company->odoo_connection_id,
            'link_state' => LegalEntityCompany::VERIFIED, 'verified_by' => $this->userWith([], [], true)->id, 'verified_at' => now(),
        ]);
        NothingSoldBefore::of((int) $entity->id);

        return $entity;
    }
}
