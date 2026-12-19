<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence;

use App\Domain\Intelligence\ComparisonMode;
use App\Domain\Intelligence\StatisticsPanel;
use App\Domain\Intelligence\StatisticsRegistry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * A panel offers the comparison it can actually answer, and says why where it cannot.
 *
 * `ComparisonEngine` refuses a comparison over a snapshot source, which is right — stock has no
 * earlier period to be set beside. But the three inventory panels went on advertising the control
 * anyway, so every use of it on those cards was an error the owner had to discover by trying. The
 * panel now declares its own comparability from the same `FactSource::isSnapshot` the engine
 * refuses on, and carries the refusal sentence in both languages so the card can say it where the
 * control would have been.
 */
final class StatisticsPanelComparisonTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [, $first] = $this->seedCompanies();
        $this->user = $this->userWithEverything([$first->id]);
        Sanctum::actingAs($this->user);
    }

    #[Test]
    public function the_three_inventory_panels_declare_that_stock_cannot_be_compared(): void
    {
        foreach (['stock_by_warehouse', 'stock_by_product', 'stock_by_brand'] as $id) {
            $panel = StatisticsRegistry::get($id);

            self::assertFalse($panel->comparable(), "The panel '{$id}' still offers a comparison.");

            $note = $panel->comparisonNote();

            self::assertNotNull($note, "The panel '{$id}' refuses silently.");
            self::assertStringContainsString('not a flow', $note['en']);
            self::assertStringContainsString('what the balance was on a past date', $note['en']);
            self::assertNotSame('', $note['ar']);
        }
    }

    #[Test]
    public function a_flow_panel_is_still_offered_with_its_comparison(): void
    {
        $panel = StatisticsRegistry::get('collection_trend');

        self::assertTrue($panel->comparable());
        self::assertNull($panel->comparisonNote());
    }

    #[Test]
    public function the_workspace_payload_tells_the_screen_which_cards_can_be_compared(): void
    {
        $sections = $this->getJson('/api/v1/statistics')->assertOk()->json('data');

        $byId = [];

        foreach ($sections as $section) {
            foreach ($section['panels'] as $panel) {
                $byId[$panel['id']] = $panel;
            }
        }

        self::assertArrayHasKey('stock_by_warehouse', $byId);
        self::assertFalse($byId['stock_by_warehouse']['comparable']);
        self::assertNotNull($byId['stock_by_warehouse']['comparison_note']);
        self::assertNotNull($byId['stock_by_warehouse']['comparison_note_ar']);

        self::assertArrayHasKey('collection_trend', $byId);
        self::assertTrue($byId['collection_trend']['comparable']);
        self::assertNull($byId['collection_trend']['comparison_note']);
    }

    /**
     * The declaration and the engine are two statements of one fact, and the product is only
     * honest while they agree. Every panel the registry offers is asked for a comparison; a card
     * that declares itself comparable must not be refused one, and a card that declares itself
     * incomparable must be.
     */
    #[Test]
    public function no_panel_declares_a_comparison_the_engine_refuses_or_refuses_one_it_would_answer(): void
    {
        foreach (StatisticsRegistry::all() as $id => $panel) {
            $response = $this->getJson('/api/v1/statistics/panels/'.$id.'?'.http_build_query([
                'range' => 'custom',
                'start' => '2026-06-01',
                'end' => '2026-06-30',
                'compare' => ComparisonMode::PREVIOUS,
            ]));

            $refused = $response->status() === 422
                && is_array($response->json('errors'))
                && array_key_exists('compare', (array) $response->json('errors'));

            self::assertSame(
                ! $panel->comparable(),
                $refused,
                $this->mismatch($id, $panel, $response->status(), (string) $response->json('errors.compare.0')),
            );
        }
    }

    private function mismatch(string $id, StatisticsPanel $panel, int $status, string $detail): string
    {
        return $panel->comparable()
            ? "The panel '{$id}' declares itself comparable but the engine answered {$status}: {$detail}"
            : "The panel '{$id}' declares itself incomparable but the engine answered {$status} without refusing the comparison.";
    }
}
