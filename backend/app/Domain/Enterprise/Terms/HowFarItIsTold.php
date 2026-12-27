<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Terms;

use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Enterprise\Supply\Stock;
use App\Domain\Fabric\Contracts\Covered;
use App\Domain\Fabric\Contracts\TellsHowFarASourceGoes;
use App\Domain\Intelligence\Agreements\Stretch;
use App\Domain\Intelligence\FactSource;
use App\Domain\Intelligence\HistoricalCoverage;
use App\Domain\Intelligence\Told\Reach;
use App\Domain\Intelligence\Told\SaysHowFarItIsRead;
use App\Models\EnterpriseTerm;
use App\Models\SyncCheckpoint;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Whether anybody told of what was bought from one supplier on all the days of a stretch. A source that was connected in May
 * says nothing of March, and nothing is not that nothing was bought.
 */
final readonly class HowFarItIsTold
{
    public function __construct(private SaysHowFarItIsRead $reach, private TellsHowFarASourceGoes $runs) {}

    /** @param  string  $today  the day of the company; what it brings itself is not awaited yet */
    public function isTold(EnterpriseTerm $term, Stretch $days, string $today): bool
    {
        $last = min($days->to, CarbonImmutable::parse($today)->subDay()->toDateString());

        return $last < $days->from || $this->inTheBooks($term, $days->from, $last) || $this->byASource($term, $days->from, $last);
    }

    /** The books tell of everything since the day they are read back to, up to the last time they were read. */
    private function inTheBooks(EnterpriseTerm $term, string $from, string $to): bool
    {
        if (! Bought::isInTheBooks($term)) {
            return false;
        }

        $books = Stock::booksOf((int) $term->legal_entity_id);
        $steps = FactSource::syncSteps(($term->body['counts'] ?? 'ordered') === 'invoiced' ? FactSource::INVOICE_LINES : FactSource::PURCHASE_LINES);
        $begins = HistoricalCoverage::readBackTo($steps, $books)?->toDateString();
        $read = SyncCheckpoint::query()->whereIn('step_key', $steps)->whereNotNull('last_success_at')->whereIn('odoo_connection_id', DB::table('companies')->whereIn('id', $books)->select('odoo_connection_id'))
            ->where(static fn (object $any): object => $any->whereNull('company_id')->orWhereIn('company_id', $books))->min('last_success_at');

        return ($begins === null || $begins <= $from) && ($read === null || BusinessTime::dayOf(CarbonImmutable::parse($read)) > $to);
    }

    /** One that knows the supplier is enough. Which days one tells whole is known where it is read; of any other only that it began. */
    private function byASource(EnterpriseTerm $term, string $from, string $to): bool
    {
        $company = (int) $term->legal_entity_id;

        if (($term->body['counts'] ?? 'ordered') === 'invoiced') {
            return false;
        }

        $supplier = (string) Bought::supplierOf($term);
        $knows = str_starts_with($supplier, 'thing:') ? DB::table('fabric_entity_links')->where('legal_entity_id', $company)->where('fabric_entity_id', (int) substr($supplier, 6))->where('state', 'linked')->whereNull('valid_to')->whereNotNull('connect_source_id')->pluck('connect_source_id')->map(intval(...))->all() : [];
        $isRead = array_map(static fn (Covered $one): int => $one->source, array_filter($this->runs->among([$company], 'supplies'), static fn (Covered $one): bool => $one->state !== Covered::NOT_READ));

        return array_any($this->reach->of([$company], 'supplies'), static fn (Reach $one): bool => in_array($one->source, $knows, true) && ! $one->isNothingYet() && $one->from <= (in_array($one->source, $isRead, true) ? $from : $to) && max($one->to, $one->readOn ?? '') >= $to);
    }
}
