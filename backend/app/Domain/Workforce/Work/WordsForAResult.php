<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Work;

use App\Domain\Access\Permissions;
use App\Domain\Ai\Wording\StrategyWriter;
use App\Domain\Research\Limits\Errand;
use App\Domain\Research\Limits\ResearchModule;
use App\Domain\Strategy\Ports\ToWord;
use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Contracts\Purse;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Models\LegalEntity;
use App\Models\WorkforceOrder;
use App\Models\WorkforceRun;

/**
 * A finished result put into words by a model, beside its own lines and never instead of them. Only where whoever
 * gave the work wants it, the terms of the employee let it, the person behind it may ask a model, and there is
 * something left to pay it with. A text with a number the result does not hold is thrown away.
 */
final readonly class WordsForAResult
{
    public function __construct(private StrategyWriter $writer) {}

    public function areWanted(WorkforceOrder $order): bool
    {
        return ($order->expects['words'] ?? false) === true;
    }

    /**
     * @return array{0: array{text: string, language: string, model: string, provider: string, at: string}|null, 1: string|null} the words, or why there are none
     */
    public function of(WorkResult $result, WorkforceOrder $order, WorkforceRun $run, ActingFor $acting, Purse $purse): array
    {
        $may = $order->deployment?->version?->terms['model'] ?? ['policy' => 'none', 'allowed' => []];
        $company = LegalEntity::query()->whereKey($acting->office->companyIds())->orderBy('id')->first();
        $why = match (true) {
            ($may['policy'] ?? 'none') === 'none' => 'terms_name_no_model',
            $company === null || array_any([Permissions::AI_USE, Permissions::WORKFORCE_USE_AI, ...$result->restsOn], static fn (string $one): bool => ! OfficesInReach::holdsFor($acting->user, $one, $acting->office)) => 'may_not_ask_a_model',
            // The reservation of the call itself is made by whoever keeps the budgets, and refuses for its own reasons.
            $this->writer->whyNot() !== null => 'no_model_is_there',
            $purse->left()->tokens === 0 => 'budget',
            default => null,
        };

        if ($why !== null) {
            return [null, $why];
        }

        $words = $this->writer->write(
            new ToWord((int) $company->id, 'record', $result->answer, [(string) $company->displayName('en'), (string) $company->displayName('ar')], 'workforce.run.'.$run->id),
            Errand::for($company, ResearchModule::OFFICER, 'workforce.run.'.$run->id, askedBy: $acting->user, paidBy: $acting->user), $acting->user, ($order->expects['language'] ?? null) === 'en' ? 'en' : 'ar', array_values($may['allowed'] ?? []),
        );

        return $words === null ? [null, 'no_words_that_fit'] : [['text' => $words->text, 'language' => $words->language, 'model' => $words->model, 'provider' => $words->provider, 'at' => $words->writtenAt->format(DATE_ATOM)], null];
    }
}
