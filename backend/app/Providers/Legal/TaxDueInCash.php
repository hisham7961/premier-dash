<?php

declare(strict_types=1);

namespace App\Providers\Legal;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Intelligence\CashFlow\Horizon;
use App\Domain\Intelligence\CashFlow\Stratum;
use App\Domain\Intelligence\CashFlow\TaxLiability;
use App\Domain\Intelligence\CashFlow\TaxLiabilitySource;
use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\Tax\TaxCountedOnce;
use App\Domain\Legal\Tax\TaxEntryToday;
use App\Domain\Legal\Tax\TaxRecordKind;
use App\Domain\Money\Money;
use App\Models\Company;
use App\Models\LegalEntity;

/**
 * The taxes a cash statement has to name, from the register of what each entity owes.
 *
 * Composed here because the cash engine reads no law and the tax centre projects no cash. It asks what
 * is on record and never whether the tax register is turned on.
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
                    foreach (self::parts($row) as $part) {
                        $found[] = self::liability($row, $part, (int) $book->id, count($found), $context->can(Permissions::LEGAL_VIEW));
                    }
                }
            }

            return $found;
        });
    }

    /**
     * What a statement makes of one tax: as a rule one line, and two where an amount somebody charged is
     * on record and the tax it was charged on is only estimated.
     *
     * @param  array<string, mixed>  $row  {@see TaxBalances::fallingDue()}
     * @return non-empty-list<array{standing: string, amount: Metric, counts: ?Metric, on: ?string, isRecorded: bool, isTheCharge: bool}>
     */
    private static function parts(array $row): array
    {
        $isStated = in_array($row['basis'], [TaxBalances::ASSESSED, TaxBalances::FILED], true);
        $isOpen = ($row['in_books']['stands'] ?? null) === TaxEntryToday::OPEN;
        $whole = [
            'standing' => self::standing($row, $isStated),
            // Where what is due is not known, its own reason is the one to give.
            'amount' => $row['due']->isAvailable() ? $row['outstanding'] : $row['due'],
            'counts' => match (true) {
                $isStated && $row['beyond_books'] !== null => $row['beyond_books'],
                $row['counted_how'] === TaxCountedOnce::ITSELF => null,
                default => $row['counted'],
            },
            'on' => $row['owed_on'],
            'isRecorded' => $isStated,
            'isTheCharge' => false,
        ];

        // Nothing of an amount somebody may not read is told by another name.
        if ($row['due']->reason === Unavailable::NOT_PERMITTED) {
            return [[...$whole, 'counts' => null]];
        }

        $charged = match (true) {
            $isStated => null,
            // What was paid for these days came off the longer period, and the charge is in neither.
            $row['counted_how'] === TaxCountedOnce::IN_A_LONGER_PERIOD => $row['counted'],
            $isOpen => $row['beyond_books'],
            default => self::chargeStillOwed($row),
        };

        if ($charged === null) {
            return [$whole];
        }

        $charge = ['standing' => TaxLiability::OWED, 'amount' => $charged, 'counts' => null, 'on' => $row['charged_due_on'] ?? $row['due_on'], 'isRecorded' => true, 'isTheCharge' => true];
        $rest = $row['outstanding']->money()?->minus($charged->money());

        if ($rest?->isZero() === true) {
            return [$charge, [...$whole, 'standing' => TaxLiability::SETTLED]];
        }

        $tax = [...$whole, 'on' => $row['due_on'], 'amount' => $rest?->isPositive() === true ? self::theTaxItself($rest) : $whole['amount']];

        if ($row['counted_how'] === TaxCountedOnce::BEYOND_ITS_PARTS) {
            $beyond = $row['counted']?->money()?->minus($charged->money());
            $tax = $beyond?->isPositive() === true
                ? [...$tax, 'counts' => self::theTaxItself($beyond)]
                : [...$tax, 'counts' => null, 'standing' => TaxLiability::IN_ITS_PARTS];
        }

        return [$charge, $tax];
    }

    private static function theTaxItself(Money $left): Metric
    {
        return Metric::estimated(
            $left, 'The tax worked out for the period, less what is recorded as paid.', [], 'الضريبة المحتسبة عن الفترة ناقص ما هو مسجَّل كمدفوع.',
        );
    }

    /**
     * How much of what was charged on an estimated tax is certainly still owed.
     *
     * @param  array<string, mixed>  $row
     */
    private static function chargeStillOwed(array $row): ?Metric
    {
        $charged = $row['charged']->money();
        $left = $row['outstanding']->money();

        if ($charged === null) {
            return null;
        }

        if ($left === null) {
            // What the tax comes to is not known. Unless something was paid, the charge itself is.
            return $row['paid']->isAvailable() || $row['removed']->isAvailable() ? null : Metric::ok($charged);
        }

        return match (true) {
            $left->currency !== $charged->currency || ! $left->isPositive() => null,
            $left->compareTo($charged) < 0 => Metric::ok($left),
            default => Metric::ok($charged),
        };
    }

    /**
     * Where one tax stands in a statement of cash.
     *
     * @param  array<string, mixed>  $row
     */
    private static function standing(array $row, bool $isStated): string
    {
        $left = $row['outstanding']->money();
        $entry = $row['in_books']['stands'] ?? null;

        return match (true) {
            $row['counted_how'] === TaxCountedOnce::IN_A_LONGER_PERIOD => TaxLiability::IN_A_LONGER_PERIOD,
            $row['counted_how'] === TaxCountedOnce::IN_ITS_PARTS => TaxLiability::IN_ITS_PARTS,
            $entry === TaxEntryToday::OPEN => $isStated && $row['beyond_books'] !== null ? TaxLiability::OWED : TaxLiability::IN_THE_BOOKS,
            // What somebody posted and paid says more than a rule does, and less than a return or an assessment.
            $entry === TaxEntryToday::PAID && (! $isStated || $left === null) => TaxLiability::IN_THE_BOOKS,
            $row['left_open'] === TaxBalances::ESTIMATE_STOPPED => TaxLiability::ESTIMATE_STOPPED,
            $row['left_open'] === TaxBalances::NOT_BEGUN => TaxLiability::NOT_BEGUN,
            $row['left_open'] === TaxBalances::PAYMENT_NOT_RECORDED => TaxLiability::PAYMENT_NOT_RECORDED,
            $row['due']->reason === Unavailable::BASE_NOT_MIRRORED => TaxLiability::NO_SOURCE,
            $left === null => TaxLiability::OWED,
            $left->isZero() => TaxLiability::SETTLED,
            $left->isNegative() => TaxLiability::OWED_BACK,
            default => TaxLiability::OWED,
        };
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array{standing: string, amount: Metric, counts: ?Metric, on: ?string, isRecorded: bool, isTheCharge: bool}  $part
     */
    private static function liability(array $row, array $part, int $company, int $position, bool $mayName): TaxLiability
    {
        $ref = implode(':', [$company, $row['place']['id'], $row['tax'], $row['period']['from'], $row['period']['to'], ...($part['isTheCharge'] ? ['charged'] : [])]);

        return new TaxLiability(
            key: $mayName ? $ref : 'tax:'.$position,
            ref: $ref,
            // Which tax, and of which country, is the entity's legal record and costs its grant.
            label: $mayName ? $row['label'] : 'A tax',
            labelAr: $mayName ? $row['label_ar'] : 'ضريبة',
            place: $mayName ? $row['place']['name'] : '',
            placeAr: $mayName ? ($row['place']['name_ar'] ?? $row['place']['name']) : '',
            from: $row['period']['from'],
            to: $row['period']['to'],
            companyId: $company,
            amount: $part['amount'],
            on: $part['on'],
            stratum: $part['isRecorded'] ? Stratum::CONFIRMED : Stratum::ASSUMED,
            standing: $part['standing'],
            kind: self::kind($row, $part),
            entry: $mayName ? ($row['in_books']['number'] ?? null) : null,
            counts: $part['counts'],
            why: self::why($row, $part),
            overlaps: $row['overlaps'],
            isEntry: $row['followed'] ? $row['entry'] : null,
        );
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array{isTheCharge: bool, ...}  $part
     * @return array{key: string, label: string, label_ar: string}
     */
    private static function kind(array $row, array $part): array
    {
        $kind = $part['isTheCharge'] ? TaxRecordKind::named(TaxRecordKind::RECORDED_LIABILITY) : $row['kind'];

        return ['key' => $kind['key'], 'label' => $kind['label'], 'label_ar' => $kind['label_ar']];
    }

    /**
     * Which record a line is counted from, or which one is counted in its place.
     *
     * @param  array<string, mixed>  $row
     * @param  array{standing: string, isTheCharge: bool, ...}  $part
     * @return array{0: string, 1: string}|null
     */
    private static function why(array $row, array $part): ?array
    {
        $said = $row['in_books']['said'] ?? null;

        return match (true) {
            $part['isTheCharge'] => [
                'A penalty or interest that was charged. It is owed whatever the tax itself comes to.',
                'غرامة أو فائدة فُرضت، وهي مستحقة أياً كان ما تبلغه الضريبة نفسها.',
            ],
            $part['standing'] === TaxLiability::IN_A_LONGER_PERIOD => [
                'A longer period that is on record says what is owed for these days too, so they are not counted again.',
                'فترة أطول مسجَّلة تذكر المستحق عن هذه الأيام أيضاً، فلا تُحتسب مرة أخرى.',
            ],
            $part['standing'] === TaxLiability::IN_ITS_PARTS => [
                'Shorter periods inside this one come to all of it, and each is counted by itself.',
                'تبلغ الفترات الأقصر داخل هذه الفترة كامل مبلغها، وكل منها محتسبة بمفردها.',
            ],
            $part['standing'] === TaxLiability::OWED && $row['beyond_books'] !== null => [
                'The books hold an open entry for part of it, which is among the bills to be paid. Only the rest is counted here.',
                'تحمل الدفاتر قيداً مفتوحاً بجزء منها يُحتسب ضمن الفواتير المستحقة، فلا يُحتسب هنا إلا الباقي.',
            ],
            $part['standing'] === TaxLiability::IN_THE_BOOKS => $said === null ? [
                'The books hold an open entry for it, which is among the bills to be paid, so it is not counted again here.',
                'تحمل الدفاتر قيداً مفتوحاً بها يُحتسب ضمن الفواتير المستحقة، فلا تُحتسب هنا مرة أخرى.',
            ] : [$said['en'], $said['ar']],
            // An entry was named for it and carries it no longer.
            $said !== null && $row['in_books']['stands'] !== TaxEntryToday::PAID => [$said['en'], $said['ar']],
            $part['standing'] !== TaxLiability::OWED => null,
            $row['counted_how'] === TaxCountedOnce::BEYOND_ITS_PARTS => [
                'Shorter periods inside this one are counted by themselves. Only what it comes to beyond them is counted here.',
                'الفترات الأقصر داخل هذه الفترة محتسبة بمفردها، فلا يُحتسب هنا إلا ما يزيد عليها.',
            ],
            $row['basis'] === TaxBalances::ASSESSED => [
                'Counted from the authority’s assessment, which stands in the place of the return.',
                'محتسبة من الربط الصادر عن الجهة، وهو يحل محل الإقرار.',
            ],
            $row['basis'] === TaxBalances::FILED => ['Counted from the return that was handed in.', 'محتسبة من الإقرار المقدَّم.'],
            $row['basis'] === TaxBalances::WORKED_OUT => ['No return is on record, so it is worked out from approved rules.', 'لا يوجد إقرار مسجَّل، فهي محتسبة من القواعد المعتمدة.'],
            default => null,
        };
    }
}
