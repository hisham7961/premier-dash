<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Odoo\ModelRegistry;
use App\Domain\Sync\Mappers\Mapper;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Every field a mapper reads is a field the registry asks Odoo for.
 *
 * Two lists, written and maintained apart: `ModelRegistry` says which fields each model is read
 * with, and the mapper says what to do with the answer. Nothing compared them, so a mapper could
 * write a column from a key that is never in the record — `QuantMapper` read
 * `$record['inventory_quantity']` for a field `stock.quant` does not request, and the column was
 * null on every row ever written. No figure was wrong, because nothing reads the column; what is
 * wrong is a schema that promises data it never receives. The column read as "Odoo reports no
 * counted quantity" rather than "we never asked", which is exactly the distinction this platform
 * holds carefully everywhere else — and `FinancialMeasure::INVENTORY_QUANTITY` would have
 * reconciled against those nulls the day somebody wired it up.
 *
 * A field in the `optional` list is requested only where capability discovery saw it, so putting
 * one there cannot break an Odoo that does not expose it. That is why the fix is a registry entry
 * and the guard is this test.
 */
final class MapperFieldContractTest extends TestCase
{
    private const MAPPERS = __DIR__.'/../../app/Domain/Sync/Mappers';

    /**
     * Keys read out of a record that are not Odoo fields.
     *
     * `__` prefixed keys are this application's own: the sync puts them on the record before the
     * mapper sees it. Anything else belongs in the registry.
     */
    private const NOT_ODOO_FIELDS = ['__company_id', '__connection_id', '__context_company_id'];

    #[Test]
    public function every_record_key_a_mapper_reads_is_requested_from_odoo(): void
    {
        $missing = [];
        $checked = 0;

        foreach ($this->mappers() as $class => $source) {
            /** @var Mapper $mapper */
            $mapper = (new ReflectionClass($class))->newInstanceWithoutConstructor();
            $model = $mapper->model();
            $known = ModelRegistry::allFields($model);

            self::assertNotSame([], $known, $model.' has no registry entry at all.');

            foreach ($this->recordKeys($source) as $key) {
                $checked++;

                if (! in_array($key, $known, true) && ! in_array($key, self::NOT_ODOO_FIELDS, true)) {
                    $missing[] = $model.'.'.$key.' ('.class_basename($class).')';
                }
            }
        }

        self::assertGreaterThan(50, $checked, 'the scan found almost no record keys, so it is not reading the mappers');
        self::assertSame(
            [],
            array_values(array_unique($missing)),
            'A mapper reads a field the registry never requests, so the column it writes can only '
                ."ever be null:\n  ".implode("\n  ", array_unique($missing)),
        );
    }

    /** @return iterable<class-string, string> mapper class to its source */
    private function mappers(): iterable
    {
        foreach ((array) glob(self::MAPPERS.'/*Mapper.php') as $path) {
            $name = basename((string) $path, '.php');

            if ($name === 'BaseMapper') {
                continue;
            }

            $class = 'App\\Domain\\Sync\\Mappers\\'.$name;

            if (! class_exists($class) || (new ReflectionClass($class))->isAbstract()) {
                continue;
            }

            yield $class => (string) file_get_contents((string) $path);
        }
    }

    /**
     * Every `$record['…']` key in a mapper's source.
     *
     * Read from the source rather than by running the mapper, because what is being checked is the
     * pair of lists and not a particular record: a key the mapper only reaches on some rows is
     * exactly the one that goes unnoticed.
     *
     * @return list<string>
     */
    private function recordKeys(string $source): array
    {
        preg_match_all('/\$record\[\s*[\'"]([a-z0-9_]+)[\'"]\s*\]/i', $source, $matches);

        return array_values(array_unique($matches[1]));
    }
}
