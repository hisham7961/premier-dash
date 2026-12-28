<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Treasury;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Money\Money;
use App\Models\FabricCase;
use Illuminate\Support\Facades\DB;

/** Cases of one kind that nobody settled yet, the one due first standing first. */
final class OpenCases
{
    public const MOST = 1_000;

    /**
     * One of a whole day stands for all of its things and says how many they are. There are never more than `MOST`, and
     * whoever shows as many has to say that there can be others.
     *
     * @param  non-empty-list<int>  $companies
     * @param  bool  $areOfDays  only those of whole days
     * @return list<array{id: int, company: int, source: int, from: string, key: string, state: string, reason: string, day: ?string, due: ?string, counted: ?int, expected: Metric, observed: Metric, left: Metric}>
     */
    public static function of(array $companies, string $kind, bool $areOfDays = false): array
    {
        return self::ofKinds($companies, [$kind], $areOfDays)[$kind];
    }

    /**
     * The same of several kinds, up to `MOST` of each.
     *
     * @param  non-empty-list<int>  $companies
     * @param  list<string>  $kinds
     * @param  bool  $areOfDays  only those of whole days
     * @return array<string, list<array{id: int, company: int, source: int, from: string, key: string, state: string, reason: string, day: ?string, due: ?string, counted: ?int, expected: Metric, observed: Metric, left: Metric}>> by kind
     */
    public static function ofKinds(array $companies, array $kinds, bool $areOfDays = false): array
    {
        $each = FabricCase::query()->whereIn('legal_entity_id', $companies)->whereIn('kind', $kinds)->whereIn('state', ['open', 'reopened', 'explained'])->when($areOfDays, static fn ($some) => $some->whereNotNull('counted'))
            ->select(['id', 'legal_entity_id', 'connect_source_id', 'kind', 'about_key', 'currency', 'expected', 'observed', 'difference', 'state', 'reason', 'on_day', 'due_on', 'counted'])
            ->selectRaw('row_number() over (partition by kind order by due_on nulls last, id) as place')->toBase();

        return array_replace(array_fill_keys($kinds, []), DB::query()->fromSub($each, 'c')->leftJoin('connect_sources as s', static fn ($its) => $its->on('s.id', '=', 'c.connect_source_id')->on('s.legal_entity_id', '=', 'c.legal_entity_id'))
            ->where('c.place', '<=', self::MOST)->orderBy('c.kind')->orderBy('c.place')->get(['c.*', 's.name as its_name'])
            ->groupBy('kind')->map(static fn ($its): array => $its->map(static function (object $one): array {
                $told = static fn (mixed $amount): Metric => $amount === null ? Metric::unavailable(Unavailable::NO_SOURCE_TELLS_IT) : Metric::ok(Money::fromDatabase($amount, trim((string) $one->currency)));

                return [
                    'id' => (int) $one->id, 'from' => (string) $one->its_name, 'company' => (int) $one->legal_entity_id, 'source' => (int) $one->connect_source_id, 'key' => (string) $one->about_key, 'state' => (string) $one->state, 'reason' => (string) $one->reason, 'day' => $one->on_day, 'due' => $one->due_on, 'counted' => $one->counted === null ? null : (int) $one->counted,
                    'expected' => $told($one->expected), 'observed' => $told($one->observed), 'left' => $one->difference === null ? $told($one->expected) : $told(ltrim((string) $one->difference, '-')),
                ];
            })->values()->all())->all());
    }
}
