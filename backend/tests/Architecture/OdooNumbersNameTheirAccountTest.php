<?php

declare(strict_types=1);

namespace Tests\Architecture;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Support\ReadsTheLegalCode;

/**
 * A number from Odoo means nothing without the account it is a number in.
 *
 * Every account counts from one, so two of them both have a customer 7 and an entry 7001. One legal
 * entity may keep companies in two accounts, and a match on the number alone would give the one the
 * other's customer.
 *
 * `LegalSchemaScopeTest` asks the same of the tables that keep such a number, and
 * `EvidenceFromTwoAccountsTest` tries it with two entries that share one.
 */
final class OdooNumbersNameTheirAccountTest extends TestCase
{
    use ReadsTheLegalCode;

    /** Two columns set against each other, in the builder or in SQL, and one column looked up by itself. */
    private const ON_A_NUMBER = [
        '/\'(\w+)\.\w*odoo_id\'\s*,\s*(?:\'=\'\s*,\s*)?(?:\'(\w+)\.\w*odoo_id\'|DB::raw\()/',
        '/\b(\w+)\.\w*odoo_id\s*=\s*(?:coalesce\(|(\w+)\.\w*odoo_id)/i',
        '/->where(?:In)?\(\s*\'(?:(\w+)\.)?\w*odoo_id\'/',
    ];

    #[Test]
    public function the_centre_matches_no_record_on_its_number_alone(): void
    {
        $alone = [];
        $matches = 0;

        foreach (self::legalCode() as $path => $code) {
            foreach (self::matchesIn($code) as [$match, $namesTheAccount]) {
                $matches++;

                if (! $namesTheAccount) {
                    $alone[] = $path.': '.$match;
                }
            }
        }

        self::assertGreaterThan(10, $matches, 'nothing was found to look at');
        self::assertSame([], $alone, 'Match odoo_connection_id beside the number.');
    }

    /** @return iterable<string, array{string, list<bool>}> */
    public static function waysToMatch(): iterable
    {
        yield 'the number alone, beside a join that names the account' => [
            '->leftJoin("partners as p", fn ($j) => $j->on(\'p.odoo_id\', \'=\', \'i.partner_odoo_id\'))'
            .'->leftJoin("taxes as t", fn ($j) => $j->on(\'t.odoo_id\', \'=\', \'i.tax_odoo_id\')->on(\'t.odoo_connection_id\', \'=\', \'i.odoo_connection_id\'))',
            [false, true],
        ];
        yield 'a number worked out in SQL' => ['->on(\'b.odoo_id\', \'=\', DB::raw(\'coalesce(i.commercial_partner_odoo_id, i.partner_odoo_id)\'))', [false]];
        yield 'in SQL altogether' => ['->whereRaw(\'p.odoo_id = coalesce(i.commercial_partner_odoo_id, i.partner_odoo_id)\')', [false]];
        yield 'one record by its number' => ['Partner::query()->where(\'odoo_id\', $number)->first();', [false]];
        yield 'one record of one account' => ['Partner::query()->where(\'odoo_connection_id\', $account)->where(\'odoo_id\', $number)->first();', [true]];
        yield 'the account in the sentence before' => ['$a->where(\'odoo_connection_id\', $account); $b->where(\'odoo_id\', $number);', [false]];
        yield 'a record of this platform' => ['->on(\'p.id\', \'=\', \'i.partner_id\')->where(\'company_id\', $book)', []];
    }

    /** @param  list<bool>  $named */
    #[Test]
    #[DataProvider('waysToMatch')]
    public function a_match_that_leaves_the_account_out_is_noticed(string $code, array $named): void
    {
        self::assertSame($named, array_column(self::matchesIn($code), 1));
    }

    /** @return list<array{0: string, 1: bool}> each match, and whether the account of either side stands beside it */
    private static function matchesIn(string $code): array
    {
        $found = [];

        // One join at a time, or the account of the next would vouch for this one.
        foreach ((array) preg_split('/;|(?=->\w*join\w*\()/i', $code) as $piece) {
            foreach (self::ON_A_NUMBER as $pattern) {
                preg_match_all($pattern, (string) $piece, $matches, PREG_SET_ORDER);

                foreach ($matches as $match) {
                    $sides = array_filter(array_slice($match, 1), static fn (string $side): bool => $side !== '');
                    $account = $sides === [] ? '\'odoo_connection_id' : '\b(?:'.implode('|', $sides).')\.odoo_connection_id';

                    $found[] = [$match[0], preg_match('/'.$account.'\b/', (string) $piece) === 1];
                }
            }
        }

        return $found;
    }
}
