<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Guard\Ask;

use App\Domain\Access\EntityClock;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Intelligence\Insights\Unavailable;
use App\Domain\Money\Money;
use App\Models\LegalEntity;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** A customer disputes a payment and the last day to answer is near. Unanswered it is lost, whoever was right. */
final class DisputeEnds extends OverACompany
{
    protected const USUAL = ['days' => '7', 'urgent_days' => '3', 'at_most' => '5'];

    public function __construct(string $key, string $right, private readonly EntityClock $clock)
    {
        parent::__construct($key, $right);
    }

    protected function look(LegalEntity $company, DateRange $days, MetricContext $context): array|Unavailable
    {
        $today = $this->clock->today($company);
        $its = DB::table('fabric_disputes as d')->leftJoin('connect_sources as s', static fn ($on) => $on->on('s.id', '=', 'd.connect_source_id')->on('s.legal_entity_id', '=', 'd.legal_entity_id'))->where('d.legal_entity_id', $company->id)->whereNull('d.gone_at')->where('d.state', 'open')
            ->whereNotNull('d.answer_by')->whereBetween('d.answer_by', [$today->utc(), $today->addDays((int) $this->at('days') + 1)->utc()])->orderBy('d.answer_by')->limit((int) $this->at('at_most'))->get(['d.connect_source_id', 'd.key', 'd.amount', 'd.currency', 'd.answer_by', 's.name']);

        return $its->map(function (object $one) use ($today): Insight {
            $until = CarbonImmutable::parse($one->answer_by)->setTimezone($today->timezone);
            $left = (int) $today->diffInDays($until->startOfDay());
            $amount = Money::fromDatabase($one->amount, trim((string) $one->currency));

            return $this->found('dispute', ['name' => (string) $one->name, 'amount' => self::amount($amount), 'day' => $until->toDateString(), 'n' => $left], $left <= (int) $this->at('urgent_days') ? Insight::URGENT : Insight::NOTABLE, ['days' => $left, 'amount' => self::amount($amount), 'answer_by' => $until->toDateString()],
                max(1, 100 - $left), ['/enterprise/treasury', ['view' => 'treasury.refunds']], 'dispute:'.$one->connect_source_id.':'.mb_substr($one->key, 0, 150), Insight::DOWN);
        })->all();
    }
}
