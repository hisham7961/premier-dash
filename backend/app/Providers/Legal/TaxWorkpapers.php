<?php

declare(strict_types=1);

namespace App\Providers\Legal;

use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Analytics\Support\CommercialBasis;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Intelligence\ValueType;
use App\Domain\Legal\Rules\PackVersions;
use App\Domain\Legal\Tax\TaxComputation;
use App\Domain\Legal\Tax\TaxComputationLine;
use App\Domain\Money\CurrencyPrecision;
use App\Domain\Reporting\Definition\ReportCatalogue;
use App\Domain\Reporting\Definition\ReportPackages;
use App\Domain\Reporting\Files\BundledTable;
use App\Domain\Reporting\ReportMeta;
use App\Domain\Reporting\ReportRunner;
use App\Domain\Support\ArtifactClass;
use App\Domain\Support\PeriodName;
use App\Models\CalculationArtifact;
use App\Models\Company;
use App\Models\LegalEntity;
use App\Models\LegalRuleVersion;
use App\Models\ReportExport;
use App\Models\User;
use Brick\Math\BigDecimal;
use Carbon\CarbonInterface;
use Generator;
use Illuminate\Support\Facades\DB;

/**
 * A kept tax working as a file somebody can take to whoever prepares the return.
 *
 * Written from what was kept and from nothing else, so the file carries the figures the working has
 * whatever the books say by now, and the sums are done again from its steps while it is written. It
 * goes through the one export lifecycle as a working paper: nothing is filed by making it, and no
 * authority has seen it.
 *
 * Composed here because it hands the legal module's working to the reporting module's writer, and
 * neither may import the other.
 */
final class TaxWorkpapers
{
    /**
     * Where each kind of record a working names is kept here, and what it is called in the books.
     *
     * @var array<string, array{0: string, 1: string|null, 2: string, 3: string}>
     */
    private const RECORDS = [
        'sale_lines' => ['invoice_items', 'account.move.line', 'Sales lines', 'سطور البيع'],
        'posted_tax_lines' => ['invoice_taxes', 'account.move.line', 'Tax lines of posted documents', 'سطور الضريبة في المستندات المرحّلة'],
        'supplier_documents' => ['invoices', 'account.move', "Suppliers' documents", 'مستندات الموردين'],
        'tax_adjustments' => ['legal_tax_adjustments', null, 'Approved entries of the tax register', 'القيود المعتمدة في سجل الضرائب'],
    ];

    public function __construct(private readonly ReportRunner $runner) {}

    /** The permission somebody lacks for one, or null where they may have it. */
    public static function whatIsMissing(string $kind, User $reader): ?string
    {
        return ReportPackages::whatIsMissing(ReportPackages::TAX_WORKPAPER, $reader, [$kind]);
    }

    public function make(CalculationArtifact $kept, LegalEntity $entity, User $by, string $locale): ReportExport
    {
        $arabic = $locale === 'ar';
        $working = $kept->answer();
        $again = TaxComputation::again($working);
        /** @var Company|LegalEntity $books */
        $books = $kept->book()->isOwn() ? $entity : Company::query()->findOrFail($kept->company_id);
        $report = ReportCatalogue::get((string) $working['kind']);
        $rules = PackVersions::behind(array_merge(...array_values(array_column($kept->rule_pack_versions, 'rule_version_ids'))));
        $place = $working['place'][$arabic ? 'name_ar' : 'name'] ?? null;
        $filters = [
            'from' => $working['from'],
            'to' => $working['to'],
            'companies' => $kept->book()->companyIds(),
            'legal_entity_id' => (int) $entity->id,
            'tax_working_id' => (int) $kept->id,
            // Whoever loses the report loses the file as well.
            'carries' => [(string) $working['kind']],
        ];

        return $this->runner->runPackage(
            $by,
            ReportPackages::TAX_WORKPAPER,
            'zip',
            $filters,
            ReportMeta::build($filters, $locale, [
                'entity' => $arabic ? ($entity->name_ar ?? $entity->name) : $entity->name,
                'currency' => $working['currency'],
                'rules' => PackVersions::named($rules),
                // When the books were last read is not when these figures were taken from them, which
                // the file says for itself.
                'synced' => null,
            ]),
            static fn (): array => [
                'title' => ($arabic ? 'ورقة عمل ضريبية: ' : 'Tax workpaper: ').($arabic ? $report->labelAr : $report->label)
                    .($place === null ? '' : ($arabic ? '، ' : ', ').$place)
                    .($arabic ? '، ' : ', ').$books->displayName($locale).($arabic ? '، ' : ', ')
                    .ReportMeta::period($working['from'], $working['to'], $locale),
                'class' => ArtifactClass::WORKPAPER,
                'notes' => self::statedOnEveryFile($kept, $working, $again, $arabic),
                'rows' => self::each(self::tables($kept, $working, $again, $rules, $arabic)),
                'manifest' => [
                    'kind' => ReportPackages::TAX_WORKPAPER,
                    'tax' => ['report' => $report->id, 'label' => $report->label, 'label_ar' => $report->labelAr],
                    'legal_entity' => ['id' => (int) $entity->id, 'name' => $entity->name, 'name_ar' => $entity->name_ar],
                    'company' => ['id' => $kept->book()->companyId, 'name' => $books->displayName()],
                    'period' => ['from' => $working['from'], 'to' => $working['to']],
                    'currency' => $working['currency'],
                    'made_from' => [
                        'working' => (int) $kept->id,
                        'figures' => $kept->payload_digest,
                        'kept_at' => $kept->created_at->toIso8601String(),
                        'books_read_at' => $kept->as_of?->toIso8601String(),
                        'definitions' => $kept->engine_version,
                        'registered_figures' => $kept->metric_ids,
                        'rule_packs' => $kept->rule_pack_versions,
                    ],
                    'agrees' => ! in_array(false, array_column($again, 'agrees'), true),
                    'submitted' => false,
                    'disclaimer' => self::disclaimer(),
                ],
            ],
        );
    }

