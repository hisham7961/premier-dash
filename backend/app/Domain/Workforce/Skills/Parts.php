<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Skills;

use App\Domain\Access\AuthorityInView;
use App\Domain\Access\CompanyContext;
use App\Domain\Strategy\Center\InTurn;
use App\Domain\Strategy\Ports\BooksOfACompany;
use App\Models\LegalEntity;
use Closure;

/**
 * Goes through the companies of an office, or through each set of books they have in Odoo, one at a time, with only
 * that one in scope. So a figure is of one company in one account, also in an office of several.
 */
final readonly class Parts
{
    public function __construct(private InTurn $inTurn, private BooksOfACompany $books, private CompanyContext $companies, private AuthorityInView $authority) {}

    /** @param  Closure(Part): void  $ask */
    public function eachCompany(SkillCall $call, Closure $ask): int
    {
        $companies = $this->companiesOf($call);

        foreach ($companies as $company) {
            $this->inTurn->in($company, $call->for->user, fn () => $ask(new Part($company, null, count($companies) > 1 ? $company->displayName(app()->getLocale()) : null)));
        }

        return count($companies);
    }

    /**
     * Each company in Odoo. A company of the office without one is counted as a part that could not be read.
     *
     * @param  Closure(Part): void  $ask
     */
    public function eachBook(SkillCall $call, Reading $reading, Closure $ask): int
    {
        $user = $call->for->user;
        $companies = $this->companiesOf($call);
        $books = [];

        foreach ($companies as $company) {
            $of = $this->inTurn->in($company, $user, fn (): array => $this->books->of($company)->inOdoo);
            $books = [...$books, ...array_map(static fn (array $book): array => [$company, $book], $of)];

            if ($of === []) {
                $books[] = [$company, null];
            }
        }

        foreach ($books as [$company, $book]) {
            $part = new Part($company, $book, count($books) > 1 ? ($book['name'] ?? $company->displayName(app()->getLocale())) : null);

            if ($book === null) {
                $reading->without($part, SkillResult::REFUSED, 'no_books_in_odoo');

                continue;
            }

            $this->inTurn->in($company, $user, fn () => $this->companies->preserving(function () use ($user, $book, $ask, $part): void {
                $this->companies->resolve($user, [$book['company_id']]);
                $this->authority->about([$book['company_id']], fn () => $ask($part));
            }));
        }

        return count($books);
    }

    /** @return list<LegalEntity> all of the office, or the one that was named */
    private function companiesOf(SkillCall $call): array
    {
        $wanted = $call->input['company'] ?? null;

        return LegalEntity::query()->whereKey($wanted === null ? $call->for->office->companyIds() : array_intersect([$wanted], $call->for->office->companyIds()))->orderBy('id')->get()->all();
    }
}
