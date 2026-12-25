<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Access\Permissions;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * What the release before offered is offered still, and at the same right.
 *
 * `tests/Fixtures/release_before.json` was written from that release by `tools/release/fixture.sh`:
 * every address with what stands before it, the permissions and what each role is given, the figures,
 * reports, checks, notices, approvals, tools of the assistant, commands and keys. The same script that
 * read it there is run here, and the two are held against each other. Neither side is a list somebody
 * typed, so what is lost is lost by a name that was in use.
 *
 * What the web and the phone app offer is held by `releaseBefore.test.mjs` and
 * `release_before_test.dart`, and what the answers hold by `tools/release/walk.sh`, which needs a
 * filled database and some minutes.
 */
final class ReleaseBeforeTest extends TestCase
{
    /**
     * What is different on purpose: why, with what takes its place, and what it is. A name that is no
     * difference any more fails as well.
     *
     * @var array<string, list<string>>
     */
    private const ON_PURPOSE = [
        // NumbersNoRecordHasTest asks every address. Before, the database refused such a number and the answer was an error of the server.
        'An address with a number that no record can have is answered as one that is not there.' => [
            'before_every_address: App\Http\Middleware\NumbersARecordCanHave as well',
        ],
    ];

    /**
     * What came to stand before many addresses at once, and why that takes nothing from anybody.
     *
     * @var array<string, string>
     */
    private const CAME_SINCE = [];

    #[Test]
    public function what_it_offered_is_offered_still(): void
    {
        $found = self::differences(self::before(), self::now());
        $named = array_merge(...array_values(self::ON_PURPOSE));

        self::assertSame([], array_values(array_diff($found, $named)), 'This is not as it was in the release before. Put it back, or name it in ON_PURPOSE with the reason and with what takes its place.');
        self::assertSame([], array_values(array_diff($named, $found)), 'This is named as different and is not.');
    }

    /** What a role could open. */
    #[Test]
    public function every_role_opens_what_it_opened(): void
    {
        [$before, $now] = [self::before(), self::now()];
        $shut = [];

        foreach ($before['roles'] as $role => $held) {
            foreach (array_intersect_key($before['addresses'], $now['addresses']) as $address => ['asks' => $asked]) {
                if (self::opens($held, $asked) && ! self::opens($now['roles'][$role] ?? [], $now['addresses'][$address]['asks'])) {
                    $shut[] = "{$role}: {$address}";
                }
            }
        }

        self::assertSame([], $shut, 'A role could open this in the release before and no longer can.');
    }

    #[Test]
    public function whoever_may_give_permissions_hands_on_what_they_could(): void
    {
        $before = self::before();

        self::assertNotEmpty($before['only_an_owner_gives']);
        self::assertSame([], array_values(array_diff(array_intersect(Permissions::givenByAnOwnerOnly(), array_keys($before['permissions'])), $before['only_an_owner_gives'])));
    }

    /** @param  list<string>|string  $held */
    private static function opens(array|string $held, array $asked): bool
    {
        foreach (preg_filter('/^permission:/', '', $asked) as $any) {
            if ($held !== '*' && array_intersect(explode('|', $any), $held) === []) {
                return false;
            }
        }

        return true;
    }

    /**
     * What stood there and does not, and what does not say what it said. What came since is no
     * difference, but for what somebody is asked for.
     *
     * @return list<string>
     */
    private static function differences(mixed $before, mixed $now, string $at = '', string $last = ''): array
    {
        if (! is_array($before)) {
            return $before === $now ? [] : [$at.': '.json_encode($now).' in place of '.json_encode($before)];
        }

        $found = [];

        if (! array_is_list($before)) {
            foreach ($before as $key => $one) {
                $here = $at === '' ? (string) $key : "{$at}, {$key}";
                $found = [...$found, ...(array_key_exists($key, (array) $now) ? self::differences($one, $now[$key], $here, (string) $key) : ["{$here}: gone"])];
            }

            return $found;
        }

        foreach (array_diff($before, (array) $now) as $gone) {
            $found[] = "{$at}: {$gone} no longer";
        }

        foreach (in_array($last, ['asks', 'before_every_address'], true) ? array_diff((array) $now, $before) : [] as $more) {
            // `guardrail:export.produce,reorder` is one of the kind `guardrail:export.produce`.
            if (! isset(self::CAME_SINCE[strtok($more, ',')])) {
                $found[] = "{$at}: {$more} as well";
            }
        }

        return $found;
    }

    /** @return array<string, mixed> */
    private static function before(): array
    {
        return json_decode((string) file_get_contents(base_path('tests/Fixtures/release_before.json')), true, flags: JSON_THROW_ON_ERROR)['server'];
    }

    /** @return array<string, mixed> */
    private static function now(): array
    {
        static $now;

        return $now ??= json_decode((string) shell_exec(implode(' ', array_map(escapeshellarg(...), [PHP_BINARY, base_path('../tools/release/offers.php'), base_path()]))), true, flags: JSON_THROW_ON_ERROR);
    }
}
