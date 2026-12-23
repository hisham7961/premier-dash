<?php

declare(strict_types=1);

namespace App\Domain\Reconciliation;

use App\Domain\Odoo\ServerIdentity;
use App\Models\Company;
use App\Models\OdooCapability;
use App\Models\OdooConnection;
use App\Models\SyncJob;
use App\Models\SyncRun;
use Illuminate\Support\Facades\DB;

/**
 * Where one account's invoice lines stand on the way to quantities that can be trusted.
 *
 * Lines copied before this platform kept what kind of line Odoo says each one is may be sales, or the
 * cost of those sales posted on the same invoice with the same quantity. Nothing here can tell them
 * apart, and no figure is ever divided to make it fit. One reconciliation of the invoice lines settles
 * it: Odoo returns the lines of the documents with their kind, and what it does not return is marked as
 * gone. This says what is still unknown, what the last such pass did and what comes next. It reads the
 * platform's own tables and asks Odoo nothing.
 *
 * The same pass brings Odoo's word on which lines are a down payment. Without it a quantity is an estimate,
 * so an account whose lines are all of a known kind is not settled before that is known too.
 */
final readonly class InvoiceLineRefresh
{
    public const STEP = 'invoice_items';

    /** There is no invoice line of this account here. */
    public const NOTHING_HELD = 'nothing_held';

    /** A pass is being made now. */
    public const UNDER_WAY = 'under_way';

    /** Lines of an unknown kind are held, and Odoo has to be asked again. */
    public const READ_AGAIN = 'read_again';

    /** A pass has read everything and marked nothing, because so many lines may only go when somebody says so. */
    public const ALLOW = 'allow_the_removal';

    /** This Odoo does not say what kind of line each one is. Its quantities stay unavailable. */
    public const NOT_SAID = 'odoo_does_not_say';

    /** Every kind is known, and of some lines nobody has said whether they are a down payment. */
    public const DOWN_PAYMENTS_NOT_READ = 'down_payments_not_read';

    /** The same, on an Odoo that has no such field. The quantities stay estimates. */
    public const DOWN_PAYMENTS_NOT_SAID = 'down_payments_not_said';

    public const DONE = 'done';

    /** The states another reading of the lines can end. */
    public const READING_HELPS = [self::READ_AGAIN, self::ALLOW, self::DOWN_PAYMENTS_NOT_READ];

    /** The first Odoo that says it of every line of a document. */
    private const SAYS_SINCE = 16;

    /**
     * @return array{
     *     state: string,
     *     held: int, of_a_known_kind: int, of_no_known_kind: int, not_of_the_document: int, marked_gone: int,
     *     no_down_payment_answer: int,
     *     not_asked_for: int,
     *     companies: list<array{company_id: int, is_read: bool, held: int, of_a_known_kind: int, of_no_known_kind: int, not_of_the_document: int, no_down_payment_answer: int, marked_gone: int}>,
     *     last_pass: ?array{job_id: int, status: string, started_at: ?string, finished_at: ?string, read: int, marked_gone: int, refused: int, duration_ms: ?int},
     *     expected: array{requests: int, seconds: ?int},
     *     would_go: ?array{lines: int, quantity: string, documents: int, documents_whose_money_would_change: int},
     *     percent_allowed_unasked: int
     * }
     */
    public static function of(OdooConnection $connection): array
    {
        $companies = self::perCompany($connection);
        $sum = static fn (string $key): int => array_sum(array_column($companies, $key));
        $last = self::lastPass($connection);
        $kindsAreKnown = $sum('of_no_known_kind') + $sum('not_of_the_document') === 0;

        $state = match (true) {
            $last !== null && in_array($last->status, ['queued', 'running'], true) && ! self::isStale($last) => self::UNDER_WAY,
            $sum('held') === 0 => self::NOTHING_HELD,
            $kindsAreKnown && $sum('no_down_payment_answer') === 0 => self::DONE,
            $kindsAreKnown && ! self::hasTheField($connection) => self::DOWN_PAYMENTS_NOT_SAID,
            ! $kindsAreKnown && self::doesNotSay($connection, $last, $sum('of_a_known_kind')) => self::NOT_SAID,
            // What Odoo did not return has had no answer from it either, so asking once more changes nothing.
            ($last->records_removal_refused ?? 0) > 0 => self::ALLOW,
            $kindsAreKnown => self::DOWN_PAYMENTS_NOT_READ,
            default => self::READ_AGAIN,
        };

        return [
            'state' => $state,
            'held' => $sum('held'),
            'of_a_known_kind' => $sum('of_a_known_kind'),
            'of_no_known_kind' => $sum('of_no_known_kind'),
            'not_of_the_document' => $sum('not_of_the_document'),
            'no_down_payment_answer' => $sum('no_down_payment_answer'),
            'marked_gone' => $sum('marked_gone'),
            'not_asked_for' => array_sum(array_map(static fn (array $row): int => $row['is_read'] ? 0 : $row['held'], $companies)),
            'companies' => $companies,
            'last_pass' => $last === null ? null : [
                'job_id' => (int) $last->id,
                'status' => (string) $last->status,
                'started_at' => $last->started_at?->toIso8601String(),
                'finished_at' => $last->finished_at?->toIso8601String(),
                'read' => (int) $last->records_read,
                'marked_gone' => (int) $last->records_removed,
                'refused' => (int) $last->records_removal_refused,
                'duration_ms' => $last->duration_ms,
            ],
            'expected' => self::expected($connection, $sum('held')),
            'would_go' => $last !== null && $state === self::ALLOW ? self::wouldGo($last) : null,
            'percent_allowed_unasked' => (int) round(100 * config('odoo.max_removal_share', 0.25)),
        ];
    }

    /** @return list<array{company_id: int, is_read: bool, held: int, of_a_known_kind: int, of_no_known_kind: int, not_of_the_document: int, no_down_payment_answer: int, marked_gone: int}> */
    private static function perCompany(OdooConnection $connection): array
    {
        $rows = DB::table('invoice_items')
            ->where('odoo_connection_id', $connection->id)
            ->groupBy('company_id')
            ->orderBy('company_id')
            ->selectRaw("company_id,
                count(*) filter (where removed_at is null) as held,
                count(*) filter (where removed_at is null and display_type = 'product') as known,
                count(*) filter (where removed_at is null and display_type is null) as unknown,
                count(*) filter (where removed_at is null and display_type <> 'product') as other,
                count(*) filter (where removed_at is null and display_type = 'product' and is_downpayment is null) as unanswered,
                count(*) filter (where removed_at is not null) as gone")
            ->get();

        // Odoo is only asked for the companies that are in use there. The lines of an archived one do not
        // come back, so a pass takes them for gone.
        $read = Company::withoutGlobalScopes()
            ->where('odoo_connection_id', $connection->id)
            ->where('is_active', true)
            ->pluck('id')
            ->all();

        return $rows->map(static fn (object $row): array => [
            'company_id' => (int) $row->company_id,
            'is_read' => in_array((int) $row->company_id, $read, true),
            'held' => (int) $row->held,
            'of_a_known_kind' => (int) $row->known,
            'of_no_known_kind' => (int) $row->unknown,
            'not_of_the_document' => (int) $row->other,
            'no_down_payment_answer' => (int) $row->unanswered,
            'marked_gone' => (int) $row->gone,
        ])->all();
    }

    /** The last whole reconciliation of the lines. One that was stopped after some pages settles nothing. */
    private static function lastPass(OdooConnection $connection): ?SyncJob
    {
        return SyncJob::query()
            ->where('odoo_connection_id', $connection->id)
            ->where('step_key', self::STEP)
            ->where('mode', 'reconcile')
            ->where('provider', $connection->provider)
            ->whereNull('page_limit')
            ->latest('id')
            ->first();
    }

    /** A worker that was killed leaves its job running for ever. */
    private static function isStale(SyncJob $job): bool
    {
        $moved = $job->progress_at ?? $job->started_at ?? $job->created_at;

        return $moved === null || $moved->lt(now()->subMinutes(SyncRun::STALE_AFTER_MINUTES));
    }

    /** By its version, and where nobody knows that, by a pass that read lines and was told no kind. */
    private static function doesNotSay(OdooConnection $connection, ?SyncJob $last, int $known): bool
    {
        $major = ServerIdentity::of($connection)->major;

        return $major === null
            ? $known === 0 && $last?->status === 'succeeded' && $last->records_read > 0
            : $major < self::SAYS_SINCE;
    }

    /** Whether this Odoo can say of a line that it is a down payment. Where nobody has looked yet, it may. */
    private static function hasTheField(OdooConnection $connection): bool
    {
        $known = OdooCapability::query()
            ->where('odoo_connection_id', $connection->id)
            ->where('model', 'account.move.line')
            ->first();

        return blank($known?->fields) || $known->presentFields(['is_downpayment']) !== [];
    }

    /**
     * How many requests a pass makes, and how long that took this account before.
     *
     * Counted on what is held, which is more than Odoo returns while cost lines are among it.
     *
     * @return array{requests: int, seconds: ?int}
     */
    private static function expected(OdooConnection $connection, int $held): array
    {
        $requests = intdiv($held, max(50, (int) $connection->page_size)) + 1;

        $before = SyncJob::query()
            ->where('odoo_connection_id', $connection->id)
            ->where('step_key', self::STEP)
            ->where('provider', $connection->provider)
            ->where('status', 'succeeded')
            ->where('pages_processed', '>', 0)
            ->whereNotNull('duration_ms')
            ->latest('id')
            ->limit(20)
            ->get(['duration_ms', 'pages_processed']);

        $pages = (int) $before->sum('pages_processed');

        return [
            'requests' => $requests,
            'seconds' => $pages === 0 ? null : (int) ceil($requests * $before->sum('duration_ms') / $pages / 1000),
        ];
    }

    /**
     * What saying yes would mark as gone, and whether any document's money would change by it.
     *
     * A line Odoo returned carries the moment it was written, so what is older than the pass did not come
     * back. The cost of a sale is posted as two halves that cancel out: on a document that loses nothing
     * but cost lines their amounts add up to nought, and one where they do not is worth a look in Odoo
     * before anybody says yes.
     *
     * @return array{lines: int, quantity: string, documents: int, documents_whose_money_would_change: int}
     */
    private static function wouldGo(SyncJob $pass): array
    {
        $row = DB::selectOne('
            select coalesce(sum(lines), 0) as lines, coalesce(sum(quantity), 0) as quantity,
                   count(*) as documents, count(*) filter (where money <> 0) as changed
              from (select count(*) as lines, sum(quantity) as quantity, sum(price_subtotal) as money
                      from invoice_items
                     where odoo_connection_id = ? and removed_at is null and (synced_at is null or synced_at < ?)
                     group by invoice_id) as documents
        ', [$pass->odoo_connection_id, $pass->started_at]);

        return [
            'lines' => (int) $row->lines,
            'quantity' => (string) $row->quantity,
            'documents' => (int) $row->documents,
            'documents_whose_money_would_change' => (int) $row->changed,
        ];
    }
}
