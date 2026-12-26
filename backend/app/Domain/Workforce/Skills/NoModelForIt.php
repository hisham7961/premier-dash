<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Skills;

use App\Domain\Ai\Gateway\AiFailure;
use App\Domain\Ai\Gateway\AiGatewayException;
use App\Domain\Workforce\Costs\AccountInView;

/** What a skill answers where a call was refused before it was made: by a limit, or by the terms of the employee. */
final class NoModelForIt
{
    /** Null where it is a fault, or a provider that did not answer. */
    public static function says(AiGatewayException $refused): ?SkillResult
    {
        $accounts = app(AccountInView::class);

        if ($refused->failure === AiFailure::BUDGET_EXCEEDED) {
            $refused->full === null || $accounts->refusedBy($refused->full);

            return SkillResult::without(SkillResult::REFUSED, 'budget');
        }

        return match (true) {
            $refused->failure !== AiFailure::NO_APPROVED_MODEL => null,
            $accounts->models() === [] => SkillResult::without(SkillResult::REFUSED, 'terms_name_no_model'),
            // Those its terms name do not answer just now, which passes.
            default => SkillResult::without(SkillResult::FAILED, 'no_model_it_may_use'),
        };
    }
}
