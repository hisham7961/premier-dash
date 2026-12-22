<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Intelligence\Audit\BooksAudit;
use App\Domain\Intelligence\Audit\LedgerCheck;
use App\Domain\Intelligence\Insights\Detector;
use App\Domain\Quality\QualityCheck;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\Test;
use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;
use Tests\TestCase;

/**
 * One way of asking a question of the books, and every question that was written is asked.
 *
 * A second kind of check beside `LedgerCheck` would find things that no run keeps, that no reader's
 * permission is asked for, and that say nothing where the books do not hold what they need.
 */
final class OneAuditEngineTest extends TestCase
{
    #[Test]
    public function there_are_three_kinds_of_check_and_no_fourth(): void
    {
        $checks = array_values(array_filter($this->classes(), self::isShapedLikeACheck(...)));

        self::assertEqualsCanonicalizing(
            [QualityCheck::class, LedgerCheck::class, Detector::class],
            $checks,
            'Data quality, the books and what is worth saying today each have one. A new question about the books is a LedgerCheck.',
        );
    }

    #[Test]
    public function every_check_that_was_written_is_asked(): void
    {
        $written = array_filter($this->classes(), static function (string $class): bool {
            $about = new ReflectionClass($class);

            return $about->isInstantiable() && $about->implementsInterface(LedgerCheck::class);
        });

        self::assertEqualsCanonicalizing(array_values($written), array_map(get_class(...), app(BooksAudit::class)->checks()));
    }

    /** It names itself, says what its answers cost, and is handed something to look at. */
    private static function isShapedLikeACheck(string $class): bool
    {
        $about = new ReflectionClass($class);

        if (! $about->isInterface() || ! $about->hasMethod('key') || ! $about->hasMethod('permission')) {
            return false;
        }

        return array_filter($about->getMethods(), static function (ReflectionMethod $method): bool {
            $first = ($method->getParameters()[0] ?? null)?->getType();

            return $first instanceof ReflectionNamedType && ! $first->isBuiltin();
        }) !== [];
    }

    /** @return list<class-string> */
    private function classes(): array
    {
        $classes = [];

        foreach (File::allFiles(app_path()) as $file) {
            $name = 'App\\'.str_replace(['/', '.php'], ['\\', ''], $file->getRelativePathname());

            if (class_exists($name) || interface_exists($name)) {
                $classes[] = $name;
            }
        }

        return $classes;
    }
}
