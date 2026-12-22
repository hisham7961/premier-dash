<?php

declare(strict_types=1);

namespace App\Providers\Legal;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Filings\FilingFigures;
use App\Domain\Legal\Rules\RulesInForce;
use App\Domain\Legal\Tax\DigitalServices;
use App\Domain\Legal\Tax\FiledTax;
use App\Domain\Legal\Tax\ProfitTaxPlaces;
use App\Domain\Legal\Tax\RatesInForce;
use App\Domain\Legal\Tax\SalesTaxByPlace;
use App\Domain\Legal\Tax\TaxBalance;
use App\Domain\Legal\Tax\TaxDisclosure;
use App\Domain\Legal\Tax\TaxDomain;
use App\Domain\Legal\Tax\TaxSettlements;
use App\Domain\Legal\Tax\TaxType;
use App\Models\Company;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalFiling;
use App\Models\LegalObligation;
use App\Models\LegalTaxPayment;
use App\Models\LegalTaxRefundClaim;
use App\Models\User;

/**
 * What one entity owes on each tax for each period, what was paid of it and what is left.
 *
 * What is due is what the return that was handed in says. Where none was, it is what the approved
 * rules work out to, and it is marked as that. The two are never mixed: a row says which it is.
 *
 * A row is one tax of one place for one period. The periods are the ones on record: a filing duty, a
 * return, a payment or a claim. A tax with none of these is shown for the days that were asked about.
 */