    /** @return array{en: string, ar: string} */
    public static function disclaimer(): array
    {
        return [
            'en' => 'A draft workpaper. Making this file sent nothing to anybody: it is the working behind the figures, for whoever prepares the return, and no authority has received or accepted it.',
            'ar' => 'ورقة عمل ومسوّدة. لم يُرسَل شيء إلى أحد بإصدار هذا الملف: فهو الاحتساب الواقع خلف الأرقام لمن يُعدّ الإقرار، ولم تتسلّمه أي جهة ولم تقبله.',
        ];
    }

    /**
     * What the package says about itself, on each of its files.
     *
     * In both languages whichever it is in, because it may be handed to somebody who reads only the
     * other one.
     *
     * @param  array<string, mixed>  $working
     * @param  array<string, array{agrees: bool}>  $again
     * @return list<string>
     */
    private static function statedOnEveryFile(CalculationArtifact $kept, array $working, array $again, bool $arabic): array
    {
        $at = static fn (?CarbonInterface $moment): ?string => $moment?->timezone(BusinessTime::zone())->format('Y-m-d H:i');
        $read = $at($kept->as_of);
        $said = self::disclaimer();
        $stated = $working['refused'] ?? $working['not_applicable'] ?? null;
        $differ = count(array_filter($again, static fn (array $row): bool => ! $row['agrees']));

        return [
            $said[$arabic ? 'ar' : 'en'],
            $said[$arabic ? 'en' : 'ar'],
            $arabic
                ? 'احتُسبت الأرقام وحُفظت في '.$at($kept->created_at).($read === null ? '.' : ' من دفاتر قُرئت آخر مرة في '.$read.'.')
                : 'The figures were worked out and kept on '.$at($kept->created_at).($read === null ? '.' : ' from books last read on '.$read.'.'),
            ...($stated === null ? [] : [$stated[$arabic ? 'ar' : 'en']]),
            ...match (true) {
                $again === [] => [],
                $differ === 0 => [$arabic
                    ? 'أُعيد احتساب كل رقم من خطواته عند كتابة هذا الملف، وجاء كما هو.'
                    : 'Every figure was worked out again from its steps when this file was written, and came out the same.'],
                default => [$arabic
                    ? 'أُعيد احتساب الأرقام من خطواتها عند كتابة هذا الملف، ولم يعد '.$differ.' منها يطابق خطواته. وهي مبيَّنة في مكانها.'
                    : 'The figures were worked out again from their steps when this file was written, and '.$differ.' no longer follow from them. Each is marked.'],
            },
        ];
    }

