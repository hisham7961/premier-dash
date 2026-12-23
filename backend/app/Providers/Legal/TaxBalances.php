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
use App\Domain\Legal\Tax\TaxBookEntries;
use App\Domain\Legal\Tax\TaxDisclosure;
use App\Domain\Legal\Tax\TaxDomain;
use App\Domain\Legal\Tax\TaxSettlements;
use App\Domain\Legal\Tax\TaxType;
use App\Domain\Reporting\Definition\ReportCatalogue;
use App\Models\Company;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalFiling;
use App\Models\LegalObligation;
use App\Models\LegalTaxBookEntry;
use App\Models\LegalTaxPayment;
use App\Models\LegalTaxRefundClaim;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;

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

    /** How far back a tax that fell due may still be looked for, in days: a year of monthly returns. */
    private const LOOKED_BACK = 400;

    public function __construct(
        private FilingFigures $figures,
        private TaxSettlements $register,
        private TaxBookEntries $entries,
        private DigitalServices $online,
        private RulesInForce $rules,
    ) {}

    /**
     * @param  ?string  $only  one tax, where the question is about one
     * @return list<array<string, mixed>>
     */
    public function of(LegalEntity $entity, Company $book, string $from, string $to, User $reader, ?string $only = null): array
    {
        [$named] = RatesInForce::onValueAdded($this->rules, $entity, $from, $to);
        [$rows, $register] = $this->onRecord($entity, $book, $from, $to, $named);

        foreach ($this->charged($entity, $named, $from, $to) as [$place, $tax]) {
            if (array_filter($rows, static fn (array $row): bool => $row['place'] === $place && $row['tax'] === $tax) === []) {
                $rows[] = self::opened($place, $tax, $from, $to);
            }
        }

        $rows = $only === null ? $rows : array_filter($rows, static fn (array $row): bool => $row['tax'] === $only);

        return $this->told($rows, $register, $entity, $book, $reader);
    }

    /**
     * The taxes a statement over some days has to know of: what falls due in them, and what fell due
     * earlier and may still be owed.
     *
     * Only a period on record has a day. A tax a rule charges with no filing duty behind it has none
     * and is left to the balances. What falls due later is not among them, and two are named without
     * being worked out: a period that has not begun, and a tax of earlier days that nobody recorded a
     * payment of, because what is left of it is not known either way.
     *
     * @param  ?User  $reader  null where the books themselves are being recorded and nobody is reading
     * @return list<array<string, mixed>>
     */
    public function fallingDue(LegalEntity $entity, Company $book, string $from, string $to, ?User $reader): array
    {
        $since = CarbonImmutable::parse($from)->subDays(self::LOOKED_BACK)->toDateString();
        [$rows, $register] = $this->onRecord($entity, $book, $since, $to, RatesInForce::onValueAdded($this->rules, $entity, $since, $to)[0]);
        $rows = array_filter($rows, static fn (array $row): bool => $row['due_on'] === null || $row['due_on'] <= $to);

        foreach ($rows as &$row) {
            $overdue = $row['due_on'] !== null && $row['due_on'] < $from;
            $row['left_open'] = match (true) {
                $row['from'] > $from => self::notBegun(),
                $overdue && ! $register['payments']->contains(self::isOf($row)) && ! $register['claims']->contains(self::isOf($row)) => self::nobodySaid(),
                default => null,
            };
        }
        unset($row);

        return $this->told($rows, $register, $entity, $book, $reader);
    }

    /**
     * Every tax of every period there is something on record about, before any figure is worked out.
     *
     * @return array{0: array<string, array<string, mixed>>, 1: array{payments: Collection<int, LegalTaxPayment>, claims: Collection<int, LegalTaxRefundClaim>, entries: Collection<int, LegalTaxBookEntry>}}
     */
    private function onRecord(LegalEntity $entity, Company $book, string $from, string $to, string $named): array
    {
        $payments = $this->register->payments($entity, (int) $book->id, $from, $to);
        $claims = $this->register->claims($entity, (int) $book->id, $from, $to);
        $entries = $this->entries->of($entity, (int) $book->id, $from, $to);

        $rows = [];
        $open = static function (int $place, string $tax, string $from, string $to) use (&$rows): string {
            $key = implode('|', [$place, $tax, $from, $to]);
            $rows[$key] ??= self::opened($place, $tax, $from, $to);

            return $key;
        };

        foreach ($this->duties($entity, $from, $to) as [$duty, $tax]) {
            $key = $open((int) $duty->jurisdiction_id, $tax, $duty->period_start->toDateString(), $duty->period_end->toDateString());
            $rows[$key]['due_on'] = $duty->due_on?->toDateString();
            $rows[$key]['duty'] = ['id' => (int) $duty->id, 'applies' => (string) $duty->applicability];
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
                $rows[$key]['duty'] ??= $filing->obligation === null ? null : ['id' => (int) $filing->obligation->id, 'applies' => (string) $filing->obligation->applicability];
            }
        }

        foreach ([...$payments, ...$claims, ...$entries] as $row) {
            $open($row->jurisdiction_id, (string) $row->tax_domain, $row->period_from->toDateString(), $row->period_to->toDateString());
        }

        return [$rows, ['payments' => $payments, 'claims' => $claims, 'entries' => $entries]];
    }

    /** @return array{place: int, tax: string, from: string, to: string, due_on: ?string, duty: ?array{id: int, applies: string}, filed: ?array<string, mixed>, left_open: ?Metric} */
    private static function opened(int $place, string $tax, string $from, string $to): array
    {
        return ['place' => $place, 'tax' => $tax, 'from' => $from, 'to' => $to, 'due_on' => null, 'duty' => null, 'filed' => null, 'left_open' => null];
    }

    /**
     * What the register holds of the same tax, place and period.
     *
     * @param  array<string, mixed>  $row
     */
    private static function isOf(array $row): callable
    {
        return static fn (LegalTaxPayment|LegalTaxRefundClaim|LegalTaxBookEntry $held): bool => $held->jurisdiction_id === $row['place']
            && $held->tax_domain === $row['tax']
            && $held->period_from->toDateString() === $row['from'] && $held->period_to->toDateString() === $row['to'];
    }

    /**
     * The rows with their figures, in the order of their periods.
     *
     * @param  array<array-key, array<string, mixed>>  $rows
     * @param  array{payments: Collection<int, LegalTaxPayment>, claims: Collection<int, LegalTaxRefundClaim>, entries: Collection<int, LegalTaxBookEntry>}  $register
     * @return list<array<string, mixed>>
     */
    private function told(array $rows, array $register, LegalEntity $entity, Company $book, ?User $reader): array
    {
        $places = Jurisdiction::query()->whereKey(array_unique(array_column($rows, 'place')))->get()->keyBy('id');

        $told = array_map(function (array $row) use ($entity, $book, $places, $register, $reader): array {
            $place = $places[$row['place']];
            [$due, $basis] = $row['left_open'] instanceof Metric
                ? [$row['left_open'], $row['filed'] === null ? self::NOT_KNOWN : self::FILED]
                : $this->due($row, $entity, $book, $place, $reader);
            $of = self::isOf($row);

            return [
                'place' => ['id' => (int) $place->id, 'name' => (string) $place->name, 'name_ar' => $place->name_ar],
                'tax' => $row['tax'],
                'label' => TaxDomain::label($row['tax']),
                'label_ar' => TaxDomain::labelAr($row['tax']),
                'period' => ['from' => $row['from'], 'to' => $row['to']],
                'due_on' => $row['due_on'],
                // The filing duty the day comes from, and whether it is settled that it applies.
                'duty' => $row['duty'],
                'basis' => $basis,
                'in_books' => $register['entries']->first($of)?->named(),
                'filing' => $row['filed'] === null ? null : self::described($row['filed']['filing'], FiledTax::dayOf($row['filed']['submission'], $row['filed']['filing']), $row['filed']['submission']->submission_reference),
                ...TaxBalance::of($due, $register['payments']->filter($of), $register['claims']->filter($of), strtoupper((string) $book->currency_code)),
            ];
        }, array_values($rows));

        usort($told, static fn (array $one, array $other): int => [$one['period']['to'], $one['place']['name'], $one['tax']] <=> [$other['period']['to'], $other['place']['name'], $other['tax']]);

        return $told;
    }

    /**
     * @param  array{place: int, tax: string, from: string, to: string, due_on: ?string, filed: ?array<string, mixed>}  $row
     * @return array{0: Metric, 1: string}
     */
    private function due(array $row, LegalEntity $entity, Company $book, Jurisdiction $place, ?User $reader): array
    {
        $names = FiledTax::DUE[$row['tax']] ?? [];

        if ($reader !== null && $names !== [] && ! $this->figures->mayRead($reader, $names)) {
            return [$this->withheld($reader, $names), $row['filed'] === null ? self::NOT_KNOWN : self::FILED];
        }

        if (($row['filed']['due'] ?? null)?->isAvailable()) {
            return [$row['filed']['due'], self::FILED];
        }

        $due = match (true) {
            $names !== [] => $this->figures->of([$names[0]], $book, $row['from'], $row['to'], $place)['figures'][$names[0]],
            $row['tax'] !== TaxType::DIGITAL_SERVICES => self::notWorkedOut($row['tax']),
            // No report shows this one, so nothing above has asked whether its reader may see it.
            $reader !== null && ! ($may = TaxDisclosure::visibleTo($reader))->modelled => $may->withheldFromTheEstimate(),
            default => $this->suppliedOnline($entity, $book, $row, $place),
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

    /** @param list<string> $names */
    private function withheld(User $reader, array $names): Metric
    {
        foreach ($this->figures->reportsBehind($names) as $report) {
            if (($missing = ReportCatalogue::get($report)->whatIsMissing($reader)) !== null) {
                return TaxDisclosure::withheld($missing, $reader);
            }
        }

        return TaxDisclosure::visibleTo($reader)->withheldFromTheRecord();
    }

    private static function nobodySaid(): Metric
    {
        return Metric::unavailable(
            Unavailable::NOBODY_RECORDED_IT, 'It has fallen due and nobody recorded whether it was paid, so what is left of it is not known.', [],
            'حلّ موعدها ولم يسجّل أحد ما إذا كانت قد سُدِّدت، فلا يُعرف ما بقي منها.',
        );
    }

    private static function notBegun(): Metric
    {
        return Metric::unavailable(
            Unavailable::NOTHING_TO_COMPARE, 'Its period has not begun, so nothing in the books is taxed in it yet.', [],
            'لم تبدأ فترتها بعد، فلا شيء في الدفاتر خاضع لها حتى الآن.',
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
