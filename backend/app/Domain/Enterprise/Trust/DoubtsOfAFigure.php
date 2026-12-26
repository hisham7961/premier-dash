<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Trust;

use App\Domain\Fabric\Authority\Authorities;
use App\Domain\Fabric\Authority\Facts;
use App\Domain\Fabric\Authority\Speaks;
use App\Domain\Fabric\Datasets\Datasets;
use App\Domain\Fabric\Trust\Conflicts;
use App\Domain\Fabric\Trust\Drifts;
use App\Domain\Intelligence\MetricDefinition;
use App\Domain\Intelligence\Told\Doubt;
use App\Domain\Intelligence\Told\SaysWhatIsDoubted;
use App\Domain\Intelligence\Told\Telling;
use App\Domain\Intelligence\Told\ToldSource;
use App\Domain\Intelligence\Told\ToldSources;
use App\Domain\Intelligence\Told\Voice;
use App\Domain\Support\ReadOnce;
use App\Domain\Strategy\Said;
use App\Models\ConnectRefused;
use App\Models\FabricDrift;
use Illuminate\Support\Facades\DB;

/**
 * Why a figure is less sure than it looks, found by the very fields its rule reads: what a source no longer tells lowers
 * what adds it up and nothing else, and where none of those asked tells it any more there is no figure, and no nought.
 */
