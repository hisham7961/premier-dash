<?php

declare(strict_types=1);

namespace App\Domain\Ai\Research;

use App\Domain\Ai\Budget\BudgetKeeper;
use App\Domain\Ai\Gateway\AiGateway;
use App\Domain\Legal\Fetch\Search\FindsOfficialPages;
use App\Domain\Legal\Fetch\Search\PagesFound;
use App\Domain\Research\Limits\RunAllowance;
use App\Domain\Research\NamesItsPayer;
use App\Domain\Research\Rules\KillSwitch;
use App\Domain\Research\Search\SearchService;
use App\Domain\Research\Search\SearchWhy;
use App\Domain\Research\SearchAnswer;
use App\Domain\Research\SearchHit;
use App\Domain\Research\SearchRequest;
use App\Domain\Research\WebSearch;
use App\Models\ResearchAdapter;

/**
 * Where the law of a place on one subject is published, asked of the one search the whole product has.
 *
 * Three things go out: the place, the subject and the language. The pages are those the search returned, and
 * what a model wrote beside them only says what each of them is. A page can say whatever whoever wrote it
 * likes to a model that reads it, and the most it can bring about here is a proposal a person turns down.
 */
final readonly class SourceFinder implements FindsOfficialPages
{
    private const MOST = 20;

    public function __construct(
        private WebSearch $web,
        private PublicWebSearch $model,
        private SearchService $service,
        private BudgetKeeper $budgets,
        private KillSwitch $switch,
    ) {}

    public function whyNot(NamesItsPayer $for): ?string
    {
        // A search service is as good, and is paid for from the budget of a company alone.
        $hasService = $for instanceof RunAllowance && $this->service->whyNot($for) === null;
        $no = $hasService ? null : $this->model->whyNot($for);

        return match (true) {
            ! $hasService && ! AiGateway::enabled() => PagesFound::NO_MODEL,
            $no === SearchWhy::NO_PRICE => PagesFound::NO_PRICE,
            $no === SearchWhy::NO_BUDGET => PagesFound::NO_SPENDING_LIMIT,
            $no !== null => PagesFound::NO_SEARCHER,
            $this->switch->whyNot() !== null => PagesFound::RESEARCH_STANDS_STILL,
            $for instanceof RunAllowance ? ! $for->mayPay(RunAllowance::PAID_SEARCH) : $this->budgets->budgetsFor(null) === [] => PagesFound::NO_SPENDING_LIMIT,
            default => null,
        };
    }

    public function find(string $place, string $subject, ?string $language, ?string $country, NamesItsPayer $for): PagesFound
    {
        $why = $this->whyNot($for);

        if ($why !== null) {
            return PagesFound::nothing($why);
        }

        $answer = $this->web->find(new SearchRequest($subject.', '.$place, $language ?? '', $country, SearchRequest::OFFICIAL, self::MOST), $for);

        if ($for instanceof RunAllowance) {
            $for->heardSearch($answer);
        }

        // The lists of the installation cost nothing and are asked first. That they alone answered is no search of the web.
        $wide = array_values(array_filter($answer->asked, static fn (array $way): bool => in_array($way['adapter'], [ResearchAdapter::MODEL, ResearchAdapter::SERVICE], true)))[0]['state'] ?? $answer->state;

        return match ($wide) {
            SearchAnswer::ANSWERED => PagesFound::returned(
                array_map(static fn (SearchHit $hit): array => ['address' => $hit->address, 'title' => $hit->title], $answer->hits), $answer->said, $answer->by, $answer->currency === 'USD' ? $answer->cost : null,
            ),
            SearchAnswer::OVER_BUDGET => PagesFound::nothing(PagesFound::AT_THE_LIMIT),
            SearchAnswer::PAUSED => PagesFound::nothing(PagesFound::RESEARCH_STANDS_STILL),
            SearchAnswer::NO_PROVIDER => PagesFound::nothing(PagesFound::NO_SEARCHER),
            default => PagesFound::nothing(PagesFound::NO_ANSWER, $answer->by),
        };
    }
}
