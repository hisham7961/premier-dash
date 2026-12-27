<?php

declare(strict_types=1);

namespace App\Domain\Connect\Reading;

use App\Domain\Connect\Contracts\Page;
use App\Domain\Connect\Contracts\Refused;
use App\Domain\Connect\Manifest\Manifests;
use App\Domain\Connect\Manifest\Place;
use App\Domain\Fabric\Intake\Persons;
use App\Models\ConnectAccount;
use App\Models\ConnectSource;
use JsonException;

/** Makes the row of a message that carries the whole of it, by the same words of the manifest as one that was asked for. */
final readonly class RowOfAMessage
{
    public function __construct(private Manifests $manifests, private Persons $persons) {}

    /** @param  string  $at  where in the message the row stands, '' for the message itself */
    public function of(ConnectSource $source, ConnectAccount $account, string $dataset, string $at, string $body): Page
    {
        try {
            $whole = Exact::json($body);
        } catch (JsonException) {
            throw new Refused(Refused::NOT_AN_ANSWER, 'another_shape');
        }

        if (! is_array($whole)) {
            throw new Refused(Refused::NOT_AN_ANSWER, 'another_shape');
        }

        $raw = $at === '' ? $whole : Place::read($at)->in($whole, [], $whole)[1];
        $reads = $this->manifests->of($account)->dataset($dataset);
        $rows = new Rows($reads, $this->persons, (int) $source->legal_entity_id, $source->currency, $source->zone, $source->key);

        if (! $rows->isWanted($raw, [], $raw)) {
            return new Page([], [], null, true);
        }

        $read = $rows->of([[$raw, []]], $raw);

        return new Page($read['rows'], $read['refused'], null, true, null, $rows->unknownWords(), $rows->missing());
    }
}
