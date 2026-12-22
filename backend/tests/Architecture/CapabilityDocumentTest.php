<?php

declare(strict_types=1);

namespace Tests\Architecture;

use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** The document about what the centre stands on says what the registers say, and nobody edited it to say more. */
final class CapabilityDocumentTest extends TestCase
{
    #[Test]
    public function the_document_is_the_one_the_registers_write(): void
    {
        $this->artisan('premier:capabilities-doc --check')->assertSuccessful();
    }
}
