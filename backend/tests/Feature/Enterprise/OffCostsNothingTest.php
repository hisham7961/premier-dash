<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise;

use App\Domain\Access\Permissions as P;
use App\Domain\Dashboards\WidgetKind;
use App\Domain\Intelligence\FactSource;
use App\Domain\Intelligence\MetricDefinition;
use App\Domain\Intelligence\MetricRegistry;
use App\Models\EnterpriseSwitchRow;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\CountsWhatIsAsked;
use Tests\Support\EnterpriseWorld;
use Tests\TestCase;

/** What the connectivity center costs whoever does not use it, counted in questions to the database. */
final class OffCostsNothingTest extends TestCase
{
    use CountsWhatIsAsked;
    use EnterpriseWorld;
    use RefreshDatabase;

    private const array ASKED = ['/api/v1/auth/me', '/api/v1/legal/inbox', '/api/v1/legal/tasks', '/api/v1/legal/approvals', '/api/v1/search?q=margin', '/api/v1/dashboard', '/api/v1/notifications'];

    private const array TABLES = ['enterprise_', 'connect_', 'fabric_'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeTime();
        $this->openTheEnterprise([P::DASHBOARD_VIEW, P::LEGAL_VIEW]);
        $this->sources($this->ours);
    }

    #[Test]
    public function turned_off_with_sources_in_it_no_page_asks_for_anything_of_it(): void
    {
        self::assertSame(['enterprise_switches'], $this->ofTheCenter('/api/v1/auth/me', ...self::TABLES), 'on, it is asked who may open what');
        $this->turnTheEnterprise(false);

        foreach (self::ASKED as $address) {
            self::assertSame([], $this->ofTheCenter($address, ...self::TABLES), $address);
        }
    }

    /** Every list an older page offers something out of, for somebody who holds what each asks for. */
    #[Test]
    public function turned_off_for_all_or_for_every_company_of_the_reader_no_older_page_has_a_word_of_it(): void
    {
        $reader = $this->userWith([P::ENTERPRISE_VIEW, P::ENTERPRISE_VIEW_COMMERCE, P::DASHBOARD_VIEW, P::LEGAL_VIEW, P::REPORTS_VIEW, P::REPORTS_EXPORT, P::LEGAL_MANAGE_SETTINGS], [$this->books['ours']->id]);
        $kinds = fn (): array => array_column($this->callAs($reader, 'GET', '/api/v1/dashboards/catalogue')->assertOk()->json('data.widgets'), 'key');
        $figures = fn (): array => $this->callAs($reader, 'GET', '/api/v1/analytics/metrics')->assertOk()->json('meta');
        self::assertContains(WidgetKind::ENTERPRISE_VIEW, $kinds());
        self::assertArrayHasKey('told_facts', $figures()['drilldowns']);
        self::assertGreaterThan(0, $figures()['permitted']);

        foreach ([$this->ours, null] as $off) {
            $this->turnTheEnterprise(false, $off);

            foreach (['/api/v1/dashboards/catalogue', '/api/v1/dashboards', '/api/v1/legal/approvals', '/api/v1/legal/settings', '/api/v1/legal/inbox', '/api/v1/reports', '/api/v1/analytics/metrics', '/api/v1/notifications'] as $address) {
                $said = json_encode($this->callAs($reader, 'GET', $address)->assertOk()->json(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
                self::assertDoesNotMatchRegularExpression('/enterprise[._]|connectivity|مركز التكاملات/iu', $said, $address);
            }

            self::assertSame(array_values(array_diff(WidgetKind::all(), [WidgetKind::ENTERPRISE_VIEW])), $kinds());
            self::assertSame(0, $figures()['permitted']);
        }
    }

    /** Nobody is offered a figure, or a way to divide one, that only a connected source could answer. */
    #[Test]
    public function turned_off_the_figures_to_choose_from_are_those_of_the_books(): void
    {
        $offered = fn (): array => [
            'figures' => array_filter(array_column($this->callAs($this->owner, 'GET', '/api/v1/analytics/metrics')->assertOk()->json('data'), 'source', 'id'), FactSource::isTold(...)),
            'ways' => array_values(array_intersect(array_column($this->callAs($this->owner, 'GET', '/api/v1/analytics/dimensions')->assertOk()->json('data'), 'id'), ['campaign', 'store_channel', 'carrier'])),
            'of a budget' => array_values(array_intersect(array_column($this->callAs($this->owner, 'GET', '/api/v1/budgets/measures')->assertOk()->json('data.measures'), 'measure'), ['ad_spend'])),
            'of a paper' => array_values(array_intersect($this->callAs($this->owner, 'GET', "/api/v1/strategy/companies/{$this->ours->id}/opportunities/papers/choices")->assertOk()->json('data.metrics'), ['ad_spend'])),
            'of a widget' => array_values(array_intersect(array_column($this->callAs($this->owner, 'GET', '/api/v1/dashboards/catalogue')->assertOk()->json('data.dimensions'), 'id'), ['campaign', 'store_channel', 'carrier'])),
        ];
        $on = $offered();
        self::assertArrayHasKey('subscribers', $on['figures']);
        self::assertEqualsCanonicalizing(['campaign', 'store_channel', 'carrier'], $on['ways']);
        self::assertSame($on['ways'], $on['of a widget']);
        self::assertSame([['ad_spend'], ['ad_spend']], [$on['of a budget'], $on['of a paper']]);

        $this->turnTheEnterprise(false);
        self::assertSame(['figures' => [], 'ways' => [], 'of a budget' => [], 'of a paper' => [], 'of a widget' => []], $offered());
        self::assertSame(count(array_filter(MetricRegistry::all(), static fn (MetricDefinition $one): bool => ! FactSource::isTold($one->source))), $this->callAs($this->owner, 'GET', '/api/v1/analytics/metrics')->json('meta.of'));
    }

    #[Test]
    public function on_a_page_that_is_not_of_it_asks_one_thing_however_many_companies_there_are(): void
    {
        $each = fn (): array => array_map(fn (string $address): int => count($this->statements($address)), self::ASKED);
        $few = $each();
        self::assertSame(['enterprise_switches'], $this->ofTheCenter('/api/v1/dashboard', ...self::TABLES), 'its figures may be about a company with no books, so it asks once which those are');

        foreach ([$this->twoBooks, $this->planned] as $company) {
            $this->turnTheEnterprise(true, $company);
            $this->sources($company);
        }

        self::assertSame(5, EnterpriseSwitchRow::query()->withoutLegalEntityScope()->where('is_on', true)->count());
        self::assertSame($few, $each());
    }
}
