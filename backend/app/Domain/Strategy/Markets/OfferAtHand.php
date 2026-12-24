<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Markets;

use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Profile\Statement;

/** One offer of the company as its profile tells it, read for a market. */
final readonly class OfferAtHand
{
    /**
     * @param  array<string, mixed>  $says
     * @param  list<string>  $needs  what whoever is told of it has to hold
     */
    private function __construct(public string $key, public string $name, public ?string $nameAr, public ?string $kind, private array $says, public array $needs = []) {}

    /** @return array<string, self> by the key of the statement */
    public static function of(Knowledge $who): array
    {
        $offers = [];

        foreach ($who->offers() as $one) {
            if ($one->saysSomething() && ($name = $one->name('en') ?? $one->name('ar') ?? (is_string($one->value) ? $one->value : null)) !== null) {
                $offers[$one->key] = self::from($one, $name);
            }
        }

        return $offers;
    }

    private static function from(Statement $one, string $name): self
    {
        $says = is_array($one->value) ? $one->value : [];

        return new self($one->key, $name, $one->name('ar'), is_string($says['kind'] ?? null) ? $says['kind'] : null, $says, $one->needs);
    }

    /** @return list<string|null> what it goes by: its names and its category */
    public function names(): array
    {
        return array_values(array_filter([$this->name, $this->nameAr, $this->text('category'), $this->text('family')]));
    }

    /** What the company itself asks for it: there, where it said so, and otherwise wherever it did.
     *
     * @return array{amount: string, currency: string, on: string|null, country: string|null}|null
     */
    public function askedIn(?string $country): ?array
    {
        $all = [];

        foreach ([...(is_array($this->says['published'] ?? null) ? $this->says['published'] : []), $this->says['price'] ?? null] as $one) {
            $amount = is_array($one) ? (string) ($one['price'] ?? $one['amount'] ?? '') : '';

            if (preg_match('/^\d+(\.\d+)?$/', $amount) === 1 && preg_match('/^[A-Z]{3}$/', (string) ($one['currency'] ?? '')) === 1) {
                $all[] = ['amount' => $amount, 'currency' => $one['currency'], 'on' => $one['on'] ?? null, 'country' => $one['country'] ?? $one['place'] ?? null];
            }
        }

        return array_find($all, static fn (array $one): bool => $country !== null && $one['country'] === $country) ?? $all[0] ?? null;
    }

    /** @return list<int> the products behind it in the books, where the profile names them */
    public function productIds(): array
    {
        return array_values(array_filter((array) ($this->says['product_ids'] ?? []), is_int(...)));
    }

    /** @return array{key: string, name: string, name_ar: string|null, kind: string|null} */
    public function told(): array
    {
        return ['key' => $this->key, 'name' => $this->name, 'name_ar' => $this->nameAr, 'kind' => $this->kind];
    }

    private function text(string $of): ?string
    {
        return is_string($this->says[$of] ?? null) && trim($this->says[$of]) !== '' ? $this->says[$of] : null;
    }
}
