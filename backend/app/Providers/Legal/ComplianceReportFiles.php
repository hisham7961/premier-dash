<?php

declare(strict_types=1);

namespace App\Providers\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Legal\Modules\Reports\ComplianceReports;
use App\Domain\Legal\Modules\Reports\ReportColumn;
use App\Domain\Reporting\MadeLater;
use App\Domain\Reporting\ReportRunner;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\ReportExport;
use App\Models\User;
use Carbon\CarbonImmutable;
use Generator;

/**
 * A compliance report as a file: written while its reader waits where it is short, and by a worker where it
 * is not.
 *
 * Both ways ask the same question of the same registers, and what the reader may open is asked when the
 * lines are read. A file that waited says what is so on the day it was written.
 */
final class ComplianceReportFiles implements MadeLater
{
    private const VIEW = 'compliance_report';

    /** What a question can be narrowed by, as its row keeps it. */
    public const NARROWED_BY = ['module', 'status', 'jurisdiction_id', 'documents', 'from', 'to'];

    public function __construct(
        private readonly ReportRunner $runner,
        private readonly ComplianceReports $reports,
    ) {}

    /** Nobody is made to wait where there is no worker to wait for. */
    public static function hasAWorker(): bool
    {
        return config('queue.default') !== 'sync';
    }

    /**
     * @param  list<LegalEntity>  $entities
     * @param  array<string, mixed>  $asked
     */
    public function takesLong(array $entities, string $dataset, array $asked): bool
    {
        return self::hasAWorker() && $this->reports->linesBehind(self::ids($entities), $dataset, $asked['module'] ?? null) > (int) config('premier.exports.inline_rows', 3000);
    }

    /**
     * @param  list<LegalEntity>  $entities
     * @param  list<string>  $columns
     * @param  array<string, mixed>  $asked
     */
    public function later(array $entities, string $dataset, string $format, array $columns, array $asked, User $reader, string $locale): ReportExport
    {
        return $this->runner->queue($reader, ReportRunner::AD_HOC, $format, [
            ...self::question($entities, $dataset, $columns, $asked), 'language' => $locale,
        ]);
    }

    /**
     * @param  list<LegalEntity>  $entities
     * @param  list<string>  $columns  Those of them this reader may not see are left out.
     * @param  array<string, mixed>  $asked
     * @param  ReportExport|null  $export  the row it was asked for with, where it waited
     * @return array{export: ReportExport, rows: int, withheld: int}
     */
    public function make(array $entities, string $dataset, string $format, array $columns, array $asked, User $reader, string $locale, ?ReportExport $export = null): array
    {
        $columns = $this->reports->chosen($dataset, $columns, $reader, $entities);
        $answer = $this->reports->rows($entities, $dataset, $asked, $reader);

        $made = $this->runner->runView(
            $reader,
            $format,
            [
                ...self::question($entities, $dataset, array_map(static fn (ReportColumn $column): string => $column->key, $columns), $asked),
                // What the lines needed beyond the page they were on. A download asks for it again.
                'relies_on' => $answer['relies_on'],
            ],
            [
                'locale' => $locale,
                'period' => self::period($asked, $locale === 'ar'),
                'companies' => implode($locale === 'ar' ? '، ' : ', ', array_map(static fn (LegalEntity $one): string => $one->displayName($locale), $entities)),
                'generated' => CarbonImmutable::now(BusinessTime::zone())->format('Y-m-d H:i'),
            ],
            static fn (string $locale): array => self::file($entities, $dataset, $columns, $answer, $asked, $locale),
            $export,
        );

        return ['export' => $made, 'rows' => count($answer['rows']), 'withheld' => $answer['withheld']];
    }

    public function makes(ReportExport $export): bool
    {
        return $export->report_key === ReportRunner::AD_HOC && ($export->filters['view'] ?? null) === self::VIEW;
    }

    public function isStillTheirs(ReportExport $export, User $reader): bool
    {
        $about = $export->legalEntityIds();

        return $reader->hasPermission(Permissions::LEGAL_VIEW)
            && $reader->hasPermission(Permissions::REPORTS_EXPORT)
            && (count($about) < 2 || $reader->hasPermission(Permissions::REPORTS_VIEW_COMBINED))
            && $this->reports->chosen($export->filters['dataset'], $export->filters['columns'], $reader) !== [];
    }

    public function finish(ReportExport $export, User $reader): void
    {
        $filters = $export->filters;
        $named = array_flip($export->legalEntityIds());

        $this->make(
            // In the order they were named in, which is the order of the lines.
            LegalEntity::query()->whereKey(array_keys($named))->get()->sortBy(static fn (LegalEntity $one): int => $named[(int) $one->id])->values()->all(),
            $filters['dataset'], $export->format, $filters['columns'], array_intersect_key($filters, array_flip(self::NARROWED_BY)),
            $reader, $filters['language'] ?? 'en', $export,
        );
    }

