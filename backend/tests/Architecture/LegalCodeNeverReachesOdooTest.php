<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Odoo\MethodAllowlist;
use App\Domain\Odoo\ModelRegistry;
use App\Domain\Sync\MapperRegistry;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Support\ReadsTheLegalCode;

/**
 * Nothing in the Legal & Compliance Center writes to the accounting system, because nothing in it can
 * reach the accounting system at all.
 *
 * The transport refuses a write whoever asks. This is about the askers. The centre reads what the
 * mirror already holds: it names no part of the layer that speaks to Odoo, not even the reader, and it
 * brings no dataset and no permission of its own to that conversation.
 */
final class LegalCodeNeverReachesOdooTest extends TestCase
{
    use ReadsTheLegalCode;

    /** The day the first table of the centre was made. The mirror was whole by then. */
    private const THE_CENTRE_BEGINS = '2026_12_30_090000';

    /**
     * The datasets copied since, for the audit of the books: what the bank recorded, and that a
     * document has a file. The centre reads none of them.
     *
     * @var array<string, string> dataset => the names its rows go by
     */
    private const COPIED_FOR_THE_BOOKS = [
        'bank_statements' => 'bank_statements|BankStatement',
        'bank_statement_lines' => 'bank_statement_lines|BankStatementLine',
        'document_papers' => 'document_papers|DocumentPaper',
    ];

    /**
     * A command that writes down which Odoo this was run against reads three lists of names to do so.
     * Any other part of that layer is as forbidden to it as to the rest.
     *
     * @var array<string, list<string>> the file => the lists it may read
     */
    private const READS_A_LIST_OF_NAMES = [
        'Console/Commands/GenerateCapabilityDoc.php' => ['ModelRegistry', 'OdooProtocol', 'ServerIdentity'],
    ];

    /** @var array<string, string> what the registry names that no dataset reads, and who asks for it */
    private const ASKED_BY_SOMETHING_ELSE = [
        'ir.module.module' => 'the check that asks an account which version it is',
        'product.template' => 'the check that asks what an account can be read for',
        'sale.subscription' => 'subscriptions as Odoo kept them up to version 16',
        'sale.subscription.template' => 'the billing cycles of the same',
        'contract.contract' => 'subscriptions kept by a community module',
        'contract.line' => 'the lines of the same',
    ];

    #[Test]
    public function nothing_in_the_centre_names_what_speaks_to_odoo_or_a_method_that_changes_a_record(): void
    {
        $files = self::legalCode();
        self::assertGreaterThan(700, count($files), 'the centre was not found, so this is reading nothing');

        $found = [];

        foreach ($files as $path => $code) {
            foreach (self::READS_A_LIST_OF_NAMES[$path] ?? [] as $list) {
                $code = (string) preg_replace('/^use App\\\\Domain\\\\Odoo\\\\'.$list.';$/m', '', $code);
            }

            foreach (self::waysOut($code) as $way) {
                $found[] = $path.' '.$way;
            }
        }

        self::assertSame([], $found, "The centre reads the mirror and nothing else:\n".implode("\n", $found));
    }

    /** @return iterable<string, array{string, bool}> */
    public static function statements(): iterable
    {
        yield 'the client' => ['use App\Domain\Odoo\OdooClient;', true];
        yield 'the factory, by its full name' => ['app(\App\Domain\Odoo\ProviderFactory::class)->for($connection);', true];
        yield 'a dataset of its own' => ['use App\Domain\Sync\Mappers\BaseMapper;', true];
        yield 'an address by hand' => ['$url = $connection->base_url."/json/2/account.move/search_read";', true];
        yield 'the header that chooses a database' => ['$headers = ["X-Odoo-Database" => $name];', true];
        yield 'posting an entry' => ['$odoo->call("account.move", "action_post", [$id]);', true];
        yield 'a method whose name is an ordinary word' => ['$this->send("account.move", "write", $values);', true];
        yield 'the same by name' => ['$body = ["method" => "unlink"];', true];

        yield 'a record of its own' => ['LegalRisk::query()->create($values);', false];
        yield 'the mirror' => ['Invoice::query()->whereKey($id)->first();', false];
        yield 'the kind of record a source was' => ['$source = ["account.move", $id];', false];
    }

