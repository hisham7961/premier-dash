<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Reconcile;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\EntityClock;
use App\Domain\Fabric\Contracts\Span;
use App\Domain\Fabric\Datasets\Datasets;
use App\Models\FabricTieLook;
use App\Models\LegalEntity;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The whole work for one company: first what follows from what, then what does not agree, for the days something came in
 * for since the last look, and for today, because what was only late yesterday may not be any more.
 */
final readonly class Reconciling
{
    /** Who can be tied. */
    private const DATASETS = ['orders', 'returns', 'charges', 'refunds', 'disputes', 'payouts', 'movements', 'bills', 'parcels', 'supplies', 'freights'];

    /** Looked at anew each night: a payout and its movement, cash of a carrier and a dispute may lie so far back and still move. */
    public const NIGHTLY_DAYS = 120;

    /** A row that was taken in before the last look may have been written after it: what lies so close is looked at twice. */
    private const OVERLAP_MINUTES = 15;

    /** Days that lie as close as this are one span, and a span is no longer than a month. */
    private const DAYS_BETWEEN = 3;

    private const LONGEST = 31;

    public function __construct(private Tying $tying, private Cases $cases, private EntityClock $clock) {}

    /** @return Tied what came of the ties; the cases tell of themselves */
    public function whatIsNew(int $company): Tied
    {
        $since = FabricTieLook::query()->where('legal_entity_id', $company)->value('seen_until');
        $until = CarbonImmutable::now();
        $days = $this->changed($company, $since === null ? null : CarbonImmutable::parse($since)->subMinutes(self::OVERLAP_MINUTES));
        $done = $this->over($company, self::spans([...$days, $this->clock->today(LegalEntity::query()->findOrFail($company))->toDateString()]));
        FabricTieLook::query()->upsert([['legal_entity_id' => $company, 'seen_until' => $until->utc()->format('Y-m-d H:i:s.uP'), 'looked_at' => now()->utc()->format('Y-m-d H:i:s.uP')]], ['legal_entity_id']);

        return $done;
    }

    /**
     * Everything of the last days again, or of the days some orders have. What a person or a rule decided about which
     * things are one changes what follows from an order without any row of it being new.
     *
     * @param  list<int>  $things  orders among the things of the company, none for all of the last days
     */
    public function again(int $company, int $days, array $things = []): Tied
    {
        if ($things === []) {
            $today = $this->clock->today(LegalEntity::query()->findOrFail($company));

            return $this->over($company, self::spans(array_map(static fn (int $ago): string => $today->subDays($ago)->toDateString(), range(0, $days))));
        }

        $on = DB::table('fabric_entity_links as l')->join('fabric_orders as o', static fn ($join) => $join->on('o.connect_source_id', 'l.connect_source_id')->on('o.key', 'l.key'))
            ->where('l.legal_entity_id', $company)->where('l.kind', 'order')->whereIn('l.fabric_entity_id', $things)->distinct()->pluck('o.on_day')->map(static fn (mixed $day): string => substr((string) $day, 0, 10))->all();

        return $this->over($company, self::spans($on));
    }

    /** @param  list<Span>  $spans */
    private function over(int $company, array $spans): Tied
    {
        $done = new Tied;

        foreach ($spans as $span) {
            $done = $done->and($this->tying->work($company, $span));
        }

        // What does not agree is told once all of it is tied, and not on the way there.
        foreach ($spans as $span) {
            $this->cases->look($company, $span);
        }

        return $done;
    }

    /** @return list<string> the days of every fact that came in or changed, and of every invoice of the books */
    private function changed(int $company, ?CarbonImmutable $since): array
    {
        $moment = ($since ?? CarbonImmutable::createFromTimestampUTC(0))->utc()->format('Y-m-d H:i:s.uP');
        $asked = array_map(static fn (string $dataset): string => $since === null
            ? 'select on_day from '.Datasets::get($dataset)->table().' where legal_entity_id = :c'
            : 'select f.on_day from fabric_records r join '.Datasets::get($dataset)->table()." f on f.fabric_record_id = r.id where r.legal_entity_id = :c and r.dataset = '{$dataset}' and r.taken_at >= :since", self::DATASETS);
        $given = ['c' => $company] + ($since === null ? [] : ['since' => $moment]);
        $books = CompanyAuthority::companiesBehind($company);

        if ($books !== [] && $since !== null) {
            $asked[] = "select date from invoices where company_id = any(:books::bigint[]) and move_type in ('out_invoice', 'out_refund') and synced_at >= :since and date is not null";
            $given['books'] = '{'.implode(',', $books).'}';
        }

        return array_map(static fn (object $one): string => $one->on_day, DB::select('select distinct on_day::text as on_day from ('.implode(' union all ', $asked).') one order by 1', $given));
    }

    /**
     * @param  list<string>  $days
     * @return list<Span>
     */
    private static function spans(array $days): array
    {
        $days = array_values(array_unique($days));
        sort($days);
        $spans = [];

        foreach ($days as $day) {
            $on = CarbonImmutable::parse($day);
            $last = array_key_last($spans);

            if ($last !== null && $spans[$last][1]->diffInDays($on) <= self::DAYS_BETWEEN && $spans[$last][0]->diffInDays($on) < self::LONGEST) {
                $spans[$last][1] = $on;
            } else {
                $spans[] = [$on, $on];
            }
        }

        return array_map(static fn (array $one): Span => new Span(...$one), $spans);
    }
}
