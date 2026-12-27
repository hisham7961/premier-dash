<?php

declare(strict_types=1);

/*
 * A million orders, for measuring: five companies of their own, two years, a shop and a payment company each. The
 * first company has all its other sources besides, so that no page is without anything to read.
 *
 * THIS GOES ROUND THE INTAKE. Every row is read by its strict reader (`Fabric\Intake\Reads`), so nothing stands here
 * that it would refuse; the records, the facts and their parts are then written with COPY, in the columns the intake
 * writes. What it does beside that is left out: nothing is compared with what stands, nothing is told to the hub, no
 * contradiction is noted. Accounts, sources and readings are written as rows too, and only the switch is turned by its
 * own class. So it says how fast a million orders are read and nothing about how fast they are taken in. Which records
 * mean the same thing is not looked for either: `php artisan premier:things-match` does that, and is worth a clock.
 *
 * LARGE_ORDERS says another number of orders than a million. A million takes five and a half gigabytes and three quarters of an hour on a busy machine.
 */

use App\Domain\Enterprise\Center\EnterpriseSwitch;
use App\Domain\Fabric\Contracts\Taking;
use App\Models\ConnectAccount;
use App\Models\ConnectRun;
use App\Models\ConnectSource;
use App\Models\ConnectStream;
use App\Models\LegalEntity;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use World\Business;
use World\ByCopy;
use World\Calendar;
use World\Catalogue;
use World\Plan;

require_once __DIR__.'/Business.php';
require_once __DIR__.'/ByCopy.php';
require_once dirname(__DIR__, 3).'/backend/vendor/autoload.php';
(require dirname(__DIR__, 3).'/backend/bootstrap/app.php')->make(Kernel::class)->bootstrap();

if (app()->isProduction() || ! str_starts_with(DB::connection()->getDatabaseName(), 'pd_')) {
    fwrite(STDERR, "Refused: this writes invented companies, and only into a database whose name starts with pd_.\n");
    exit(1);
}

final class Large
{
    private const COMPANIES = [
        ['Cedarline Large One', 'KWD', 'KW', 10_800, 1.0], ['Cedarline Large Two', 'AED', 'AE', 14_400, 12.0], ['Cedarline Large Three', 'SAR', 'SA', 10_800, 12.2],
        ['Cedarline Large Four', 'USD', 'US', 0, 3.25], ['Cedarline Large Five', 'KWD', 'KW', 10_800, 1.0],
    ];

    private const MONTHS = 24;

    /** The sources every company has. The rest belongs to the first. */
    private const HEAVY = ['shop', 'pay'];

    /** Of these a thing is told more than once, and they are few enough to be held until its last state is known. */
    private const TOLD_AGAIN = ['ad_days', 'campaigns', 'creatives', 'listings', 'promotions', 'plans', 'subscriptions', 'bills', 'resources', 'service_checks', 'incidents', 'cost_lines', 'usage_days', 'work_items', 'supplies', 'freights'];

    public readonly ByCopy $copy;

    private readonly CarbonImmutable $now;

    public function __construct(private readonly User $owner)
    {
        $this->copy = new ByCopy;
        $this->now = CarbonImmutable::now('UTC');
    }

    public function make(int $orders): void
    {
        $until = intdiv($this->now->getTimestamp(), 86_400) - 1;
        $from = Calendar::month($until - 14, 1 - self::MONTHS);

        foreach (self::COMPANIES as $which => [$name, $currency, $country, $offset, $forADinar]) {
            $began = microtime(true);
            $company = LegalEntity::query()->create(['kind' => 'registered', 'status' => 'active', 'name' => $name.' Example', 'name_ar' => 'شركة الأرز الكبيرة '.($which + 1).' مثال', 'country_code' => $country, 'entity_form' => 'WLL',
                'registration_number' => 'EXAMPLE-L'.($which + 1), 'functional_currency' => $currency, 'tax_residency_country' => $country, 'created_by' => $this->owner->id]);
            app(EnterpriseSwitch::class)->turn($company, true, $this->owner, 'It is there to be measured.');
            $plan = new Plan('large-'.($which + 1), 'premier', $currency, $country, $offset, $from, $until, $orders / count(self::COMPANIES) / ($until - $from + 1), 0, [Catalogue::abc($currency, $forADinar), ...Catalogue::of($currency, $forADinar)]);
            $this->live($plan, $company, $which === 0);
            fwrite(STDERR, sprintf("%s: %d seconds\n", $company->name, microtime(true) - $began));
        }

        $this->copy->end();
    }

