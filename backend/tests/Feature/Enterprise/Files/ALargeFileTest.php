<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Files;

use App\Models\ConnectImport;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\FilesWorld;
use Tests\Support\WorkersOfTheirOwn;
use Tests\TestCase;

final class ALargeFileTest extends TestCase
{
    use FilesWorld;
    use WorkersOfTheirOwn;

    private const LINES = 200_000;

    #[Test]
    public function two_hundred_thousand_lines_come_in_within_a_minute_and_little_memory(): void
    {
        Storage::fake(config('premier.exports.disk', 'local'));
        $this->openTheEnterprise();
        $source = $this->fileSource($this->ours);
        $contents = "Transaction ID,Date,Description,Amount\n";

        for ($at = 1; $at <= self::LINES; $at++) {
            $contents .= sprintf("T%d,2026-%02d-%02d,Payment %d,%d.5\n", $at, 1 + $at % 11, 13 + $at % 15, $at % 97, $at % 900);
        }

        $import = $this->bring($source, 'year.csv', $contents);
        $began = hrtime(true);
        $import = $this->readAsProposed($source, $import);
        $looked = intdiv(hrtime(true) - $began, 1_000_000);
        self::assertSame([ConnectImport::LOOKED, []], [$import->state, self::codes($import)]);
        unset($contents);

        memory_reset_peak_usage();
        $held = memory_get_usage();
        $began = hrtime(true);
        $import = $this->takeFile($source, $import);
        $took = intdiv(hrtime(true) - $began, 1_000_000);

        self::assertSame([ConnectImport::TAKEN, self::LINES], [$import->state, $import->rows_fresh]);
        self::assertSame(self::LINES, DB::table('fabric_movements')->where('legal_entity_id', $this->ours->id)->count());
        // Beside what the tests before it left: the application itself fits into the other half of 256 MB.
        self::assertLessThan(128 << 20, memory_get_peak_usage() - $held, 'memory');
        // A minute on a machine of its own. Where others work on it too, it gets its share and no more.
        $share = max(1.0, sys_getloadavg()[0] / max(1, (int) shell_exec('nproc')));
        self::assertLessThan(60_000 * $share, $took, 'looked '.$looked.' ms, with a load of '.sys_getloadavg()[0]);
    }
}
