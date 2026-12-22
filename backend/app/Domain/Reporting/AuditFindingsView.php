<?php

declare(strict_types=1);

namespace App\Domain\Reporting;

use App\Domain\Access\Permissions;
use App\Domain\Intelligence\Audit\BooksAudit;
use App\Domain\Intelligence\Audit\BooksReading;
use App\Domain\Intelligence\Audit\CheckResult;
use App\Domain\Intelligence\Audit\Evidence;
use App\Domain\Intelligence\Audit\LedgerCheck;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Intelligence\ValueType;
use App\Domain\Money\CurrencyPrecision;
use App\Domain\Quality\Finding;
use App\Models\BooksAuditFinding;
use App\Models\BooksAuditSweep;
use App\Models\Company;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Generator;
use Illuminate\Database\Eloquent\Builder;

/**
 * The findings in one company's books as a file for whoever puts them right.
 *
 * Each row carries what the screen carries: what was found, where, how it was found, how sure that
 * is, which months it touches and what to do about it.
 *
 * Two things are left out whoever asks, because a file is passed on. Checks that need the right to
 * see parties are not in it, and neither is a value inside a finding that needs a permission of its
 * own. The file says so where it applies.
 */
final class AuditFindingsView
{
    /** @var list<array{key: string, type: string, en: string, ar: string}> */
    private const COLUMNS = [
        ['key' => 'company', 'type' => 'text', 'en' => 'Company', 'ar' => 'الشركة'],
        ['key' => 'check', 'type' => 'text', 'en' => 'Check', 'ar' => 'الفحص'],
        ['key' => 'note', 'type' => 'text', 'en' => 'What was found', 'ar' => 'ما وُجد'],
        ['key' => 'reference', 'type' => 'text', 'en' => 'Record', 'ar' => 'السجل'],
        ['key' => 'date', 'type' => 'date', 'en' => 'Date', 'ar' => 'التاريخ'],
        ['key' => 'amount', 'type' => ValueType::MONEY, 'en' => 'Amount', 'ar' => 'المبلغ'],
        ['key' => 'currency', 'type' => 'text', 'en' => 'Currency', 'ar' => 'العملة'],
        ['key' => 'evidence', 'type' => 'text', 'en' => 'Evidence', 'ar' => 'الدليل'],
        ['key' => 'periods', 'type' => 'text', 'en' => 'Months concerned', 'ar' => 'الأشهر المعنيّة'],
        ['key' => 'severity', 'type' => 'text', 'en' => 'Severity', 'ar' => 'الأهمية'],
        ['key' => 'confidence', 'type' => 'text', 'en' => 'Confidence', 'ar' => 'درجة الثقة'],
        ['key' => 'state', 'type' => 'text', 'en' => 'State', 'ar' => 'الحالة'],
        ['key' => 'first_seen', 'type' => 'date', 'en' => 'First found', 'ar' => 'وُجد أول مرة'],
        ['key' => 'last_seen', 'type' => 'date', 'en' => 'Last found', 'ar' => 'وُجد آخر مرة'],
        ['key' => 'remediation', 'type' => 'text', 'en' => 'What to do', 'ar' => 'ما يلزم'],
        ['key' => 'method', 'type' => 'text', 'en' => 'How it was found', 'ar' => 'كيف وُجد'],
    ];

    private const SEVERITIES = [
        Insight::URGENT => ['Should not wait', 'لا ينبغي أن ينتظر'],
        Insight::NOTABLE => ['Worth a look', 'يستحق النظر'],
        Insight::INFORMATIONAL => ['For information', 'للعلم'],
    ];

    private const CONFIDENCES = [
        Finding::CONFIRMED => ['The records say so', 'تقوله السجلات نفسها'],
        Finding::WARNING => ['Needs somebody to look', 'يحتاج إلى من ينظر فيه'],
    ];

    private const STATES = [
        BooksReading::OPEN => ['Open', 'مفتوحة'],
        BooksReading::EXPLAINED => ['Explained', 'موضَّحة'],
        BooksReading::GONE => ['No longer found', 'لم تعد موجودة'],
    ];

