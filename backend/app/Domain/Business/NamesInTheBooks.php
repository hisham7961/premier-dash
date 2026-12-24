<?php

declare(strict_types=1);

namespace App\Domain\Business;

use App\Domain\Access\CompanyContext;
use App\Domain\Support\Reading\NameInText;
use App\Models\Partner;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\SalesOrder;
use App\Models\SalesTarget;
use Illuminate\Database\Eloquent\Builder;

/**
 * Whether a text names somebody the companies in view buy from or sell to, whoever does that for them, or something they trade in.
 *
 * Asked before words leave the platform, and answered with yes or no only: which name it was and what it is to
 * the company is told on the pages that ask for the permission. The scope of the companies is the model's own.
 */
final class NamesInTheBooks
{
    /** A shorter name is found inside half of all sentences. */
    private const SHORTEST = 4;

    public function __construct(private readonly CompanyContext $companies) {}

    /**
     * @param  list<string>  $open  names that may be said, and with them whatever is inside them. All as `NameInText` folds them
     * @param  list<string>  $common  words everybody uses, which are the name of nobody where they stand alone
     */
    public function areIn(string $text, array $open = [], array $common = []): bool
    {
        $words = NameInText::folded($text);

        foreach ([Partner::query(), Product::query()] as $names) {
            foreach ($this->among($names, $words)->pluck('name') as $name) {
                if (self::isNamed((string) $name, $words, $open, $common)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * The same for the address of a site and of a page on it, which its owner gave it and not whoever types it.
     *
     * One word in it, or the product it sells, names nobody we know. Neither does the name of a company at the
     * address it writes from: that is where everybody finds it.
     *
     * @param  list<string>  $open
     */
    public function areInAddress(string $text, string $site, array $open = []): bool
    {
        $words = NameInText::folded($text);

        foreach ($this->among(Partner::query(), $words)->get(['name', 'email', 'is_company']) as $one) {
            $isAtHome = $one->is_company && str_ends_with(mb_strtolower(trim((string) $one->email)), '@'.$site);

            if (! $isAtHome && str_contains(NameInText::folded((string) $one->name), ' ') && self::isNamed((string) $one->name, $words, $open, [])) {
                return true;
            }
        }

        return false;
    }

    /**
     * The same for whoever sells or buys for the companies in view, as the orders and the targets name them. A first
     * name alone is the name of many, so it takes two words to name a person.
     *
     * @param  list<string>  $open
     */
    public function arePeopleIn(string $text, array $open = []): bool
    {
        foreach ([
            SalesOrder::query()->whereNotNull('salesperson_name')->distinct()->pluck('salesperson_name'),
            PurchaseOrder::query()->whereNotNull('user_name')->distinct()->pluck('user_name'),
            SalesTarget::query()->whereIn('company_id', $this->companies->ids())->whereNotNull('salesperson_name')->distinct()->pluck('salesperson_name'),
        ] as $names) {
            if ($names->contains(static fn (mixed $name): bool => str_contains(NameInText::folded((string) $name), ' ') && NameInText::stands($text, NameInText::folded((string) $name), $open))) {
                return true;
            }
        }

        return false;
    }

    /**
     * The few names that begin with letters of the text. Whether they stand in it as words is asked of those alone.
     *
     * @template T of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<T>  $names
     * @return Builder<T>
     */
    private function among(Builder $names, string $words): Builder
    {
        $name = NameInText::beginningInTheDatabase('name');

        return $names->whereRaw('length(name) >= ?', [self::SHORTEST])->whereRaw("strpos(?, {$name}) > 0", [NameInText::asOneWord($words)]);
    }

    /**
     * @param  list<string>  $open
     * @param  list<string>  $common
     */
    private static function isNamed(string $name, string $words, array $open, array $common): bool
    {
        return array_any(NameInText::formsOf($name), static fn (string $form): bool => ! in_array($form, $common, true)
            && (str_contains($form, ' ') || mb_strlen($form) >= self::SHORTEST) && NameInText::stands($words, $form, $open));
    }
}
