<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Costs;

use App\Domain\Ai\Budget\BudgetKeeper;
use App\Domain\Ai\Gateway\AiGatewayException;
use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Offices\OfficeContext;
use App\Models\AiModel;
use App\Models\AiSpend;
use App\Models\User;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceOffice;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\PaysForTheWorkforce;
use Tests\Support\WorkersOfTheirOwn;
use Tests\TestCase;

/** Employees that begin at the same moment cannot spend the same dollar twice. */
final class ManyAtOnceAgainstOneLimitTest extends TestCase
{
    use PaysForTheWorkforce;
    use WorkersOfTheirOwn;

    #[Test]
    public function of_many_who_ask_at_the_same_moment_only_as_many_are_let_through_as_there_is_money_for(): void
    {
        $this->openTheBooksOfCost();
        $this->budget($this->oursOffice, '3');
        $who = array_map(fn (int $i): WorkforceDeployment => $this->employ($this->oursOffice, as: ['name_en' => 'Number '.$i]), range(1, 4));

        $came = $this->atOnce(self::class, array_map(fn (WorkforceDeployment $one): array => [(string) $this->oursOffice->id, (string) $one->id, (string) $this->insider->id, (string) $this->priced->id], $who));

        self::assertSame(3, array_sum(array_column($came, 'through')));
        self::assertSame(5, array_sum(array_column($came, 'refused')));
        self::assertSame(['3', '3.000000'], [(string) AiSpend::query()->count(), (string) AiSpend::query()->sum('estimated_cost')]);
    }

    /** @return array{through: int, refused: int} two calls of a dollar each, one after the other */
    public static function work(string $office, string $deployment, string $person, string $model): array
    {
        $context = app(OfficeContext::class);
        [$acting, $asked] = $context->upkeep(static function () use ($office, $deployment, $person, $model): array {
            $by = User::query()->findOrFail((int) $person);

            return [ActingFor::employee(WorkforceDeployment::query()->findOrFail((int) $deployment), $by, WorkforceOffice::query()->findOrFail((int) $office), $by->permissionKeys()), AiModel::query()->with('provider')->findOrFail((int) $model)];
        });
        $came = ['through' => 0, 'refused' => 0];

        foreach ([1, 2] as $_) {
            try {
                $context->as($acting, static fn () => app(BudgetKeeper::class)->reserve($asked, $acting->user, 1_000_000, 0, 'workforce'));
                $came['through']++;
            } catch (AiGatewayException) {
                $came['refused']++;
            }
        }

        return $came;
    }
}
