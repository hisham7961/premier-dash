<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Enterprise\Views\Views;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/** Whoever follows a link comes to a page: each view that is named in one is registered. */
final class EveryLinkToAPageOfTheCenterNamesOneThatIsThereTest extends TestCase
{
    /** How the pages of an area name another one of it, without the area. */
    private const array BY_AREA = ['Marketing' => ['marketing', 'way'], 'Supply' => ['supply', 'way'], 'Technology' => ['technology', 'page']];

    #[Test]
    public function every_view_named_in_a_link_is_registered(): void
    {
        $named = [];

        foreach (Finder::create()->files()->in(app_path())->name('*.php') as $file) {
            preg_match_all('/view=([a-z]+\.[a-z_]+)|(?:\'view\' => |self::to\()\'([a-z]+\.[a-z_]+)\'/', $file->getContents(), $found);
            $these = array_filter([...$found[1], ...$found[2]]);
            $area = self::BY_AREA[explode('/', $file->getRelativePathname())[2] ?? ''] ?? null;

            if ($area !== null && str_starts_with($file->getRelativePathname(), 'Domain/Enterprise/')) {
                preg_match_all("/self::{$area[1]}\\('([a-z_]+)'/", $file->getContents(), $found);
                $these = [...$these, ...array_map(static fn (string $one): string => $area[0].'.'.$one, $found[1])];
            }

            foreach ($these as $one) {
                $named[$one][] = $file->getRelativePathname();
            }
        }

        self::assertGreaterThan(20, count($named));
        self::assertSame([], array_diff_key($named, app(Views::class)->all()));
    }
}