    /**
     * What the row of the file keeps of the question.
     *
     * @param  list<LegalEntity>  $entities
     * @param  list<string>  $columns
     * @param  array<string, mixed>  $asked
     * @return array<string, mixed>
     */
    private static function question(array $entities, string $dataset, array $columns, array $asked): array
    {
        return ['view' => self::VIEW, 'dataset' => $dataset, ...self::about($entities), 'columns' => $columns, ...$asked];
    }

    /**
     * @param  list<LegalEntity>  $entities
     * @param  list<ReportColumn>  $columns
     * @param  array{rows: list<object>, withheld: int, undated: int}  $answer
     * @param  array<string, mixed>  $asked
     * @return array{title: string, columns: list<string>, types: list<string>, headers: list<string>, rows: Generator, notes: list<string>}
     */
    private static function file(array $entities, string $dataset, array $columns, array $answer, array $asked, string $locale): array
    {
        $arabic = $locale === 'ar';
        $notes = [$arabic
            ? 'ما لم يُقيَّم ليس مستوفى، وما لم يُسجَّل ليس دليلاً على أنه غير موجود.'
            : 'Not assessed is not the same as met, and nothing recorded is not proof that nothing exists.'];

        // Whoever opens the file did not see the choices it was made with.
        $to = array_column(ComplianceReports::narrowedTo($dataset, $asked, isset($asked['jurisdiction_id']) ? Jurisdiction::query()->find($asked['jurisdiction_id']) : null), $arabic ? 'ar' : 'en');

        if ($to !== []) {
            $notes[] = ($arabic ? 'هذه ليست القائمة كاملة. ' : 'This is not the whole list. ').implode(' ', $to);
        }

        if ($answer['undated'] > 0) {
            $notes[] = $arabic
                ? 'سطور لا تحمل تاريخاً يضعها في الفترة ولم تُدرج، وعددها '.$answer['undated'].'.'
                : 'Lines left out because they carry no day that would place them in the period: '.$answer['undated'].'.';
        }

        if ($answer['withheld'] > 0) {
            $notes[] = $arabic
                ? 'سطور من مجالات لا تملك صلاحية فتحها ولم تُدرج، وعددها '.$answer['withheld'].'.'
                : 'Lines left out because they are from areas you may not open: '.$answer['withheld'].'.';
        }

        return [
            // Several are named under the title, and again on every line.
            'title' => ComplianceReports::nameOf($dataset)[$arabic ? 1 : 0].(count($entities) === 1 ? ' - '.$entities[0]->displayName($locale) : ''),
            'columns' => array_map(static fn (ReportColumn $column): string => $column->key, $columns),
            'types' => array_map(static fn (ReportColumn $column): string => $column->type, $columns),
            'headers' => array_map(static fn (ReportColumn $column): string => $arabic ? $column->labelAr : $column->label, $columns),
            'rows' => (static function () use ($columns, $answer, $locale): Generator {
                foreach ($answer['rows'] as $row) {
                    yield array_map(static fn (ReportColumn $column): string|int|null => $column->printed($row, $locale), $columns);
                }
            })(),
            'notes' => $notes,
        ];
    }

    /**
     * The days a file answers for: the period asked about, or the day it was made.
     *
     * @param  array<string, mixed>  $asked
     */
    private static function period(array $asked, bool $arabic): string
    {
        $from = $asked['from'] ?? null;
        $to = $asked['to'] ?? null;

        return match (true) {
            $from !== null && $to !== null => $arabic ? "من {$from} إلى {$to}" : "{$from} to {$to}",
            $from !== null => $arabic ? "منذ {$from}" : "since {$from}",
            $to !== null => $arabic ? "حتى {$to}" : "until {$to}",
            default => BusinessTime::today()->toDateString(),
        };
    }

    /**
     * Whose the answer is, as the row of a file records it for the day it is collected.
     *
     * @param  list<LegalEntity>  $entities
     * @return array<string, int|list<int>>
     */
    public static function about(array $entities): array
    {
        return count($entities) === 1 ? ['legal_entity_id' => (int) $entities[0]->id] : ['legal_entity_ids' => self::ids($entities)];
    }

    /**
     * @param  list<LegalEntity>  $entities
     * @return list<int>
     */
    public static function ids(array $entities): array
    {
        return array_map(static fn (LegalEntity $entity): int => (int) $entity->id, $entities);
    }
}
