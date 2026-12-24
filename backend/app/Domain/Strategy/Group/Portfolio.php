<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Group;

use App\Domain\Strategy\Center\InTurn;
use App\Domain\Strategy\Contracts\PortfolioFact;
use App\Domain\Strategy\Contracts\StandsInThePortfolio;
use App\Domain\Strategy\Ports\BooksOfACompany;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Profile\Purpose;
use App\Domain\Strategy\Said;
use App\Models\LegalEntity;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Several companies beside one another: what each part of the center says of each of them.
 *
 * Nothing is added over companies, nothing is ranked, and the companies stand in the order of their own
 * numbers, so neither a sum nor a place tells anything of one that is not shown.
 */
final readonly class Portfolio
{
    /** @param  iterable<StandsInThePortfolio>  $parts */
    public function __construct(private iterable $parts, private InTurn $inTurn, private CompanyKnowledge $knowledge, private BooksOfACompany $books, private WhereItStands $places) {}

    /**
     * @param  Collection<int, LegalEntity>  $companies
     * @return array{companies: list<array<string, mixed>>, lines: list<array<string, mixed>>}
     */
    public function of(Collection $companies, User $reader): array
    {
        $about = $lines = $silent = [];

        foreach ($companies as $company) {
            $id = (int) $company->id;
            [$facts, $withheld, $failed] = $this->factsOf($company, $reader);
            $about[] = [
                ...$this->inTurn->orElse($company, $reader, fn (): array => $this->about($company, $reader), static fn (): array => ['standing' => Said::of('strategy_group.did_not_answer')]),
                'id' => $id, 'withheld' => $withheld, 'parts_that_failed' => $failed,
            ];

            $silent[$id] = Said::of($failed > 0 ? 'strategy_group.did_not_answer' : 'strategy_group.not_said');

            foreach ($facts as $fact) {
                $lines[$fact->key] ??= ['key' => $fact->key, 'title' => $fact->title, 'of' => []];
                $lines[$fact->key]['of'][$id] = $fact;
            }
        }

        ksort($lines);

        return ['companies' => $about, 'lines' => array_values(array_map(static fn (array $line): array => [
            ...$line,
            // A company a part did not speak of has a place in the line all the same, and it says that nothing is known.
            'of' => $companies->map(static fn (LegalEntity $one): array => [
                'company_id' => (int) $one->id,
                'fact' => $line['of'][(int) $one->id] ?? null,
                'why_none' => isset($line['of'][(int) $one->id]) ? null : $silent[(int) $one->id],
            ])->values()->all(),
        ], $lines))];
    }

    /** @return array{0: list<PortfolioFact>, 1: bool, 2: int} */
    private function factsOf(LegalEntity $company, User $reader): array
    {
        [$facts, $withheld, $failed] = [[], false, 0];

        foreach ($this->parts as $part) {
            $row = $this->inTurn->orElse($company, $reader, static fn () => $part->row($company, $reader), static fn (): null => null);

            if ($row === null) {
                $failed++;

                continue;
            }

            $facts = [...$facts, ...$row->facts];
            $withheld = $withheld || $row->withheld;
        }

        return [$facts, $withheld, $failed];
    }

    /** @return array<string, mixed> */
    private function about(LegalEntity $company, User $reader): array
    {
        $seen = $this->knowledge->of($company)->without($reader);
        $books = $this->books->of($company);

        return [
            'is_planned' => $company->isPlanned(),
            'profile_version' => $seen->isWritten() ? $seen->version : null,
            'places' => $this->places->of($company, $seen),
            // What is still missing before anybody can plan with it, for one that is planned above all.
            'planning' => $seen->isReadyFor(Purpose::PLANNING),
            'books' => ['currency' => $books->currency, 'why_not_read' => $books->whyNotRead, 'why_not_added' => $books->whyNotAdded, 'count' => count($books->inOdoo), 'kept_here' => $books->keptHere],
            'standing' => null,
        ];
    }
}
