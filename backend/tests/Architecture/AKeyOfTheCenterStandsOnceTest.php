<?php

declare(strict_types=1);

namespace Tests\Architecture;

use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Scalar;
use PhpParser\NodeFinder;
use PhpParser\ParserFactory;
use PhpParser\PrettyPrinter\Standard;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/** Of two entries of a list with one key PHP keeps the later one without a word, so what the first one says does not hold. */
final class AKeyOfTheCenterStandsOnceTest extends TestCase
{
    #[Test]
    public function no_list_and_no_words_of_the_center_name_a_key_twice(): void
    {
        [$parser, $find, $print, $twice, $lists] = [(new ParserFactory)->createForHostVersion(), new NodeFinder, new Standard, [], 0];

        foreach ((new Finder)->files()->name('*.php')->in([app_path('Domain/Strategy'), app_path('Domain/Legal/Restore')])->append((new Finder)->files()->name('strategy*.php')->in(lang_path())) as $file) {
            foreach ($find->findInstanceOf($parser->parse($file->getContents()) ?? [], Array_::class) as $list) {
                $lists++;
                $keys = [];

                foreach ($list->items as $item) {
                    if ($item?->key instanceof Scalar || $item?->key instanceof ClassConstFetch) {
                        $keys[] = $print->prettyPrintExpr($item->key);
                    }
                }

                foreach (array_unique(array_diff_assoc($keys, array_unique($keys))) as $key) {
                    $twice[] = "{$file->getRelativePathname()}:{$list->getStartLine()} {$key}";
                }
            }
        }

        self::assertGreaterThan(1000, $lists);
        self::assertSame([], $twice);
    }
}
