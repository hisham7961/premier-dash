<?php

declare(strict_types=1);

namespace Tests\Architecture;

use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\NodeFinder;
use PhpParser\ParserFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

/**
 * How far an Odoo account has been read is asked of that account.
 *
 * Every account keeps its own marks of where its reading got to, and most of them carry no company. Read
 * without the account, the healthy one vouches for the one that stopped a month ago, or the other way
 * round. Whoever reads a mark names the account, or holds the very row.
 */
final class ReadingsNameTheirAccountTest extends TestCase
{
    private const READS = '/\bSyncCheckpoint::(?!class\b)\w+\(|[\'"]sync_checkpoints\b/';

    private const NAMES_IT = '/\bodoo_connection_id\b|->whereKey\(/';

    #[Test]
    public function whoever_reads_how_far_a_reading_got_names_the_account(): void
    {
        $unnamed = [];

        foreach ((new Finder)->files()->in(dirname(__DIR__, 2).'/app')->name('*.php')->contains(self::READS) as $file) {
            foreach (self::unnamedIn($file->getContents()) as $method) {
                $unnamed[] = $file->getRelativePathname().' '.$method;
            }
        }

        self::assertSame([], $unnamed, 'Name the account (`odoo_connection_id`) in each of these.');
    }

    #[Test]
    #[DataProvider('readings')]
    public function the_check_tells_the_two_apart(string $body, bool $isUnnamed): void
    {
        self::assertSame($isUnnamed ? ['read'] : [], self::unnamedIn('<?php class Any { function read() { '.$body.' } }'));
    }

    /** @return array<string, array{string, bool}> */
    public static function readings(): array
    {
        return [
            'the newest of them all' => ['return SyncCheckpoint::query()->max("last_success_at");', true],
            'the table itself' => ['return DB::table("sync_checkpoints as s")->where("s.step_key", $step)->exists();', true],
            'of one account' => ['return SyncCheckpoint::query()->where("odoo_connection_id", $id)->max("last_success_at");', false],
            'of one row' => ['SyncCheckpoint::query()->whereKey($mark->id)->update($what);', false],
            'account by account' => ['return SyncCheckpoint::query()->get()->groupBy("odoo_connection_id");', false],
            'none of them' => ['return SyncCheckpoint::class;', false],
        ];
    }

    /** @return list<string> the methods that read a mark and name no account */
    private static function unnamedIn(string $source): array
    {
        $methods = (new NodeFinder)->findInstanceOf((new ParserFactory)->createForHostVersion()->parse($source) ?? [], ClassMethod::class);
        $unnamed = array_filter($methods, static function (ClassMethod $method) use ($source): bool {
            $body = substr($source, $method->getStartFilePos(), $method->getEndFilePos() - $method->getStartFilePos() + 1);

            return preg_match(self::READS, $body) === 1 && preg_match(self::NAMES_IT, $body) !== 1;
        });

        return array_values(array_map(static fn (ClassMethod $method): string => $method->name->name, $unnamed));
    }
}
