<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Views\Asked;

use App\Domain\Enterprise\Views\Filter;
use App\Domain\Enterprise\Views\View;
use App\Domain\Legal\EntityBooks;
use App\Domain\Strategy\Said;
use App\Models\ConnectSource;
use App\Models\Currency;
use App\Models\LegalEntity;
use App\Models\User;
use Illuminate\Contracts\Container\Container;
use LogicException;

/** What a view can be narrowed by, for these companies and this reader. */
final readonly class Choices
{
    public function __construct(private Container $container) {}

    /**
     * By filter, for every one of the view, and the currencies its amounts can be shown in.
     *
     * @param  non-empty-list<int>  $companies
     * @return array<string, list<array{value: int|string, title: Said|string}>>
     */
    public function all(View $view, User $reader, array $companies): array
    {
        $all = [];

        foreach (array_diff($view->definition()->filters, [Filter::SEARCH]) as $filter) {
            $all[$filter] = $this->of($view, $filter, $reader, $companies);
        }

        return [...$all, 'currency' => $this->currencies($companies)];
    }

    /**
     * @param  non-empty-list<int>  $companies
     * @return list<array{value: int|string, title: Said|string}>
     */
    public function of(View $view, string $filter, User $reader, array $companies): array
    {
        return self::own($view, $reader, $companies)[$filter] ?? $this->ofEvery($filter)?->choices($reader, $companies)
            ?? throw new LogicException("Nobody says what '{$filter}' of '{$view->definition()->key}' can be: carry the tag `".OffersAChoice::TAG.'`, or let the view be an `OffersItsOwn`.');
    }

    /**
     * What is not among them is somebody else's record or none, and not a word that is spelled wrong.
     *
     * @param  non-empty-list<int>  $companies
     */
    public function isOfRecords(View $view, string $filter, User $reader, array $companies): bool
    {
        return $this->ofEvery($filter) !== null && ! isset(self::own($view, $reader, $companies)[$filter]);
    }

    /**
     * @param  non-empty-list<int>  $companies
     * @return array<string, list<array{value: int|string, title: Said|string}>>
     */
    private static function own(View $view, User $reader, array $companies): array
    {
        return $view instanceof OffersItsOwn ? $view->choices($reader, $companies) : [];
    }

    private function ofEvery(string $filter): ?OffersAChoice
    {
        return array_find(iterator_to_array($this->container->tagged(OffersAChoice::TAG), false), static fn (OffersAChoice $one): bool => $one->filter() === $filter);
    }

    /**
     * Those these companies keep their books in and their sources tell. Any other the platform knows can be asked for.
     *
     * @param  non-empty-list<int>  $companies
     * @return list<array{value: string, title: string}>
     */
    private function currencies(array $companies): array
    {
        $codes = LegalEntity::query()->whereKey($companies)->orderBy('id')->get()->toBase()
            ->map(static fn (LegalEntity $one): ?string => EntityBooks::currencyFor($one, EntityBooks::verifiedCompanies($one)))
            ->concat(ConnectSource::query()->whereIn('legal_entity_id', $companies)->whereNotNull('currency')->distinct()->orderBy('currency')->pluck('currency'))
            ->push((string) config('premier.default_reporting_currency'))
            ->filter()->unique()->intersect(Currency::codes())->values();

        return $codes->map(static fn (string $code): array => ['value' => $code, 'title' => $code])->all();
    }
}
