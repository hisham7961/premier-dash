<?php

declare(strict_types=1);

namespace App\Domain\Connect\Files;

use App\Domain\Connect\Files\Bank\Statements;
use App\Domain\Connect\Files\Shapes\Cells;
use App\Domain\Connect\Files\Shapes\Shape;
use App\Domain\Connect\Files\Shapes\Shaper;
use App\Domain\Fabric\Intake\Persons;
use App\Models\ConnectImport;
use App\Models\ConnectSource;
use Carbon\CarbonImmutable;

/** Reads the opened file of an import the same way each time: when it is looked at, when it is shown and when it is taken. */
final readonly class Readings
{
    public function __construct(private Persons $persons, private Stands $stands) {}

    public function of(ConnectImport $import, ConnectSource $source, string $path, ?Shape $shape): Reading
    {
        $company = (int) $source->legal_entity_id;
        $person = fn (string $said): ?string => $this->persons->digest($company, 'customer', $said);
        $told = $import->told;

        if ($shape === null) {
            $reader = Format::reader($import->format);
            $statements = new Statements(static fn (): iterable => $reader->rows($path), $company, $source->zone, $source->currency, $person,
                fn (?string $number, ?string $reference, string $amount): array => $this->stands->movementsOf($source, $number, $reference, $amount), $this->accountsOf($source));

            return Reading::ofStatements(new Numbered($source, $this->stands), $statements, is_string($told['account'] ?? null) ? $told['account'] : null);
        }

        $given = array_filter(is_array($told['given'] ?? null) ? $told['given'] : [], is_string(...));
        $cells = new Cells($shape->days, $shape->amounts, $shape->zone ?? $source->zone, $person);

        $madeAt = $this->madeAt($import, $source, $shape);

        return Reading::ofTable(new Numbered($source, $this->stands), static fn (): iterable => Format::reader($import->format, ['headings_at' => $shape->headingsAt, 'sheet' => $shape->sheet])->rows($path), static fn (): Shaper => new Shaper($shape, $cells, $given, $source->currency, $madeAt));
    }

    /**
     * The moment a table of movements is true of: the end of its last day, as far as it is known. One of last month that
     * is brought today says nothing newer than one of this month. Other tables do not say when they were made.
     */
    private function madeAt(ConnectImport $import, ConnectSource $source, Shape $shape): ?CarbonImmutable
    {
        return $shape->dataset !== 'movements' || $import->covers_to === null ? null
            : CarbonImmutable::parse($import->covers_to->toDateString(), $source->zone)->endOfDay()->startOfSecond()->utc()->min(CarbonImmutable::now('UTC'));
    }

    /** @return list<string> the account of a source, by its digests: one format writes it with its country and another without */
    public function accountsOf(ConnectSource $source): array
    {
        return ConnectImport::query()->where('connect_source_id', $source->id)->where('state', ConnectImport::TAKEN)->whereNotNull('account_digest')->distinct()->pluck('account_digest')->all();
    }
}
