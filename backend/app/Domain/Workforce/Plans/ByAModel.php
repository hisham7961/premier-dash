<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Plans;

use App\Domain\Access\Permissions;
use App\Domain\Ai\Wording\StrategyWriter;
use App\Domain\Research\Limits\Errand;
use App\Domain\Research\Limits\ResearchModule;
use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Contracts\Playbooks;
use App\Domain\Workforce\Offices\OfficeContext;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Domain\Workforce\Work\Method;
use App\Domain\Workforce\Work\Methods;
use App\Domain\Workforce\Work\Playbook;
use App\Models\LegalEntity;
use App\Models\User;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceOffice;

/**
 * Has a model read a request the rules could not, where somebody wants that, the terms of the Chief of Staff allow a
 * model and the office pays for one. It chooses among the playbooks and kinds of work there are; {@see Asked} and
 * {@see PlanCheck} hold what it says to what they hold anybody to. Without one, nothing here is needed.
 */
final readonly class ByAModel
{
    public function __construct(private StrategyWriter $writer, private Playbooks $playbooks, private OfficeContext $offices) {}

    /** @return array{0: array{said: array<string, mixed>, model: string}|null, 1: string|null} what it proposes, or why there is none */
    public function propose(string $request, ActingFor $acting, ?WorkforceDeployment $chief): array
    {
        $may = $chief?->version?->terms['model'] ?? [];
        $company = LegalEntity::query()->whereKey($acting->office->companyIds())->orderBy('id')->first();
        $why = match (true) {
            ($may['policy'] ?? 'none') === 'none' => 'terms_name_no_model',
            $company === null || array_any([Permissions::AI_USE, Permissions::WORKFORCE_USE_AI], static fn (string $one): bool => ! OfficesInReach::holdsFor($acting->user, $one, $acting->office)) => 'may_not_ask_a_model',
            $this->writer->whyNot() !== null => 'no_model_is_there',
            default => null,
        };

        if ($why !== null) {
            return [null, $why];
        }

        $form = 'Turn a request to the office of a company into a form. "playbook": one of '.implode(', ', array_map(static fn (Playbook $one): string => $one->key.' ('.$one->names['en'].')', $this->playbooks->all()))
            .'. Only where none fits, "methods": up to 4 of '.implode(', ', array_map(static fn (Method $one): string => $one->key.' ('.$one->names['en'].')', array_filter(Methods::all(), static fn (Method $one): bool => $one->steps !== [])))
            .'. "subject": what it is about, in the words of the request. "country": two letters. "countries": a list of two letters.';
        // It is the work of the Chief of Staff: the budget of the office answers for it, or nobody is asked.
        $as = ActingFor::employee($chief, $acting->user, $acting->office, $chief->version->terms['permissions'] ?? []);
        $said = $this->offices->as($as, fn (WorkforceOffice $office, User $user): ?array => $this->writer->fill(
            $form, $request, (int) $company->id, [(string) $company->displayName('en'), (string) $company->displayName('ar')],
            Errand::for($company, ResearchModule::OFFICER, 'workforce.plan.'.$office->id, askedBy: $user, paidBy: $user), $user, array_values($may['allowed'] ?? []),
        ));

        return $said === null ? [null, 'no_words_that_fit'] : [$said, null];
    }
}
