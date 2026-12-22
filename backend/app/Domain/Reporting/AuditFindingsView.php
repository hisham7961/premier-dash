<?php

declare(strict_types=1);

namespace App\Domain\Reporting;

use App\Domain\Access\Permissions;
use App\Domain\Intelligence\Audit\BooksAudit;
use App\Domain\Intelligence\Audit\BooksReading;
use App\Domain\Intelligence\Audit\CheckResult;
use App\Domain\Intelligence\Audit\Evidence;
use App\Domain\Intelligence\Audit\Fact;
use App\Domain\Intelligence\Audit\LedgerCheck;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Intelligence\ValueType;
use App\Domain\Money\CurrencyPrecision;
use App\Domain\Quality\Finding;
use App\Domain\Support\Figures;
use App\Models\BooksAuditFinding;
use App\Models\BooksAuditMethod;
use App\Models\BooksAuditSweep;
use App\Models\Company;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Closure;
use Generator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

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

    /**
     * Said once above the rows of a file made for paper. A page has a width, and what is the same for
     * every row of a check, or of the file, would push the end of each row over the edge of it.
     */
    private const ONCE_ON_PAPER = ['company', 'state', 'severity', 'confidence', 'remediation', 'method'];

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

    private const TITLES_ON_PAPER = [
        BooksReading::OPEN => ['Open findings of the checks on the books', 'النتائج المفتوحة من فحوص الدفاتر'],
        BooksReading::EXPLAINED => ['Explained findings of the checks on the books', 'النتائج الموضَّحة من فحوص الدفاتر'],
        BooksReading::GONE => ['Findings of the checks on the books that are no longer found', 'نتائج من فحوص الدفاتر لم تعد موجودة'],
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
     * @param  bool  $onPaper  the rows of each check together, and what is the same for all of them once
     * @return array{title: string, columns: list<string>, types: list<string>, headers: list<string>, rows: Generator, notes: list<string>}
     */
    public function build(User $reader, BooksReading $reading, Company $company, string $state, ?BooksAuditSweep $last, string $locale, bool $onPaper = false): array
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
            ->worstFirst(byCheck: $onPaper);
        $columns = array_values(array_filter(
            self::COLUMNS,
            static fn (array $column): bool => ! $onPaper || ! in_array($column['key'], self::ONCE_ON_PAPER, true),
        ));

        return [
            'title' => match (true) {
                $onPaper => self::TITLES_ON_PAPER[$state][$arabic ? 1 : 0],
                $arabic => 'نتائج فحوص الدفاتر',
                default => 'Findings of the checks on the books',
            },
            'columns' => array_column($columns, 'key'),
            'types' => array_column($columns, 'type'),
            'headers' => array_column($columns, $arabic ? 'ar' : 'en'),
            'rows' => self::rows($findings, $company, $columns, $arabic, $onPaper),
            'notes' => [
                ...$this->notes($reading, $reader, $company, $written, $last, $arabic),
                ...($onPaper ? self::methods($findings, $arabic) : []),
            ],
        ];
    }

    /**
     * How soon each check's findings need somebody and how sure they are, what to do about them, and
     * how they were found, in the order of the rows.
     *
     * @param  Builder<BooksAuditFinding>  $findings
     * @return list<string>
     */
    private static function methods(Builder $findings, bool $arabic): array
    {
        return $findings->clone()->setEagerLoads([])->pluck('books_audit_method_id')->unique()
            ->pipe(static fn (Collection $ids): Collection => $ids->map(BooksAuditMethod::query()->findMany($ids)->keyBy('id')->get(...)))
            ->map(static function (BooksAuditMethod $how) use ($arabic): string {
                $words = $arabic ? 1 : 0;
                $standing = self::SEVERITIES[$how->severity][$words].($arabic ? '، ' : ', ').self::CONFIDENCES[$how->confidence][$words];

                return $arabic
                    ? $how->title_ar.' ('.$standing.'). ما يلزم: '.$how->remediation_ar.' كيف وُجد: '.$how->method_ar
                    : $how->title.' ('.$standing.'). What to do: '.$how->remediation.' How it was found: '.$how->method;
            })
            ->values()->all();
    }

    /**
     * The checks whose findings may be written to a file this reader makes.
     *
     * Not those that need the right to see parties, and not what lies between two companies. Whether
     * the two may be shown together is asked at every reading, and a file cannot ask.
     *
     * @return list<string>
     */
    private function written(User $reader): array
    {
        $readable = array_diff($this->audit->readableBy($reader), $this->audit->betweenCompanies());

        return array_values(array_map(
            static fn (LedgerCheck $check): string => $check->key(),
            array_filter($this->audit->checks(), static fn (LedgerCheck $check): bool => in_array($check->key(), $readable, true)
                && $check->permission() !== Permissions::LEGAL_VIEW_SENSITIVE_PARTIES),
        ));
    }

    /**
     * @param  Builder<BooksAuditFinding>  $findings
     * @param  list<array{key: string, type: string, en: string, ar: string}>  $columns
     * @return Generator<int, list<string>>
     */
    private static function rows(Builder $findings, Company $company, array $columns, bool $arabic, bool $onPaper): Generator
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
                'evidence' => self::evidence($row, $company, $arabic, $onPaper),
                'periods' => self::months($finding->affected_periods ?? [], $arabic, $onPaper),
                'severity' => self::SEVERITIES[(string) $finding->how?->severity][$words] ?? null,
                'confidence' => self::CONFIDENCES[(string) $finding->how?->confidence][$words] ?? null,
                'state' => self::STATES[BooksReading::stateOf($finding)][$words],
                'first_seen' => $finding->first_seen_at?->toDateString(),
                'last_seen' => $finding->last_seen_at?->toDateString(),
                'remediation' => $arabic ? $finding->how?->remediation_ar : $finding->how?->remediation,
                'method' => $arabic ? $finding->how?->method_ar : $finding->how?->method,
            ];

            yield array_map(static fn (array $column): string => (string) ($cells[$column['key']] ?? ''), $columns);
        }
    }

    /**
     * The months, each unbroken run of them by its first and last.
     *
     * @param  list<string>  $months  in order
     */
    private static function months(array $months, bool $arabic, bool $onPaper): string
    {
        $runs = [];
        $whole = self::whole($arabic && $onPaper);

        foreach ($months as $month) {
            $last = array_key_last($runs);

            if ($last !== null && CarbonImmutable::parse($runs[$last][1].'-01')->addMonth()->format('Y-m') === $month) {
                $runs[$last][1] = $month;
            } else {
                $runs[] = [$month, $month];
            }
        }

        return implode($arabic ? '، ' : ', ', array_map(static fn (array $run): string => match (true) {
            $run[0] === $run[1] => $whole($run[0]),
            $arabic => 'من '.$whole($run[0]).' إلى '.$whole($run[1]),
            default => $run[0].' to '.$run[1],
        }, $runs));
    }

    /**
     * After an Arabic letter the hyphens of a date stop holding it together, and it is printed back
     * to front. On paper there is nothing else to say which way it goes. In a spreadsheet the marks
     * would be in the way of whoever searches for the figure.
     *
     * @return Closure(string): string
     */
    private static function whole(bool $needed): Closure
    {
        return static fn (string $figure): string => $needed ? (string) Figures::inline($figure) : $figure;
    }

    /**
     * The values beside a finding, but none that needs a permission of its own.
     *
     * @param  array<string, mixed>  $row
     */
    private static function evidence(array $row, Company $company, bool $arabic, bool $onPaper): string
    {
        $said = [];
        $whole = self::whole($arabic && $onPaper);

        foreach (Evidence::allShownToNobody([$row])[0]['values'] as $fact) {
            $value = $arabic ? ($fact['value_ar'] ?? $fact['value'] ?? null) : ($fact['value'] ?? null);

            if ($value === null) {
                continue;
            }

            $currency = $fact['currency'] ?? null;
            $said[] = ($arabic ? $fact['label_ar'] : $fact['label']).': '.match (true) {
                is_string($currency) => $whole(self::money((string) $value, $currency, $company).' '.$currency),
                // Kept to six places and read to the ones that say something.
                ($fact['kind'] ?? null) === Fact::QUANTITY => $whole((string) BigDecimal::of($value)->strippedOfTrailingZeros()),
                ($fact['kind'] ?? null) === Fact::TEXT => $value,
                default => $whole((string) $value),
            };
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
    private function notes(BooksReading $reading, User $reader, Company $company, array $written, ?BooksAuditSweep $last, bool $arabic): array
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
            $unjudged = [];

            // Neither a count of records nor a clean result: which questions have no answer, and why.
            foreach ($reading->outcomes($last)[0]['checks'] ?? [] as $check) {
                if (! in_array($check['check'], $written, true)) {
                    continue;
                }

                if ($check['state'] === CheckResult::NOT_CHECKED && $check['code'] !== CheckResult::NOTHING_TO_EXAMINE) {
                    $notes[] = $arabic
                        ? 'لم يُفحَص: '.$check['title_ar'].'. '.$check['reason_ar']
                        : 'Not checked: '.$check['title'].'. '.$check['reason'];
                }

                foreach ($check['unjudged'] as $left) {
                    $many = $left['count'] === null ? '' : ' ('.$left['count'].')';
                    $unjudged[] = $arabic
                        ? 'لم يُحكَم عليه: '.$check['title_ar'].$many.'. '.$left['ar']
                        : 'Not judged: '.$check['title'].$many.'. '.$left['en'];
                }
            }

            array_push($notes, ...$unjudged);
        }

        $leftOut = array_diff($this->audit->readableBy($reader), $written);

        if (array_intersect($leftOut, $this->audit->betweenCompanies()) !== [] && $reading->beside((int) $company->id) !== []) {
            $notes[] = $arabic
                ? 'لا يتضمن هذا الملف ما وُجد بين هذه الشركة وشركة أخرى من شركاتك. يبقى ذلك في صفحة التدقيق، حيث يُتحقَّق في كل مرة من جواز عرض الشركتين معاً.'
                : 'What was found between this company and another of yours is not in this file. It is on the audit page, where it is asked each time whether the two may be shown together.';
        }

        if (array_diff($leftOut, $this->audit->betweenCompanies()) !== []) {
            $notes[] = $arabic
                ? 'لا يتضمن هذا الملف نتائج الفحوص التي تتطلب صلاحية الاطلاع على الأطراف، وتبقى في صفحة التدقيق.'
                : 'Findings of the checks that need the right to see parties are not in this file. They are on the audit page.';
        }

        return $notes;
    }
}
