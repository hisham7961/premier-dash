<?php

declare(strict_types=1);

namespace App\Http\Support\Consolidation;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Consolidation\CompanyAccounts;
use App\Domain\Consolidation\Governing;
use App\Domain\Consolidation\Papers\PaperDesk;
use App\Domain\Consolidation\Papers\Papers;
use App\Domain\Consolidation\Papers\StructurePaper;
use App\Domain\Money\Money;
use App\Http\Support\Refusal;
use App\Models\ConsolidationAccount;
use App\Models\ConsolidationAdjustment;
use App\Models\ConsolidationAdjustmentLine;
use App\Models\ConsolidationChart;
use App\Models\ConsolidationMember;
use App\Models\ConsolidationPairRuling;
use App\Models\ConsolidationPolicy;
use App\Models\ConsolidationStructure;
use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Model;

/**
 * What a group rests on as a page shows it: what it says, where it stands, and what this reader may
 * do about it now.
 *
 * One that waits carries the digest of what was put up. Whoever decides sends it back, so that what
 * they decided on is what they were shown.
 */
final readonly class PaperView
{
    /** What the four of them need besides what each is made of. */
    public const WITH = ['preparer:id,name,deleted_at', 'decider:id,name,deleted_at', 'approval.requester:id,name,deleted_at', 'group'];

    public function __construct(private Papers $papers, private ApprovalGate $gate, private Governing $governing, private CompanyAccounts $accounts) {}

    /** @return list<string> what has to be read with one of them before it can be shown whole */
    public static function everythingOf(Model $paper): array
    {
        return [...self::WITH, ...match (true) {
            $paper instanceof ConsolidationStructure => ['members', 'rulings'],
            $paper instanceof ConsolidationChart => ['accounts', 'mappings'],
            $paper instanceof ConsolidationAdjustment => ['lines', 'reverses.lines', 'reversal.approval'],
            default => [],
        }];
    }

    /** @return array<string, mixed> one line of a list */
    public function short(Model $paper): array
    {
        $isEntry = $paper instanceof ConsolidationAdjustment;

        return [
            'id' => (int) $paper->id,
            'number' => (int) ($isEntry ? $paper->number : $paper->version),
            'status' => GroupWords::one('status', PaperDesk::standingOf($paper)),
            'effective_from' => ($isEntry ? $paper->effective_on : $paper->effective_from)->toDateString(),
            'prepared_by' => $paper->preparer?->name,
            'prepared_at' => $paper->created_at?->toIso8601String(),
            'decided_by' => $paper->decider?->name,
            'decided_at' => $paper->decided_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> an entry as a list shows it: what kind, how much and whether it was taken back */
    public function entryInAList(ConsolidationAdjustment $entry): array
    {
        return $this->short($entry) + array_intersect_key(self::entry($entry), array_flip(['kind', 'currency', 'total', 'reason', 'reverses', 'reversed_by']));
    }

    /** @return array<string, mixed> */
    public function whole(Model $paper, User $reader): array
    {
        return $this->short($paper) + ['note' => $paper->note ?? null] + match (true) {
            $paper instanceof ConsolidationStructure => self::structure($paper),
            $paper instanceof ConsolidationPolicy => self::policy($paper),
            $paper instanceof ConsolidationChart => $this->chart($paper),
            $paper instanceof ConsolidationAdjustment => $this->entryWithNames($paper),
        } + $this->standing($paper, $reader);
    }

    /** @return array<string, mixed> */
    private function standing(Model $paper, User $reader): array
    {
        $stands = PaperDesk::standingOf($paper);
        $isDraft = $stands === ConsolidationStructure::DRAFT;
        $isWaiting = $stands === ConsolidationStructure::WAITING;
        $prepares = $reader->hasPermission(Permissions::FINANCE_PREPARE_CONSOLIDATION);
        // Nothing is added to a group that was put away. A request still waiting there can be taken back.
        $isKept = $paper->group->archived_at === null;
        $decides = $isWaiting && $isKept && $this->gate->mayDecideThis($reader, $paper->approval);
        $mayAnswer = $decides && $this->gate->mayAnswer($reader, $paper->approval);
        // A request is taken back by whoever made it, or by somebody who could decide it.
        $takesBack = $isWaiting && $prepares && ((int) $paper->approval->requested_by === (int) $reader->id || $this->gate->holdsItsPermission($reader, $paper->approval));

        return [
            'approval' => ! $isWaiting ? null : [
                'id' => (int) $paper->approval_id,
                'digest' => (string) $paper->digest,
                'asked_by' => $paper->approval?->requester?->name,
                'asked_at' => $paper->approval?->requested_at?->toIso8601String(),
                'note' => $paper->approval?->request_note,
            ],
            'may' => [
                'change' => $isDraft && $prepares && $isKept,
                'put_up' => $isDraft && $prepares && $isKept,
                'take_back' => $takesBack,
                'drop' => ($isDraft && $prepares) || $takesBack,
                'decide' => $mayAnswer,
            ],
            // Whoever prepared it is owed what was said when it was decided.
            'decision_note' => in_array($stands, [ConsolidationStructure::APPROVED, ConsolidationStructure::REFUSED], true) ? $paper->approval?->decision_note : null,
            // Somebody who could decide it and may not decide this one is told why.
            'decided_by_another' => $decides && ! $mayAnswer ? Refusal::sentences(['you_prepared_it'], 'consolidation')[0] : null,
            'still_missing' => $isDraft ? Refusal::sentences($this->papers->of($paper)->missing($paper), 'consolidation') : [],
        ];
    }

    /** @return array<string, mixed> */
    private static function structure(ConsolidationStructure $paper): array
    {
        $companies = CompaniesNamed::of([
            ...$paper->members->pluck('company_id'), ...$paper->rulings->pluck('company_id'), ...$paper->rulings->pluck('other_company_id'),
        ]);

        return [
            'members' => $paper->members->map(static fn (ConsolidationMember $one): array => [
                'company' => $companies[(int) $one->company_id] ?? null,
                'ownership' => self::plain((string) $one->ownership),
                'control' => GroupWords::one('control', $one->control),
                'method' => GroupWords::one('method', $one->method),
                'joined_on' => $one->joined_on?->toDateString(),
                'left_on' => $one->left_on?->toDateString(),
                'investment' => GroupWords::one('investment', $one->investment),
                'basis' => $one->basis,
            ])->values()->all(),
            'rulings' => $paper->rulings->map(static fn (ConsolidationPairRuling $one): array => [
                'company' => $companies[(int) $one->company_id] ?? null,
                'other' => $companies[(int) $one->other_company_id] ?? null,
                'verdict' => GroupWords::one('verdict', $one->verdict),
                'counts' => $companies[(int) $one->counts_company_id] ?? null,
                'left_out' => $companies[StructurePaper::copy($one)] ?? null,
                'basis' => $one->basis,
            ])->values()->all(),
        ];
    }

    /** @return array<string, mixed> */
    public static function policy(ConsolidationPolicy $paper): array
    {
        return [
            'currency' => $paper->currency_code,
            'balances_rate' => GroupWords::one('balances_rate', $paper->balances_rate),
            'flows_rate' => GroupWords::one('flows_rate', $paper->flows_rate),
            'equity_rate' => GroupWords::one('equity_rate', $paper->equity_rate),
            'rate_source' => GroupWords::one('rate_source', $paper->rate_source),
            'rate_company' => $paper->rate_company_id === null ? null : CompaniesNamed::of([$paper->rate_company_id])[(int) $paper->rate_company_id] ?? null,
            'period_alignment' => GroupWords::one('period_alignment', $paper->period_alignment),
            'minority_method' => GroupWords::one('minority_method', $paper->minority_method ?? 'none'),
        ];
    }

    /** The accounts, how many of each company's stand on them, and how many do not. Which ones is a page of its own. @return array<string, mixed> */
    private function chart(ConsolidationChart $paper): array
    {
        $placed = $paper->mappings->countBy('consolidation_account_id');
        $of = $paper->mappings->groupBy('company_id');
        $companies = CompaniesNamed::of($paper->group->companyIds());

        return [
            'companies' => array_map(function (int $id, array $company) use ($of): array {
                $own = array_filter($this->accounts->of($id), static fn (array $one): bool => ! $one['beside']);
                $placed = count(array_intersect_key($own, array_flip($of->get($id)?->pluck('account_odoo_id')->all() ?? [])));

                return ['company' => $company, 'accounts' => count($own), 'placed' => $placed, 'not_placed' => count($own) - $placed];
            }, array_keys($companies), $companies),
            'accounts' => $paper->accounts->map(static fn (ConsolidationAccount $one): array => [
                'code' => $one->code, 'name' => $one->name, 'name_ar' => $one->name_ar,
                'class' => GroupWords::one('class', $one->class), 'placed' => (int) ($placed[$one->id] ?? 0),
            ])->values()->all(),
            'placed' => $paper->mappings->count(),
        ];
    }

    /** With what each account is called in the accounts that govern on its day. @return array<string, mixed> */
    private function entryWithNames(ConsolidationAdjustment $paper): array
    {
        $said = self::entry($paper);
        $named = $this->governing->chart((int) $paper->consolidation_group_id, $paper->effective_on->toDateString())?->accounts->keyBy('code');

        return ['lines' => array_map(static fn (array $line): array => $line + [
            'account_name' => $named?->get($line['account_code'])?->name, 'account_name_ar' => $named?->get($line['account_code'])?->name_ar,
        ], $said['lines'])] + $said;
    }

    /** @return array<string, mixed> */
    private static function entry(ConsolidationAdjustment $paper): array
    {
        $companies = CompaniesNamed::of($paper->lines->pluck('company_id'));
        $total = $paper->lines->reduce(static fn (BigDecimal $sum, ConsolidationAdjustmentLine $one): BigDecimal => $sum->plus((string) $one->debit), BigDecimal::zero());
        $amount = static fn (string $amount): ?Metric => BigDecimal::of($amount)->isZero() ? null : Metric::ok(Money::of($amount, $paper->currency_code), ['exact' => self::plain($amount)]);

        return [
            'kind' => GroupWords::one('entry_kind', $paper->kind),
            'currency' => $paper->currency_code,
            'total' => Metric::ok(Money::of($total, $paper->currency_code)),
            'reason' => $paper->reason,
            'evidence' => $paper->evidence,
            'reverses' => $paper->reverses === null ? null : ['id' => (int) $paper->reverses->id, 'number' => (int) $paper->reverses->number],
            'reversed_by' => $paper->reversal === null ? null : [
                'id' => (int) $paper->reversal->id, 'number' => (int) $paper->reversal->number, 'status' => GroupWords::one('status', PaperDesk::standingOf($paper->reversal)),
            ],
            'lines' => $paper->lines->map(static fn (ConsolidationAdjustmentLine $one): array => [
                'account_code' => $one->account_code,
                'class' => GroupWords::one('class', $one->account_class),
                'company' => $companies[(int) $one->company_id] ?? null,
                'debit' => $amount((string) $one->debit),
                'credit' => $amount((string) $one->credit),
                'description' => $one->description,
            ])->values()->all(),
        ];
    }

    private static function plain(string $number): string
    {
        return (string) BigDecimal::of($number)->strippedOfTrailingZeros();
    }
}
