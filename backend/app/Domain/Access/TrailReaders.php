<?php

declare(strict_types=1);

namespace App\Domain\Access;

use App\Models\AuditLog;
use App\Models\InventoryThreshold;
use App\Models\NotificationRule;
use App\Models\ReportExport;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * Which entries of the audit trail one person may read.
 *
 * The permission opens the trail and not other people's records. An entry about a company or a legal
 * entity is read by whoever holds it, and one that covers several by whoever holds them all: that
 * figures of a company were exported, for which days and in how many rows, is told to nobody who may not
 * see those figures. What was done to accounts, roles and the platform itself belongs to no company and
 * is read by everybody who may read the trail.
 *
 * An entry that names an office is read by those to whom that office is open, whoever holds one company of it
 * ({@see OfficeDoors}).
 *
 * What an entry covers is read from the entry and, for one written before entries said it, from the
 * record it is about.
 */
final class TrailReaders
{
    /** Where an entry about figures names the companies they are of. */
    private const COMPANIES = ["context->'filters'->'companies'"];

    private const ENTITIES = ["context->'filters'->'legal_entity_ids'", "context->'filters'->'legal_entity_id'", "context->'legal_entity_ids'"];

    private const OFFICES = ["context->'workforce_office_id'"];

    /** Records that hold their own company, by the table they stand in. */
    private const OF_A_COMPANY = [InventoryThreshold::class => 'inventory_thresholds', NotificationRule::class => 'notification_rules'];

    /**
     * @param  list<int>  $companies  those the reader holds
     * @return Builder<AuditLog>
     */
    public static function readableBy(User $reader, array $companies): Builder
    {
        if ($reader->actsAsOwner()) {
            return AuditLog::query();
        }

        $entities = LegalEntityContext::grantedTo($reader);

        $entries = AuditLog::query()->where(static fn (Builder $entries) => $entries
            ->whereIn('legal_entity_id', $entities)
            ->orWhere(static fn (Builder $others) => $others
                ->whereNull('legal_entity_id')
                ->where(static fn (Builder $company) => $company->whereNull('company_id')->orWhereIn('company_id', $companies))));

        foreach ([[self::COMPANIES, $companies], [self::ENTITIES, $entities], [self::OFFICES, app(OfficeDoors::class)->openTo($reader)]] as [$places, $held]) {
            foreach ($places as $place) {
                $entries->whereRaw(self::within($place), [self::list($held)]);
            }
        }

        // A file. What else names several companies, a group of them for one, tells no figure and is read
        // under the company it is filed under.
        $entries->where(static fn (Builder $file) => $file
            ->whereNull('subject_type')
            ->orWhere('subject_type', '!=', ReportExport::class)
            ->orWhereRaw(self::within("context->'companies'"), [self::list($companies)]));

        foreach (self::OF_A_COMPANY as $class => $table) {
            $entries->whereNotExists(static fn (QueryBuilder $record) => self::subject($record, $class, $table)
                ->whereNotNull($table.'.company_id')
                ->whereNotIn($table.'.company_id', $companies));
        }

        return $entries->whereNotExists(static fn (QueryBuilder $file) => self::subject($file, ReportExport::class, 'report_exports')
            ->whereRaw('not ('.self::within("report_exports.filters::jsonb->'companies'").' and '
                .self::within("report_exports.filters::jsonb->'legal_entity_ids'").' and '
                .self::within("report_exports.filters::jsonb->'legal_entity_id'").')', [self::list($companies), self::list($entities), self::list($entities)]));
    }

    /** The record an entry is about, where it still stands. */
    private static function subject(QueryBuilder $record, string $class, string $table): QueryBuilder
    {
        return $record->selectRaw('1')->from($table)
            ->where('audit_logs.subject_type', $class)
            ->whereRaw($table.'.id::text = audit_logs.subject_id');
    }

    /** Whether everything named there is among those held. What names nothing covers nobody. */
    private static function within(string $place): string
    {
        return "coalesce(nullif({$place}, 'null'::jsonb), '[]'::jsonb) <@ ?::jsonb";
    }

    /** @param  list<int>  $ids */
    private static function list(array $ids): string
    {
        return json_encode(array_values(array_map(intval(...), $ids)), JSON_THROW_ON_ERROR);
    }
}
