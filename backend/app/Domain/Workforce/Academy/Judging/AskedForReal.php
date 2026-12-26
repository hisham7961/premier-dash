<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Academy\Judging;

use App\Domain\Ai\Budget\BudgetKeeper;
use App\Domain\Ai\Budget\Reservation;
use App\Domain\Ai\Gateway\AiGateway;
use App\Domain\Ai\Gateway\AiGatewayException;
use App\Domain\Workforce\Academy\Place\Practice;
use App\Models\AiModel;
use App\Models\AiSpend;
use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Client\Factory as HttpClient;

/**
 * A model that is really asked, about the invented companies, out of money that somebody gave for it by name.
 *
 * Everything a case does is taken back, and what a provider charged is not. So the whole of the budget is held on the
 * real account before the first case, and what it came to is written there after the last one.
 */
final class AskedForReal
{
    /** What the words of one case can take at most. */
    private const TOKENS = [4000, 1500];

    private BigDecimal $spent;

    private function __construct(private readonly Application $app, public readonly AiModel $model, private readonly HttpClient $out, private readonly string $dollars, private readonly Reservation $held)
    {
        $this->spent = BigDecimal::zero();
    }

    /** @return self|string the reason nobody is asked */
    public static function outOf(string $model, string $dollars, ?User $by, int $cases): self|string
    {
        if (preg_match('/^\d{1,6}(?:\.\d{1,4})?$/', $dollars) !== 1 || ! BigDecimal::of($dollars)->isPositive()) {
            return 'no_budget_was_given';
        }

        if ($by === null || ! $by->is_active || ! $by->actsAsOwner()) {
            return 'only_the_owner_gives_it';
        }

        $asked = AiGateway::enabled() ? AiModel::query()->with('provider')->where('gateway_name', $model)->where('is_enabled', true)->first() : null;

        if ($asked === null || $asked->provider === null || ! $asked->provider->is_enabled || $asked->provider->isMock()) {
            return 'no_provider_is_configured';
        }

        try {
            $held = app(BudgetKeeper::class)->reserve($asked, $by, self::TOKENS[0] * max(1, $cases), self::TOKENS[1] * max(1, $cases), 'employee_cases', ceiling: $dollars);
        } catch (AiGatewayException $refused) {
            return $refused->failure->value;
        }

        return new self(app(), $asked, app(HttpClient::class), $dollars, $held);
    }

    public function name(): string
    {
        return 'model: '.$this->model->gateway_name;
    }

    /** From here to the end of the case this model is the one that is asked, and nobody else. */
    public function answers(Practice $at, PreparedModel $pays): HttpClient
    {
        $pays->payFrom($at, (string) $this->model->provider?->key, $this->dollars);
        PreparedModel::askOnly($this->model);
        $this->out->record();
        $this->app->instance(HttpClient::class, $this->out);

        return $this->out;
    }

    /** Whether there is still money for one more. */
    public function mayGoOn(): bool
    {
        return $this->spent->isLessThan($this->dollars);
    }

    /** What the case cost, read before it is taken back. A charge nobody knows is taken for what was held. */
    public function cost(int $since): string
    {
        $cost = BigDecimal::of((string) (AiSpend::query()->where('id', '>', $since)->selectRaw('coalesce(sum('.AiSpend::CHARGE.'), 0) as cost')->value('cost') ?? '0'));
        $this->spent = $this->spent->plus($cost);

        return (string) $cost->toScale(6);
    }

    public function isOver(): void
    {
        app(BudgetKeeper::class)->settle($this->held, (string) $this->spent, null, null);
    }
}