    /** The reading above is worth something only if it notices. */
    #[Test]
    #[DataProvider('statements')]
    public function each_way_out_is_noticed_and_ordinary_work_is_not(string $statement, bool $isAWayOut): void
    {
        self::assertSame($isAWayOut, self::waysOut($statement) !== []);
    }

    /** Whatever the law asks for is answered from what was mirrored before there was a centre to ask. */
    #[Test]
    public function the_centre_has_added_no_dataset_to_the_mirror(): void
    {
        $made = self::firstMigrationOfEachTable();
        $since = [];

        foreach (MapperRegistry::steps() as $step) {
            $mapper = $step['mapper'];
            $table = (new $mapper)->table();

            self::assertStringStartsWith('App\Domain\Sync\Mappers\\', $mapper);
            self::assertArrayHasKey($table, $made, $table.' is mirrored and no migration makes it');

            if ($made[$table] >= self::THE_CENTRE_BEGINS) {
                self::assertTrue(ModelRegistry::mayBeLeftOut($step['model']), $step['key'].' came after the centre, and an account that does not offer it would stop being healthy');
                $since[] = $step['key'];
            }
        }

        self::assertSame(array_keys(self::COPIED_FOR_THE_BOOKS), $since, 'a dataset fills a table made for the centre. Read what is mirrored already');

        foreach (self::legalCode() as $path => $code) {
            self::assertDoesNotMatchRegularExpression('/\b(?:'.implode('|', self::COPIED_FOR_THE_BOOKS).')\b/', $code, $path.' reads a dataset that was not copied for the centre');
        }
    }

    /** And so an integration user who could be read from before the centre can be read from after it. */
    #[Test]
    public function odoo_is_asked_for_no_record_that_only_the_centre_would_read(): void
    {
        $registered = array_keys(ModelRegistry::all());
        $read = array_unique(array_column(MapperRegistry::steps(), 'model'));

        self::assertEqualsCanonicalizing(
            array_keys(self::ASKED_BY_SOMETHING_ELSE),
            array_values(array_diff($registered, $read)),
            'the registry names a model that no dataset reads. Say here who asks for it, or take it out',
        );
    }

    /** @return list<string> what a piece of code would do to reach Odoo, in the order it is looked for */
    private static function waysOut(string $code): array
    {
        $unmistakable = array_filter(MethodAllowlist::KNOWN_MUTATING, static fn (string $method): bool => str_contains($method, '_'));
        // `create` and `write` are said of a great many things. Beside the name of an Odoo model, or as
        // the method of a request, they are said of Odoo.
        $ordinary = implode('|', array_diff(MethodAllowlist::KNOWN_MUTATING, $unmistakable));

        $ways = [
            'names the layer that speaks to Odoo or fills the mirror' => '/\bApp\\\\Domain\\\\(?:Odoo|Sync)\\\\/',
            'writes an address of Odoo by hand' => '~json/2\b|xmlrpc/2|/jsonrpc\b|X-Odoo-Database|\bbase_url\b~i',
            'names a method that changes a record in Odoo' => '/\b(?:'.implode('|', $unmistakable).')\b/',
            'asks a model of Odoo to change a record' => '/[\'"][a-z]+(?:\.[a-z_]+)+[\'"]\s*,\s*[\'"](?:'.$ordinary.')[\'"]|[\'"]method[\'"]\s*=>\s*[\'"](?:'.$ordinary.')[\'"]/',
        ];

        return array_keys(array_filter($ways, static fn (string $pattern): bool => preg_match($pattern, $code) === 1));
    }

    /** @return array<string, string> the file that first made each table */
    private static function firstMigrationOfEachTable(): array
    {
        $made = [];
        $files = glob(dirname(__DIR__, 2).'/database/migrations/*.php') ?: [];
        sort($files);

        foreach ($files as $file) {
            preg_match_all('/Schema::create\(\s*[\'"](\w+)[\'"]/', (string) file_get_contents($file), $tables);

            foreach ($tables[1] as $table) {
                $made[$table] ??= basename($file);
            }
        }

        return $made;
    }
}
