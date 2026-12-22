<?php

declare(strict_types=1);

namespace App\Providers\Legal;

use App\Domain\Access\CompanyContext;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\Rules\PackVersions;
use App\Domain\Legal\Tax\TaxComputation;
use App\Domain\Legal\Tax\TaxComputationLine;
use App\Domain\Reporting\Definition\RuleReports;
use App\Models\Company;
use App\Models\LegalEntity;
use App\Models\LegalRuleVersion;
use Illuminate\Http\Request;
use WeakMap;

/**
 * The rule-based reports as rows, one company's working after another's.
 *
 * Asked three things of one report: whether it can be answered, its rows, and what its file has to
 * name. The working is kept for the length of the request so that all three speak of the same one.
 */
final readonly class RuleReportRows implements RuleReports
{
    private const BLANK = [
        'place' => null, 'place_ar' => null, 'base' => null, 'rate' => null, 'amount' => null,
        'currency' => null, 'rule' => null, 'rule_ar' => null, 'rule_version' => null,
    ];

    /** Reasons whose general sentence says nothing that the particular one beside it does not. */
    private const SAID_BY_ITS_DETAIL = [
        Unavailable::DATA_NOT_AVAILABLE, Unavailable::NO_RATE_RULE_IN_FORCE, Unavailable::RATE_NOT_SETTLED,
        Unavailable::RULES_DO_NOT_SETTLE_IT, Unavailable::WORKED_OUT_FROM_AN_UNKNOWN, Unavailable::NOBODY_RECORDED_IT,
    ];

    /** @var WeakMap<Request, array<string, TaxComputation>> */
    private WeakMap $worked;

    public function __construct(
        private RuleWorkings $workings,
        private CompanyContext $companies,
    ) {
        $this->worked = new WeakMap;
    }

    public function unmet(string $report, string $from, string $to): ?array
    {
        $why = [];

        foreach ($this->companies->companies() as $company) {
            $refused = $this->working($report, $company, $from, $to)->refused;

            if ($refused === null) {
                return null;
            }

            $why[$refused['key']][] = [$company->displayName(), $refused];
        }

        $several = count($why) > 1;

        // One reason shared by every company is said once. Two are told apart by whose they are.
        $sentence = static fn (string $in): string => implode(' ', array_map(
            static fn (array $because): string => ($several ? implode($in === 'ar' ? '، ' : ', ', array_column($because, 0)).': ' : '').$because[0][1][$in],
            array_values($why),
        ));

        return ['available' => false, 'missing' => array_keys($why), 'reason' => $sentence('en'), 'reason_ar' => $sentence('ar')];
    }

    public function rows(string $report, string $from, string $to): array
    {
        $rows = [];

        foreach ($this->companies->companies() as $company) {
            $rows = [...$rows, ...$this->ofCompany($company, $this->working($report, $company, $from, $to))];
        }

        return $rows;
    }

    public function about(string $report, string $from, string $to, bool $arabic): array
    {
        $entities = [];
        $versions = [];

        foreach ($this->companies->companies() as $company) {
            $versions = [...$versions, ...$this->working($report, $company, $from, $to)->ruleVersionIds()];
            $entity = EntityBooks::entityOf($company);

            if ($entity instanceof LegalEntity) {
                $entities[(int) $entity->id] = (string) ($arabic ? ($entity->name_ar ?? $entity->name) : $entity->name);
            }
        }

        return [
            'entity' => $entities === [] ? null : implode($arabic ? '، ' : ', ', $entities),
            'rules' => PackVersions::named(PackVersions::behind(array_values(array_unique($versions)))),
        ];
    }

    private function working(string $report, Company $company, string $from, string $to): TaxComputation
    {
        $which = implode('|', [$report, $company->id, $from, $to]);
        $kept = $this->worked[request()] ?? [];
        $kept[$which] ??= $this->workings->of($report, $company, $from, $to);
        $this->worked[request()] = $kept;

        return $kept[$which];
    }

    /** @return list<array<string, mixed>> */
    private function ofCompany(Company $company, TaxComputation $worked): array
    {
        $said = $worked->refused ?? $worked->notApplicable;

        if ($said !== null) {
            return [[
                ...self::BLANK,
                'company' => $company->displayName(),
                'level' => TaxComputationLine::HEADING,
                'line' => $worked->refused === null ? 'Not applicable' : 'Not available for this period',
                'line_ar' => $worked->refused === null ? 'لا ينطبق' : 'غير متاح لهذه الفترة',
                'note' => $said['en'],
                'note_ar' => $said['ar'],
            ]];
        }

        $titles = LegalRuleVersion::query()->with('rule')->whereKey($worked->ruleVersionIds())->get()
            ->mapWithKeys(static fn (LegalRuleVersion $version): array => [(int) $version->id => $version->rule]);

        return array_map(static function (TaxComputationLine $line) use ($company, $worked, $titles): array {
            $rule = $line->ruleVersionId === null ? null : $titles->get($line->ruleVersionId);
            $because = $line->amount !== null && ! $line->amount->isAvailable() ? self::because($line->amount) : null;

            return [
                'company' => $company->displayName(),
                'level' => $line->level,
                'line' => $line->label,
                'line_ar' => $line->labelAr,
                'place' => $line->place,
                'place_ar' => $line->placeAr,
                'base' => $line->base?->decimal(),
                'rate' => $line->rate,
                'amount' => $line->amount?->decimal(),
                // A place may tax in a currency that is not the one the books are kept in.
                'currency' => $line->amount === null && $line->base === null
                    ? null : (($line->amount?->money() ?? $line->base?->money())->currency ?? $worked->currency),
                'rule' => $rule?->title ?? $line->ruleKey,
                'rule_ar' => $rule?->title_ar ?? $rule?->title ?? $line->ruleKey,
                'rule_version' => $line->ruleVersionId,
                // Why there is no figure, or how there is one.
                'note' => $because['en'] ?? $line->how,
                'note_ar' => $because['ar'] ?? $line->howAr,
            ];
        }, $worked->lines);
    }

    /** @return array{en: string, ar: string} */
    private static function because(Metric $amount): array
    {
        $particular = $amount->detail !== null && $amount->detailAr !== null;

        return $particular && in_array($amount->reason, self::SAID_BY_ITS_DETAIL, true)
            ? ['en' => $amount->detail, 'ar' => $amount->detailAr]
            : Unavailable::describe((string) $amount->reason, $amount->detail, $amount->detailAr);
    }
}