    /**
     * @param  array<string, mixed>  $working
     * @param  array<string, array{kept: ?string, again: ?string, agrees: bool}>  $again
     * @param  list<array<string, mixed>>  $rules
     * @return list<BundledTable>
     */
    private static function tables(CalculationArtifact $kept, array $working, array $again, array $rules, bool $arabic): array
    {
        $say = static fn (string $en, string $ar): string => $arabic ? $ar : $en;
        $columns = static fn (array $declared): array => array_map(
            static fn (array $column): array => [$column[$arabic ? 1 : 0], $column[2]], $declared,
        );

        return [
            new BundledTable('figures', $say('The working, line by line', 'الاحتساب سطراً سطراً'), $columns([
                'key' => ['Line', 'السطر', 'text'],
                'label' => ['Figure', 'الرقم', 'text'],
                'place' => ['Place', 'المكان', 'text'],
                'base' => ['Worked out on', 'محتسَب على', ValueType::MONEY],
                'rate' => ['Rate %', 'النسبة %', ValueType::DECIMAL],
                'amount' => ['Amount', 'المبلغ', ValueType::MONEY],
                'currency' => ['Currency', 'العملة', 'text'],
                'again' => ['Done again from its steps', 'محتسَباً من جديد من خطواته', ValueType::MONEY],
                'agrees' => ['Comes out the same', 'جاء كما هو', 'text'],
                'made_of' => ['Adds up these lines', 'مجموع هذه السطور', 'text'],
                'rule' => ['Rule', 'القاعدة', 'text'],
                'rule_version' => ['Rule version', 'إصدار القاعدة', ValueType::COUNT],
                'note' => ['How, or why there is no figure', 'كيف احتُسب، أو سبب غياب الرقم', 'text'],
            ]), self::figures($working['lines'], $again, $arabic)),
            new BundledTable('steps', $say('What each figure was worked out from', 'ما احتُسب منه كل رقم'), $columns([
                'key' => ['Line', 'السطر', 'text'],
                'label' => ['Figure', 'الرقم', 'text'],
                'read' => ['Read from', 'مصدره', 'text'],
                'records' => ['Records', 'عدد السجلات', ValueType::COUNT],
                'kind_not_said' => ['Of them of no known kind', 'منها ما لم يُعرف نوعه', ValueType::COUNT],
                'amount' => ['Amount read', 'المبلغ المقروء', ValueType::MONEY],
                'currency' => ['Currency', 'العملة', 'text'],
                'day' => ['Rate of the day', 'سعر يوم', 'date'],
                'exchange' => ['Exchange rate', 'سعر الصرف', 'text'],
                'comes_to' => ['Comes to', 'يساوي', ValueType::DECIMAL],
                'into' => ['In', 'بعملة', 'text'],
            ]), self::steps($working['lines'], $arabic), [$say(
                'Amounts are added up before they are rounded, and each figure is rounded once at the end.',
                'تُجمع المبالغ قبل تقريبها، ويُقرَّب كل رقم مرة واحدة في النهاية.',
            ), ...array_column(CommercialBasis::remarks(...self::linesOfSale($working['lines'])), $arabic ? 'ar' : 'en')]),
            new BundledTable('rules', $say('The rules, and where each comes from', 'القواعد ومصدر كل منها'), $columns([
                'pack' => ['Rule pack', 'حزمة القواعد', 'text'],
                'version' => ['Version', 'الإصدار', 'text'],
                'rule' => ['Rule', 'القاعدة', 'text'],
                'rule_version' => ['Rule version', 'إصدار القاعدة', ValueType::COUNT],
                'from' => ['In force from', 'سارية من', 'date'],
                'to' => ['Until', 'حتى', 'date'],
                'source' => ['Source', 'المصدر', 'text'],
                'section' => ['Where in it', 'الموضع فيه', 'text'],
            ]), self::rules($rules, $arabic), $rules !== [] ? [] : [$say(
                'No approved rule was used.', 'لم تُستخدم أي قاعدة معتمدة.',
            )]),
            new BundledTable('records', $say('Records behind the figures', 'السجلات خلف الأرقام'), $columns([
                'key' => ['Line', 'السطر', 'text'],
                'kind' => ['Kind', 'النوع', 'text'],
                'model' => ['Odoo model', 'نموذج أودو', 'text'],
                'id' => ['Record', 'السجل', ValueType::COUNT],
                'now' => ['What Odoo says of it now', 'ما يقوله أودو عنه الآن', 'text'],
            ]), self::records($working['lines'], (int) $kept->company_id, $arabic), [$say(
                'A line of sale is listed because it was counted as one when the figures were worked out. What Odoo says of it is as it stands while this file is written.',
                'يُدرج سطر البيع لأنه عُدّ بيعاً حين احتُسبت الأرقام. وما يقوله أودو عنه هو كما هو عند كتابة هذا الملف.',
            )], appendix: true),
        ];
    }

    /**
     * How many lines of sale the figures were worked out from, and of how many of them Odoo had not said
     * what kind of line they are.
     *
     * @return array{0: int, 1: int}
     */
    private static function linesOfSale(array $lines): array
    {
        $read = array_filter(
            array_map(static fn (array $line): array => $line['working']['records'] ?? [], $lines),
            static fn (array $records): bool => ($records['kind'] ?? null) === 'sale_lines',
        );

        return [(int) array_sum(array_column($read, 'count')), (int) array_sum(array_column($read, 'kind_not_said'))];
    }

