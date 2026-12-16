<?php

declare(strict_types=1);

namespace Tests\Feature\Sync;

use App\Domain\Sync\DataSource;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * "Is this demo data?" has to be answered about the whole mirror, not about one account.
 *
 * `DataSource::describe()` read `OdooConnection::active()` and reported on that one row. With
 * two accounts connected — one still on the demo fixtures, one reading a real Odoo — the badge
 * described whichever was older and said nothing about the other. A dashboard combining both
 * would be labelled "live" while half the figures on it were invented, which is the opposite of
 * V3 §14's "maintain strict separation between demo and live data".
 *
 * `Odoo19SyncCompatibilityTest` covers the single-connection cases, including demo leftovers
 * after a switch. This file is only about what more than one account does to the answer.
 */
final class DataSourceBadgeTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function two_demo_accounts_are_demo(): void
    {
        $this->seedTwoConnections();

        $source = DataSource::describe();

        self::assertSame('demo', $source['state']);
        self::assertTrue($source['is_demo']);
        self::assertSame('mock', $source['provider']);
    }

    #[Test]
    public function two_live_accounts_are_live(): void
    {
        [$alpha, , , $beta] = $this->seedTwoConnections();
        $alpha->forceFill(['provider' => 'json2'])->save();
        $beta->forceFill(['provider' => 'json2'])->save();

        $source = DataSource::describe();

        self::assertSame('live', $source['state']);
        self::assertFalse($source['is_demo']);
        self::assertSame('json2', $source['provider']);
    }

    #[Test]
    public function one_live_account_beside_one_demo_account_is_mixed(): void
    {
        [$alpha, , , $beta] = $this->seedTwoConnections();
        $alpha->forceFill(['provider' => 'json2'])->save();
        $beta->forceFill(['provider' => 'mock'])->save();

        $source = DataSource::describe();

        self::assertSame(
            'mixed',
            $source['state'],
            'the mirror holds real records and demo fixtures side by side; calling that live is a lie',
        );
        self::assertTrue($source['is_demo'], 'the badge must stay on while any figure on screen could be invented');
        self::assertSame('mixed', $source['provider']);
    }

    #[Test]
    public function the_older_account_does_not_speak_for_the_newer_one(): void
    {
        // The defect in its plainest form: the oldest connection is live, the newer one is
        // not, and before this the badge simply reported the oldest.
        [$alpha, , , $beta] = $this->seedTwoConnections();
        $alpha->forceFill(['provider' => 'json2'])->save();

        self::assertNotSame('live', DataSource::describe()['state']);

        // …and the other way round, so the answer is not just "whichever is newer" either.
        $alpha->forceFill(['provider' => 'mock'])->save();
        $beta->forceFill(['provider' => 'json2'])->save();

        self::assertNotSame('demo', DataSource::describe()['state']);
    }

    #[Test]
    public function a_disabled_account_does_not_colour_the_badge(): void
    {
        [$alpha, , , $beta] = $this->seedTwoConnections();
        $alpha->forceFill(['provider' => 'json2'])->save();
        $beta->forceFill(['provider' => 'mock', 'is_active' => false])->save();

        self::assertSame(
            'live',
            DataSource::describe()['state'],
            'a disabled demo account is not being read from, so it does not make the live one mixed',
        );
    }

    #[Test]
    public function each_account_is_described_in_its_own_right(): void
    {
        [$alpha, , , $beta] = $this->seedTwoConnections();
        $alpha->forceFill(['provider' => 'json2'])->save();

        $connections = DataSource::describe()['connections'];

        self::assertSame([$alpha->id, $beta->id], array_column($connections, 'id'));
        self::assertSame(['Test', 'Second account'], array_column($connections, 'name'));
        self::assertSame(['live', 'demo'], array_column($connections, 'state'));
    }

    #[Test]
    public function the_report_names_each_account_and_the_folded_answer(): void
    {
        [$alpha, , , $beta] = $this->seedTwoConnections();
        $alpha->forceFill(['provider' => 'json2'])->save();

        $this->artisan('odoo:data-source')
            ->expectsOutputToContain('Mirror: mixed')
            ->expectsOutputToContain("Connection #{$alpha->id}: Test")
            ->expectsOutputToContain("Connection #{$beta->id}: Second account")
            ->expectsOutputToContain('DEMO dataset')
            ->assertSuccessful();
    }

    #[Test]
    public function with_no_account_at_all_the_answer_is_unchanged(): void
    {
        config(['premier.demo_mode' => false]);
        self::assertSame('unknown', DataSource::describe()['state']);

        config(['premier.demo_mode' => true]);
        $source = DataSource::describe();
        self::assertSame('demo', $source['state']);
        self::assertTrue($source['is_demo']);
        self::assertSame([], $source['connections']);
    }
}
