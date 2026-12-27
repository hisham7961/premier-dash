<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Access\FederatedToken;
use App\Domain\Analytics\Support\ProvenanceLine;
use App\Domain\Connect\Way\Line;
use App\Domain\Odoo\Contracts\OdooProvider;
use App\Domain\Odoo\OdooClient;
use App\Domain\Odoo\PrivateNetwork\PrivateDestinations;
use App\Domain\Odoo\ProviderFactory;
use App\Models\ReportExport;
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
        'cancel', 'fulfil', 'ship', 'book', 'reorder', 'reprice', 'deploy', 'merge', 'restart', 'scale', 'rollback', 'invoice', 'lodge', 'sign', 'push',
    ];

    #[Test]
    public function the_center_asks_odoo_nothing_and_signs_nobody_in(): void
    {
        // These tell what is on record about an account, and `NothingOfTheCenterLeavesTest` holds them to that.
        $from = self::reachedFrom(self::ofTheCenter(), [ProvenanceLine::class, OdooProvider::class, PrivateDestinations::class]);
        self::assertGreaterThan(900, count($from), 'Nothing was followed.');

        foreach ([OdooClient::class, ProviderFactory::class, FederatedToken::class] as $door) {
            self::assertArrayNotHasKey($door, $from, isset($from[$door]) ? self::way($door, $from) : '');
        }

        self::assertArrayHasKey(Line::class, $from, 'The one way out was not come to, so this reads nothing.');
    }

    /** What reads the public web is handed an address and gives back a page. Of an account, a source or a secret it knows no name. */
    #[Test]
    public function whoever_reads_the_public_web_names_no_account_and_no_secret(): void
    {
        [$wrong, $asked] = [[], 0];

        foreach (self::followed()[0] as $class => $names) {
            if (preg_match('#^App\\\\(?:Domain|Jobs|Providers)\\\\Research\\\\#', $class) === 1) {
                $asked++;

                foreach (preg_grep('#^App\\\\(?:Domain\\\\(?:Connect|Fabric|Enterprise)\\\\|Models\\\\(?:Connect|Fabric|Enterprise)[A-Z])#', $names) ?: [] as $one) {
                    $wrong[] = $class.' names '.$one;
                }
            }
        }

        self::assertGreaterThan(50, $asked);
        self::assertSame([], $wrong);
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

    /** Every file that comes in or goes out lies on the disk of the house and leaves through a controller that asks who is reading. */
    #[Test]
    public function no_file_of_the_center_lies_where_the_web_hands_it_out(): void
    {
        $disk = config('filesystems.disks.'.ReportExport::disk());
        self::assertFalse($disk['serve'] ?? false);
        self::assertStringStartsNotWith(public_path(), (string) $disk['root']);

        $wrong = array_filter(self::code(), static fn (string $code, string $class): bool => preg_match(self::CENTER, $class) === 1
            && preg_match('/public_path\(|temporaryUrl\(|asset\(|disk\(\s*[\'"]/', $code) === 1, ARRAY_FILTER_USE_BOTH);
        self::assertSame([], array_keys($wrong));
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