final readonly class TaxBalances
{
    public const FILED = 'filed';

    public const WORKED_OUT = 'worked_out';

    public const NOT_KNOWN = 'not_known';

    public function __construct(
        private FilingFigures $figures,
        private TaxSettlements $register,
        private DigitalServices $online,
        private RulesInForce $rules,
    ) {}

    /**
     * @param  ?string  $only  one tax, where the question is about one
     * @return list<array<string, mixed>>
     */
    public function of(LegalEntity $entity, Company $book, string $from, string $to, User $reader, ?string $only = null): array
    {
        $payments = $this->register->payments($entity, (int) $book->id, $from, $to);
        $claims = $this->register->claims($entity, (int) $book->id, $from, $to);
        [$named] = RatesInForce::onValueAdded($this->rules, $entity, $from, $to);

        $rows = [];
        $open = static function (int $place, string $tax, string $from, string $to) use (&$rows): string {
            $key = implode('|', [$place, $tax, $from, $to]);
            $rows[$key] ??= ['place' => $place, 'tax' => $tax, 'from' => $from, 'to' => $to, 'due_on' => null, 'filed' => null];

            return $key;
        };

        foreach ($this->duties($entity, $from, $to) as [$duty, $tax]) {
            $rows[$open((int) $duty->jurisdiction_id, $tax, $duty->period_start->toDateString(), $duty->period_end->toDateString())]['due_on'] = $duty->due_on?->toDateString();
        }

        foreach (FiledTax::of($entity, (int) $book->id, $from, $to) as $filed) {
            $filing = $filed['filing'];
            $said = self::taxOf($filing->obligation);
            $tax = match (true) {
                $said !== null => $said,
                in_array($named, $filed['taxes'], true) => $named,
                default => $filed['taxes'][0] ?? null,
            };

            // A return of no tax, an information return for one, leaves nothing to pay.
            if ($tax !== null) {
                $key = $open((int) $filing->jurisdiction_id, $tax, $filing->period_from->toDateString(), $filing->period_to->toDateString());
                $rows[$key]['filed'] = $filed;
                $rows[$key]['due_on'] ??= $filing->obligation?->due_on?->toDateString();
            }
        }

        foreach ([...$payments, ...$claims] as $row) {
            $open($row->jurisdiction_id, (string) $row->tax_domain, $row->period_from->toDateString(), $row->period_to->toDateString());
        }

        foreach ($this->charged($entity, $named, $from, $to) as [$place, $tax]) {
            if (array_filter($rows, static fn (array $row): bool => $row['place'] === $place && $row['tax'] === $tax) === []) {
                $open($place, $tax, $from, $to);
            }
        }

        $rows = $only === null ? $rows : array_filter($rows, static fn (array $row): bool => $row['tax'] === $only);
        $places = Jurisdiction::query()->whereKey(array_unique(array_column($rows, 'place')))->get()->keyBy('id');
        $isOf = static fn (array $row): callable => static fn (LegalTaxPayment|LegalTaxRefundClaim $held): bool => $held->jurisdiction_id === $row['place']
            && $held->tax_domain === $row['tax']
            && $held->period_from->toDateString() === $row['from'] && $held->period_to->toDateString() === $row['to'];

        $told = array_map(function (array $row) use ($entity, $book, $places, $payments, $claims, $isOf, $reader): array {
            $place = $places[$row['place']];
            [$due, $basis] = $this->due($row, $entity, $book, $place, $reader);
            $of = $isOf($row);

            return [
                'place' => ['id' => (int) $place->id, 'name' => (string) $place->name, 'name_ar' => $place->name_ar],
                'tax' => $row['tax'],
                'label' => TaxDomain::label($row['tax']),
                'label_ar' => TaxDomain::labelAr($row['tax']),
                'period' => ['from' => $row['from'], 'to' => $row['to']],
                'due_on' => $row['due_on'],
                'basis' => $basis,
                'filing' => $row['filed'] === null ? null : self::described($row['filed']['filing'], $row['filed']['submission']->submitted_at->toDateString(), $row['filed']['submission']->submission_reference),
                ...TaxBalance::of($due, $payments->filter($of), $claims->filter($of), strtoupper((string) $book->currency_code)),
            ];
        }, array_values($rows));

        usort($told, static fn (array $one, array $other): int => [$one['period']['to'], $one['place']['name'], $one['tax']] <=> [$other['period']['to'], $other['place']['name'], $other['tax']]);

        return $told;
    }

    /**
     * @param  array{place: int, tax: string, from: string, to: string, due_on: ?string, filed: ?array<string, mixed>}  $row
     * @return array{0: Metric, 1: string}
     */
    private function due(array $row, LegalEntity $entity, Company $book, Jurisdiction $place, User $reader): array
    {
        $names = FiledTax::DUE[$row['tax']] ?? [];

        if ($names !== [] && ! $this->figures->mayRead($reader, $names)) {
            return [TaxDisclosure::withheld('finance.view_tax'), $row['filed'] === null ? self::NOT_KNOWN : self::FILED];
        }

        if (($row['filed']['due'] ?? null)?->isAvailable()) {
            return [$row['filed']['due'], self::FILED];
        }

        $due = match (true) {
            $names !== [] => $this->figures->of([$names[0]], $book, $row['from'], $row['to'], $place)['figures'][$names[0]],
            $row['tax'] === TaxType::DIGITAL_SERVICES => $this->suppliedOnline($entity, $book, $row, $place),
            default => self::notWorkedOut($row['tax']),
        };

        return [$due, $due->isAvailable() ? self::WORKED_OUT : self::NOT_KNOWN];
    }

    /** @param  array{from: string, to: string}  $row */
    private function suppliedOnline(LegalEntity $entity, Company $book, array $row, Jurisdiction $place): Metric
    {
        $found = $this->online->of($entity, [(int) $book->id], $row['from'], $row['to'], strtoupper((string) $book->currency_code));

        // Sales nobody has placed yet may be this country's, so its own part is not the whole of it.
        if (! $found['base']->isAvailable()) {
            return $found['base'];
        }

        foreach ($found['places'] as $one) {
            if ((int) $one['jurisdiction']['id'] === (int) $place->id) {
                return $one['estimated'];
            }
        }

        return Metric::unavailable(
            Unavailable::NOTHING_TO_COMPARE, 'Nothing was supplied online there in this period.', [], 'لم تُقدَّم خدمات عبر الإنترنت هناك في هذه الفترة.',
        );
    }

    private static function notWorkedOut(string $tax): Metric
    {
        $why = TaxType::whyNotEstimable($tax);

        return Metric::unavailable(
            Unavailable::BASE_NOT_MIRRORED,
            $why['reason'] ?? 'What is due on this tax is not worked out here.', [],
            $why['reason_ar'] ?? 'لا يُحتسب هنا المستحق من هذه الضريبة.',
        );
    }

    /**
     * The filing duties of these days whose rule says which tax the return is of.
     *
     * One nobody could settle yet is among them. Whether it is owed is open, which is not a no.
     *
     * @return list<array{0: LegalObligation, 1: string}>
     */
    private function duties(LegalEntity $entity, string $from, string $to): array
    {
        $found = [];

        foreach (LegalObligation::query()
            ->with('determinedByVersion')
            ->where('legal_entity_id', $entity->id)
            ->whereIn('applicability', ['yes', 'unknown'])
            ->whereDate('period_start', '<=', $to)->whereDate('period_end', '>=', $from)
            ->orderBy('period_start')->orderBy('id')->get() as $duty) {
            $tax = self::taxOf($duty);

            if ($tax !== null) {
                $found[] = [$duty, $tax];
            }
        }

        return $found;
    }

    private static function taxOf(?LegalObligation $duty): ?string
    {
        $tax = $duty?->determinedByVersion?->outcome['tax'] ?? null;

        return is_string($tax) && in_array($tax, TaxDomain::CHARGED, true) ? $tax : null;
    }

    /**
     * Where an approved rule charges the entity which tax in these days.
     *
     * @return list<array{0: int, 1: string}>
     */
    private function charged(LegalEntity $entity, string $valueAdded, string $from, string $to): array
    {
        $home = $entity->jurisdiction;

        if (! $home instanceof Jurisdiction) {
            return [];
        }

        // Both are the entity's own country's, and each is owed where a rule of these days states a rate.
        $charged = array_map(static fn (string $tax): array => [(int) $home->id, $tax], array_values(array_filter(
            [$valueAdded, TaxType::WITHHOLDING],
            fn (string $tax): bool => RatesInForce::over($this->rules, $entity, $tax, $from, $to)->listed() !== [],
        )));

        foreach (ProfitTaxPlaces::of($entity, $to)->ids() as $place) {
            $charged[] = [$place, TaxType::CORPORATE_INCOME];
        }

        foreach ((new SalesTaxByPlace($this->rules))->placesCharging($home, $from, $to) as $place) {
            $charged[] = [(int) $place->id, TaxType::SALES];
        }

        return $charged;
    }

    /** @return array<string, mixed> */
    private static function described(LegalFiling $filing, string $submittedOn, ?string $reference): array
    {
        $said = LegalFiling::describe((string) $filing->status);

        return [
            'id' => (int) $filing->id,
            'status' => (string) $filing->status,
            'label' => $said['en'],
            'label_ar' => $said['ar'],
            'submitted_on' => $submittedOn,
            'reference' => $reference,
        ];
    }
}
