<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Models\Company;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use PhpToken;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Finder\Finder;
use Tests\Support\OpenOr;
use Tests\Support\RawConditionsAreBracketed;
use Tests\TestCase;

/**
 * A raw "or" never opens a statement to rows the conditions before it had closed.
 *
 * {@see RawConditionsAreBracketed} asks it of every statement the suite runs. This one
 * shows that it does, and reads the source for the conditions no test happens to run.
 */
final class RawConditionTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{0: string, 1: bool}> */
    public static function conditions(): array
    {
        return [
            'an or in the open' => ['a = 1 or b = 2', true],
            'written in capitals, over lines' => ["a = 1\n   OR b = 2", true],
            'after a bracketed part' => ['(a = 1 and c = 3) or (b = 2)', true],
            'in brackets' => ['(a = 1 or b = 2)', false],
            'in brackets inside brackets' => ['(a = 1 and (b = 2 or c = 3))', false],
            'inside a case' => ['case when a = 1 or b = 2 then true else false end', false],
            'inside a case inside a case' => ['case when a then case when b or c then d end end = 1', false],
            'a word that somebody wrote' => ["name = 'this or that'", false],
            'a longer word' => ['order_id = 1 and vendor = 2', false],
        ];
    }

    #[Test]
    #[DataProvider('conditions')]
    public function an_or_is_heard_where_it_would_let_go_of_what_stood_before_it(string $sql, bool $open): void
    {
        self::assertSame($open, OpenOr::in($sql));
    }

    #[Test]
    public function a_statement_that_would_read_other_companies_does_not_run(): void
    {
        $this->seedCompanies();
        $one = (int) Company::query()->withoutGlobalScopes()->min('id');

        self::assertCount(1, DB::table('companies')->where('id', $one)->whereRaw("(name = 'x' or id > 0)")->get());

        foreach ([
            static fn () => DB::table('companies')->where('id', $one)->whereRaw("name = 'x' or id > 0")->get(),
            static fn () => Company::query()->withoutGlobalScopes()->whereKey($one)->whereRaw("name = 'x' or id > 0")->count(),
            static fn () => DB::table('companies')->groupBy('id')->selectRaw('id')->havingRaw("max(name) = 'x' or count(*) > 0")->get(),
        ] as $asked) {
            try {
                $asked();
                self::fail('The statement ran.');
            } catch (LogicException $refused) {
                self::assertStringContainsString('outside brackets', $refused->getMessage());
            }
        }
    }

    #[Test]
    public function no_condition_in_the_source_says_or_in_the_open(): void
    {
        $open = [];
        $read = 0;

        foreach (Finder::create()->files()->name('*.php')->in([app_path(), database_path(), base_path('routes')]) as $file) {
            foreach (self::rawConditions((string) $file->getContents()) as $line => $sql) {
                $read++;

                if (OpenOr::in($sql)) {
                    $open[] = $file->getRelativePathname().':'.$line.' — '.$sql;
                }
            }
        }

        self::assertGreaterThan(150, $read, 'The source is not being read any more.');
        self::assertSame([], $open);
    }

    /**
     * What each raw condition says, as far as it is written out where it is used.
     *
     * A value put into the text becomes a word of its own, so the brackets around it still count.
     *
     * @return array<int, string> line => sql
     */
    private static function rawConditions(string $source): array
    {
        $found = [];
        $tokens = array_values(array_filter(PhpToken::tokenize($source), static fn (PhpToken $token): bool => ! $token->isIgnorable() || $token->is(T_ENCAPSED_AND_WHITESPACE)));

        foreach ($tokens as $at => $token) {
            if (! $token->is(T_STRING) || preg_match('/^(or)?(where|having)raw$/i', $token->text) !== 1 || ($tokens[$at + 1]->text ?? '') !== '(') {
                continue;
            }

            [$sql, $depth] = ['', 0];

            for ($next = $at + 1; isset($tokens[$next]); $next++) {
                $part = $tokens[$next];
                $depth += match (true) {
                    in_array($part->text, ['(', '[', '{', '{$'], true) || $part->is([T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES]) => 1,
                    in_array($part->text, [')', ']', '}'], true) => -1,
                    default => 0,
                };

                if ($depth === 0 || ($depth === 1 && $part->text === ',')) {
                    break;
                }

                $sql .= match (true) {
                    $depth === 1 && $part->is(T_CONSTANT_ENCAPSED_STRING) => stripslashes(substr($part->text, 1, -1)),
                    $depth === 1 && $part->is(T_ENCAPSED_AND_WHITESPACE) => $part->text,
                    $depth === 1 && $part->is([T_VARIABLE, T_STRING]) => ' it ',
                    default => '',
                };
            }

            $found[$token->line] = $sql;
        }

        return $found;
    }
}
