<?php

declare(strict_types=1);

namespace App\Providers\Legal;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Intelligence\CashFlow\Horizon;
use App\Domain\Intelligence\CashFlow\Stratum;
use App\Domain\Intelligence\CashFlow\TaxLiability;
use App\Domain\Intelligence\CashFlow\TaxLiabilitySource;
use App\Domain\Legal\EntityBooks;
use App\Models\Company;
use App\Models\LegalEntity;

/**
 * The taxes a cash statement has to name, from the register of what each entity owes.
 *
 * Composed here because the cash engine reads no law and the tax centre projects no cash.
 */
final readonly class TaxDueInCash implements TaxLiabilitySource
{
    public function __construct(private TaxBalances $balances, private LegalEntityContext $entities) {}

    /** @return list<TaxLiability> */
    public function fallingDue(MetricContext $context, Horizon $horizon): array
    {
        if ($context->user === null && ! $context->answersOnNobodysBehalf()) {
            return [];
        }

        // The companies are settled by whoever asked for the statement, an alert or a queued report
        // among them, and an entity is reached only through a verified link with one of those.
        return $this->entities->runUnscoped(function () use ($context, $horizon): array {
            $found = [];

            foreach (Company::query()->whereKey($context->companyIds)->orderBy('id')->get() as $book) {
                $entity = EntityBooks::entityOf($book);

                if (! $entity instanceof LegalEntity) {
                    continue;
                }

                foreach ($this->balances->fallingDue(
                    $entity, $book, $horizon->from->toDateString(), $horizon->to()->toDateString(), $context->user,
                ) as $row) {
                    $standing = self::standing($row, $horizon->from->toDateString());

                    if ($standing !== null) {
                        $found[] = self::liability($row, $standing, (int) $book->id, count($found), $context->can(Permissions::LEGAL_VIEW));
                    }
                }
            }

            return $found;
        });
    }

    /**
     * What a statement makes of one tax, or null where nothing is left of it.
     *
     * @param  array<string, mixed>  $row  {@see TaxBalances::fallingDue()}
     */
    private static function standing(array $row, string $today): ?string
    {
        $left = $row['outstanding']->money();
        $silent = ! $row['paid']->isAvailable() && ! $row['given_back']->isAvailable();

        return match (true) {
            $row['in_books'] !== null => TaxLiability::IN_THE_BOOKS,
            $row['period']['from'] > $today => TaxLiability::NOT_BEGUN,
            $row['due_on'] !== null && $row['due_on'] < $today && $silent => TaxLiability::PAYMENT_NOT_RECORDED,
            $row['due']->reason === Unavailable::BASE_NOT_MIRRORED => TaxLiability::NO_SOURCE,
            $left === null => TaxLiability::OWED,
            $left->isZero() => null,
            $left->isNegative() => TaxLiability::OWED_BACK,
            default => TaxLiability::OWED,
        };
    }

    /** @param  array<string, mixed>  $row */
    private static function liability(array $row, string $standing, int $company, int $position, bool $mayName): TaxLiability
    {
        return new TaxLiability(
            key: $mayName ? implode(':', [$company, $row['place']['id'], $row['tax'], $row['period']['from'], $row['period']['to']]) : 'tax:'.$position,
            // Which tax, and of which country, is the entity's legal record and costs its grant.
            label: $mayName ? $row['label'] : 'A tax',
            labelAr: $mayName ? $row['label_ar'] : 'ضريبة',
            place: $mayName ? $row['place']['name'] : '',
            placeAr: $mayName ? ($row['place']['name_ar'] ?? $row['place']['name']) : '',
            from: $row['period']['from'],
            to: $row['period']['to'],
            companyId: $company,
            // Where what is due is not known, its own reason is the one to give.
            amount: $row['due']->isAvailable() ? $row['outstanding'] : $row['due'],
            on: $row['due_on'],
            stratum: $row['basis'] === TaxBalances::FILED ? Stratum::CONFIRMED : Stratum::ASSUMED,
            standing: $standing,
            entry: $mayName ? ($row['in_books']['number'] ?? null) : null,
        );
    }
}
