<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Center;

use App\Models\LegalEntity;
use Illuminate\Support\Collection;
use LogicException;

/**
 * Which companies a request to the center is about, and those that were asked for and left out. Filled by the doors
 * and read by whoever answers: nobody behind them looks at the request for whose it is.
 */
final class EnterpriseScope
{
    /** @var Collection<int, LegalEntity> */
    public Collection $companies;

    /** @var list<array{company: LegalEntity, why: string}> `off`, `part_of_the_books` or `not_permitted` */
    public array $leftOut = [];

    public function __construct()
    {
        $this->companies = new Collection;
    }

    /** @return list<int> */
    public function ids(): array
    {
        return $this->companies->map(static fn (LegalEntity $one): int => (int) $one->id)->values()->all();
    }

    /** The one company of an address about one. */
    public function company(): LegalEntity
    {
        return $this->companies->count() === 1 ? $this->companies->first() : throw new LogicException('This is asked of one company, and '.$this->companies->count().' are in view.');
    }

    /** @return array{companies: list<array<string, mixed>>, left_out: list<array<string, mixed>>} */
    public function told(): array
    {
        return [
            'companies' => $this->companies->map(self::name(...))->values()->all(),
            'left_out' => array_map(static fn (array $one): array => self::name($one['company']) + [
                'why' => $one['why'], 'says' => ['en' => (string) __('enterprise_base.closed.'.$one['why'], [], 'en'), 'ar' => (string) __('enterprise_base.closed.'.$one['why'], [], 'ar')],
            ], $this->leftOut),
        ];
    }

    /** @return array{id: int, name: string, name_ar: string} */
    private static function name(LegalEntity $one): array
    {
        return ['id' => (int) $one->id, 'name' => $one->displayName('en'), 'name_ar' => $one->displayName('ar')];
    }
}
