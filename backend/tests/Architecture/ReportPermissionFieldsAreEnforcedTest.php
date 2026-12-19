<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Reporting\Definition\ReportDefinition;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * A field on a report definition whose NAME says "permission" must actually gate something.
 *
 * `ReportDefinition::$sensitivePermission` held `finance.view_profit` on two reports,
 * `inventory.view_valuation` on two more and `products.view_cost` on one, and nothing read it
 * to refuse anything: not `permits()`, not `columnsFor()`, not `metricsFor()`. Its one reader
 * published it as a boolean so the Reports Centre could warn that a file would have fewer
 * columns than the screen. No figure was ever exposed — the columns and the figures are each
 * filtered by their own permission — but a reader of the catalogue, and the next report to
 * declare the field and rely on it, had every reason to believe otherwise.
 *
 * So the rule, rather than the one fix: a permission-shaped property is enforced, or it is
 * named so that a reader can see it is not. `$sensitiveHint` satisfies the second limb.
 *
 * A plain reflection scan with no architecture-testing package, like `LayeringTest` beside it.
 */
final class ReportPermissionFieldsAreEnforcedTest extends TestCase
{
    private const SOURCE = __DIR__.'/../../app/Domain/Reporting/Definition/ReportDefinition.php';

    /**
     * The methods that may enforce a permission. A field read by one of these is a gate.
     *
     * @var list<string>
     */
    private const GATES = ['permits', 'columnsFor', 'metricsFor'];

    /**
     * Words that mark a property as informational, so a reader of the catalogue is not misled
     * into thinking it refuses anything.
     *
     * @var list<string>
     */
    private const INFORMATIONAL = ['hint', 'includes', 'indicat', 'note', 'warn', 'label'];

    #[Test]
    public function every_permission_shaped_property_is_either_enforced_or_named_as_a_hint(): void
    {
        $source = (string) file_get_contents(self::SOURCE);
        $gateBodies = $this->bodiesOf($source, self::GATES);

        self::assertNotSame('', $gateBodies, 'none of the gate methods was found, so this test reads nothing');

        $offenders = [];
        $checked = 0;

        foreach ((new ReflectionClass(ReportDefinition::class))->getProperties() as $property) {
            $name = $property->getName();

            /*
             * Permission-shaped: the name says permission, grant or role, plus `alsoRequires`
             * by name because it carries a permission key and nothing in the word says so.
             *
             * `$requires` deliberately does not match: it names the MIRRORED DATA a report
             * needs — the sync steps that must have run — and `ReportAvailability` reads it to
             * mark a report unavailable with a reason, which is a different kind of refusal
             * from an authorisation and lives in a different class.
             */
            if (! preg_match('/permission|grant|role/i', $name) && $name !== 'alsoRequires') {
                continue;
            }

            $checked++;

            // `$requires` names mirrored data, not a permission; `$permission` and
            // `$alsoRequires` are read by permits() and will be found below.
            if (str_contains($gateBodies, '$this->'.$name)) {
                continue;
            }

            $informational = false;

            foreach (self::INFORMATIONAL as $word) {
                if (stripos($name, $word) !== false) {
                    $informational = true;

                    break;
                }
            }

            if (! $informational) {
                $offenders[] = '$'.$name;
            }
        }

        self::assertGreaterThan(1, $checked, 'the scan found almost no permission-shaped properties');

        self::assertSame([], $offenders, implode("\n", [
            'These properties of ReportDefinition are named as permissions and are read by none',
            'of permits(), columnsFor() or metricsFor(), so nothing refuses anything on their',
            'account. Either gate on them, or rename them so a reader of the catalogue can see',
            'they are informational (a name containing "hint", "includes", "note" or similar):',
            ...$offenders,
        ]));
    }

    /** And the hint is still published, because the Reports Centre draws a warning from it. */
    #[Test]
    public function the_hint_is_still_carried_so_the_screen_can_warn_about_missing_columns(): void
    {
        self::assertTrue(
            (new ReflectionClass(ReportDefinition::class))->hasProperty('sensitiveHint'),
            'the hint was removed rather than renamed; the Reports Centre loses its warning',
        );
    }

    /** @param list<string> $methods */
    private function bodiesOf(string $source, array $methods): string
    {
        $out = '';

        foreach ($methods as $method) {
            $start = strpos($source, 'function '.$method.'(');

            if ($start === false) {
                continue;
            }

            // To the end of the method: the next `\n    }` at the class's indentation.
            $end = strpos($source, "\n    }", $start);

            $out .= substr($source, $start, ($end === false ? strlen($source) : $end) - $start);
        }

        return $out;
    }
}
