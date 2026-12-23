<?php

declare(strict_types=1);

namespace App\Domain\Business\Profiles;

use App\Models\Company;
use Illuminate\Support\Facades\DB;

/**
 * What the mirror suggests a company does — V3 §15's "detected business types".
 *
 * §15 asks for detection and then, in the same paragraph, for the owner to confirm it: "Require
 * user confirmation of detected business types." Both halves matter. Detection that writes is the
 * `companies.is_active` failure again — an answer the owner gave, overwritten by the next sync —
 * so **nothing here writes anything**. Every method reads the mirror and returns a suggestion.
 *
 * ## What is detected, and what is deliberately not
 *
 * The signals below are facts about what the mirror holds: whether this company has stock on
 * hand, moves goods, raises sales orders, issues invoices, keeps warehouses. Those distinguish a
 * business that handles physical goods from one that sells work, which is the division that
 * actually changes what Premier should show.
 *
 * They do **not** distinguish retail from wholesale from e-commerce. Nothing in this mirror does:
 * all three raise orders against partners and ship from warehouses, and the difference lives in
 * how the business sells rather than in what Odoo records. Guessing between them from average
 * order value or customer count would be inventing a finding, which §58 forbids and which the
 * owner would then have to notice and undo. So where the evidence stops, the suggestion says so
 * and asks.
 *
 * Every suggestion carries the counts it was made from. A suggestion the owner cannot check is a
 * suggestion they have to take on trust, and this is their business, not Premier's.
 */
final class ActivityDetector
{
    /** Below this a count is treated as incidental rather than as how the business works. */
    private const MEANINGFUL = 5;

    /**
     * What this company appears to do, with the evidence.
     *
     * @return array{
     *     suggested: list<string>,
     *     ask: list<string>,
     *     confident: bool,
     *     evidence: array<string, int>,
     *     reason: string,
     *     reason_ar: string,
     * }
     */
    public static function suggest(Company $company): array
    {
        $evidence = self::evidence($company);

        $holdsStock = $evidence['stock_on_hand'] >= self::MEANINGFUL;
        $movesGoods = $evidence['goods_movements'] >= self::MEANINGFUL;
        $hasOrders = $evidence['sales_orders'] >= self::MEANINGFUL;
        $invoices = $evidence['invoices'] >= self::MEANINGFUL;

        // Nothing mirrored yet. The honest answer is that there is nothing to go on, not a guess
        // dressed as a detection — and a company whose first sync has not finished would
        // otherwise be classified as a services business for having no stock.
        if (! $holdsStock && ! $movesGoods && ! $hasOrders && ! $invoices) {
            return [
                'suggested' => [],
                'ask' => ActivityRegistry::keys(),
                'confident' => false,
                'evidence' => $evidence,
                'reason' => 'Nothing has been mirrored for this company yet, so there is nothing to go on. Tell Premier what kind of business it is.',
                'reason_ar' => 'لم تتم مزامنة أي بيانات لهذه الشركة بعد، فلا يوجد ما يُستدل به. أخبر Premier بنوع نشاطها.',
            ];
        }

        if ($holdsStock || $movesGoods) {
            return [
                // Trading is the suggestion; retail, wholesale and e-commerce are the question,
                // because the mirror cannot tell them apart and will not pretend to.
                'suggested' => [ActivityRegistry::TRADING],
                'ask' => [ActivityRegistry::RETAIL, ActivityRegistry::WHOLESALE, ActivityRegistry::ECOMMERCE],
                'confident' => true,
                'evidence' => $evidence,
                'reason' => 'This company holds stock and moves goods, so it trades in physical products. Whether it sells retail, wholesale or online is not something the mirror records — tell Premier which.',
                'reason_ar' => 'هذه الشركة تحتفظ بمخزون وتنقل بضائع، أي أنها تتاجر بمنتجات مادية. أما كونها تبيع بالتجزئة أو بالجملة أو عبر الإنترنت فهذا ما لا تسجله البيانات المنسوخة — أخبر Premier أيها.',
            ];
        }

        if ($hasOrders || $invoices) {
            return [
                'suggested' => [ActivityRegistry::SERVICES],
                'ask' => [ActivityRegistry::SAAS, ActivityRegistry::SOFTWARE, ActivityRegistry::PROJECTS],
                'confident' => true,
                'evidence' => $evidence,
                'reason' => 'This company sells and invoices but holds no stock, so it sells work rather than goods. Whether that is services, subscriptions, software or project contracts is not something the mirror records — tell Premier which.',
                'reason_ar' => 'هذه الشركة تبيع وتُفوتر دون أن تحتفظ بمخزون، أي أنها تبيع عملاً لا سلعاً. أما كون ذلك خدمات أو اشتراكات أو برمجيات أو عقود مشاريع فهذا ما لا تسجله البيانات المنسوخة — أخبر Premier أيها.',
            ];
        }

        return [
            'suggested' => [],
            'ask' => ActivityRegistry::keys(),
            'confident' => false,
            'evidence' => $evidence,
            'reason' => 'What this company holds does not point clearly at one kind of business. Tell Premier what it is.',
            'reason_ar' => 'ما تحتفظ به هذه الشركة لا يشير بوضوح إلى نوع نشاط واحد. أخبر Premier بنوعه.',
        ];
    }

    /**
     * What the mirror holds for this company.
     *
     * Counted over present records only — `removed_at` is null — so a company whose stock was all
     * archived in Odoo last year does not still read as a warehouse operation. Capped by a
     * limited count: the question is "does this company do this at all", which five rows answer
     * as well as five million, and a full count over a large mirror is a table scan per company
     * on a page the owner opens while waiting.
     *
     * @return array<string, int>
     */
    public static function evidence(Company $company): array
    {
        return [
            'stock_on_hand' => self::countSome('inventory_balances', $company->id),
            'goods_movements' => self::countSome('inventory_movements', $company->id),
            'sales_orders' => self::countSome('sales_orders', $company->id),
            'invoices' => self::countSome('invoices', $company->id),
            'warehouses' => self::countSome('warehouses', $company->id, presentOnly: false),
        ];
    }

    /**
     * At most `MEANINGFUL` rows counted: enough to answer "does this happen here".
     *
     * Fetching the ids and counting them rather than asking the database to count: `count()`
     * with a limit is not portable across drivers, and the answer wanted here is capped at five
     * either way.
     */
    private static function countSome(string $table, int $companyId, bool $presentOnly = true): int
    {
        $query = DB::table($table)->where('company_id', $companyId);

        if ($presentOnly) {
            $query->whereNull('removed_at');
        }

        return $query->limit(self::MEANINGFUL)->get(['id'])->count();
    }
}
