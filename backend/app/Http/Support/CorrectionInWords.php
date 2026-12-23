<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Legal\Risk\RiskDisclosure;
use App\Domain\Legal\Risk\RiskRegister;
use App\Domain\Money\CurrencyPrecision;
use App\Domain\Support\Figures;
use App\Http\Support\Requests\Said;
use App\Models\Jurisdiction;
use App\Models\LegalAuthority;
use App\Models\LegalCaseChange;
use App\Models\LegalCost;
use App\Models\LegalRiskChange;
use App\Models\LegalRiskFine;
use App\Models\User;
use Brick\Math\BigDecimal;

/**
 * What a correction of a risk or of a case changed, a line for each particular, to one reader.
 *
 * Every line says what it is called and gives what it is now and what it was, each as a value a client
 * writes the way it writes every other one. Somebody or something named by a number goes by its name.
 * An amount goes to whoever may see amounts, and who a matter is about to whoever may see that; for
 * the rest the line stands and says that it is not shown. A sentence is only said to be written anew.
 */
final class CorrectionInWords
{
    private const PENALTY = ['penalty_basis', 'penalty_amount', 'penalty_low', 'penalty_high', 'penalty_currency'];

    private const IMPACT = ['financial_impact', 'financial_impact_currency'];

    /** Who a matter is against and under which number. */
    private const PARTIES = ['counterparty', 'reference'];

    public function __construct(private readonly RecordNames $records) {}

    /**
     * The entries of a history, those that tell of a correction with what it changed and why.
     *
     * @param  list<array<string, mixed>>  $entries
     * @param  iterable<LegalRiskChange|LegalCaseChange>  $changes  the corrections of this one record
     * @param  string  $named  where an entry names its correction
     * @return list<array<string, mixed>>
     */
    public function told(array $entries, iterable $changes, string $named, RiskDisclosure $disclosure, User $reader): array
    {
        $byId = collect($changes)->keyBy('id');

        return array_map(function (array $entry) use ($byId, $named, $disclosure, $reader): array {
            $change = $byId->get((int) ($entry['context'][$named] ?? 0));

            return $change === null ? $entry : [
                ...$entry,
                // The lines say all of it, so what the trail holds beside them is not said twice.
                'changes' => [],
                'said' => $this->lines($change->changes, $disclosure, $reader),
                'why' => $disclosure->parties ? $change->reason : null,
                'why_withheld' => ! $disclosure->parties,
                'papers' => $change instanceof LegalCaseChange ? $this->papers($change, $disclosure, $reader) : [],
            ];
        }, $entries);
    }

    /**
     * The entries of a risk's history, those about its fine with the amount, the days and the paper, and
     * those about a payment with what was paid.
     *
     * @param  list<array<string, mixed>>  $entries
     * @param  iterable<LegalRiskFine>  $fines  those of this one risk
     * @return list<array<string, mixed>>
     */
    public function toldOfFines(array $entries, iterable $fines, RiskDisclosure $disclosure, User $reader): array
    {
        $byId = collect($fines)->keyBy('id');
        $paid = array_filter(array_map(static fn (array $entry): ?int => $entry['context']['legal_cost_id'] ?? null, $entries));
        $payments = $paid === [] ? collect() : LegalCost::query()->whereKey(array_values($paid))->get()->keyBy('id');

        return array_map(function (array $entry) use ($byId, $payments, $disclosure, $reader): array {
            $fine = $byId->get((int) ($entry['context']['legal_risk_fine_id'] ?? 0));

            if ($fine === null) {
                return $entry;
            }

            if (in_array($entry['action'], [RiskRegister::FINE_PAID, RiskRegister::FINE_PAYMENT_LOOSENED], true)) {
                return [
                    ...$entry,
                    'said' => self::payment($payments->get((int) ($entry['context']['legal_cost_id'] ?? 0)), $entry['context']['paid_on'] ?? null, $disclosure),
                ];
            }

            $was = $fine->was;
            $penalty = static fn (array $as): ?array => self::penalty([$as['basis'] ?? null, $as['amount'] ?? null, $as['low'] ?? null, $as['high'] ?? null, $as['currency'] ?? null]);
            $paper = $fine->document_id ?? $fine->correspondence_id;

            return [
                ...$entry,
                'changes' => [],
                'said' => [
                    self::line('fine', ...($disclosure->exposure
                        ? [$penalty(['basis' => 'actual', 'amount' => $fine->amount, 'currency' => $fine->currency]), $penalty($was)]
                        : [self::withheld(), null])),
                    self::line('decided_on', ['kind' => 'day', 'on' => $fine->decided_on->toDateString()], null),
                    ...($fine->due_on === null ? [] : [self::line('due_on', ['kind' => 'day', 'on' => $fine->due_on->toDateString()], null)]),
                ],
                'why' => $disclosure->parties ? $fine->reason : null,
                'why_withheld' => ! $disclosure->parties,
                'papers' => $paper === null
                    ? [[...($disclosure->parties ? self::same((string) $fine->paper) : Said::listed('legal_matters', 'withheld')), 'href' => null]]
                    : [$this->record($fine->document_id === null ? 'letter' : 'document', (int) $paper, $reader) ?? [...self::outOfReach(), 'href' => null]],
            ];
        }, $entries);
    }

