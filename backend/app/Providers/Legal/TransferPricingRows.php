<?php

declare(strict_types=1);

namespace App\Providers\Legal;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\CrossBorder\CrossBorderVocabulary;
use App\Domain\Legal\CrossBorder\RelatedDealings;
use App\Domain\Legal\CrossBorder\WorkpaperView;
use App\Domain\Legal\RecordPage;
use App\Domain\Legal\Rules\PackVersions;
use App\Domain\Legal\WindowOfBooks;
use App\Domain\Money\Money;
use App\Domain\Reporting\Definition\LegalReports;
use App\Domain\Reporting\Statements\StatementLine;
use App\Domain\Support\Figures;
use App\Domain\Support\PeriodName;
use App\Models\Approval;
use App\Models\Company;
use App\Models\IntercompanyArrangement;
use App\Models\Invoice;
use App\Models\LegalEntity;
use App\Models\TransferPricingWorkpaper;
use App\Models\User;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * How what was done with related parties was priced: each file that explains a price, what it
 * covers, and what no file covers.
 *
 * It repeats what somebody wrote and what the books hold. Nothing is concluded here and no figure
 * in the books is changed.
 */
final readonly class TransferPricingRows implements LegalReports
{
    public function __construct(private CompanyContext $companies, private DeclaredParties $parties, private WorkpaperView $files) {}

    public function answers(string $report): bool
    {
        return $report === self::TRANSFER_PRICING;
    }

    public function unmet(string $report, string $from, string $to): ?array
    {
        return $this->parties->unmet($from, $to);
    }

    public function about(string $report, string $from, string $to, bool $arabic): array
    {
        $entities = $this->parties->entities($from, $to);
        $files = array_merge(...array_map(fn (LegalEntity $entity): array => $this->standing($entity, $from, $to)->all(), $entities));
        $workedOut = array_filter($files, static fn (TransferPricingWorkpaper $file): bool => in_array('worked_out', array_column($file->tested_transactions, 'what'), true));

        return [
            ...$this->parties->about($entities, $arabic, $workedOut === [] ? [] : [Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE]),
            'rules' => PackVersions::named(PackVersions::behind(array_merge(...array_map(
                static fn (TransferPricingWorkpaper $file): array => $file->rule_version_ids, $files,
            )))),
        ];
    }

    public function rows(string $report, string $from, string $to): array
    {
        $rows = [];
        $entities = [];

        foreach ($this->parties->books() as $book) {
            $entity = $this->parties->whose($book, $from, $to);

            if (! $entity instanceof LegalEntity) {
                $rows[] = self::remark($book->displayName(), $entity);

                continue;
            }

            $entities[(int) $entity->id] ??= [$entity, $this->read($entity, $from, $to)];
            $rows = [...$rows, ...($book instanceof Company
                ? $this->ofCompany($book, $entity, $entities[(int) $entity->id][1], $from, $to)
                // What was agreed is on record here whoever keeps the books, and follows below.
                : [self::remark($book->displayName(), DeclaredParties::notSaidBy($book))])];
        }

        foreach ($entities as [$entity, $files]) {
            $rows = [...$rows, ...$this->agreed($entity, $files, $from, $to)];
        }

        return $rows;
    }

    /**
     * The file that stands for each thing that was priced in these days. An approved one stands
     * until the draft of its next version is approved too.
     *
     * @return Collection<int, TransferPricingWorkpaper>
     */
    private function standing(LegalEntity $entity, string $from, string $to): Collection
    {
        return TransferPricingWorkpaper::query()->with(['party', 'arrangement.party'])
            ->where('legal_entity_id', $entity->id)
            ->whereIn('state', [CrossBorderVocabulary::WORKPAPER_APPROVED, CrossBorderVocabulary::WORKPAPER_DRAFT])
            ->whereDate('period_from', '<=', $to)->whereDate('period_to', '>=', $from)
            ->orderBy('period_from')->orderBy('id')->get()
            ->groupBy(static fn (TransferPricingWorkpaper $file): string => implode(':', [
                $file->related_party_id, $file->category, $file->intercompany_arrangement_id,
                $file->period_from->toDateString(), $file->period_to->toDateString(),
            ]))
            ->map(static fn (Collection $versions): TransferPricingWorkpaper => $versions->firstWhere('state', CrossBorderVocabulary::WORKPAPER_APPROVED) ?? $versions->first())
            ->values()->toBase();
    }

    /**
     * Those files as this reader may see them, with what whoever approved each one added.
     *
     * @return list<array<string, mixed>>
     */
    private function read(LegalEntity $entity, string $from, string $to): array
    {
        $files = $this->standing($entity, $from, $to);
        $added = Approval::query()->whereKey($files->pluck('approval_id')->filter())->pluck('decision_note', 'id');

        return $files->map(fn (TransferPricingWorkpaper $file): array => [
            ...$this->files->one($entity, $file, $this->reader()),
            'review' => $added->get($file->approval_id),
            'page' => RecordPage::of(RecordPage::about($file), (int) $entity->id),
        ])->all();
    }

    /**
     * What a company bought and sold, under the files that price it, and then what none of them does.
     *
     * @param  list<array<string, mixed>>  $files
     * @return list<array<string, mixed>>
     */
    private function ofCompany(Company $company, LegalEntity $entity, array $files, string $from, string $to): array
    {
        $whose = $company->displayName();
        $rows = [];
        $covered = [];

        foreach ($files as $file) {
            if ($file['arrangement'] !== null) {
                continue;
            }

            $documents = array_column($file['transactions'], null, 'id');
            $ours = Invoice::query()->withRemoved()->whereKey(array_keys($documents))->where('company_id', $company->id)->pluck('id')->all();
            $covered = [...$covered, ...$ours];
            $inTime = array_filter(
                array_intersect_key($documents, array_flip($ours)),
                static fn (array $one): bool => $one['on'] >= $from && $one['on'] <= $to,
            );

            if ($inTime !== []) {
                $rows = [...$rows, $this->heading($whose, $file), ...$this->lines($whose, $file, array_values($inTime))];
            }
        }

        $unread = WindowOfBooks::of($entity, [(int) $company->id])->whyNotWhole($from, $to);

        return [
            ...$rows,
            ...$this->withoutAFile($company, $entity, $covered, $from, $to),
            ...($unread === null ? [] : [self::remark($whose, Unavailable::because($unread))]),
        ];
    }

    /**
     * Documents with related parties that no file here lists, added up by party, kind and currency.
     *
     * @param  list<int>  $covered
     * @return list<array<string, mixed>>
     */
    private function withoutAFile(Company $company, LegalEntity $entity, array $covered, string $from, string $to): array
    {
        $sums = [];

        $dealings = RelatedDealings::rows((int) $entity->id, [(int) $company->id], CarbonImmutable::parse($from), CarbonImmutable::parse($to))
            ->where('what', 'document')->where('state', RelatedDealings::POSTED)->whereNotIn('id', $covered)
            ->orderBy('id');

        foreach ($dealings->cursor() as $one) {
            $amount = RelatedDealings::amountOf($one);
            $sum = $sums[(int) $one->party_id][$one->flow][$amount->currency] ?? ['count' => 0, 'amount' => Money::zero($amount->currency)];
            $sums[(int) $one->party_id][$one->flow][$amount->currency] = [
                'count' => $sum['count'] + 1,
                'amount' => $one->reverses ? $sum['amount']->minus($amount) : $sum['amount']->plus($amount),
            ];
        }

        $rows = [];

        foreach ($this->parties->of($entity, $from, $to) as $id => $party) {
            $name = $this->parties->mentioned($party);

            foreach ($sums[$id] ?? [] as $flow => $byCurrency) {
                foreach ($byCurrency as $sum) {
                    $rows[] = [
                        'company' => $company->displayName(), 'level' => StatementLine::ACCOUNT,
                        ...self::both('line', static fn (string $in): string => self::said('dealings.without_a_file.'.$flow, $in, ['party' => Figures::name($name[$in])])),
                        ...self::both('kind', static fn (string $in): string => self::said('workpaper.flows.'.$flow, $in)),
                        'amount' => $sum['amount']->toDecimalString(), 'currency' => $sum['amount']->currency,
                        ...self::both('note', static fn (string $in): string => trans_choice('legal_cross_border.dealings.documents', $sum['count'], ['count' => $sum['count']], $in)),
                    ];
                }
            }
        }

        return $rows === [] ? [] : [self::nothingCovers($company->displayName()), ...$rows];
    }

    /**
     * What was recorded under each agreement and what that came to. An agreement is the entity's and
     * no one company's, so it stands under the entity's own name.
     *
     * @param  list<array<string, mixed>>  $files
     * @return list<array<string, mixed>>
     */
    private function agreed(LegalEntity $entity, array $files, string $from, string $to): array
    {
        $whose = (string) $entity->name;
        $files = array_filter($files, static fn (array $file): bool => $file['arrangement'] !== null);
        $rows = [];

        foreach ($files as $file) {
            $inTime = array_filter($file['transactions'], static fn (array $one): bool => $one['on'] === null || ($one['on'] >= $from && $one['on'] <= $to));
            $rows = [...$rows, $this->heading($whose, $file), ...$this->lines($whose, $file, array_values($inTime))];
        }

        $bare = IntercompanyArrangement::query()->with('party')
            ->where('legal_entity_id', $entity->id)
            ->whereIn('kind', CrossBorderVocabulary::WORKPAPER_CATEGORIES)
            ->whereKeyNot(array_map(static fn (array $file): int => $file['arrangement']['id'], $files))
            ->whereDate('effective_from', '<=', $to)
            ->where(static fn (Builder $q) => $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', $from))
            ->orderBy('title')->orderBy('id')->get();

        return $bare->isEmpty() ? $rows : [
            ...$rows,
            self::nothingCovers($whose),
            ...$bare->map(fn (IntercompanyArrangement $agreement): array => [
                'company' => $whose, 'level' => StatementLine::ACCOUNT,
                ...$this->priced((string) $agreement->kind, $this->parties->mentioned($agreement->party)),
                ...self::both('note', fn (string $in): ?string => self::agreement($this->parties->mayTitle($agreement) ? $agreement->title : null, $in)),
            ])->all(),
        ];
    }

    /**
     * What a file argues, over the transactions it is about.
     *
     * @param  array<string, mixed>  $file
     * @return array<string, mixed>
     */
    private function heading(string $whose, array $file): array
    {
        $name = $file['party']['name'];
        $notStated = static fn (?string $text, string $in): string => $text === null || $text === '' ? self::said('workpaper.not_stated', $in) : $text;

        return [
            'company' => $whose, 'level' => StatementLine::HEADING,
            ...$this->priced($file['category'], $name === null ? DeclaredParties::say('somebody') : ['en' => $name, 'ar' => $name]),
            ...self::both('method', static fn (string $in): string => $notStated(self::sentences($in, [
                $file['method'] === null ? null : self::said('workpaper.methods.'.$file['method'], $in),
                $file['method_reason'],
            ]), $in)),
            ...self::both('evidence', static fn (string $in): string => $notStated(self::evidence($file, $in), $in)),
            ...self::both('conclusion', static fn (string $in): string => $notStated(self::conclusion($file, $in), $in)),
            'review' => Figures::name($file['review']),
            ...self::both('note', static fn (string $in): ?string => self::sentences($in, [
                self::said('workpaper.states.'.$file['state'], $in, [
                    'version' => (string) $file['version'],
                    'by' => Figures::name((string) ($file['approved_by'] ?? $file['drafted_by'])),
                    'on' => PeriodName::day((string) ($file['approved_at'] ?? $file['drafted_at']), $in),
                ]),
                $file['has_drifted'] === true ? self::said('workpaper.the_books_moved', $in) : null,
                $file['transactions_left_out'] > 0 ? self::said('workpaper.rows_left_out', $in, ['count' => (string) $file['transactions_left_out']]) : null,
            ])),
            'source' => ['type' => 'page', 'page' => $file['page']],
        ];
    }

    /**
     * The transactions a file is about, kind by kind and currency by currency, each with what it
     * came to. What was worked out is one figure of its own and has nothing to be added to.
     *
     * @param  array<string, mixed>  $file
     * @param  list<array<string, mixed>>  $transactions
     * @return list<array<string, mixed>>
     */
    private function lines(string $whose, array $file, array $transactions): array
    {
        $rows = [];
        $groups = collect($transactions)->groupBy(static fn (array $one): string => str_replace('credit_', '', $one['flow']).'|'.$one['currency']);

        foreach ($groups as $group => $ofOneKind) {
            [$kind, $currency] = explode('|', $group);
            $sum = Money::zero($currency);

            foreach ($ofOneKind as $one) {
                $isCredit = $one['flow'] !== $kind;
                $amount = $one['amount'] === null ? null : Money::of($one['amount']['amount'], $currency);
                $amount = $isCredit ? $amount?->negated() : $amount;
                $sum = $amount === null ? $sum : $sum->plus($amount);
                $flow = static fn (string $in): string => self::said('workpaper.flows.'.$one['flow'], $in);

                $rows[] = [
                    'company' => $whose, 'level' => StatementLine::ACCOUNT,
                    ...self::both('line', static fn (string $in): string => self::what($file, $one, $in)),
                    ...self::both('kind', $flow),
                    'date' => $one['on'],
                    'amount' => $amount?->toDecimalString(),
                    'currency' => $currency,
                    ...match (true) {
                        $amount === null => self::both('note', static fn (string $in): string => self::said('dealings.estimate_withheld', $in)),
                        $isCredit => self::both('note', $flow),
                        default => [],
                    },
                    // An invoice names who it is with, so it is opened only by somebody who may be told.
                    ...($one['what'] === 'document' && $file['party']['name'] !== null ? ['source' => ['type' => 'invoice', 'id' => $one['id']]] : []),
                ];
            }

            if ($ofOneKind[0]['what'] !== 'worked_out') {
                $rows[] = [
                    'company' => $whose, 'level' => StatementLine::TOTAL,
                    ...self::both('line', static fn (string $in): string => self::said('dealings.totals.'.$kind, $in)),
                    ...self::both('kind', static fn (string $in): string => self::said('workpaper.flows.'.$kind, $in)),
                    'amount' => $sum->toDecimalString(),
                    'currency' => $currency,
                ];
            }
        }

        return $rows;
    }

    /**
     * What one of them is called: the document by its number, and anything else by what it was. What
     * was worked out covers the whole of the file's period, so it says which that is.
     *
     * @param  array<string, mixed>  $file
     * @param  array<string, mixed>  $one
     */
    private static function what(array $file, array $one, string $in): string
    {
        $what = $one['name'] ?? self::said('workpaper.flows.'.$one['flow'], $in);

        return $one['on'] === null
            ? self::said('dealings.for_a_period', $in, ['what' => $what, 'period' => PeriodName::between($file['period_from'], $file['period_to'], $in, within: true)])
            : $what;
    }

    /** @param  array<string, mixed>  $file */
    private static function evidence(array $file, string $in): ?string
    {
        $document = $file['benchmark_document'];

        return self::sentences($in, [
            $file['benchmark_source'],
            $document === null ? null : self::said('dealings.document', $in, ['title' => Figures::name($in === 'ar' ? ($document['title_ar'] ?? $document['title']) : $document['title'])]),
            $file['arrangement'] === null ? null : self::agreement($file['arrangement']['title'], $in),
        ]);
    }

    /** The agreement it is about, by its name. For whoever may not be told that, its line says already with whom and what it is. */
    private static function agreement(?string $title, string $in): ?string
    {
        return $title === null ? null : self::said('dealings.agreement', $in, ['title' => Figures::name($title)]);
    }

    /** @param  array<string, mixed>  $file */
    private static function conclusion(array $file, string $in): ?string
    {
        // The unit is whatever whoever drew it up typed. A percentage is written as one.
        $isPercent = in_array(mb_strtolower(trim((string) $file['range_unit'])), ['percent', '%'], true);
        $plain = static fn (string $figure): string => Figures::group((string) BigDecimal::of($figure)->strippedOfTrailingZeros())
            .($isPercent ? '%' : rtrim(' '.$file['range_unit']));

        return self::sentences($in, [
            $file['conclusion'],
            $file['tested_result'] === null ? null : self::said('dealings.tested', $in, ['result' => $plain($file['tested_result'])]),
            $file['range_low'] === null ? null : self::said('dealings.range', $in, ['low' => $plain($file['range_low']), 'high' => $plain($file['range_high'])]),
        ]);
    }

    /**
     * @param  array{en: string, ar: string}  $party
     * @return array<string, string>
     */
    private function priced(string $category, array $party): array
    {
        return self::both('line', static fn (string $in): string => self::said('dealings.priced', $in, [
            'what' => self::said('workpaper.categories.'.$category, $in), 'party' => Figures::name($party[$in]),
        ]));
    }

    /** @return array<string, mixed> */
    private static function nothingCovers(string $whose): array
    {
        return [
            'company' => $whose, 'level' => StatementLine::HEADING,
            ...self::both('line', static fn (string $in): string => self::said('dealings.no_file', $in)),
        ];
    }

    /**
     * @param  array{en: string, ar: string}  $because
     * @return array<string, mixed>
     */
    private static function remark(string $whose, array $because): array
    {
        return ['company' => $whose, 'level' => StatementLine::MEMO, 'line' => $because['en'], 'line_ar' => $because['ar']];
    }

    /**
     * What is said here and what somebody typed, one after the other. Each keeps the direction of
     * the language it is in, whichever the page is read in.
     *
     * @param  list<string|null>  $parts
     */
    private static function sentences(string $in, array $parts): ?string
    {
        $parts = array_filter(array_map(static fn (?string $part): string => trim((string) $part), $parts), static fn (string $part): bool => $part !== '');

        return $parts === [] ? null : implode(' ', array_map(static function (string $part) use ($in): string {
            $sentence = preg_match('/[.!?؟]$/u', Figures::plain($part)) === 1 ? $part : $part.'.';

            return (string) Figures::name($in === 'ar' ? Figures::inSentence($sentence) : $sentence);
        }, $parts));
    }

    /**
     * @param  callable(string): ?string  $sentence
     * @return array<string, ?string>
     */
    private static function both(string $column, callable $sentence): array
    {
        return [$column => $sentence('en'), $column.'_ar' => $sentence('ar')];
    }

    /** @param  array<string, string|null>  $with */
    private static function said(string $what, string $in, array $with = []): string
    {
        return (string) __('legal_cross_border.'.$what, $with, $in);
    }

    private function reader(): User
    {
        return $this->companies->user() ?? new User;
    }
}
