<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Skills;

use App\Domain\Access\AuthorityInView;
use App\Domain\Access\CompanyContext;
use App\Domain\Ai\Gateway\AiGatewayException;
use App\Domain\Strategy\Center\InTurn;
use App\Domain\Strategy\Ports\BooksOfACompany;
use App\Domain\Workforce\Skills\Ways\NotWithout;
use App\Models\LegalEntity;
use Closure;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Goes through the companies of an office, or through each set of books they have in Odoo, one at a time, with only
 * that one in scope. So a figure is of one company in one account, also in an office of several.
 */
final readonly class Parts
{
    public function __construct(private InTurn $inTurn, private BooksOfACompany $books, private CompanyContext $companies, private AuthorityInView $authority) {}

    /** @param  Closure(Part): void  $ask */
    public function eachCompany(SkillCall $call, Reading $reading, Closure $ask): int
    {
        $companies = $this->companiesOf($call);

        foreach ($companies as $company) {
            $part = new Part($company, null, count($companies) > 1 ? $company->displayName(app()->getLocale()) : null);
            self::orSay($reading, fn () => $this->inTurn->in($company, $call->for->user, static fn () => $ask($part)));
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
                $reading->without(SkillResult::REFUSED, 'no_books_in_odoo');

                continue;
            }

            self::orSay($reading, fn () => $this->inTurn->in($company, $user, fn () => $this->companies->preserving(function () use ($user, $book, $ask, $part): void {
                $this->companies->resolve($user, [$book['company_id']]);
                $this->authority->about([$book['company_id']], fn () => $ask($part));
            })));
        }

        return count($books);
    }

    /**
     * One part of a use. A fault in it is that part's alone: what was read or made before it stands, and the part is
     * told as one that went wrong.
     *
     * @template T
     *
     * @param  Closure(): T  $ask
     * @return T|null null where it went wrong
     */
    public static function orSay(Reading $reading, Closure $ask): mixed
    {
        try {
            return self::apart($ask);
        } catch (NotWithout $first) {
            throw $first;
        } catch (Throwable $broken) {
            // A limit or terms that do not let it ask a model are a reason, and no fault.
            $refused = $broken instanceof AiGatewayException ? NoModelForIt::says($broken) : null;
            $refused === null && report($broken);
            $reading->without($refused->state ?? SkillResult::FAILED, $refused->why ?? 'went_wrong');

            return null;
        }
    }

    /**
     * Inside a transaction a fault of the database would end everything around it as well, so it gets one of its own.
     *
     * @template T
     *
     * @param  Closure(): T  $ask
     * @return T
     */
    public static function apart(Closure $ask): mixed
    {
        return DB::transactionLevel() > 0 ? DB::transaction($ask) : $ask();
    }

    /** @return list<LegalEntity> all of the office, or the one that was named */
    private function companiesOf(SkillCall $call): array
    {
        $wanted = $call->input['company'] ?? null;

        return LegalEntity::query()->whereKey($wanted === null ? $call->for->office->companyIds() : array_intersect([$wanted], $call->for->office->companyIds()))->orderBy('id')->get()->all();
    }
}
