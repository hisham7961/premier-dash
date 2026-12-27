<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Access\FederatedToken;
use App\Domain\Connect\Way\Line;
use App\Domain\Odoo\OdooClient;
use App\Domain\Odoo\ProviderFactory;
use App\Domain\Research\Search\SearchService;
use App\Domain\Research\Way\BrowserService;
use App\Domain\Research\Way\Door;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\FollowsTheCode;
use Tests\TestCase;

/**
 * Where the connected center comes to in the end, read from the code and followed through every contract.
 *
 * `ConnectReachesOnlyThroughTheGateTest` holds that one file asks a provider. Here it is held who comes to that file, that
 * Odoo is asked by nobody of the center, and that whoever reads the public web knows no account.
 */
final class NothingOfWhatIsConnectedIsChangedTest extends TestCase
{
    use FollowsTheCode;

    private const CENTER = '#^App\\\\(?:Domain\\\\(?:Connect|Fabric|Enterprise)|Providers\\\\Enterprise|Jobs\\\\Enterprise|Http\\\\(?:Controllers\\\\Api\\\\V1|Requests|Resources)\\\\Enterprise)\\\\#';

    /** Words for something done to somebody else, as the last word of an address or the name of what answers it. */
    private const OUTWARD = [
        'publish', 'send', 'reply', 'respond', 'post', 'comment', 'email', 'mail', 'buy', 'purchase', 'pay', 'refund', 'capture', 'transfer', 'payout', 'advertise', 'notify', 'subscribe',
        'cancel', 'fulfil', 'ship', 'book', 'reorder', 'reprice', 'price', 'deploy', 'merge', 'restart', 'scale', 'rollback', 'invoice', 'lodge', 'sign', 'push',
    ];

    #[Test]
    public function the_center_asks_odoo_nothing_and_signs_nobody_in(): void
    {
        $from = self::reachedFrom(self::ofTheCenter());
        self::assertGreaterThan(900, count($from), 'Nothing was followed.');

        foreach ([OdooClient::class, ProviderFactory::class, FederatedToken::class] as $door) {
            self::assertArrayNotHasKey($door, $from, isset($from[$door]) ? self::way($door, $from) : '');
        }

        self::assertArrayHasKey(Line::class, $from, 'The one way out was not come to, so this reads nothing.');
    }

    /** What reads the public web has no account, no secret and no way to a provider, whoever sends it. */
    #[Test]
    public function whoever_reads_the_public_web_comes_to_no_account_and_to_no_secret(): void
    {
        $from = self::reachedFrom([Door::class, BrowserService::class, SearchService::class, ...self::under('#^App\\\\(?:Domain|Jobs|Providers)\\\\Research\\\\#')]);
        $wrong = preg_grep('#^App\\\\(?:Domain\\\\(?:Connect|Fabric|Enterprise|Odoo)\\\\|Models\\\\(?:Connect|OdooConnection))#', array_keys($from));

        self::assertGreaterThan(50, count($from));
        self::assertSame([], array_values(array_map(static fn (string $one): string => self::way($one, $from), $wrong ?: [])));
    }

    /** A model, a skill and a page can want a reading. What they name is work in the queue, and never the gate or a secret. */
    #[Test]
    public function no_tool_no_skill_and_no_page_names_a_secret_or_the_way_out(): void
    {
        $wrong = [];

        foreach (self::followed()[0] as $class => $names) {
            if (preg_match('#^App\\\\(?:Domain\\\\(?:Connect)\\\\|Providers\\\\Enterprise\\\\|Models\\\\|Console\\\\)#', $class) === 1) {
                continue;
            }

            foreach (preg_grep('#^App\\\\(?:Domain\\\\Connect\\\\(?:Way|Reading|Contracts\\\\AsksAProvider|Contracts\\\\ReadsASource)|Models\\\\ConnectSecret$)#', $names) ?: [] as $one) {
                $wrong[] = $class.' names '.$one;
            }
        }

        self::assertSame([], $wrong);
    }

    #[Test]
    public function no_address_of_the_center_is_for_an_act_at_a_provider(): void
    {
        [$found, $changes] = [[], 0];

        foreach (Route::getRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'api/v1/enterprise/') || array_diff($route->methods(), ['GET', 'HEAD']) === []) {
                continue;
            }

            $changes++;
            $last = Str::afterLast((string) preg_replace('#/\{[^}]*\}#', '', $route->uri()), '/');

            foreach ([$last, Str::afterLast($route->getActionName(), '@')] as $word) {
                array_intersect(explode('_', Str::snake(str_replace('-', '_', $word))), self::OUTWARD) === [] || $found[] = $route->uri().' says '.$word;
            }
        }

        self::assertGreaterThan(150, $changes, 'The addresses were not found, so this reads nothing.');
        self::assertSame([], $found, 'Nothing here acts at a provider. Where the word means something else, a clearer one is better than a line in this test.');
    }

    /** @return list<class-string> */
    private static function ofTheCenter(): array
    {
        $of = self::under(self::CENTER);

        foreach (Route::getRoutes() as $route) {
            str_starts_with($route->uri(), 'api/v1/enterprise/') && $of[] = Str::before($route->getActionName(), '@');
        }

        return $of;
    }

    /** @return list<class-string> */
    private static function under(string $pattern): array
    {
        return array_values(preg_grep($pattern, array_keys(self::code())) ?: []);
    }
}