    public function __construct(private readonly BooksAudit $audit) {}

    /** @return list<string> what somebody needs in order to go on holding a file written for this reader */
    public function reliesOn(User $reader): array
    {
        $needed = array_map(
            static fn (LedgerCheck $check): ?string => $check->permission(),
            array_filter($this->audit->checks(), fn (LedgerCheck $check): bool => in_array($check->key(), $this->written($reader), true)),
        );

        return array_values(array_unique(array_filter($needed)));
    }

    /**
     * @param  'open'|'explained'|'gone'  $state
     * @return array{title: string, columns: list<string>, types: list<string>, headers: list<string>, rows: Generator, notes: list<string>}
     */
    public function build(User $reader, BooksReading $reading, Company $company, string $state, ?BooksAuditSweep $last, string $locale): array
    {
        $arabic = $locale === 'ar';
        $written = $this->written($reader);

        $findings = $reading->findings((int) $company->id)
            ->with('how')
            ->whereIn('check_key', $written)
            ->tap(static fn (Builder $query): Builder => match ($state) {
                BooksReading::GONE => $query->whereNotNull('gone_at'),
                BooksReading::EXPLAINED => $query->explained(),
                default => $query->stillOpen(),
            })
            ->worstFirst();

        return [
            'title' => $arabic ? 'نتائج فحوص الدفاتر' : 'Findings of the checks on the books',
            'columns' => array_column(self::COLUMNS, 'key'),
            'types' => array_column(self::COLUMNS, 'type'),
            'headers' => array_column(self::COLUMNS, $arabic ? 'ar' : 'en'),
            'rows' => self::rows($findings, $company, $arabic),
            'notes' => $this->notes($reading, $reader, $written, $last, $arabic),
        ];
    }

    /** @return list<string> the checks whose findings may be written to a file this reader makes */
    private function written(User $reader): array
    {
        $readable = $this->audit->readableBy($reader);

        return array_values(array_map(
            static fn (LedgerCheck $check): string => $check->key(),
            array_filter($this->audit->checks(), static fn (LedgerCheck $check): bool => in_array($check->key(), $readable, true)
                && $check->permission() !== Permissions::LEGAL_VIEW_SENSITIVE_PARTIES),
        ));
    }

    /**
     * @param  Builder<BooksAuditFinding>  $findings
     * @return Generator<int, list<string>>
     */
    private static function rows(Builder $findings, Company $company, bool $arabic): Generator
    {
        foreach ($findings->lazy(200) as $finding) {
            /** @var BooksAuditFinding $finding */
            $row = (array) $finding->evidence;
            $words = $arabic ? 1 : 0;

            $cells = [
                'company' => $company->displayName(),
                'check' => $arabic ? $finding->how?->title_ar : $finding->how?->title,
                'note' => $arabic ? ($row['note_ar'] ?? null) : ($row['note'] ?? null),
                'reference' => $finding->reference,
                'date' => $finding->on_date?->toDateString(),
                'amount' => self::money($finding->amount, $finding->currency_code, $company),
                'currency' => $finding->currency_code,
                'evidence' => self::evidence($row, $company, $arabic),
                'periods' => self::months($finding->affected_periods ?? [], $arabic),
                'severity' => self::SEVERITIES[(string) $finding->how?->severity][$words] ?? null,
                'confidence' => self::CONFIDENCES[(string) $finding->how?->confidence][$words] ?? null,
                'state' => self::STATES[BooksReading::stateOf($finding)][$words],
                'first_seen' => $finding->first_seen_at?->toDateString(),
                'last_seen' => $finding->last_seen_at?->toDateString(),
                'remediation' => $arabic ? $finding->how?->remediation_ar : $finding->how?->remediation,
                'method' => $arabic ? $finding->how?->method_ar : $finding->how?->method,
            ];

            yield array_map(static fn (array $column): string => (string) ($cells[$column['key']] ?? ''), self::COLUMNS);
        }
    }

