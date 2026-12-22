<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Platform\Upgrade\DatabaseNeeds;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** What an upgrade asks for beforehand is what the migrations go on to need. */
final class UpgradeNeedsTest extends TestCase
{
    #[Test]
    public function every_extension_a_migration_installs_is_asked_for_first(): void
    {
        $installed = [];

        foreach (File::files(database_path('migrations')) as $file) {
            preg_match_all('/CREATE EXTENSION IF NOT EXISTS ([a-z_]+)/i', $file->getContents(), $found);
            $installed = [...$installed, ...$found[1]];
        }

        $installed = array_values(array_unique($installed));
        sort($installed);

        self::assertSame($installed, DatabaseNeeds::EXTENSIONS);
    }

    #[Test]
    public function the_containers_upgrade_with_the_command_that_asks(): void
    {
        self::assertMatchesRegularExpression(
            "/^  migrate:.*?command: \['php', 'artisan', 'premier:upgrade'\]/ms",
            (string) File::get(base_path('../infrastructure/docker-compose.prod.yml')),
        );
    }
}
