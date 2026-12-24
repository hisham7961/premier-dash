<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Access\Permissions as P;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Strategy\Center\Turns;
use App\Domain\Strategy\Guard\GuardFollow;
use App\Domain\Strategy\Guard\GuardLook;
use App\Models\Approval;
use App\Models\LegalEntity;
use App\Models\StrategyGuardian;
use App\Models\StrategyGuardRun;
use App\Models\StrategyIncident;
use App\Models\User;
use App\Models\WorkTurn;
use Carbon\CarbonImmutable;

/** A company with the guardians on, a morning they look in, and orders written with one word each. */
trait GuardedCompany
{
    use StrategyWorld;

    /** Everything a reader of the guardians holds in these tests. */
    private const READS_ALL = [
        P::STRATEGY_VIEW_FINANCE, P::STRATEGY_PREPARE, P::FINANCE_VIEW, P::FINANCE_VIEW_PROFIT, P::FINANCE_VIEW_EXPENSES, P::FINANCE_VIEW_RECEIVABLES,
        P::SALES_VIEW, P::SALES_VIEW_CUSTOMERS, P::PRODUCTS_VIEW, P::INVENTORY_VIEW, P::PURCHASES_VIEW,
    ];

    /** A Sunday, so that the weekly ones look as well. @param  list<string>|null  $permissions */
    private function guardFrom(string $morning = '2026-07-05 08:00:00', ?array $permissions = null): void
    {
        $this->travelTo(CarbonImmutable::parse($morning, 'Asia/Kuwait'));
        $this->openTheStrategy($permissions ?? self::READS_ALL);
    }

    private function sold(string $day, string $amount, ?int $customer = null, ?int $product = null, string $books = 'ours', string $pieces = '1'): void
    {
        $this->mirror($books)->order('S/'.uniqid(), $day, [['subtotal' => $amount, 'ordered' => $pieces] + ($product === null ? [] : ['product' => $product])], ['partner' => $customer]);
    }

    /** Whatever is due now, one turn. Null where nothing is. */
    private function look(?LegalEntity $company = null): ?WorkTurn
    {
        return $this->turn(GuardLook::NAME, $company);
    }

    private function follow(?LegalEntity $company = null): ?WorkTurn
    {
        return $this->turn(GuardFollow::NAME, $company);
    }

    private function turn(string $name, ?LegalEntity $company = null): ?WorkTurn
    {
        $company ??= $this->ours;

        foreach (app(Turns::class)->due($company) as $one) {
            if ($one['part']->name() === $name) {
                return app(Turns::class)->take((int) $company->id, $name, $one['slot']);
            }
        }

        return null;
    }

    private function incident(string $cause, ?LegalEntity $company = null): ?StrategyIncident
    {
        $company ??= $this->ours;

        return $this->unattended($company, static fn (): ?StrategyIncident => StrategyIncident::query()->where('cause', $cause)->orderBy('id')->first());
    }

    private function guardian(string $which, ?LegalEntity $company = null): StrategyGuardian
    {
        $company ??= $this->ours;

        return $this->unattended($company, static fn (): StrategyGuardian => StrategyGuardian::query()->where('guardian', $which)->firstOrFail());
    }

    /** @return array<string, string> what each question of the last look of a guardian came to */
    private function checks(string $which, ?LegalEntity $company = null): array
    {
        $company ??= $this->ours;

        return $this->unattended($company, static fn (): array => array_column(StrategyGuardRun::query()->where('guardian', $which)->orderByDesc('id')->firstOrFail()->checks, 'state', 'question'));
    }

    /** 1000, 900, 800, 700 by month. */
    private function salesThatFall(string $books = 'ours'): void
    {
        foreach (['2026-03' => 10, '2026-04' => 9, '2026-05' => 8, '2026-06' => 7] as $month => $orders) {
            for ($order = 0; $order < $orders; $order++) {
                $this->sold(sprintf('%s-%02d', $month, 6 + 2 * $order), '100.000', books: $books);
            }
        }
    }

    /** The books were read again this minute, and the clock stands `$days` later. */
    private function laterBy(int $days, string $books = 'ours', bool $readAgain = true): void
    {
        $this->travelTo(now()->addDays($days));

        if ($readAgain) {
            $this->mirror($books)->readEverything();
        }
    }

    /** @return list<string> */
    private function answered(int $request, ?User $by = null): array
    {
        $by ??= $this->insider;
        $asked = Approval::query()->findOrFail($request);

        return $this->readingAs($by, static fn (): array => app(ApprovalGate::class)->approve($request, $by, (string) $asked->payload_digest))[1];
    }

    private function guardAt(string $path = '', ?LegalEntity $company = null): string
    {
        return '/api/v1/strategy/companies/'.($company ?? $this->ours)->id.'/guard'.$path;
    }
}
