<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Config;

/**
 * Whether what a document names is there: a class and what it does, a file, a setting, a command, a page or an address.
 * Whoever uses it says in `AREAS` in which modules an area may be named without its module, and in `DOCUMENTS` where the
 * documents of its release lie.
 */
trait WhatADocumentNames
{
    /** Where a class or a component that a document names may stand. */
    private const PLACES = ['app', 'tests', 'resources/js/components', 'resources/js/pages'];

    /** @var array<string, string>|null the files by the name of their class */
    private static ?array $files = null;

    private static ?string $ofThePhone = null;

    private function isThere(string $one): bool
    {
        // What it takes and gives back stands behind the name of a call, and its parts behind the name of a class.
        $one = (string) preg_replace('/(?<=\w)[({].*$/s', '', (string) preg_replace('/::query\(\).*$/', '', $one));

        return match (true) {
            // One of the modules, an area of one or of the workforce, or a whole namespace.
            preg_match('/^(?:App\\\\Domain\\\\)?([A-Z]\w*(?:\\\\[A-Z]\w*)*)$/', $one, $area) === 1 && array_any(['Domain/', ...self::AREAS], static fn (string $in): bool => is_dir(app_path($in.str_replace('\\', '/', $area[1])))) => true,
            str_starts_with($one, 'premier.') => Config::has($one),
            str_starts_with($one, 'premier:') => array_key_exists((string) strtok($one, ' '), Artisan::all()),
            // A page of the web client, or an address of the server.
            str_starts_with($one, '/') => $this->isAPage((string) strtok($one, '?')),
            preg_match('#^[\w./-]+/[\w./-]+\.\w+$#', $one) === 1 => $this->isAFile($one),
            preg_match('/^(?:\w+\\\\)*([A-Z][a-z]\w*)(?:::(\w+)(?:\(\))?)?$/', $one, $class) === 1 => $this->isAClass($class[1], $class[2] ?? null),
            // Files by their folder, several of them in braces, and `…` for more of the kind.
            preg_match('#^[A-Z]?[\w.]*/[\w./*{},…]+$#u', $one) === 1 => array_all($this->spelledOut($one), fn (string $path): bool => $this->isAFile($path)),
            // A word of a state, a table or a permission: those are held by the tests of what they name.
            default => true,
        };
    }

    /** @return list<string> */
    private function spelledOut(string $path): array
    {
        if (preg_match('/^([^{]*)\{([^}]*)\}(.*)$/u', $path, $of) !== 1) {
            return [$path];
        }

        return array_merge(...array_map(fn (string $one): array => $this->spelledOut($of[1].$one.$of[3]), array_filter(explode(',', $of[2]), static fn (string $one): bool => $one !== '…')));
    }

    private function isAFile(string $path): bool
    {
        $shape = str_replace('…', '*', $path);

        return array_any(['', 'app/', 'app/Domain/', 'resources/js/', '../', self::DOCUMENTS, self::DOCUMENTS.'handoff/', '../mobile/', '../mobile/lib/'], static fn (string $from): bool => array_any(['', '.php', '.vue', '.js'], static fn (string $end): bool => (glob(base_path($from.$shape.$end)) ?: []) !== []));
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

            return preg_match('/^(?:abstract |final |sealed )*(?:class|mixin|enum) '.preg_quote($class, '/').'\b/m', self::$ofThePhone) === 1;
        }

        return $paths !== [] && ($part === null || array_any($paths, static fn (string $path): bool => preg_match('/\b(?:function|const|case|public(?: readonly)? [\w?|]+) [^\n;=(]*\b'.preg_quote($part, '/').'\b/', (string) file_get_contents($path)) === 1));
    }

    private function isAPage(string $path): bool
    {
        $shape = static fn (string $of): string => (string) preg_replace('#\{[^/]+\}|:\w+(?:\([^/]*\))?#', '*', trim($of, '/'));
        static $all = null;
        if ($all === null) {
            preg_match_all("#\bto: '(/[^']*)'#", implode("\n", array_map(static fn (string $file): string => (string) file_get_contents($file), glob(resource_path('js/lib/{enterprise,workforce,strategy}/pages/*.js'), GLOB_BRACE) ?: [])), $pages);
            preg_match_all("#\bpath: '(/[^']*)'#", (string) file_get_contents(resource_path('js/router.js')), $older);
            // An area of the center has a page of its own under its name.
            preg_match('/AREAS = \\[([^]]*)\\]/', (string) file_get_contents(resource_path('js/lib/enterprise/sitemap.js')), $areas);
            $all = array_map($shape, [...array_map(static fn (string $one): string => '/enterprise/'.trim($one, " '"), explode(',', $areas[1])), '/workforce', '/enterprise', ...$pages[1], ...$older[1], ...array_map(static fn ($route): string => (string) preg_replace('#^api/v1/#', '', $route->uri()), app('router')->getRoutes()->getRoutes())]);
        }

        // All that stand under it.
        if (str_ends_with($path, '/…') || str_starts_with($path, '/api/v1/')) {
            return array_any($all, static fn (string $one): bool => str_starts_with('api/v1/'.$one, $shape(str_replace('/…', '', $path))));
        }

        return in_array($shape($path), $all, true);
    }
}
