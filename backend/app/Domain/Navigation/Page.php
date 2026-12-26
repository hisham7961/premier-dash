<?php

declare(strict_types=1);

namespace App\Domain\Navigation;

use Illuminate\Support\Str;

/**
 * One page of this platform, and what its reader has to hold for it. Written here and nowhere else.
 *
 * A client knows which component belongs to an id. The addresses a page reads from still ask by
 * themselves: this row says what they ask, so that nobody is led to a page that would refuse them.
 */
final readonly class Page
{
    /**
     * @param  string  $id  what both clients call the page
     * @param  string  $address  its address on the web, with `:name` where a record stands
     * @param  list<string>  $all  permissions every one of which is asked for
     * @param  list<string>  $reads  the addresses it opens with, by the names of their routes and without
     *                               `api.v1.`; `PageRegistryTest` compares what they ask with this row
     * @param  list<string>  $any  permissions of which one is enough, beside all of those above
     * @param  array<string, list<string>>  $parts  sections that ask for more than the page, each with
     *                                              what it asks for; their names stand in `lang/<locale>/pages.php`
     * @param  string|null  $engagedFor  the area of an engagement that opens it to an adviser from outside.
     *                                   Only where every address the page asks answers them: what they are
     *                                   refused is written down as an attempt
     * @param  string|null  $givenAs  the name a page about the whole entity is given to an adviser under
     *                                (`AdviserAssignments::REGISTERS`). The area alone does not open it
     * @param  bool  $forAdvisers  one of the adviser's own pages, which nobody who works here has
     */
    public function __construct(
        public string $id,
        public string $address,
        public array $all,
        public array $reads,
        public array $any = [],
        public array $parts = [],
        public ?string $engagedFor = null,
        public ?string $givenAs = null,
        public bool $forAdvisers = false,
    ) {}

    /** What the pages of the strategic center are called where it is off for everything its reader can open. */
    public const STRATEGY = 'strategy';

    /** The same for the workforce center. */
    public const WORKFORCE = 'workforce';

    /** And for the connectivity center. */
    public const ENTERPRISE = 'enterprise';

    /**
     * The part of the compliance centre it belongs to, or the strategic center, by the name that has where
     * it is turned off. The page the strategic center is turned on at opens while it is off.
     */
    public function capability(): ?string
    {
        $path = explode('/', trim($this->address, '/'));

        return match ($path[0]) {
            'legal' => Str::camel($path[1] ?? 'overview'),
            'strategy' => ($path[1] ?? null) === 'settings' ? null : self::STRATEGY,
            'workforce' => ($path[1] ?? null) === 'settings' ? null : self::WORKFORCE,
            'enterprise' => ($path[1] ?? null) === 'settings' ? null : self::ENTERPRISE,
            default => null,
        };
    }

    /** Whether this is the page an address leads to. */
    public function isAt(string $path): bool
    {
        return preg_match('#^'.preg_replace('#:\w+#', '[^/]+', $this->address).'$#', $path) === 1;
    }
}
