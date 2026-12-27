<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Technology;

use App\Domain\Support\ReadOnce;
use App\Models\FabricEntity;
use Illuminate\Support\Facades\DB;

/**
 * The projects of one company, and which of them a source means by its key. The key of a source says nothing about
 * another source: only a link, made by a rule or by a person, puts two of them together.
 */
final readonly class Projects
{
    /**
     * @param  array<int, string>  $names  by the number of the thing
     * @param  array<string, int>  $keys  the number of the thing by source and key
     * @param  array<int, int>  $joined  those that were found to be another one, and which
     */
    private function __construct(public array $names, private array $keys, private array $joined) {}

    public static function of(int $company): self
    {
        return ReadOnce::of('projects of company '.$company, static function () use ($company): self {
            $links = DB::table('fabric_entity_links')->where('legal_entity_id', $company)->where('kind', 'project')->where('state', 'linked')->whereNull('valid_to')->get(['origin', 'key', 'fabric_entity_id']);
            [$names, $joined] = FabricEntity::query()->where('legal_entity_id', $company)->where('kind', 'project')->orderBy('name')->orderBy('id')->get(['id', 'name', 'joined_into_id'])->partition(static fn (FabricEntity $one): bool => $one->joined_into_id === null);

            return new self($names->mapWithKeys(static fn (FabricEntity $one): array => [(int) $one->id => $one->name ?? '#'.$one->id])->all(), $links->mapWithKeys(static fn (object $one): array => [$one->origin.'|'.$one->key => (int) $one->fabric_entity_id])->all(),
                $joined->mapWithKeys(static fn (FabricEntity $one): array => [(int) $one->id => (int) $one->joined_into_id])->all());
        });
    }

    /** The project that stands for one that people named: itself, or the one it was joined into since. */
    public function now(int $project): int
    {
        // Each step leads to another one of those that were joined, so there are never more steps than of these.
        for ($step = count($this->joined); $step > 0 && isset($this->joined[$project]); $step--) {
            $project = $this->joined[$project];
        }

        return $project;
    }

    /** @return non-empty-list<int> it and every one that was joined into what stands for it */
    public function sameAs(int $project): array
    {
        $stands = $this->now($project);

        return [$stands, ...array_values(array_filter(array_keys($this->joined), fn (int $one): bool => $this->now($one) === $stands))];
    }

    /** Null where the source names none, or nobody linked what it names. A source that is itself one project speaks for all it tells. */
    public function meant(int $source, ?string $key): ?int
    {
        $key = trim((string) $key);

        return $this->keys["source:{$source}|".($key === '' ? 'self' : 'k:'.$key)] ?? null;
    }

    /** @return array<int, list<array{source: int, key: ?string}>> what each project is called, by source; no key is the source itself */
    public function calls(): array
    {
        $calls = [];

        foreach ($this->keys as $called => $project) {
            [$origin, $key] = explode('|', $called, 2);
            str_starts_with($origin, 'source:') && $calls[$project][] = ['source' => (int) substr($origin, 7), 'key' => $key === 'self' ? null : substr($key, 2)];
        }

        return $calls;
    }
}