    private function live(Plan $plan, LegalEntity $company, bool $withAll): void
    {
        $sources = [];
        $held = [];
        $runs = [];

        foreach ((new Business($plan))->told() as [$source, $dataset, $key, $at, $fields, $below]) {
            if (! $withAll && ! in_array($source, self::HEAVY, true)) {
                continue;
            }

            $of = $source.'|'.$dataset;
            $sources[$source] ??= $this->source($plan, $company, $source);
            $runs[$of] ??= $this->reading($sources[$source], $dataset, $plan);
            $row = [$dataset, $key, $at, $fields, $below];

            if (in_array($dataset, self::TOLD_AGAIN, true)) {
                $held[$of][$key][] = $row;
            } else {
                $this->take($sources[$source], $runs[$of], [$row]);
            }
        }

        foreach ($held as $of => $things) {
            foreach ($things as $states) {
                usort($states, static fn (array $one, array $other): int => $one[2] <=> $other[2]);
                $this->take($sources[strstr($of, '|', true)], $runs[$of], $states);
            }
        }

        $this->copy->flush();

        foreach ($runs as $of => $run) {
            $run->update(['rows_seen' => $run->rows_fresh + $run->rows_changed]);
        }
    }

    /** @param  list<array{0: string, 1: string, 2: int, 3: array<string, mixed>, 4: array<string, list<array<string, mixed>>>}>  $states */
    private function take(ConnectSource $source, ConnectRun $run, array $states): void
    {
        $this->copy->take($source, (int) $run->id, $states);
        $run->rows_fresh++;
        $run->rows_changed += count($states) - 1;
    }

    /** The account it is read through stands on its own, as an account of a payment company would. */
    private function source(Plan $plan, LegalEntity $company, string $name): ConnectSource
    {
        $told = $plan->sources()[$name];
        $isFile = $told['provider'] === 'file';
        $account = ConnectAccount::query()->create(['legal_entity_id' => $company->id, 'provider' => $told['provider'], 'origin' => $isFile ? ConnectAccount::FILE : ConnectAccount::SHIPPED, 'name' => $told['name'], 'state' => ConnectAccount::ACTIVE, 'manifest_version' => 1, 'created_by' => $this->owner->id, 'state_by' => $this->owner->id]);

        return ConnectSource::query()->create(['connect_account_id' => $account->id, 'held_by' => $company->id, 'legal_entity_id' => $company->id, 'kind' => $told['kind'], 'key' => $name.'-1', 'name' => $told['name'], 'currency' => $told['currency'],
            'zone' => $plan->country === 'US' ? 'UTC' : 'Asia/Kuwait', 'state' => ConnectSource::GIVEN, 'given_at' => $this->now, 'given_by' => $this->owner->id])->refresh();
    }

    /** That its history was read to the end, which is what a figure asks before it calls itself whole. */
    private function reading(ConnectSource $source, string $dataset, Plan $plan): ConnectRun
    {
        $from = Calendar::told($plan->from);
        $begins = CarbonImmutable::parse($from, $source->zone)->utc();
        $stream = ConnectStream::query()->create(['legal_entity_id' => $source->legal_entity_id, 'connect_source_id' => $source->id, 'dataset' => $dataset, 'is_on' => true, 'every_minutes' => 1_440, 'from_day' => $from, 'state' => ConnectStream::WELL, 'mark_at' => $this->now,
            'covers' => [[$begins->toIso8601ZuluString(), $this->now->toIso8601ZuluString()]], 'asked_at' => $this->now, 'whole_at' => $this->now, 'told_at' => $this->now, 'next_at' => $this->now->addDay(), 'on_since' => $this->now, 'set_by' => $this->owner->id]);

        return ConnectRun::query()->create(['legal_entity_id' => $source->legal_entity_id, 'connect_source_id' => $source->id, 'connect_stream_id' => $stream->id, 'connect_account_id' => $source->connect_account_id, 'lane' => ConnectRun::PAST, 'mode' => Taking::FULL,
            'since_at' => $begins, 'asked_by' => $this->owner->id, 'is_believed' => false, 'manifest_version' => 1, 'state' => ConnectRun::WHOLE, 'due_at' => $this->now, 'began_at' => $this->now, 'read_at' => $this->now, 'ended_at' => $this->now, 'rows_fresh' => 0, 'rows_changed' => 0]);
    }
}

DB::connection()->disableQueryLog();
$owner = User::query()->where('is_owner', true)->orderBy('id')->first() ?? throw new RuntimeException('Whoever owns the installation has to be there: make a world first, or an owner.');

if (LegalEntity::query()->withoutLegalEntityScope()->where('registration_number', 'EXAMPLE-L1')->exists()) {
    fwrite(STDERR, "The large companies stand here already, and are the same whenever they are made.\n");
    exit(0);
}

app(EnterpriseSwitch::class)->isOn() || app(EnterpriseSwitch::class)->turn(null, true, $owner, 'It is there to be measured.');
$large = new Large($owner);
$large->make((int) (getenv('LARGE_ORDERS') ?: 1_000_000));
DB::statement('analyze');
ksort($large->copy->counted);

foreach ($large->copy->counted as $dataset => $things) {
    fwrite(STDERR, sprintf("  %-16s %9d things\n", $dataset, $things));
}

echo json_encode(['owner' => $owner->createToken('screens', ['*'], now()->addDays(30))->plainTextToken, 'companies' => LegalEntity::query()->withoutLegalEntityScope()->where('registration_number', 'like', 'EXAMPLE-L%')->orderBy('id')->pluck('id')->all()], JSON_PRETTY_PRINT).PHP_EOL;
fwrite(STDERR, "\nIt went round the intake: read by its reader, written with COPY.\n");
