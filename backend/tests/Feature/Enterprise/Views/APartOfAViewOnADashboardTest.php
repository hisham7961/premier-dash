<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Views;

use App\Domain\Dashboards\DashboardRenderer;
use App\Domain\Dashboards\WidgetKind;
use App\Domain\Enterprise\Views\Own\SourcesToday;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\EnterpriseWorld;
use Tests\TestCase;

/** A dashboard keeps which part of which page it shows. What stands in it is asked of the center, by whoever reads it. */
final class APartOfAViewOnADashboardTest extends TestCase
{
    use EnterpriseWorld;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheEnterprise();
    }

    #[Test]
    public function the_page_and_its_part_are_kept_and_where_it_leads_is_the_registrys_word(): void
    {
        $widget = ['id' => 'w1', 'kind' => WidgetKind::ENTERPRISE_VIEW, 'view' => SourcesToday::KEY, 'block' => 'sources', 'source' => 'targets', 'companies' => [999]];
        $id = $this->actingAs($this->owner)->postJson('/api/v1/dashboards', ['name' => 'Mine', 'widgets' => [$widget]])->assertCreated()->json('data.id');

        $drawn = $this->getJson("/api/v1/dashboards/{$id}/render")->assertOk()
            ->assertJsonPath('data.widgets.0.state', DashboardRenderer::PANEL)->assertJsonPath('data.widgets.0.source', 'enterprise.view')
            ->assertJsonPath('data.widgets.0.view', SourcesToday::KEY)->assertJsonPath('data.widgets.0.block', 'sources');
        $this->assertNotContains(999, $drawn->json('data.widgets.0.companies'));
        $this->patchJson("/api/v1/dashboards/{$id}", ['widgets' => [['id' => 'w1', 'kind' => WidgetKind::ENTERPRISE_VIEW]]])->assertOk();
        $this->getJson("/api/v1/dashboards/{$id}/render")->assertJsonPath('data.widgets.0.view', null);
    }

    #[Test]
    public function what_is_no_name_of_a_page_is_refused_and_whoever_may_not_open_the_center_is_told_that(): void
    {
        foreach ([['view' => '../../admin'], ['view' => 'tower'], ['view' => ['a']], ['view' => SourcesToday::KEY, 'block' => 'a b']] as $wrong) {
            $this->actingAs($this->owner)->postJson('/api/v1/dashboards', ['name' => 'Mine', 'widgets' => [['id' => 'w1', 'kind' => WidgetKind::ENTERPRISE_VIEW, ...$wrong]]])->assertUnprocessable();
        }

        $id = $this->postJson('/api/v1/dashboards', ['name' => 'Shared', 'widgets' => [['id' => 'w1', 'kind' => WidgetKind::ENTERPRISE_VIEW, 'view' => SourcesToday::KEY, 'block' => 'sources']]])->assertCreated()->json('data.id');
        $this->patchJson("/api/v1/dashboards/{$id}", ['shared' => true])->assertOk();
        $without = $this->userWith(['dashboard.view'], [$this->books['ours']->id]);
        $this->actingAs($without)->getJson("/api/v1/dashboards/{$id}/render")->assertOk()->assertJsonPath('data.widgets.0.state', DashboardRenderer::NOT_PERMITTED)->assertJsonMissingPath('data.widgets.0.view');
    }
}
