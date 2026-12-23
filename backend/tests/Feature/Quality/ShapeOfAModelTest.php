<?php

declare(strict_types=1);

namespace Tests\Feature\Quality;

use App\Domain\Odoo\ModelRegistry;
use App\Domain\Quality\Checks\SourceSchemaChanges;
use App\Domain\Quality\Finding;
use App\Domain\Quality\QualityScope;
use App\Models\Company;
use App\Models\OdooConnection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * What an Odoo that changed under the mirror is said to have changed, and on which day.
 *
 * The day is what ties it to an upgrade somebody remembers, so it is the day the business had, written the
 * way a day is written in either language.
 */
final class ShapeOfAModelTest extends TestCase
{
    use RefreshDatabase;

    private OdooConnection $connection;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$this->connection, $this->company] = $this->seedCompanies();
        Carbon::setTestNow('2026-11-20 09:00:00');
    }

    #[Test]
    public function a_field_this_platform_reads_that_has_gone_is_a_discrepancy_on_the_day_the_business_had(): void
    {
        $gone = ModelRegistry::allFields('account.move')[0];

        // Late in the evening by the clock of the server, and already the next day in Kuwait.
        $this->changed('account.move', '2026-11-04 22:30:00+00', gone: [$gone, 'x_studio_nobody_reads'], came: []);

        [$finding] = $this->found();

        self::assertSame(Finding::HIGH, $finding->severity);
        self::assertSame('فقد account.move حقولاً تقرؤها هذه المنصة، وعددها 1', $finding->title['ar']);
        self::assertStringContainsString('Gone since 5 November 2026: '.$gone.'.', $finding->detail['en']);
        self::assertStringContainsString('غاب منذ 5 نوفمبر 2026: '.$gone.'.', $finding->detail['ar']);
        self::assertStringNotContainsString('x_studio_nobody_reads', $finding->detail['en'], 'a field nothing here reads costs no figure');
        self::assertSame([$gone], $finding->evidence['fields_this_platform_needs_that_went']);
    }

    #[Test]
    public function fields_nothing_here_reads_are_only_noted_with_their_day(): void
    {
        $this->changed('account.move', '2026-11-04 22:30:00+00', gone: ['x_studio_nobody_reads'], came: ['x_studio_new']);

        [$finding] = $this->found();

        self::assertSame(Finding::LOW, $finding->severity);
        self::assertSame('account.move changed shape on 5 November 2026', $finding->title['en']);
        self::assertSame('تغيّر شكل account.move في 5 نوفمبر 2026', $finding->title['ar']);
    }

    #[Test]
    public function what_changed_long_ago_and_worked_since_is_no_finding(): void
    {
        $this->changed('account.move', '2026-05-04 22:30:00+00', gone: ['x_studio_nobody_reads'], came: []);

        self::assertSame([], $this->found());
    }

    /**
     * @param  list<string>  $gone
     * @param  list<string>  $came
     */
    private function changed(string $model, string $at, array $gone, array $came): void
    {
        DB::table('odoo_capabilities')->insert([
            'odoo_connection_id' => $this->connection->id,
            'model' => $model,
            'available' => true,
            'readable' => true,
            'probed_at' => '2026-11-19 03:00:00',
            'shape_changed_at' => $at,
            'shape_change' => json_encode(['appeared' => $came, 'disappeared' => $gone, 'fields_before' => 100, 'fields_now' => 100 - count($gone) + count($came)], JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /** @return list<Finding> without the remark that nothing changed */
    private function found(): array
    {
        $scope = QualityScope::of($this->userWithEverything(), [$this->company->id]);

        return array_values(array_filter(
            (new SourceSchemaChanges)->run($scope),
            static fn (Finding $finding): bool => isset($finding->evidence['model']),
        ));
    }
}