    /** @return list<array<string, string|int|null>> */
    private static function figures(array $lines, array $again, bool $arabic): array
    {
        return array_map(static function (array $line) use ($again, $arabic): array {
            $amount = $line['amount'];
            $repeated = $again[$line['key']] ?? null;
            $heading = $line['level'] === TaxComputationLine::HEADING;

            return [
                'key' => $line['key'],
                'label' => $line[$arabic ? 'label_ar' : 'label'],
                'place' => $line[$arabic ? 'place_ar' : 'place'],
                'base' => $line['base']['value'] ?? null,
                'rate' => $line['rate'],
                // Never nothing where a figure is missing: a blank reads as a nought.
                'amount' => $amount['value'] ?? ($heading ? null : ($arabic ? 'غير متاح' : 'Not available')),
                'currency' => $amount['currency'] ?? null,
                'again' => $repeated['again'] ?? null,
                'agrees' => $repeated === null ? null : self::yes($repeated['agrees'], $arabic),
                'made_of' => self::sum($line['made_of'], $arabic),
                'rule' => $line['rule_key'],
                'rule_version' => $line['rule_version_id'],
                'note' => isset($amount['value']) || $heading
                    ? $line[$arabic ? 'how_ar' : 'how']
                    : ($amount[$arabic ? 'detail_ar' : 'detail'] ?? Unavailable::describe($amount['reason'] ?? Unavailable::DATA_NOT_AVAILABLE)[$arabic ? 'ar' : 'en']),
            ];
        }, $lines);
    }

    /**
     * The lines a total is the sum of, by their keys. In words, because a cell that opens with a
     * minus is taken by a spreadsheet for a formula.
     *
     * @param  array<string, int>  $parts
     */
    private static function sum(array $parts, bool $arabic): ?string
    {
        $said = [];

        foreach ($parts as $key => $sign) {
            $said[] = ($sign < 0 ? ($arabic ? 'ناقص ' : 'less ') : '').$key;
        }

        return $said === [] ? null : implode($arabic ? '، ' : ', ', $said);
    }

    /** @return list<array<string, string|int|null>> */
    private static function steps(array $lines, bool $arabic): array
    {
        $rows = [];

        foreach ($lines as $line) {
            $steps = $line['working'];

            foreach ($steps['amounts'] ?? [] as $amount) {
                $rows[] = [
                    'key' => $line['key'],
                    'label' => $line[$arabic ? 'label_ar' : 'label'],
                    'read' => self::RECORDS[$steps['records']['kind']][$arabic ? 3 : 2] ?? $steps['records']['kind'],
                    'records' => $steps['records']['count'],
                    'kind_not_said' => $steps['records']['kind_not_said'] ?? ($steps['records']['kind'] === 'sale_lines' ? 0 : null),
                    'amount' => self::written($amount['amount'], $amount['currency']),
                    'currency' => $amount['currency'],
                    'day' => $amount['day'],
                    'exchange' => self::legs($amount['rates'], $arabic),
                    'comes_to' => self::written($amount['comes_to'], $steps['currency']['code']),
                    'into' => $steps['currency']['code'],
                ];
            }
        }

        return $rows;
    }

    /** An amount in the places its currency is written in, and in more where it really has them. */
    private static function written(string $amount, string $currency): string
    {
        $exact = BigDecimal::of($amount)->strippedOfTrailingZeros();

        return (string) $exact->toScale(max($exact->getScale(), CurrencyPrecision::for($currency)));
    }

    /** @param  list<array{does: string, currency: string, per: string, rate: string, published_on: string, units?: string, list_id?: int}>  $legs */
    private static function legs(array $legs, bool $arabic): ?string
    {
        return $legs === [] ? null : implode($arabic ? '، ثم ' : ', then ', array_map(
            static function (array $leg) use ($arabic): string {
                $units = (string) ($leg['units'] ?? '1');
                $divides = $leg['does'] === 'divides';
                $each = $units === '1' ? '' : match (true) {
                    $divides && $arabic => ' ومضروباً في '.$units,
                    $divides => ' and multiplied by '.$units,
                    $arabic => ' ومقسوماً على '.$units,
                    default => ' and divided by '.$units,
                };
                $published = isset($leg['list_id']);
                $on = PeriodName::day((string) $leg['published_on'], $arabic ? 'ar' : 'en');

                return ($arabic ? ($divides ? 'مقسوماً على ' : 'مضروباً في ') : ($divides ? 'divided by ' : 'multiplied by ')).$leg['rate'].$each.($arabic
                    ? ' ('.$leg['currency'].' لكل '.($units === '1' ? '' : $units.' ').$leg['per'].($published ? '، نشرته الجهة الرسمية ليوم ' : '، نُشر في ').$on.')'
                    : ' ('.$leg['currency'].' for '.($units === '1' ? 'one' : $units).' '.$leg['per'].($published ? ', published by the authority for ' : ', published on ').$on.')');
            },
            $legs,
        ));
    }

