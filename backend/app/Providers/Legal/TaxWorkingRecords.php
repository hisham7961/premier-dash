<?php

declare(strict_types=1);

namespace App\Providers\Legal;

use App\Domain\Access\Book;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Legal\CrossBorder\ReadableBooks;
use App\Domain\Legal\Rules\PackVersions;
use App\Domain\Legal\Tax\CorporateTaxComputation;
use App\Domain\Legal\Tax\RegisteredPlace;
use App\Domain\Legal\Tax\SalesTaxByPlace;
use App\Domain\Legal\Tax\TaxComputation;
use App\Domain\Legal\Tax\VatReturn;
use App\Domain\Legal\Tax\WithholdingReturn;
use App\Domain\Reporting\Statements\LedgerCoverage;
use App\Domain\Support\CalculationArtifacts;
use App\Domain\Support\CanonicalJson;
use App\Models\CalculationArtifact;
use App\Models\Company;
use App\Models\LegalEntity;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

/**
 * A tax working somebody wants to be able to come back to.
 *
 * What is kept is the working itself: every line, the records it was read from, each exchange rate
 * with its day, the rule version and the rounding. Opening it later does the sums again from those,
 * and asks neither the books nor the rules, which will both have moved.
 */
final readonly class TaxWorkingRecords
{
    public const KIND = 'tax_working';

    /**
     * Says which code did the sums. It moves when a step of the working comes to mean something else, and
     * what is kept names the version of the registered figures beside it.
     */
    private const ENGINE = 'tax-working-1';

    /**
     * The figures of the books each working starts from, by the names they are defined under. Net profit
     * is the one the ledger gives.
     */
    private const READS = [
        VatReturn::KIND => [...LinesOfTrade::FIGURES, ...TaxLinesOfTheBooks::FIGURES],
        SalesTaxByPlace::KIND => LinesOfTrade::FIGURES,
        CorporateTaxComputation::KIND => ['net_profit'],
        WithholdingReturn::KIND => [DocumentsOfSuppliers::HELD_BACK],
    ];

    public function __construct(private RuleWorkings $workings, private CalculationArtifacts $artifacts, private ReadableBooks $books) {}

    /** @param  ?RegisteredPlace  $place  a registration abroad, or null for the entity's own country */
    public function keep(string $kind, LegalEntity $entity, Company|LegalEntity $book, string $from, string $to, ?User $by, ?RegisteredPlace $place = null): CalculationArtifact
    {
        $kept = Book::of($book);
        $worked = $place === null
            ? $this->workings->of($kind, $book, $from, $to, naming: true)
            : $this->workings->in($place, $kind, $book, $from, $to, naming: true);
        $rules = PackVersions::behind($worked->ruleVersionIds());
        $asked = [
            'kind' => $kind, 'legal_entity_id' => (int) $entity->id, 'company_id' => $kept->companyId, 'from' => $from, 'to' => $to,
            ...($place === null ? [] : ['place' => $place->told()]),
        ];

        return $this->books->opened($kept->companyIds(), fn (): CalculationArtifact => $this->artifacts->keep(
            kind: self::KIND,
            book: $kept->columns(),
            subject: self::subjectOf($entity).$kind.':'.$from.':'.$to.($place === null ? '' : ':'.$place->id()),
            metricIds: self::READS[$kind],
            scope: CanonicalJson::digest($asked),
            engineVersion: self::ENGINE.'.'.MetricRegistry::version(),
            rulePackVersions: array_map(static fn (array $pack): array => [
                'pack' => $pack['pack'], 'version' => $pack['version'], 'rule_version_ids' => $pack['rule_version_ids'],
            ], $rules),
            // Nothing is fetched for books an entity keeps itself, so there is no day they were last read on.
            asOf: $book instanceof Company ? LedgerCoverage::of((int) $book->id)->lastReadAt : null,
            payload: $worked->kept(),
            inputs: [...$asked, 'odoo_connection_id' => $book instanceof Company ? (int) $book->odoo_connection_id : null],
            recordReferences: self::recordsOf($worked),
            by: $by,
        ));
    }

    /**
     * The workings kept for one entity, the latest first.
     *
     * @return Collection<int, CalculationArtifact>
     */
    public function of(LegalEntity $entity): Collection
    {
        return $this->books->opened($this->books->of($entity), static fn (): Collection => CalculationArtifact::query()
            ->where('kind', self::KIND)
            ->where('subject', 'like', self::subjectOf($entity).'%')
            ->with('creator')
            ->orderByDesc('id')
            ->limit(100)
            ->get());
    }

    /**
     * One kept working, or null where it is not one or belongs to an entity this reader does not see.
     *
     * It is found among the books the reader holds, whichever they are looking at. Books can pass from
     * one entity to another, so the entity it was worked out for is asked about as well.
     *
     * @return array{artifact: CalculationArtifact, entity: LegalEntity}|null
     */
    public function open(int $id): ?array
    {
        $artifact = $this->books->opened(null, static fn (): ?CalculationArtifact => CalculationArtifact::query()
            ->where('kind', self::KIND)->with('creator')->find($id));
        $entity = $artifact === null ? null : LegalEntity::query()->find((int) ($artifact->inputs['legal_entity_id'] ?? 0));

        return $artifact === null || $entity === null ? null : ['artifact' => $artifact, 'entity' => $entity];
    }

    private static function subjectOf(LegalEntity $entity): string
    {
        return 'legal_entity:'.$entity->id.':';
    }

    /**
     * What the working read, by the kind of record and its number.
     *
     * @return array<string, list<int|string>>
     */
    private static function recordsOf(TaxComputation $worked): array
    {
        $read = [];

        foreach ($worked->lines as $line) {
            $records = $line->working?->steps['records'] ?? [];

            foreach ($records['ids'] ?? [] as $id) {
                $read[(string) $records['kind']][$id] = $id;
            }
        }

        return array_map(array_values(...), $read);
    }
}
