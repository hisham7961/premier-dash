<?php

declare(strict_types=1);

namespace App\Domain\Ai\Tools\Definitions;

use App\Domain\Access\Permissions;
use App\Domain\Ai\Privacy\Classification;
use App\Domain\Ai\Tools\AiTool;
use App\Domain\Ai\Tools\ToolContext;
use App\Domain\Ai\Tools\ToolResult;
use App\Domain\Analytics\Support\BusinessTime;
use App\Models\Company;
use App\Models\SyncCheckpoint;
use Carbon\CarbonImmutable;

/**
 * How old the figures are.
 *
 * The least glamorous tool here and one of the most important. Every figure this application
 * reports is a copy of something Odoo holds, taken at the last successful sync, and an answer
 * that does not say so is making a claim about right now that it cannot support. The brief
 * lists *stale data* and *failed synchronization* among the states an answer must be able to
 * distinguish, and this is where that distinction comes from.
 *
 * It is also how "there were no sales yesterday" is told from "yesterday has not arrived yet".
 * Those look identical in the figures and are completely different facts, and the brief names
 * the mistake: *"Never mark unavailable data as zero."*
 */
final class SyncStatusTool implements AiTool
{
    /** Past this, an answer has to say out loud how old its figures are. */
    private const STALE_AFTER_HOURS = 6;

    public function key(): string
    {
        return 'data_freshness';
    }

    public function purpose(): string
    {
        return 'Report when business data was last synchronised from the accounting system, and whether any '
            .'part of it is behind. Call this before answering anything about today or the last few days, and '
            .'say in your answer how old the figures are whenever they are stale. A period that has not been '
            .'synchronised yet is not a period with no activity.';
    }

    public function schema(): array
    {
        return ['type' => 'object', 'properties' => [], 'required' => [], 'additionalProperties' => false];
    }

    public function ceiling(): string
    {
        // When each dataset was last read from Odoo. The owner's own operational facts, and
        // nobody's personal information.
        return Classification::INTERNAL;
    }

    public function permission(): ?string
    {
        return Permissions::DASHBOARD_VIEW;
    }

    public function run(array $arguments, ToolContext $context): ToolResult
    {
        $checkpoints = SyncCheckpoint::query()
            /*
             * The connection half of the same rule.
             *
             * `Freshness::hasEverSynced()` puts this predicate immediately before the identical
             * null-company branch, and for the identical reason: a checkpoint with no company
             * belongs to a connection, not to the installation, so without it a second Odoo
             * account's sync decides how fresh this account's figures are. One account syncing
             * on the hour would report the other's stalled mirror as current, or the reverse.
             * The company half was copied here and the connection half was not.
             */
            ->whereIn('odoo_connection_id', Company::query()
                ->whereIn('id', $context->companyIds())
                ->select('odoo_connection_id'))
            ->where(function ($query) use ($context): void {
                $query->whereIn('company_id', $context->companyIds())
                    // Streams that belong to no single company — exchange rates among them —
                    // still decide how current a company's figures are, so a freshness answer
                    // that ignored them would call a stale conversion current.
                    ->orWhereNull('company_id');
            })
            ->get();

        if ($checkpoints->isEmpty()) {
            return new ToolResult(
                data: [
                    'synced' => false,
                    'last_success_at' => null,
                    'state' => 'never_synced',
                ],
                classification: Classification::INTERNAL,
                // The fact, and only the fact: this sentence is rendered on the answer the
                // owner reads. What the model should do with it travels separately.
                note: [
                    'en' => 'Nothing has been synchronised from the accounting system yet, so there are no figures to read.',
                    'ar' => 'لم يُزامَن شيء من النظام المحاسبي بعد، فلا أرقام تُقرأ.',
                ],
                direction: 'Say this plainly rather than reporting zeros.',
            );
        }

        $latest = $checkpoints->max('last_success_at');
        $at = $latest === null ? null : CarbonImmutable::parse($latest)->timezone(BusinessTime::zone());
        $hours = $at === null ? null : (int) $at->diffInHours(CarbonImmutable::now(BusinessTime::zone()));
        $behind = $checkpoints->filter(fn (SyncCheckpoint $row): bool => $row->last_success_at === null)->count();

        $stale = $at === null || ($hours !== null && $hours >= self::STALE_AFTER_HOURS);

        return new ToolResult(
            data: [
                'synced' => $at !== null,
                'last_success_at' => $at?->format('Y-m-d H:i'),
                'timezone' => BusinessTime::zone(),
                'hours_ago' => $hours,
                'streams_never_synced' => $behind,
                'state' => $at === null ? 'never_synced' : ($stale ? 'stale' : 'current'),
            ],
            classification: Classification::INTERNAL,
            note: $stale
                ? [
                    'en' => 'These figures are '.($hours === null ? 'of unknown age' : $hours.' hours old').'.',
                    'ar' => 'هذه الأرقام '.($hours === null ? 'مجهولة التاريخ' : 'عمرها '.$hours.' ساعة').'.',
                ]
                : null,
            direction: $stale ? 'Say so in the answer.' : null,
        );
    }
}
