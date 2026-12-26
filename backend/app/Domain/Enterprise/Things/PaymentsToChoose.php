<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Things;

use App\Domain\Enterprise\Views\Asked\FindsAChoice;
use App\Domain\Enterprise\Views\Filter;
use App\Models\FabricCharge;
use App\Models\User;

/** One payment by its number here. There are too many of them for a list. */
final class PaymentsToChoose implements FindsAChoice
{
    public function filter(): string
    {
        return Filter::PAYMENT;
    }

    public function choices(User $reader, array $companies): array
    {
        return [];
    }

    public function find(User $reader, array $companies, string $value): ?array
    {
        $charge = preg_match('/^[1-9]\d{0,17}$/', $value) === 1 ? FabricCharge::query()->whereIn('legal_entity_id', $companies)->find((int) $value, ['id', 'key']) : null;

        return $charge === null ? null : ['value' => (int) $charge->id, 'title' => (string) $charge->key];
    }
}
