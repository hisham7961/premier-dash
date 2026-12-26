<?php

declare(strict_types=1);

namespace App\Domain\Connect\Files;

use App\Domain\Access\AuditLogger;
use App\Domain\Connect\Files\Shapes\Shape;
use App\Models\ConnectImport;
use App\Models\ConnectMapping;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The shapes a company confirmed. Each is kept in versions: a file is always read by the one that stood when it was
 * looked at, and what an older one brought in stays as it is.
 */
final readonly class ShapeDesk
{
    public function __construct(private AuditLogger $audit) {}

    /** @return Collection<int, ConnectMapping> those that stand */
    public function of(int $company): Collection
    {
        return ConnectMapping::query()->where('legal_entity_id', $company)->whereNull('ended_at')->orderBy('name')->orderBy('id')->get();
    }

    public function find(int $company, int $id): ?ConnectMapping
    {
        return ConnectMapping::query()->where('legal_entity_id', $company)->whereKey($id)->first();
    }

    /**
     * The one a table with these columns was read by before in this source. Another bank can call its columns the same
     * and mean another currency, or write its days the other way round.
     *
     * @param  list<string>  $headings
     */
    public function knownBy(ConnectImport $import, array $headings, ?string $kind): ?ConnectMapping
    {
        $here = ConnectMapping::query()->whereIn('id', ConnectImport::query()->where('connect_source_id', $import->connect_source_id)->whereKeyNot($import->id)->whereNotNull('connect_mapping_id')->select('connect_mapping_id'))->pluck('shape')->all();

        return $this->like((int) $import->legal_entity_id, $headings, $kind, $here);
    }

    /**
     * One that a table with these columns was read by, wherever that was.
     *
     * @param  list<string>  $headings
     * @param  ?list<string>  $among  only these shapes
     */
    public function like(int $company, array $headings, ?string $kind, ?array $among = null): ?ConnectMapping
    {
        return $this->of($company)->when($among !== null, static fn (Collection $all): Collection => $all->whereIn('shape', $among))->where('headings_digest', Shape::digestOf($headings))->when($kind !== null, static fn (Collection $all): Collection => $all->where('kind', $kind))->sortByDesc('confirmed_at')->first();
    }

    /** @throws ImportRefused */
    public function confirm(int $company, User $by, string $name, string $kind, Shape $shape, ?ConnectMapping $instead = null): ConnectMapping
    {
        $name = mb_substr(Str::squish($name), 0, 160);
        $problems = [...($name === '' || Unwelcome::without($name) !== $name ? ['shape_without_a_name'] : []), ...array_map(static fn (string $one): string => 'shape.'.$one, $shape->problems())];

        if ($problems !== []) {
            throw new ImportRefused(...$problems);
        }

        return DB::transaction(function () use ($company, $by, $name, $kind, $shape, $instead): ConnectMapping {
            // Whoever changes a shape waits for whoever changes it at the same moment.
            $before = $instead === null ? null : ConnectMapping::query()->where('legal_entity_id', $company)->whereKey($instead->id)->lockForUpdate()->first();

            if ($before !== null && $before->ended_at !== null) {
                throw new ImportRefused('shape_changed_meanwhile');
            }

            if ($before !== null && $before->kind === $kind && $before->name === $name && $before->body == $shape->body()) {
                return $before;
            }

            $before?->update(['ended_at' => now(), 'ended_by' => $by->id]);
            $mapping = ConnectMapping::query()->create([
                'legal_entity_id' => $company, 'shape' => $before->shape ?? strtolower((string) Str::ulid()), 'version' => ($before->version ?? 0) + 1, 'name' => $name, 'kind' => $kind, 'dataset' => $shape->dataset,
                'headings_digest' => Shape::digestOf($shape->headings), 'body' => $shape->body(), 'confirmed_by' => $by->id, 'confirmed_at' => now(),
            ]);
            $this->audit->log('enterprise.files.shape_confirmed', $mapping, context: ['legal_entity_id' => $company, 'kind' => $kind, 'version' => $mapping->version], actor: $by);

            return $mapping;
        });
    }

    public function end(ConnectMapping $mapping, User $by): void
    {
        if ($mapping->ended_at === null) {
            $mapping->update(['ended_at' => now(), 'ended_by' => $by->id]);
            $this->audit->log('enterprise.files.shape_ended', $mapping, context: ['legal_entity_id' => (int) $mapping->legal_entity_id, 'version' => $mapping->version], actor: $by);
        }
    }
}