    /**
     * @param  array<string, array{from: mixed, to: mixed}|null>  $changes
     * @return list<array{label: array{en: string, ar: string}, now: array<string, mixed>|null, was: array<string, mixed>|null}>
     */
    public function lines(array $changes, RiskDisclosure $disclosure, User $reader): array
    {
        $lines = [];
        $anew = [];

        foreach ($changes as $field => $change) {
            if ($change === null) {
                $anew[] = Said::listed('legal_matters.sentence', $field);

                continue;
            }

            if (in_array($field, [...self::PENALTY, ...self::IMPACT], true)) {
                continue;
            }

            $seen = $disclosure->parties || ! in_array($field, self::PARTIES, true);
            $lines[] = self::line($field, ...($seen
                ? [$this->value($field, $change['to'], $reader), $this->value($field, $change['from'], $reader)]
                : [self::withheld(), null]));
        }

        foreach (['penalty' => self::PENALTY, 'financial_impact' => self::IMPACT] as $field => $columns) {
            if (array_intersect_key($changes, array_flip($columns)) !== []) {
                $side = static fn (string $side): array => array_map(static fn (string $column): mixed => $changes[$column][$side] ?? null, array_combine($columns, $columns));
                $say = $field === 'penalty' ? self::penalty(...) : self::impact(...);
                $lines[] = self::line($field, ...($disclosure->exposure ? [$say($side('to')), $say($side('from'))] : [self::withheld(), null]));
            }
        }

        return $anew === [] ? $lines : [...$lines, self::line('rewritten', self::text(self::joined($anew)), null)];
    }

    /** @return array<string, mixed>|null */
    private function value(string $field, mixed $value, User $reader): ?array
    {
        if ($value === null || $value === []) {
            return null;
        }

        return match ($field) {
            'severity' => self::text(Said::listed('legal_answers.severity', (string) $value)),
            'likelihood', 'posture' => self::text(Said::listed('legal_matters.'.$field, (string) $value)),
            'forum' => self::text(Said::listed('legal_registers.case.forum', (string) $value)),
            'confidence' => self::text(self::same((string) Figures::percent(BigDecimal::of((string) $value)->multipliedBy(100), 0))),
            'statutory_deadline', 'filed_on', 'hearing_on', 'action_deadline' => ['kind' => 'day', 'on' => (string) $value],
            'required_closure_documents' => self::text(self::joined(array_map(
                static fn (mixed $kind): array => Said::listed('legal_matters.evidence_kind', (string) $kind),
                (array) $value,
            ))),
            'responsible_user_id' => self::text(self::same((string) (User::query()->withTrashed()->whereKey((int) $value)->value('name') ?? '#'.$value))),
            'legal_obligation_id' => self::text($this->record('duty', (int) $value, $reader) ?? self::outOfReach()),
            'jurisdiction_id' => self::text(self::called(Jurisdiction::query()->find((int) $value))),
            'authority_id' => self::text(self::called(LegalAuthority::query()->find((int) $value))),
            default => self::text(self::same((string) $value)),
        };
    }