final readonly class DoubtsOfAFigure implements SaysWhatIsDoubted
{
    public function __construct(private Authorities $authorities) {}

    public function of(Telling $telling, MetricDefinition $figure, string $start, string $end): array
    {
        $told = ToldSources::find($figure->source);

        if ($told === null || $telling->companies === []) {
            return [];
        }

        // A thing that stands is as it stands now, whatever days are asked about.
        [$start, $end] = $told->isStanding ? ['0001-01-01', '9999-12-31'] : [$start, $end];
        $companies = $telling->companies;
        $voices = array_values(array_filter($telling->voices, static fn (Voice $one): bool => ($one->from === null || $one->from <= $end) && ($one->to === null || $one->to >= $start)));
        $heard = array_values(array_unique(array_map(static fn (Voice $one): int => $one->source, $voices)));
        $names = [];

        foreach ($telling->reaches as $one) {
            $names[$one->source] = $one->name;
        }

        return array_values(array_filter([
            ...$this->drifted(self::among(ReadOnce::of('drifts of '.implode(',', $companies), static fn (): array => Drifts::lowering($companies)), $told, $heard), $figure, $told, $heard, $names, $start, $end),
            $this->contradicted(self::among(ReadOnce::of('conflicts of '.implode(',', $companies), static fn (): array => Conflicts::lowering($companies)), $told, $heard), self::fieldsOf($figure, $told), $names, $start, $end),
            $this->keptAside($told, $companies, $heard, $names, $start),
            $this->booksAreBelieved($companies, $told, $start, $end),
        ]));
    }

    /**
     * The fields a figure reads of a dataset and of its parts, out of its own rule.
     *
     * @return list<string> `total`, or `order_lines.cost` for a field of a part
     */
    public static function fieldsOf(MetricDefinition $figure, ToldSource $told): array
    {
        $rule = implode(' ', [$figure->expression, ...array_map(static fn (mixed $one): string => is_string($one) ? $one : (string) json_encode($one), $figure->companions), $told->day, (string) ($figure->isMoney() ? $told->currency : ''), ...$told->where]);
        preg_match_all('/\b([fh])\.(\w+)/', $rule, $found, PREG_SET_ORDER);
        $part = $told->part === null ? null : substr($told->part, 7);
        $set = Datasets::get($told->dataset);
        $fields = [];

        foreach ($found as [, $alias, $field]) {
            // The day of a fact is worked out of the moment its dataset names.
            $field = $field === 'on_day' && ($part === null || $alias === 'h') ? $set->moment : $field;
            $fields[] = $part !== null && $alias === 'f' ? $part.'.'.$field : $field;
        }

        return array_values(array_unique($part === null ? $fields : [...$fields, $part]));
    }

    /**
     * @param  list<object>  $drifts
     * @param  list<int>  $heard
     * @param  array<int, string>  $names
     * @return list<Doubt>
     */
    private function drifted(array $drifts, MetricDefinition $figure, ToldSource $told, array $heard, array $names, string $start, string $end): array
    {
        $uses = self::fieldsOf($figure, $told);
        $doubts = $gone = [];

        foreach ($drifts as $one) {
            $isOfADay = in_array($one->kind, [FabricDrift::COUNT, FabricDrift::AMOUNT], true);

            if ($one->day > $end || ($isOfADay ? $one->day < $start : ! in_array($one->field, $uses, true))) {
                continue;
            }

            if ($one->kind === FabricDrift::FIELD && $one->day <= $start) {
                $gone[$one->source] = $one;
            }

            $doubts[] = self::doubt($one->kind, ['source' => $names[$one->source] ?? '', 'field' => $one->field, 'word' => $one->word, 'day' => $one->day], ['changed_since' => $one->day]);
        }

        if ($gone !== [] && array_diff($heard, array_keys($gone)) === []) {
            $first = reset($gone);

            return [self::doubt('nothing_left', ['source' => $names[$first->source] ?? '', 'field' => $first->field, 'day' => $first->day], ['changed_since' => $first->day, 'field_gone' => $first->field], true)];
        }

        return $doubts;
    }

    /**
     * @param  list<object>  $conflicts
     * @param  list<string>  $uses
     * @param  array<int, string>  $names
     */
    private function contradicted(array $conflicts, array $uses, array $names, string $start, string $end): ?Doubt
    {
        $conflicts = array_filter($conflicts, static fn (object $one): bool => ($one->day === null || ($one->day >= $start && $one->day <= $end)) && array_intersect(explode(',', (string) $one->fields), $uses) !== []);
        $many = array_sum(array_map(static fn (object $one): int => (int) $one->of, $conflicts));

        return $many === 0 ? null : self::doubt('conflicts', ['count' => $many, 'source' => implode(', ', array_unique(array_map(static fn (object $one): string => $names[$one->source] ?? '', $conflicts)))], ['conflicts' => $many]);
    }

    /**
     * Rows that came and could not be used. What a row is about nobody knows, only that it is not about days after it came.
     *
     * @param  list<int>  $companies
     * @param  list<int>  $heard
     * @param  array<int, string>  $names
     */
    private function keptAside(ToldSource $told, array $companies, array $heard, array $names, string $start): ?Doubt
    {
        $rows = ReadOnce::of('rows kept aside of '.implode(',', $companies), static fn (): array => DB::table('connect_refused')->whereIn('legal_entity_id', $companies)->where('state', ConnectRefused::OPEN)
            ->groupBy('connect_source_id', 'dataset', DB::raw('created_at::date'))->get(['connect_source_id as source', 'dataset', DB::raw('created_at::date::text as day'), DB::raw('count(*) as of')])->all());
        $its = array_filter(self::among($rows, $told, $heard), static fn (object $one): bool => $told->isStanding || $one->day >= $start);
        $many = array_sum(array_map(static fn (object $one): int => (int) $one->of, $its));

        return $many === 0 ? null : self::doubt('refused_rows', ['count' => $many, 'source' => implode(', ', array_unique(array_map(static fn (object $one): string => $names[$one->source] ?? '', $its)))], ['refused_rows' => $many]);
    }

    /** @param  list<int>  $companies */
    private function booksAreBelieved(array $companies, ToldSource $told, string $start, string $end): ?Doubt
    {
        if (! Facts::isInTheBooks($told->fact)) {
            return null;
        }

        $windows = ReadOnce::of('who is approved for '.$told->fact.' of '.implode(',', $companies), fn (): array => $this->authorities->over($companies, $told->fact));

        return array_any(array_merge(...array_values($windows)), static fn (Speaks $one): bool => $one->isApproved() && $one->accounts !== [] && ($one->from === null || $one->from <= $end) && ($one->to === null || $one->to >= $start))
            ? self::doubt('books_are_believed', [], ['believed' => 'books']) : null;
    }

    /**
     * @param  list<object>  $rows
     * @param  list<int>  $heard
     * @return list<object>
     */
    private static function among(array $rows, ToldSource $told, array $heard): array
    {
        return array_values(array_filter($rows, static fn (object $one): bool => $one->dataset === $told->dataset && in_array((int) $one->source, $heard, true)));
    }

    /**
     * @param  array<string, scalar>  $with
     * @param  array<string, mixed>  $meta
     */
    private static function doubt(string $why, array $with, array $meta, bool $isNothingLeft = false): Doubt
    {
        $in = static fn (string $locale): string => Said::daysInWords(trans_choice('enterprise_trust.doubt.'.$why, (int) ($with['count'] ?? 1), [
            ...$with, ...(isset($with['field']) ? ['field' => FieldNames::of((string) $with['field'], $locale)] : []),
            // A name in Latin letters keeps its own order within an Arabic sentence.
            ...($locale === 'ar' && isset($with['source']) ? ['source' => "\u{2068}{$with['source']}\u{2069}"] : []),
        ], $locale), $locale);

        return new Doubt($in('en'), $in('ar'), $meta, $isNothingLeft);
    }
}
