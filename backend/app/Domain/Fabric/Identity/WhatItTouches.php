<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Identity;

use App\Models\FabricEntityChange;
use App\Models\FabricEntityLink;
use Illuminate\Support\Facades\DB;

/**
 * What a decision about things would move, told before it is confirmed: which keys would hang elsewhere, the rows and the
 * money of the sources on them, and what others keep by these things.
 */
final readonly class WhatItTouches
{
    /** @param  iterable<RestsOnAThing>  $others */
    public function __construct(private iterable $others = []) {}

    /** @return array{keys: int, money: list<array{dataset: string, currency: string, amount: string, rows: int}>, rests: list<array{what: string, key: string, count: int}>} */
    public function of(FabricEntityLink|FabricEntityChange $change): array
    {
        [$things, $links, $with] = $change instanceof FabricEntityLink ? $this->ofQuestion($change) : $this->ofChange($change);

        return $this->ofLinks((int) $change->legal_entity_id, $change->kind, $things, $links, $with);
    }

    /**
     * @param  list<int>  $things
     * @param  list<int>  $links  the keys that would hang elsewhere
     * @param  list<int>  $with  those they would be counted with, or are now
     * @return array{keys: int, money: list<array{dataset: string, currency: string, amount: string, rows: int}>, rests: list<array{what: string, key: string, count: int}>}
     */
    public function ofLinks(int $company, string $kind, array $things, array $links, array $with = []): array
    {
        $rests = [];

        foreach ($this->others as $other) {
            $rests = [...$rests, ...$other->among($company, $kind, $things, $links)];
        }

        return ['keys' => count($links), 'money' => Worth::on($company, $kind, [...$links, ...$with]), 'rests' => $rests];
    }

    /** @return array{list<int>, list<int>, list<int>} */
    private function ofQuestion(FabricEntityLink $question): array
    {
        $held = DB::table('fabric_entity_links')->where('legal_entity_id', $question->legal_entity_id)->where('kind', $question->kind)->where('origin', $question->origin)->where('key', $question->key)
            ->where('state', FabricEntityLink::LINKED)->whereNull('valid_to')->value('fabric_entity_id');

        // All that is known to be the other comes along. One of the mirror brings no money of a source.
        $with = self::linksOf($question->fabric_entity_id);

        return $held === null ? [[$question->fabric_entity_id], [(int) $question->id], $with] : [[$question->fabric_entity_id, (int) $held], self::linksOf((int) $held), $with];
    }

    /** @return array{list<int>, list<int>, list<int>} */
    private function ofChange(FabricEntityChange $change): array
    {
        $links = DB::table('fabric_entity_links')->whereIn('id', [...$change->ended, ...$change->begun])->where('legal_entity_id', $change->legal_entity_id)->where('state', FabricEntityLink::LINKED)->whereNull('valid_to')->orderBy('id')->pluck('id');

        return [array_values(array_filter([$change->fabric_entity_id, $change->other_entity_id])), $links->map(static fn (mixed $one): int => (int) $one)->all(), []];
    }

    /** @return list<int> */
    public static function linksOf(int $thing): array
    {
        return DB::table('fabric_entity_links')->where('fabric_entity_id', $thing)->where('state', FabricEntityLink::LINKED)->whereNull('valid_to')->orderBy('id')->pluck('id')->map(static fn (mixed $one): int => (int) $one)->all();
    }
}
