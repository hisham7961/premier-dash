<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Spend;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\EntityClock;
use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Money\CurrencyConverter;
use App\Domain\Money\MissingExchangeRateException;
use App\Domain\Money\Money;
use App\Domain\Research\Limits\ResearchBudgets;
use App\Domain\Research\Limits\RunAllowance;
use App\Domain\Research\Limits\Unit;
use App\Domain\Strategy\Approval\ApprovedRecord;
use App\Domain\Strategy\Approval\HearsItIsNotAskedAnyMore;
use App\Domain\Strategy\Approval\WhatIsApproved;
use App\Domain\Strategy\Center\Changes;
use App\Domain\Strategy\Contracts\Change;
use App\Domain\Strategy\Figures\WhoseRates;
use App\Domain\Strategy\Profile\Knowledge;
use App\Models\AiProvider;
use App\Models\Approval;
use App\Models\LegalEntity;
use App\Models\ResearchBudget;
use App\Models\ResearchPause;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Lang;
use RuntimeException;

/**
 * How a company comes to a research budget: somebody asks for it, and somebody who may says yes to exactly
 * that. An owner may do both at once. Until then nothing is paid, whatever is asked for.
 */
final readonly class BudgetDesk implements ApprovedRecord, HearsItIsNotAskedAnyMore
{
    public const TABLE = 'research_budgets';

    public function __construct(
        private ResearchBudgets $budgets,
        private ApprovalGate $gate,
        private EntityClock $clock,
        private Changes $changes,
    ) {}

    /**
     * @param  array<string, mixed>  $says  the columns of `research_budgets` a person fills in, money in `currency`
     * @param  bool  $atOnce  an owner says yes in the same step
     * @return array{0: ResearchBudget|null, 1: list<string>} and what stands in the way
     */
    public function ask(Knowledge $who, array $says, User $by, bool $atOnce = false): array
    {
        $company = $who->company;
        $problems = [];

        if (! CompanyAuthority::holdsForEntity($by, Permissions::STRATEGY_MANAGE_RESEARCH, (int) $company->id) || ($atOnce && ! $by->is_owner)) {
            return [null, ['not_permitted']];
        }

        if (($says['until'] ?? null) !== null && $says['until'] < $this->clock->today($company)->toDateString()) {
            $problems[] = 'until_is_past';
        }

        if (($says['month_money'] ?? null) !== null && ($says['paid_sources'] ?? []) === []) {
            $problems[] = 'nothing_to_pay_for';
        }

        if (($says['month_money'] ?? null) === null && (($says['paid_sources'] ?? []) !== [] || isset($says['limits'][Unit::TOKENS]))) {
            $problems[] = 'money_is_missing';
        }

        foreach (['day_money', 'run_money'] as $part) {
            if (($says[$part] ?? null) !== null && BigDecimal::of($says[$part])->isGreaterThan($says['month_money'] ?? '0')) {
                $problems[] = 'more_than_the_month';
            }
        }

        $inUsd = $problems === [] ? $this->inTheCurrencyOfProviders($company, $says) : [];

        if ($inUsd === null) {
            $problems[] = 'no_rate';
        }

        if ($problems !== []) {
            return [null, $problems];
        }

        $budget = null;

        try {
            DB::transaction(function () use ($company, $says, $inUsd, $by, $atOnce, &$budget, &$problems): void {
                // Two who ask at once settle it one after the other, and the later one is what stands.
                LegalEntity::query()->whereKey($company->id)->lockForUpdate()->firstOrFail();
                $waits = $this->budgets->sameWork($company, $says)->where('state', ResearchBudget::WAITING)->lockForUpdate()->first();

                if ($waits !== null) {
                    $this->gate->supersede((int) $waits->approval_id, $by);
                    // Also where the gate could not reach it any more.
                    $this->budgets->withdraw($waits, $by);
                }

                $budget = $this->budgets->propose($company, [...$says, ...$inUsd], $by);
                $payload = $this->whatIsApproved($budget)->payload();
                [$request, $problems] = $this->gate->request(
                    ApprovalOperation::RESEARCH_BUDGET_APPROVE, $by, $payload, legalEntityId: (int) $company->id,
                    subjectType: self::TABLE, subjectId: (int) $budget->id, subjectVersion: (string) $budget->version, note: $budget->because,
                );

                if ($request !== null) {
                    $budget->update(['approval_id' => $request->id]);
                    [, $problems] = $atOnce ? $this->gate->approve((int) $request->id, $by, (string) $request->payload_digest) : [null, $problems];
                }

                if ($problems !== []) {
                    throw new RuntimeException('taken back');
                }
            });
        } catch (RuntimeException $e) {
            return $problems === [] ? throw $e : [null, $problems];
        }

        return [$budget?->refresh(), []];
    }

    /** @return list<string> what stands in the way of the answer */
    public function answer(ResearchBudget $budget, bool $yes, User $by, string $seenDigest, ?string $note = null): array
    {
        return $budget->state !== ResearchBudget::WAITING || $budget->approval_id === null ? ['not_waiting']
            : ($yes ? $this->gate->approve((int) $budget->approval_id, $by, $seenDigest, $note) : $this->gate->reject((int) $budget->approval_id, $by, $seenDigest, $note))[1];
    }

    /** @return list<string> */
    public function takeBack(ResearchBudget $budget, User $by): array
    {
        return $budget->state !== ResearchBudget::WAITING || $budget->approval_id === null ? ['not_waiting'] : $this->gate->withdraw((int) $budget->approval_id, $by)[1];
    }

    public function find(Approval $request, bool $lock = false): ?Model
    {
        return ResearchBudget::query()->when($lock, static fn ($budgets) => $budgets->lockForUpdate())->find($request->subject_id);
    }

    public function whatIsApproved(Model $record): WhatIsApproved
    {
        // The same whoever reads it, because the yes is given to these very words.
        return new WhatIsApproved(
            title: (string) __('strategy_spend.approval.title', ['work' => self::workOf($record, 'ar')], 'ar'),
            version: (int) $record->version,
            contentDigest: $record->contentDigest(),
            budget: $record->month_money === null ? null : Money::of((string) $record->month_money, (string) $record->currency),
            assumptions: self::inLines($record),
            responsibleId: $record->asked_by === null ? null : (int) $record->asked_by,
            until: $record->until?->toDateString(),
            scope: $record->module ?? 'all',
        );
    }

    public function preparers(Model $record): array
    {
        return $record->asked_by === null ? [] : [(int) $record->asked_by];
    }

    public function objections(Model $record, User $by): array
    {
        return array_values(array_filter([
            (int) $record->asked_by === (int) $by->id && ! $by->is_owner ? 'asked_by_the_same' : null,
            $record->until !== null && $record->until->toDateString() < $this->clock->today($record->legalEntity)->toDateString() ? 'until_is_past' : null,
        ]));
    }

    public function decided(Model $record, Approval $decided, User $by): void
    {
        $this->budgets->decided($record, $decided, $by);

        if ($decided->status === Approval::APPROVED) {
            $this->changes->tell($record->legalEntity, new Change(Change::BUDGET, now()->toImmutable(), self::TABLE, (int) $record->id, array_filter([$record->module])));
        }
    }

    public function notAskedAnyMore(Model $record, Approval $request, ?User $by): void
    {
        $this->budgets->withdraw($record, $by);
    }

    /** The work a budget is for, or that its pause stopped: all of it or one kind, one watchlist of it, one paid source of it. */
    public static function workOf(ResearchBudget|ResearchPause $one, string $locale): string
    {
        $work = (string) __($one->module === null ? 'strategy_spend.all_research' : 'strategy_spend.modules.'.$one->module, locale: $locale);
        $work = $one->watchlist_id === null ? $work : (string) __('strategy_spend.one_watchlist', ['work' => $work], $locale);

        return $one->provider === null ? $work : (string) __('strategy_spend.one_source', ['work' => $work, 'source' => self::sourceNamed($one->provider, $locale)], $locale);
    }

    private static function sourceNamed(string $key, string $locale): string
    {
        return $key === RunAllowance::PAID_SEARCH ? (string) __('strategy_spend.paid_search', locale: $locale)
            : (string) (AiProvider::query()->where('key', $key)->first()?->getAttribute($locale === 'ar' ? 'name_ar' : 'name') ?? $key);
    }

    /**
     * What it allows, line by line in Arabic and English, because whoever is asked may read either and the
     * request says the same to both.
     *
     * @return list<string>
     */
    private static function inLines(ResearchBudget $budget): array
    {
        $lines = [];

        foreach (['ar', 'en'] as $locale) {
            $say = static fn (string $key, array $with = []): string => (string) __('strategy_spend.approval.'.$key, $with, $locale);

            foreach (['day' => $budget->day_money, 'run' => $budget->run_money] as $window => $money) {
                if ($money !== null) {
                    $lines[] = $say('money', ['amount' => Money::of((string) $money, (string) $budget->currency)->toResponseString().' '.$budget->currency, 'window' => $say('windows.'.$window)]);
                }
            }

            foreach ($budget->limits as $unit => $windows) {
                foreach ($windows as $window => $most) {
                    $lines[] = $say('limit', ['unit' => (string) __('strategy_spend.units.'.$unit, locale: $locale), 'most' => self::grouped((int) $most), 'window' => $say('windows.'.$window)]);
                }
            }

            $lines[] = $budget->paid_sources === [] ? $say('nothing_paid') : $say('paid', ['sources' => implode($locale === 'ar' ? '، ' : ', ', array_map(static fn (string $one): string => self::nameOfASource($one, $locale), $budget->paid_sources))]);
            $lines[] = (string) __('strategy_spend.when_used_up.'.$budget->when_used_up, locale: $locale);
        }

        return $lines;
    }

    /** What a source that is paid for is called. One nobody gave a name is named as its owner names it. */
    private static function nameOfASource(string $source, string $locale): string
    {
        $key = 'strategy_spend.paid_sources.'.$source;

        return Lang::has($key, $locale, false) ? (string) __($key, locale: $locale) : $source;
    }

    /** A whole number as it is read, by thousands. */
    public static function grouped(int $number): string
    {
        return (string) preg_replace('/\\B(?=(\\d{3})+$)/', ',', (string) $number);
    }

    /**
     * The same money in dollars, which every provider charges in, at the rate of the company's own day.
     *
     * @param  array<string, mixed>  $says
     * @return array<string, string|null>|null null where no rate is on record
     */
    private function inTheCurrencyOfProviders(LegalEntity $company, array $says): ?array
    {
        $today = $this->clock->today($company);
        $given = array_filter(['month' => $says['month_money'] ?? null, 'day' => $says['day_money'] ?? null, 'run' => $says['run_money'] ?? null], static fn (mixed $one): bool => $one !== null);
        $currency = strtoupper((string) ($says['currency'] ?? 'USD'));
        $books = WhoseRates::of((int) $company->id);
        // Where no rate was published on the day itself, the last one before it holds, and that is the day told.
        $usd = ['rate_on' => $currency === 'USD' || $given === [] ? null : $today->subDays((int) CurrencyConverter::make()->conversionAgeDays($currency, 'USD', $today, $books))->toDateString()];

        foreach ($given as $window => $amount) {
            try {
                // Down, never up: a budget is not made larger by rounding.
                $usd[$window.'_usd'] = CurrencyConverter::make()
                    ->convertAtOneTable(Money::of((string) $amount, $currency), 'USD', $today, $books)
                    ->amount->toScale(6, RoundingMode::Down)->__toString();
            } catch (MissingExchangeRateException) {
                return null;
            }

            if (BigDecimal::of($usd[$window.'_usd'])->isZero()) {
                return null;
            }
        }

        return $usd;
    }
}