    /**
     * The papers that moved a day, each with where it is opened.
     *
     * @return list<array{en: string, ar: string, href: string|null}>
     */
    private function papers(LegalCaseChange $change, RiskDisclosure $disclosure, User $reader): array
    {
        $papers = [];

        foreach (['document' => $change->document_id, 'letter' => $change->correspondence_id] as $kind => $id) {
            if ($id !== null) {
                $papers[] = $this->record($kind, (int) $id, $reader) ?? [...self::outOfReach(), 'href' => null];
            }
        }

        if ($change->paper !== null) {
            $papers[] = [...($disclosure->parties ? self::same($change->paper) : Said::listed('legal_matters', 'withheld')), 'href' => null];
        }

        return $papers;
    }

    /** @return array{en: string, ar: string, href: string|null}|null */
    private function record(string $kind, int $id, User $reader): ?array
    {
        $found = $this->records->of($kind, [$id], $reader)[$id] ?? null;

        return $found === null || $found['title'] === null ? null : ['en' => $found['title'], 'ar' => $found['title_ar'] ?? $found['title'], 'href' => $found['to']];
    }

    /**
     * @param  array<string, mixed>  $penalty
     * @return array<string, mixed>|null
     */
    private static function penalty(array $penalty): ?array
    {
        [$basis, $amount, $low, $high, $currency] = array_values($penalty);

        if ($amount === null && $low === null) {
            return null;
        }

        $written = static fn (mixed $figure): string => (string) Figures::inline(Figures::money((string) $figure, (string) $currency));
        $said = [];

        foreach (['en', 'ar'] as $language) {
            $said[$language] = (string) __('legal_matters.penalty.'.$basis, ['amount' => $amount !== null
                ? $written($amount)
                : (string) __('legal_matters.between', ['low' => $written($low), 'high' => $written($high)], $language)], $language);
        }

        return self::text($said);
    }

    /**
     * @param  array<array-key, mixed>  $impact
     * @return array<string, mixed>|null
     */
    private static function impact(array $impact): ?array
    {
        [$amount, $currency] = array_values($impact);

        return $amount === null ? null : [
            'kind' => 'money', 'amount' => (string) $amount, 'currency' => (string) $currency, 'decimals' => CurrencyPrecision::for((string) $currency),
        ];
    }

    /**
     * @param  array<string, mixed>|null  $now
     * @param  array<string, mixed>|null  $was
     * @return array{label: array{en: string, ar: string}, now: array<string, mixed>|null, was: array<string, mixed>|null}
     */
    private static function line(string $field, ?array $now, ?array $was): array
    {
        return ['label' => Said::listed('legal_matters.field', $field), 'now' => $now, 'was' => $was];
    }

    /**
     * What was paid and when. A payment that was taken off the costs since keeps its day.
     *
     * @return list<array{label: array{en: string, ar: string}, now: array<string, mixed>|null, was: array<string, mixed>|null}>
     */
    private static function payment(?LegalCost $cost, ?string $on, RiskDisclosure $disclosure): array
    {
        $amount = $cost === null ? null : ($disclosure->exposure ? self::impact([$cost->amount, $cost->currency]) : self::withheld());

        return [
            ...($amount === null ? [] : [self::line('paid', $amount, null)]),
            ...($on === null ? [] : [self::line('paid_on', ['kind' => 'day', 'on' => $on], null)]),
        ];
    }

    /** @param array{en: string, ar: string} $words
     * @return array<string, mixed> */
    private static function text(array $words): array
    {
        return ['kind' => 'text', 'text' => ['en' => $words['en'], 'ar' => $words['ar']]];
    }

    /** @return array<string, mixed> */
    private static function withheld(): array
    {
        return self::text(Said::listed('legal_matters', 'withheld'));
    }

    /** @return array{en: string, ar: string} */
    private static function outOfReach(): array
    {
        return Said::listed('legal_matters', 'out_of_reach');
    }

    /** @return array{en: string, ar: string} */
    private static function same(string $words): array
    {
        return ['en' => $words, 'ar' => $words];
    }

    /** @return array{en: string, ar: string} */
    private static function called(Jurisdiction|LegalAuthority|null $place): array
    {
        return $place === null ? self::outOfReach() : ['en' => (string) $place->name, 'ar' => (string) ($place->name_ar ?? $place->name)];
    }

    /**
     * @param  list<array{en: string, ar: string}>  $parts
     * @return array{en: string, ar: string}
     */
    private static function joined(array $parts): array
    {
        return ['en' => implode(', ', array_column($parts, 'en')), 'ar' => implode('، ', array_column($parts, 'ar'))];
    }
}
