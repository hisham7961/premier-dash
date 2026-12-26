<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence;

use App\Domain\Access\CompanyContext;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Intelligence\AnalyticsQuery;
use App\Domain\Intelligence\InvalidAnalyticsQuery;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Intelligence\QueryEngine;
use App\Domain\Intelligence\ResultRow;
use App\Domain\Money\Money;
use App\Models\Company;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AiEvaluationCorpus;
use Tests\TestCase;

/**
 * Every figure of the release before, over the same invented books, is what that release gave: a month whole and by
 * company, half a year month by month, in two currencies, and in every way it can be divided.
 *
 * `older/figures.json` was written by the release before, on the day this test stands at. A figure that is meant to
 * change is changed there by hand, with the reason beside the commit.
 */
final class EveryOlderFigureIsWhatItWasTest extends TestCase
{
    use RefreshDatabase;

    private const string DAY = '2026-06-15T09:00:00+03:00';

    private User $owner;

    #[Test]
    public function to_the_last_digit(): void
    {
        $before = json_decode((string) file_get_contents(__DIR__.'/older/figures.json'), true, 512, JSON_THROW_ON_ERROR);
        $now = $this->figures(array_keys($before));

        self::assertGreaterThan(80, count($before));

        foreach ($before as $id => $was) {
            self::assertSame($was, $now[$id], "'{$id}' is another figure than in the release before");
        }
    }

    /**
     * @param  list<string>  $ids
     * @return array<string, array<string, mixed>>
     */
    private function figures(array $ids): array
    {
        $this->travelTo(CarbonImmutable::parse(self::DAY));
        $this->seedPermissions();
        [$connection, $alpha, $beta] = $this->seedCompanies();
        AiEvaluationCorpus::seed($connection->id, ['alpha' => $alpha, 'beta' => $beta]);
        $this->owner = User::factory()->create(['is_owner' => true]);
        $scope = app(CompanyContext::class)->resolve($this->owner, Company::query()->withoutGlobalScopes()->orderBy('id')->pluck('id')->map(intval(...))->all());
        $month = DateRange::of('2026-05-01', '2026-05-31', 'custom');
        $half = DateRange::of('2026-01-01', '2026-06-15', 'custom');
        $told = [];

        foreach ($ids as $id) {
            $definition = MetricRegistry::get($id);
            $told[$id] = [
                'may' => $this->ask([$id], MetricContext::from($scope, $month, 'KWD')),
                'may_in_dollars' => $this->ask([$id], MetricContext::from($scope, $month, 'USD')),
            ];

            foreach ($definition->supportedDimensions() as $dimension) {
                $rows = $this->orWhyNot([$id], MetricContext::from($scope, $half, 'KWD'), ['dimensions' => [$dimension]]);
                // A label of a day or an amount is read where the figure is read; here only that nothing moved.
                $told[$id]['by'][$dimension] = count($rows).' '.substr(hash('sha256', json_encode($rows, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)), 0, 16);
            }

            $told[$id]['months'] = $this->orWhyNot([$id], MetricContext::from($scope, $half, 'KWD'), ['grain' => 'month']);
        }

        return $told;
    }

    /**
     * What cannot be divided so was refused before and is refused now.
     *
     * @param  list<string>  $metrics
     * @param  array<string, mixed>  $how
     * @return list<string>
     */
    private function orWhyNot(array $metrics, MetricContext $context, array $how): array
    {
        try {
            return $this->ask($metrics, $context, $how);
        } catch (InvalidAnalyticsQuery|\InvalidArgumentException $refused) {
            return [class_basename($refused)];
        }
    }

    /**
     * @param  list<string>  $metrics
     * @param  array<string, mixed>  $how
     * @return list<string>
     */
    private function ask(array $metrics, MetricContext $context, array $how = []): array
    {
        $query = AnalyticsQuery::fromArray(['metrics' => $metrics, 'sort' => $how === [] || isset($how['grain']) ? null : 'label', ...$how], $this->owner, $context->range);
        $answer = app(QueryEngine::class)->run($query, $context);

        return array_map(
            static fn (ResultRow $row): string => implode('|', [...array_map(strval(...), array_values($row->labels)), (string) $row->bucket, ...array_map(self::told(...), $row->metrics)]),
            $answer->rows,
        );
    }

    private static function told(Metric $figure): string
    {
        return $figure->state.':'.($figure->value instanceof Money ? $figure->value->amount.' '.$figure->value->currency : (string) $figure->value).':'.$figure->reason;
    }
}
