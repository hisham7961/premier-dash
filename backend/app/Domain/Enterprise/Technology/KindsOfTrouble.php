<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Technology;

use App\Domain\Connect\Contracts\Refused;
use App\Domain\Connect\Manifest\FieldTold;
use App\Domain\Connect\Manifest\Manifests;
use App\Domain\Fabric\Datasets\Datasets;
use App\Domain\Fabric\Datasets\Read;
use App\Domain\Intelligence\Told\Reach;
use App\Domain\Intelligence\Told\SaysHowFarItIsRead;
use App\Domain\Support\ReadOnce;
use App\Models\ConnectSource;

/**
 * Whether anybody would tell of trouble of a kind. That none is open means something only where somebody would have said
 * so: a source that counts errors says nothing about security.
 */
final readonly class KindsOfTrouble
{
    public function __construct(private SaysHowFarItIsRead $read, private Manifests $manifests) {}

    /** @param  non-empty-list<string>  $kinds */
    public function isAnyToldOf(int $company, array $kinds): bool
    {
        return ReadOnce::of("who tells company {$company} of ".implode(',', $kinds), function () use ($company, $kinds): bool {
            if (Read::of('incidents', [$company])->whereIn('kind', $kinds)->exists()) {
                return true;
            }

            $sources = array_map(static fn (Reach $one): int => $one->source, array_filter($this->read->of([$company], 'incidents'), static fn (Reach $one): bool => $one->company === $company && ! $one->isNothingYet()));

            return $sources !== [] && ConnectSource::query()->where('legal_entity_id', $company)->whereKey(array_values($sources))->with('account')->get()
                ->contains(fn (ConnectSource $one): bool => array_intersect($this->toldBy($one), $kinds) !== []);
        });
    }

    /** @return list<string> the kinds its connector has a word for; none where it is read by no connector, as a file is */
    private function toldBy(ConnectSource $source): array
    {
        try {
            $reads = $source->account === null ? null : $this->manifests->of($source->account)->datasets['incidents'] ?? null;
        } catch (Refused) {
            return [];
        }

        if (! isset($reads?->map['kind'])) {
            return [];
        }

        $kind = FieldTold::read(Datasets::get('incidents')->fields['kind'], $reads->map['kind']);

        return array_values(array_filter([$kind->from === 'is' ? $kind->what : null, ...array_values($kind->words ?? []), $kind->else], is_string(...)));
    }
}
