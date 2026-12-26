<?php

declare(strict_types=1);

namespace Tests\Architecture;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Config;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** What the documents of the workforce name is there: classes and what they do, files, settings, commands and pages. */
final class DocumentsOfV6Test extends TestCase
{
    /** Fewer words than this are a heading and a promise. */
    private const LEAST_WORDS = 200;

    /** Where a class or a component that a document names may stand. */
    private const PLACES = ['app', 'tests', 'resources/js/components', 'resources/js/pages'];

    /** @var array<string, string>|null the files by the name of their class */
    private static ?array $files = null;

    private static ?string $ofThePhone = null;

    /** @return array<string, array{string, list<string>}> the document, and what it has to speak of */
    public static function documents(): array
    {
        return [
            'work' => ['ORCHESTRATION_AND_HUMAN_AI_COLLABORATION', ['`Work\RunBook`', '`needs_approval`', '`in_review`', '`cancelled`']],
            'cost' => ['PERFORMANCE_BUDGET_AND_MODEL_ROUTING', ['`premier.workforce.ceilings.tokens`', '`Ai\Routing\Router`']],
            'gov' => ['GOVERNANCE_ISOLATION_AND_APPROVALS', ['`ApprovalGate`', '`AuthorityCeiling`', '`emergency`']],
            'ops' => ['OPERATIONS_RECOVERY_AND_QUALITY', ['`TriggerCatalogue`', '`TakeUpAgain`', '`QualityRules`', '`Contradictions`', '`AdviceTaken`']],
            'shell' => ['NAVIGATION_PARITY_AND_ACCESSIBILITY', ['`PageRegistry`', '`workforceWebOnly`', '`lib/workforce/sitemap.js`']],
        ];
    }

    /** @param list<string> $speaksOf */
    #[Test]
    #[DataProvider('documents')]
    public function what_a_document_of_the_workforce_names_is_there(string $name, array $speaksOf): void
    {
        $text = (string) file_get_contents(base_path("../docs/v6/{$name}.md"));
        self::assertGreaterThan(self::LEAST_WORDS, count((array) preg_split('/\s+/', $text, flags: PREG_SPLIT_NO_EMPTY)));
        foreach ($speaksOf as $word) {
            self::assertStringContainsString($word, $text);
        }

        preg_match_all('/`([^`\n]+)`/', $text, $named);
        self::assertSame([], array_values(array_filter(array_unique($named[1]), fn (string $one): bool => ! $this->isThere($one))), $name);
    }

    #[Test]
    public function what_is_not_there_is_found(): void
    {
        foreach (['NoSuchClass', 'Work\RunTurns::noSuchThing()', 'premier.workforce.no_such', 'premier:no-such', '/workforce/no-such', 'docs/no-such.md'] as $one) {
            self::assertFalse($this->isThere($one), $one);
        }
    }

    private function isThere(string $one): bool
    {
        return match (true) {
            str_starts_with($one, 'premier.') => Config::has($one),
            str_starts_with($one, 'premier:') => array_key_exists($one, Artisan::all()),
            // A page of the web client, or an address of the server.
            str_starts_with($one, '/') => $this->isAPage((string) strtok($one, '?')),
            preg_match('#^[\w./-]+/[\w./-]+\.\w+$#', $one) === 1 => array_any(['../', '', 'resources/js/'], static fn (string $from): bool => is_file(base_path($from.$one))),
            preg_match('/^(?:\w+\\\\)*([A-Z][a-z]\w*)(?:::(\w+)(?:\(\))?)?$/', $one, $class) === 1 => $this->isAClass($class[1], $class[2] ?? null),
            // A word of a state, a table or a permission: those are held by the tests of what they name.
            default => true,
        };
    }

    private function isAClass(string $class, ?string $part): bool
    {
        if (self::$files === null) {
            self::$files = [];
            foreach (self::PLACES as $place) {
                foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path($place), \FilesystemIterator::SKIP_DOTS)) as $file) {
                    self::$files[$file->getBasename('.'.$file->getExtension())] = ($held = self::$files[$file->getBasename('.'.$file->getExtension())] ?? '') === '' ? $file->getPathname() : $held.'|'.$file->getPathname();
                }
            }
        }

        $paths = array_filter(explode('|', self::$files[$class] ?? ''));

        // Of the phone, where a file holds several.
        if ($paths === [] && $part === null) {
            self::$ofThePhone ??= implode("\n", array_map(static fn (\SplFileInfo $file): string => (string) file_get_contents($file->getPathname()), iterator_to_array(new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path('../mobile/lib'), \FilesystemIterator::SKIP_DOTS)), false)));

            return preg_match('/^(?:abstract |final |sealed )*class '.preg_quote($class, '/').'\b/m', self::$ofThePhone) === 1;
        }

        return $paths !== [] && ($part === null || array_any($paths, static fn (string $path): bool => preg_match('/\b(?:function|const)\b[^\n;=(]*\b'.preg_quote($part, '/').'\b/', (string) file_get_contents($path)) === 1));
    }

    private function isAPage(string $path): bool
    {
        $shape = static fn (string $of): string => (string) preg_replace('#\{[^/]+\}|:\w+(?:\([^/]*\))?#', '*', trim($of, '/'));
        static $all = null;
        if ($all === null) {
            preg_match_all("#\bto: '(/[^']*)'#", implode("\n", array_map(static fn (string $file): string => (string) file_get_contents($file), glob(resource_path('js/lib/workforce/pages/*.js')) ?: [])), $pages);
            $all = array_map($shape, ['/workforce', ...$pages[1], ...array_map(static fn ($route): string => (string) preg_replace('#^api/v1/#', '', $route->uri()), app('router')->getRoutes()->getRoutes())]);
        }

        return in_array($shape($path), $all, true);
    }
}
