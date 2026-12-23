<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Models\Company;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\User;
use App\Models\UserLegalEntityAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\LinksALegalEntity;
use Tests\Support\WritesDatedLegalRecords;
use Tests\TestCase;

/**
 * The country, the activity and the day that narrow every register of the legal center.
 *
 * A country is chosen as a whole, so what lies in one of its parts belongs to it: a case in a free
 * zone of an emirate is a case in the country, and a reader who asked for the country and did not
 * see it would take it for one that does not exist.
 */
final class LegalViewTest extends TestCase
{
    use LinksALegalEntity;
    use RefreshDatabase;
    use WritesDatedLegalRecords;

    private Company $company;

    private LegalEntity $entity;

    private Jurisdiction $kuwait;

    private Jurisdiction $country;

    private Jurisdiction $emirate;

    private Jurisdiction $zone;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-22 09:00:00');
        $this->seedPermissions();
        [, $this->company] = $this->seedCompanies();
        $this->kuwait = $this->place('KW', 'country', 'Kuwait');
        $this->country = $this->place('AE', 'country', 'United Arab Emirates');
        $this->emirate = $this->place('AE-DU', 'emirate', 'Dubai', $this->country);
        $this->zone = $this->place('AE-DU-EX', 'free_zone', 'Example Free Zone', $this->emirate);
        $this->entity = $this->legalEntity($this->company, ['jurisdiction_id' => $this->emirate->id]);
    }

    private function place(string $code, string $level, string $name, ?Jurisdiction $in = null): Jurisdiction
    {
        return Jurisdiction::query()->create([
            'code' => $code, 'level' => $level, 'country_code' => substr($code, 0, 2), 'name' => $name, 'name_ar' => $name.' (ع)',
            'parent_id' => $in?->id, 'coverage_status' => Jurisdiction::COVERAGE_UNKNOWN,
        ]);
    }

    private function reader(): User
    {
        $reader = $this->userWith([Permissions::LEGAL_VIEW, Permissions::FINANCE_VIEW], [$this->company->id]);
        UserLegalEntityAccess::query()->create(['user_id' => $reader->id, 'legal_entity_id' => $this->entity->id]);

        return $reader;
    }

    #[Test]
    public function a_place_holds_everything_inside_it_however_deep_and_nothing_beside_it(): void
    {
        $within = static function (Jurisdiction $place): array {
            $ids = Jurisdiction::idsWithin((int) $place->id);
            sort($ids);

            return $ids;
        };

        $this->assertSame([(int) $this->country->id, (int) $this->emirate->id, (int) $this->zone->id], $within($this->country));
        $this->assertSame([(int) $this->emirate->id, (int) $this->zone->id], $within($this->emirate));
        $this->assertSame([(int) $this->kuwait->id], $within($this->kuwait));
    }

    #[Test]
    public function a_register_asked_for_a_country_answers_with_its_parts_too(): void
    {
        $case = $this->matter($this->entity, ['jurisdiction_id' => $this->zone->id]);
        $reader = $this->reader();
        $cases = fn (Jurisdiction $place): array => array_column(
            $this->actingAs($reader)->getJson("/api/v1/legal/entities/{$this->entity->id}/cases?jurisdiction_id={$place->id}")->assertOk()->json('data'),
            'id',
        );

        $this->assertSame([(int) $case->id], $cases($this->country));
        $this->assertSame([(int) $case->id], $cases($this->emirate));
        $this->assertSame([], $cases($this->kuwait));
    }

    #[Test]
    public function what_leads_the_risk_page_is_counted_over_the_same_place_as_its_list(): void
    {
        $this->risk($this->entity, null, ['jurisdiction_id' => $this->zone->id]);
        $reader = $this->reader();
        $squares = fn (Jurisdiction $place): int => (int) collect($this->actingAs($reader)
            ->getJson("/api/v1/legal/entities/{$this->entity->id}/risk-heatmap?from=2026-01-01&to=2026-12-31&open=1&jurisdiction_id={$place->id}")
            ->assertOk()->json('data.cells'))->sum('count');

        $this->assertSame(1, $squares($this->country));
        $this->assertSame(0, $squares($this->kuwait));
    }

    #[Test]
    public function the_places_the_reader_has_something_in_are_marked_with_the_country_they_are_in(): void
    {
        $answer = $this->actingAs($this->reader())->getJson('/api/v1/legal/choices/view')->assertOk()->json('data');
        $own = array_column($answer['places'], 'is_yours', 'name');

        $this->assertSame(
            ['Dubai' => true, 'Example Free Zone' => false, 'Kuwait' => false, 'United Arab Emirates' => true],
            array_intersect_key($own, array_flip(['Dubai', 'Example Free Zone', 'Kuwait', 'United Arab Emirates'])),
        );
        $this->assertNotSame([], $answer['activities']);
        $this->assertSame(['code', 'label', 'label_ar'], array_keys($answer['activities'][0]));
    }

    #[Test]
    public function an_entity_nobody_let_the_reader_into_marks_no_place_as_theirs(): void
    {
        [, $other] = $this->seedCompanies();
        $this->legalEntity($other, ['jurisdiction_id' => $this->kuwait->id]);

        $own = array_column($this->actingAs($this->reader())->getJson('/api/v1/legal/choices/view')->assertOk()->json('data.places'), 'is_yours', 'name');

        $this->assertFalse($own['Kuwait']);
    }
}
