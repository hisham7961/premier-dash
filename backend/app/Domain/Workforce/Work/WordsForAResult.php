<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Work;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions;
use App\Domain\Ai\Wording\StrategyWriter;
use App\Domain\Research\Limits\Errand;
use App\Domain\Research\Limits\ResearchModule;
use App\Domain\Strategy\Ports\ToWord;
use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Contracts\Pulse;
use App\Domain\Workforce\Contracts\Purse;
use App\Domain\Workforce\Contracts\SkillCatalogue;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Domain\Workforce\Quality\KindOfWork;
use App\Domain\Workforce\Quality\ModelFit;
use App\Domain\Workforce\Skills\SkillDefinition;
use App\Models\AiModel;
use App\Models\Company;
use App\Models\LegalEntity;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use App\Models\WorkforceRun;

/**
 * A finished result put into words by a model, beside its own lines and never instead of them. Only where whoever
 * gave the work wants it, the terms of the employee let it, the person behind it may ask a model, and there is
 * something left to pay it with. A text with a number the result does not hold is thrown away.
 */
final readonly class WordsForAResult
{
    public function __construct(private StrategyWriter $writer, private ModelFit $fit, private SkillCatalogue $skills) {}

    public function areWanted(WorkforceOrder $order): bool
    {
        return ($order->expects['words'] ?? false) === true;
    }

    /**
     * @return array{0: array{text: string, language: string, model: string, provider: string, at: string}|null, 1: string|null} the words, or why there are none
     */
    public function of(WorkResult $result, WorkforceOrder $order, WorkforceRun $run, ActingFor $acting, Purse $purse, Pulse $pulse): array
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
            new ToWord((int) $company->id, 'record', $result->answer, self::namesOf($acting->office), 'workforce.run.'.$run->id, self::mayNameOthers($result)),
            Errand::for($company, ResearchModule::OFFICER, 'workforce.run.'.$run->id, askedBy: $acting->user, paidBy: $acting->user), $acting->user, ($order->expects['language'] ?? null) === 'en' ? 'en' : 'ar', array_values($may['allowed'] ?? []), $why,
            $this->whoFits($result, $order, array_values($may['allowed'] ?? [])), $pulse->beat(...),
        );

        return $words === null ? [null, ['no_model' => 'no_model_is_there', 'no_answer' => 'provider_does_not_answer', 'nothing_to_say' => 'its_names_may_not_leave'][$why] ?? $why] : [['text' => $words->text, 'language' => $words->language, 'model' => $words->model, 'provider' => $words->provider, 'at' => $words->writtenAt->format(DATE_ATOM)], null];
    }

    /**
     * Another model of the same profile than its first, where the evaluation of the platform shows that it does this
     * kind of work well enough for less. Null leaves it to the profile.
     *
     * @param  list<string>  $allowed
     */
    private function whoFits(WorkResult $result, WorkforceOrder $order, array $allowed): ?AiModel
    {
        $kind = KindOfWork::of(array_map(fn (array $part): ?SkillDefinition => $this->skills->get((string) ($part['skill'] ?? ''))?->definition(), $result->parts), $order->deployment?->department?->key);
        $class = $this->writer->classedAs();

        return $class === null ? null : $this->fit->choose($kind, StrategyWriter::PROFILE, $class, $allowed);
    }

    /**
     * Every name a line may carry by itself: each company of the office and each of its sets of books, which stand
     * beside a figure where there are several.
     *
     * @return list<string>
     */
    private static function namesOf(WorkforceOffice $office): array
    {
        $companies = LegalEntity::query()->whereKey($office->companyIds())->orderBy('id')->get(['id', 'name', 'name_ar', 'short_name']);
        $books = Company::query()->withoutGlobalScopes()->whereKey(array_merge([], ...array_map(CompanyAuthority::companiesBehind(...), $office->companyIds())))->orderBy('id')->get()->flatMap(static fn (Company $one): array => [$one->name, $one->display_name_override])->all();

        return array_values(array_unique(array_filter(array_map(static fn (mixed $one): string => trim((string) $one), [
            ...$companies->pluck('name'), ...$companies->pluck('name_ar'), ...$companies->pluck('short_name'), ...$books,
        ]))));
    }

    /**
     * A finding says what its engine found, and may name a customer, a product or anybody. Only the difference between
     * two results is said in our own words.
     *
     * @return list<array{en: string, ar: string}>
     */
    private static function mayNameOthers(WorkResult $result): array
    {
        $said = array_column(array_filter($result->findings, static fn (array $one): bool => ! str_starts_with((string) $one['key'], 'disagree.')), 'words');

        return array_values(array_filter($result->answer, static fn (array $line): bool => array_any($said, static fn (array $one): bool => $one['en'] === $line['en'] || $one['ar'] === $line['ar'])));
    }
}
