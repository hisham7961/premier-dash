<?php

declare(strict_types=1);

namespace Tests\Feature\Dashboards;

use App\Domain\Access\Permissions;
use App\Domain\Dashboards\DashboardRenderer;
use App\Domain\Dashboards\WidgetKind;
use App\Models\Company;
use App\Models\LegalObligation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\RecordsALegalEntity;
use Tests\Support\WritesDatedLegalRecords;
use Tests\TestCase;

/**
 * The legal panel of a dashboard: what it says is the control tower's own answer, it reaches the
 * reader's companies and no others, and somebody without the permission is refused in its place.
 */
final class LegalWidgetTest extends TestCase
{
    use RecordsALegalEntity;
    use RefreshDatabase;
    use WritesDatedLegalRecords;

    private const BRIEF = '/api/v1/legal/control-tower/brief';

    private Company $first;

    private Company $second;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [, $this->first, $this->second] = $this->seedCompanies();
    }

    #[Test]
    public function a_saved_dashboard_keeps_the_legal_panel_and_draws_it_from_the_registry(): void
    {
        $reader = $this->userWithEverything([$this->first->id]);

        $id = $this->actingAs($reader)->postJson('/api/v1/dashboards', [
            'name' => 'Mine',
            'widgets' => [['id' => 'w1', 'kind' => WidgetKind::LEGAL_STANDING, 'width' => 2, 'height' => 1, 'source' => 'targets']],
        ])->assertCreated()->json('data.id');

        $this->actingAs($reader)->getJson("/api/v1/dashboards/{$id}")->assertOk()
            ->assertJsonPath('data.widgets.0.kind', WidgetKind::LEGAL_STANDING);

        $this->actingAs($reader)->getJson("/api/v1/dashboards/{$id}/render")->assertOk()
            ->assertJsonPath('data.widgets.0.state', DashboardRenderer::PANEL)
            // Where it leads is the registry's word and never the layout's.
            ->assertJsonPath('data.widgets.0.source', 'legal.control-tower')
            ->assertJsonPath('data.widgets.0.companies', [$this->first->id]);
    }

    #[Test]
    public function a_reader_without_the_permission_is_refused_in_the_panels_own_place(): void
    {
        $author = $this->userWithEverything([$this->first->id]);
        $id = $this->actingAs($author)->postJson('/api/v1/dashboards', [
            'name' => 'Shared',
            'widgets' => [
                ['id' => 'w1', 'kind' => WidgetKind::KPI, 'metrics' => ['revenue']],
                ['id' => 'w2', 'kind' => WidgetKind::LEGAL_STANDING],
            ],
        ])->assertCreated()->json('data.id');
        // A new one is nobody else's until its author says so.
        $this->actingAs($author)->patchJson("/api/v1/dashboards/{$id}", ['shared' => true])->assertOk()->assertJsonPath('data.shared', true);

        $reader = $this->userWith([Permissions::DASHBOARD_VIEW, Permissions::SALES_VIEW], [$this->first->id]);
        $widgets = collect($this->actingAs($reader)->getJson("/api/v1/dashboards/{$id}/render")->assertOk()->json('data.widgets'))->keyBy('id');

        self::assertSame(DashboardRenderer::OK, $widgets['w1']['state']);
        self::assertSame(DashboardRenderer::NOT_PERMITTED, $widgets['w2']['state']);
        self::assertArrayNotHasKey('source', $widgets['w2']);
        $this->actingAs($reader)->getJson(self::BRIEF)->assertForbidden();
    }

    #[Test]
    public function the_short_answer_is_the_control_towers_own(): void
    {
        $entity = $this->entityOf($this->first);
        $place = $this->placeOnTheMap('KW', 'KW');
        $this->duty($entity, $place, null, null, ['compliance_status' => LegalObligation::NON_COMPLIANT]);
        $reader = $this->readerOf($this->first);

        $whole = $this->actingAs($reader)->getJson('/api/v1/legal/control-tower')->assertOk()->json('data');
        $brief = $this->actingAs($reader)->getJson(self::BRIEF)->assertOk()->json('data');

        self::assertSame(1, $brief['companies']);
        // One confirmed breach is said, and above a share that could not be given at all.
        self::assertSame('One breach is confirmed.', $brief['confirmed']['en']);
        self::assertSame(count($whole['confirmed_critical']['items']), 1);
        self::assertSame($whole['figures']['compliance_score']['state'], $brief['met']['state']);
        self::assertNull($brief['none'], 'nothing is said to be in order beside a confirmed breach');
        self::assertSame(
            array_column(array_slice($whole['attention']['rows'], 0, 4), 'key'),
            array_column($brief['rows'], 'key'),
        );
    }

    #[Test]
    public function it_says_nothing_of_a_company_the_reader_does_not_hold(): void
    {
        $theirs = $this->entityOf($this->second, ['name' => 'Not Theirs']);
        $this->duty($theirs, $this->placeOnTheMap('AE'), null, null, ['compliance_status' => LegalObligation::NON_COMPLIANT]);
        $reader = $this->readerOf($this->first);

        $brief = $this->actingAs($reader)->getJson(self::BRIEF)->assertOk()->json('data');
        self::assertSame(0, $brief['companies']);
        self::assertNull($brief['confirmed']);
        self::assertSame([], $brief['rows']);

        // Asked for by name it is answered with nothing, as any other number nobody let them into is.
        $asked = $this->actingAs($reader)->getJson(self::BRIEF.'?entities[]='.$theirs->id)->assertOk();
        self::assertSame([0, []], [$asked->json('data.companies'), $asked->json('data.rows')]);
        self::assertStringNotContainsString('Not Theirs', (string) $asked->getContent());
    }
}
