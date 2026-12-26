<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Views;

use App\Domain\Enterprise\Views\Blocks\Block;
use PHPUnit\Framework\Attributes\Test;
use ReflectionClass;
use Tests\Support\InventedBlocks;
use Tests\TestCase;

/**
 * The invented answers the web and the phone are drawn from are what the classes of the contract really send.
 *
 * After a block was changed on purpose: `WRITE_BLOCKS=1 php artisan test --filter=EveryBlockIsWrittenDown`, and both clients.
 */
final class EveryBlockIsWrittenDownTest extends TestCase
{
    #[Test]
    public function each_file_is_what_the_server_sends(): void
    {
        $folder = base_path('tests/Fixtures/enterprise/blocks');
        $written = [];

        foreach (InventedBlocks::all() as $name => $told) {
            $sent = json_encode(['data' => $told], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n";

            if (getenv('WRITE_BLOCKS')) {
                file_put_contents("{$folder}/{$name}.json", $sent);
            }

            $this->assertStringEqualsFile("{$folder}/{$name}.json", $sent, "{$name} is written down otherwise than it is sent.");
            $written[] = "{$name}.json";
        }

        $this->assertEqualsCanonicalizing($written, array_map('basename', glob("{$folder}/*.json")));
    }

    #[Test]
    public function every_kind_of_block_has_its_answer(): void
    {
        $kinds = [];

        foreach (glob(app_path('Domain/Enterprise/Views/Blocks/*.php')) as $file) {
            $class = new ReflectionClass('App\\Domain\\Enterprise\\Views\\Blocks\\'.basename($file, '.php'));

            if ($class->isSubclassOf(Block::class)) {
                $kinds[] = $class->newInstanceWithoutConstructor()->kind();
            }
        }

        $this->assertEqualsCanonicalizing(Block::KINDS, $kinds);
        $this->assertSame([], array_diff($kinds, array_keys(InventedBlocks::all())));
    }
}