    /**
     * The months, each unbroken run of them by its first and last.
     *
     * @param  list<string>  $months  in order
     */
    private static function months(array $months, bool $arabic): string
    {
        $runs = [];

        foreach ($months as $month) {
            $last = array_key_last($runs);

            if ($last !== null && CarbonImmutable::parse($runs[$last][1].'-01')->addMonth()->format('Y-m') === $month) {
                $runs[$last][1] = $month;
            } else {
                $runs[] = [$month, $month];
            }
        }

        return implode($arabic ? '، ' : ', ', array_map(static fn (array $run): string => match (true) {
            $run[0] === $run[1] => $run[0],
            $arabic => 'من '.$run[0].' إلى '.$run[1],
            default => $run[0].' to '.$run[1],
        }, $runs));
    }

    /**
     * The values beside a finding, but none that needs a permission of its own.
     *
     * @param  array<string, mixed>  $row
     */
    private static function evidence(array $row, Company $company, bool $arabic): string
    {
        $said = [];

        foreach (Evidence::allShownToNobody([$row])[0]['values'] as $fact) {
            $value = $arabic ? ($fact['value_ar'] ?? $fact['value'] ?? null) : ($fact['value'] ?? null);

            if ($value === null) {
                continue;
            }

            $currency = $fact['currency'] ?? null;
            $said[] = ($arabic ? $fact['label_ar'] : $fact['label']).': '
                .(is_string($currency) ? self::money((string) $value, $currency, $company).' '.$currency : $value);
        }

        return implode($arabic ? '؛ ' : '; ', $said);
    }

    private static function money(?string $amount, ?string $currency, Company $company): ?string
    {
        return $amount === null || $currency === null
            ? $amount
            : (string) BigDecimal::of($amount)->toScale(CurrencyPrecision::for($currency, $company), RoundingMode::HalfUp);
    }

    /**
     * What a reader of the file has to know that its rows cannot say.
     *
     * @param  list<string>  $written
     * @return list<string>
     */
    private function notes(BooksReading $reading, User $reader, array $written, ?BooksAuditSweep $last, bool $arabic): array
    {
        $notes = [
            $arabic
                ? 'هذه نتائج فحوص على البيانات المسجَّلة، وليست رأي مدقق ولا إقراراً بصحة الحسابات. وكل نتيجة سؤال يستحق النظر، لا حكم على أحد.'
                : 'These are the results of checks on recorded data. They are not an auditor\'s opinion and not a statement that the accounts are right. Each finding is something to look at and not a judgement of anybody.',
            $arabic
                ? 'لم يُكتب شيء في أودو. ما يلزم تصحيحه يُصحَّح هناك.'
                : 'Nothing was written to Odoo. What needs correcting is corrected there.',
        ];

        if ($last === null) {
            $notes[] = $arabic ? 'لم يكتمل بعد أي تشغيل للفحوص على هذه الدفاتر.' : 'No run of the checks over these books has finished yet.';
        } else {
            // Neither a count of records nor a clean result: which questions have no answer, and why.
            foreach ($reading->outcomes($last)[0]['checks'] ?? [] as $check) {
                if ($check['state'] === CheckResult::NOT_CHECKED && $check['code'] !== CheckResult::NOTHING_TO_EXAMINE && in_array($check['check'], $written, true)) {
                    $notes[] = $arabic
                        ? 'لم يُفحَص: '.$check['title_ar'].'. '.$check['reason_ar']
                        : 'Not checked: '.$check['title'].'. '.$check['reason'];
                }
            }
        }

        if (count($written) < count($this->audit->readableBy($reader))) {
            $notes[] = $arabic
                ? 'لا يتضمن هذا الملف نتائج الفحوص التي تتطلب صلاحية الاطلاع على الأطراف، وتبقى في صفحة التدقيق.'
                : 'Findings of the checks that need the right to see parties are not in this file. They are on the audit page.';
        }

        return $notes;
    }
}
