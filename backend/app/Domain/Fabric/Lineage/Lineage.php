<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Lineage;

use App\Domain\Fabric\Contracts\KnowsFigures;
use App\Domain\Fabric\Contracts\TellsHowFarASourceGoes;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * How a figure came about: its rule in its version, who spoke in which version, how far each was read, and record by
 * record what was said, when it happened, when we heard of it and which connector read it.
 *
 * It keeps nothing of its own. Every part has its version where it stands, and a reader sees of it what they may see.
 */
final readonly class Lineage
{
    public function __construct(private KnowsFigures $figures, private TellsHowFarASourceGoes $reach) {}

    /** Null where this reader is told no such figure. */
    public function of(FigureReference $of, User $reader, int $page = 1, int $size = 25): ?Trace
    {
        $figure = $this->figures->told($of, $reader);

        if ($figure === null) {
            return null;
        }

        $facts = ($figure->facts)($page, $size);

        return new Trace($of, $figure, $this->sources($of, $figure), $this->records($of, $facts['rows']), $facts['page'], $facts['pages'], $facts['all']);
    }

    /** @return list<array<string, mixed>> */
    private function sources(FigureReference $of, FigureTold $figure): array
    {
        $named = DB::table('connect_sources')->whereIn('legal_entity_id', $of->companies)->get(['id', 'legal_entity_id', 'name', 'kind'])->keyBy('id');
        $found = [];

        foreach ($figure->rests as $rest) {
            $spoke = array_map(static fn (array $one): array => [...$one, 'counts' => true], $rest['voices']);
            $beside = array_map(static fn (int $one): array => ['company' => (int) ($named[$one]->legal_entity_id ?? 0), 'source' => $one, 'from' => null, 'to' => null, 'version' => null, 'counts' => false], $rest['beside']);

            foreach ([...$spoke, ...$beside] as $one) {
                if (! isset($named[$one['source']])) {
                    continue;
                }

                $covered = $this->reach->of($one['source'], $rest['dataset']);
                $found[] = [
                    ...$one, 'name' => (string) $named[$one['source']]->name, 'provider_kind' => (string) $named[$one['source']]->kind, 'dataset' => $rest['dataset'], 'fact' => $rest['fact'],
                    'facts' => $one['counts'] ? ($figure->counted)($one['source'], $one['from'], $one['to']) : 0, 'state' => $covered->state, 'read_from' => $covered->from, 'read_to' => $covered->to, 'holes' => $covered->holes, 'kept_aside' => $covered->keptAside,
                ];
            }
        }

        return $found;
    }

    /**
     * @param  list<array{dataset: string, source: int, key: string, day: ?string, counts: string, currency: ?string}>  $rows
     * @return list<array<string, mixed>>
     */
    private function records(FigureReference $of, array $rows): array
    {
        if ($rows === []) {
            return [];
        }

        $told = DB::table('fabric_records')->whereIn('legal_entity_id', $of->companies)
            ->whereIn('dataset', array_values(array_unique(array_column($rows, 'dataset'))))->whereIn('connect_source_id', array_values(array_unique(array_column($rows, 'source'))))->whereIn('key', array_values(array_unique(array_column($rows, 'key'))))
            ->orderBy('revision')->get(['connect_source_id', 'dataset', 'key', 'revision', 'seen_at', 'taken_at', 'read_by', 'version', 'mode', 'run', 'is_last'])
            ->groupBy(static fn (object $one): string => $one->dataset.'|'.$one->connect_source_id.'|'.$one->key);
        $moment = static fn (?string $at): ?CarbonImmutable => $at === null ? null : CarbonImmutable::parse($at);

        return array_map(static function (array $row) use ($told, $moment): array {
            $states = $told->get($row['dataset'].'|'.$row['source'].'|'.$row['key']);
            $holds = $states?->firstWhere('is_last', true);

            return [
                ...$row, 'revision' => $holds === null ? null : (int) $holds->revision, 'states' => $states?->count() ?? 0, 'seen_at' => $moment($holds?->seen_at), 'taken_at' => $moment($holds?->taken_at),
                'read_by' => $holds?->read_by, 'mapping' => $holds === null ? null : (int) $holds->version, 'mode' => $holds?->mode, 'run' => $holds?->run === null ? null : (int) $holds->run,
            ];
        }, $rows);
    }
}
