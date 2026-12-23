<?php

declare(strict_types=1);

namespace App\Http\Support\Consolidation;

use App\Domain\Access\CompanyContext;
use App\Domain\Consolidation\Papers\ChartDesk;
use App\Models\ConsolidationAccount;
use App\Models\ConsolidationAdjustment;
use App\Models\ConsolidationMatch;
use App\Models\ConsolidationMember;
use App\Models\ConsolidationPairRuling;
use App\Models\ConsolidationPolicy;
use App\Models\ConsolidationRun;
use App\Models\Currency;
use Illuminate\Database\Eloquent\Builder;

/** Everything a form about a group lets somebody choose from, with its words. */
final readonly class GroupOptions
{
    public function __construct(private CompanyContext $companies) {}

    /** @return array<string, mixed> */
    public function all(): array
    {
        // A group is opened over companies of several Odoo accounts, so the choice is of all the reader has.
        $companies = array_values(CompaniesNamed::of($this->companies->heldIds()));

        return [
            'companies' => $companies,
            'currencies' => Currency::query()
                ->where(static fn (Builder $one): Builder => $one->whereIn('odoo_connection_id', array_column(array_filter(array_column($companies, 'connection')), 'id'))->orWhereNull('odoo_connection_id'))
                ->distinct()->orderBy('code')->pluck('code')->all(),
            'kinds' => GroupWords::all('kind', ConsolidationRun::KINDS),
            'reaches' => GroupWords::all('reach', ConsolidationRun::REACHES),
            'controls' => array_map(static fn (array $control): array => $control + [
                'methods' => GroupWords::all('method', ConsolidationMember::METHODS_OF[$control['code']]),
            ], GroupWords::all('control', array_keys(ConsolidationMember::METHODS_OF))),
            'investments' => GroupWords::all('investment', ConsolidationMember::INVESTMENTS),
            'verdicts' => GroupWords::all('verdict', ConsolidationPairRuling::VERDICTS),
            'balances_rate' => GroupWords::one('balances_rate', ConsolidationPolicy::CLOSING),
            'flows_rates' => GroupWords::all('flows_rate', ConsolidationPolicy::FLOWS_RATES),
            'equity_rates' => GroupWords::all('equity_rate', ConsolidationPolicy::EQUITY_RATES),
            'rate_sources' => GroupWords::all('rate_source', ConsolidationPolicy::RATE_SOURCES),
            'period_alignments' => GroupWords::all('period_alignment', ConsolidationPolicy::ALIGNMENTS),
            'minority_methods' => GroupWords::all('minority_method', ConsolidationPolicy::MINORITY_METHODS),
            'classes' => GroupWords::all('class', ConsolidationAccount::CLASSES),
            'starts' => GroupWords::all('start', ChartDesk::STARTS),
            'entry_kinds' => GroupWords::all('entry_kind', ConsolidationAdjustment::KINDS),
            'match_states' => GroupWords::all('match_state', ConsolidationMatch::STATES),
        ];
    }
}
