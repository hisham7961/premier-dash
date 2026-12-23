<?php

declare(strict_types=1);

namespace Tests\Architecture;

use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** The documents about what the centre stands on, and about whose law is held, say what the registers say, and nobody edited them to say more. */
final class CapabilityDocumentTest extends TestCase
{
    #[Test]
    public function the_document_is_the_one_the_registers_write(): void
    {
        $this->artisan('premier:capabilities-doc --check')->assertSuccessful();
    }

    #[Test]
    public function the_coverage_of_countries_is_the_one_the_registers_write_and_names_tests_that_exist(): void
    {
        $this->artisan('premier:coverage-doc --check')->assertSuccessful();

        $root = dirname(__DIR__, 3);
        preg_match_all('#`(backend/tests/[^`]+)`#', (string) file_get_contents($root.'/docs/v4/COUNTRY_RULE_COVERAGE.md'), $named);
        self::assertNotSame([], $named[1]);

        foreach ($named[1] as $path) {
            self::assertFileExists($root.'/'.$path);
        }
    }
}