    /** @return list<array<string, string|int|null>> */
    private static function rules(array $packs, bool $arabic): array
    {
        $ids = array_merge(...array_values(array_column($packs, 'rule_version_ids')));
        $cited = LegalRuleVersion::query()->whereIn('id', $ids)->with('sourceVersions.source')->get()->keyBy('id');
        $rows = [];

        foreach ($packs as $pack) {
            foreach ($pack['rules'] as $rule) {
                $sources = $cited->get($rule['rule_version_id'])?->sourceVersions;
                $rows[] = [
                    'pack' => $pack[$arabic ? 'title_ar' : 'title'],
                    'version' => $pack['version'],
                    'rule' => $rule[$arabic ? 'title_ar' : 'title'],
                    'rule_version' => $rule['rule_version_id'],
                    'from' => $rule['effective_from'],
                    'to' => $rule['effective_to'],
                    'source' => $sources?->map(static fn ($text): string => trim((string) (($arabic ? $text->source?->name_ar : null) ?? $text->source?->name).' '.$text->version_label))
                        ->filter()->implode($arabic ? '، ' : ', ') ?: null,
                    'section' => $sources?->map(static fn ($text): string => (string) ($text->pivot->article_note ?? $text->article_section))
                        ->filter()->implode($arabic ? '، ' : ', ') ?: null,
                ];
            }
        }

        return $rows;
    }

    /**
     * Each record by the number it has in the books, so somebody with the books open can find it.
     *
     * @return Generator<int, array<string, string|int|null>>
     */
    private static function records(array $lines, int $company, bool $arabic): Generator
    {
        foreach ($lines as $line) {
            $records = $line['working']['records'] ?? [];
            [$table, $model, $label, $labelAr] = self::RECORDS[$records['kind'] ?? ''] ?? [null, null, null, null];

            if ($table === null) {
                continue;
            }

            $ofSale = $records['kind'] === 'sale_lines';

            foreach (array_chunk($records['ids'] ?? [], 1000) as $ids) {
                $held = $model === null ? collect() : DB::table($table)->where('company_id', $company)->whereIn('id', $ids)
                    ->get(['id', 'odoo_id', ...($ofSale ? ['display_type', 'removed_at'] : [])])->keyBy('id');

                foreach ($ids as $id) {
                    $number = $model === null ? $id : $held->get($id)?->odoo_id;

                    yield [
                        'key' => $line['key'],
                        'kind' => $arabic ? $labelAr : $label,
                        'model' => $model,
                        'id' => $number === null ? null : (int) $number,
                        'now' => $ofSale ? self::saidNow($held->get($id), $arabic) : null,
                    ];
                }
            }
        }
    }

    /**
     * What Odoo says of one line of sale by now.
     *
     * The cost of a sale is never among the lines Odoo is asked for. So one that was copied before the
     * question was put is taken out of the books here like a line that was deleted, and which of the two
     * it was is not on record.
     */
    private static function saidNow(?\stdClass $line, bool $arabic): string
    {
        [$en, $ar] = match (true) {
            $line !== null && $line->removed_at === null && $line->display_type === 'product' => ['A line of the document', 'سطر من المستند'],
            $line !== null && $line->removed_at === null && $line->display_type === null => [
                'It has not said what kind of line this is, and it may be the cost of a sale', 'لم يقل ما نوع هذا السطر، وقد يكون تكلفة بيع',
            ],
            default => ['Not a line of the document: it was the cost of a sale, or it was deleted', 'ليس من سطور المستند: إما أنه كان تكلفة بيع أو أنه حُذف'],
        };

        return $arabic ? $ar : $en;
    }

    private static function yes(bool $value, bool $arabic): string
    {
        return match (true) {
            $value => $arabic ? 'نعم' : 'Yes',
            default => $arabic ? 'لا' : 'No',
        };
    }

    /**
     * @param  list<BundledTable>  $tables
     * @return Generator<int, BundledTable>
     */
    private static function each(array $tables): Generator
    {
        yield from $tables;
    }
}
