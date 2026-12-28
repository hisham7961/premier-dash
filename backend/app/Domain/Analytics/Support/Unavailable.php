<?php

declare(strict_types=1);

namespace App\Domain\Analytics\Support;

/**
 * Why a figure could not be produced.
 *
 * Every reason here is a real condition the platform can hit — most against a real Odoo database, and
 * since V4 three against the legal record as well. A metric that cannot be computed says which of
 * these applies; it never returns zero, and it never quietly approximates.
 *
 * The legal three are at the end, and they exist here rather than in a vocabulary of their own
 * because a second list of reasons a figure is missing is a second thing every client must learn to
 * render, and the clients already render this one. `UnavailableReasonCoverageTest` holds all five
 * copies of the list in step.
 */
final class Unavailable
{
    /** No exchange rate on or before the date, so amounts in another currency cannot be added. */
    public const MISSING_EXCHANGE_RATE = 'missing_exchange_rate';

    /** The Odoo model or field this figure needs is not present on this database. */
    public const DATA_NOT_AVAILABLE = 'data_not_available';

    /** No cost basis exists, so margin cannot be derived. */
    public const NO_COST_BASIS = 'no_cost_basis';

    /** The denominator is zero: an average with nothing to average. */
    public const NO_ORDERS = 'no_orders';

    /** Growth against a zero baseline where this period also has nothing. */
    public const NO_ACTIVITY = 'no_activity';

    /** Growth against a zero baseline where this period does have activity: "New", not infinity. */
    public const NEW_ACTIVITY = 'new_activity';

    /** Stock valuation is not recorded in this database. */
    public const VALUATION_NOT_AVAILABLE = 'valuation_not_available';

    /** The chart of accounts does not classify the accounts this figure needs. */
    public const ACCOUNTS_NOT_CLASSIFIED = 'accounts_not_classified';

    /**
     * The invoice lines behind a quantity record no kind, so a sale cannot be told from its cost.
     *
     * Where stock is valued at invoicing, Odoo posts the cost of a sale onto the invoice as two
     * further rows carrying the same product and the same quantity. `display_type` is how they are
     * told apart, and a row written before this mirror asked for it carries none — so the figure
     * counts all three and reads as three times the truth, while the money, being two equal and
     * opposite halves, stays right. {@see CommercialBasis} is the
     * one place that decides it.
     */
    public const LINES_NOT_CLASSIFIED = 'lines_not_classified';

    /** No company is in scope — the user has no access, or the filter excluded everything. */
    public const NO_COMPANY_IN_SCOPE = 'no_company_in_scope';

    /** The signed-in user may not see this figure. */
    public const NOT_PERMITTED = 'not_permitted';

    /** Synchronisation has never completed for the records this figure reads. */
    public const NEVER_SYNCED = 'never_synced';

    /**
     * The period asked about is older than the imported history reaches.
     *
     * Distinct from `NEVER_SYNCED`: synchronisation has run and succeeded, and the figures for
     * recent periods are real. It simply has not finished walking backwards, and the mirror's
     * own checkpoint records how far it got. A period before that point was never read, so it
     * has no figure — and emphatically not a zero, which would read as a period of no trade.
     */
    public const BEFORE_COVERAGE = 'before_coverage';

    /** No target has been set for the period. */
    public const NO_TARGET_SET = 'no_target_set';

    /** The grouping asked for would produce more buckets than the engine will fold at once. */
    public const RESULT_TOO_LARGE = 'result_too_large';

    /** Not enough history behind the request for the method to say anything honest. */
    public const INSUFFICIENT_HISTORY = 'insufficient_history';

    /** The mirror does not carry the field this cut of the data would need. */
    public const DIMENSION_NOT_AVAILABLE = 'dimension_not_available';

    /**
     * This Odoo database records no subscriptions, under any of the names Odoo has given them.
     *
     * `SubscriptionSource` asks the database itself, because the answer differs by version and by
     * installed module. A trading company's Odoo has no subscription model and never will, and
     * the recurring-revenue figures say so rather than reading zero.
     */
    public const NO_SUBSCRIPTION_SOURCE = 'no_subscription_source';

    /**
     * The figure is itself a percentage, so its movement is published as points, not as a
     * percentage of a percentage.
     *
     * Not a gap in the data: the change is there, in `points`, and exactly one of the two change
     * channels is ever filled. This reason is what stands in the one that is not, so that a client
     * rendering `percent` without looking at `points` shows a sentence rather than a blank.
     */
    public const MEASURED_IN_POINTS = 'measured_in_points';

    /**
     * The quantities in this bucket are measured in units that do not convert into one another.
     *
     * Odoo converts only inside one unit category — pieces to dozens, grams to kilograms — and
     * refuses across them, because there is no number of grams that is a piece. So does this.
     * The figure is not missing: it is a sum that would mean nothing, and the detail names the
     * units it would have mixed.
     */
    public const UNITS_DO_NOT_CONVERT = 'units_do_not_convert';

    /**
     * The subscriptions are here; the monthly amount Odoo would put on them is not.
     *
     * Distinct from {@see self::NO_SUBSCRIPTION_SOURCE}, and the distinction matters to the
     * owner reading it: that one means this database keeps no subscriptions, this one means it
     * keeps them and records nothing about what they are worth per month. `recurring_monthly`
     * arrives with Odoo's subscription module and a deployment can carry the contracts without
     * it. Summing the subscriptions that do have an amount and presenting that as the total
     * would be a figure of the wrong size with nothing on it to say so, and deriving one from
     * the order totals would be worse — a subscription order may also carry a one-off line, and
     * this mirror cannot tell the two apart.
     */
    public const RECURRING_AMOUNT_NOT_RECORDED = 'recurring_amount_not_recorded';

    /**
     * No active compliance pack covers the jurisdictions in scope.
     *
     * §4's rule, as a reason code: **"No coverage means unknown, not 100% compliance."** An entity in
     * a country nobody has researched owes nothing *on record*, and a compliance score computed from
     * that record would read 100% — a clean bill issued because nobody looked. This is what stands in
     * its place. The figure is not missing because of a fault; it is missing because the law behind
     * it has not been published yet, and saying so is the honest answer.
     */
    public const NO_LEGAL_COVERAGE = 'no_legal_coverage';

    /**
     * Packs cover the scope, but nothing has been evaluated against them yet.
     *
     * Distinct from {@see self::NO_LEGAL_COVERAGE}, and the distinction is actionable: that one says
     * the law is not in the platform, this one says it is and the nightly evaluation has not reached
     * this entity. A zero here would read as "owes nothing", which is a different claim entirely.
     */
    public const NO_OBLIGATIONS_ON_RECORD = 'no_obligations_on_record';

    /**
     * The platform does not compute this figure yet, and will not print a zero in its place.
     *
     * §4 names indicators whose inputs arrive with later milestones — estimated tax liability,
     * penalty exposure, legal cost forecast, cases. Each is asked for by the owner and none can be
     * derived from anything on record today. A dash, a zero or an empty chart would each read as a
     * measurement; this reads as what it is.
     */
    public const NOT_YET_MEASURED = 'not_yet_measured';

    /**
     * No approved rule version states a rate for this tax over this period.
     *
     * §33 requires M4's calculations to be reproducible from approved rule versions, which means
     * an estimate exists only where such a version does. Where none is in force the platform has
     * no basis for an estimate and says so — it does **not** fall back to the rate the business
     * happens to have been charging, which would be the recorded figure wearing an estimate's
     * name, nor to a standard rate for the country, which §11 forbids in as many words.
     *
     * Distinct from {@see self::NO_LEGAL_COVERAGE}: that one says no pack covers the jurisdiction
     * at all. This one says a pack covers it and states no rate for this tax — which is a
     * different piece of work for whoever curates it.
     */
    public const NO_RATE_RULE_IN_FORCE = 'no_rate_rule_in_force';

    /**
     * No approved rule says how long a loss carries, or how much of a profit it may absorb.
     *
     * Its own reason rather than {@see self::NO_RATE_RULE_IN_FORCE}, because the two send a curator
     * to different work: that one says a pack states no rate, this one says a pack states no loss
     * relief. Told the wrong one, somebody would add a rate and find the schedule still refusing.
     *
     * The refusal matters more than most here. A loss schedule that assumed "no expiry, no cap"
     * where no rule said otherwise would carry reliefs past the year they lapsed and claim them in
     * full — understating the tax owed, which is the direction a business cannot defend.
     */
    public const NO_LOSS_RELIEF_RULE_IN_FORCE = 'no_loss_relief_rule_in_force';

    /**
     * Loss relief rules are in force and which of them governs is not settled.
     *
     * Several reasons with one remedy, which is that somebody has to decide: two approved rules
     * state different reliefs, one rule has two versions covering one day, or a fact its
     * applicability turns on is not recorded. Taking the first the database returned would answer
     * by accident, and the balance it produced would cite a rule version as though it were chosen.
     */
    public const LOSS_RELIEF_NOT_SETTLED = 'loss_relief_not_settled';

    /**
     * Nobody has recorded what the taxable result of some period came to.
     *
     * Not {@see self::DATA_NOT_AVAILABLE}, which sends a reader to look for a sync problem. A
     * taxable result is not in the mirror at all: somebody records it here, and until they do for
     * every period in the span, whatever was carried through the missing one is unknown.
     */
    public const TAXABLE_RESULT_NOT_RECORDED = 'taxable_result_not_recorded';

    /**
     * No credit against this tax is on the register for this period.
     *
     * Not a nought. A measured nought would say somebody looked at what the business could claim and
     * found nothing; all this knows is that nobody has recorded a claim.
     */
    public const NO_CREDIT_ON_REGISTER = 'no_credit_on_register';

    /**
     * A difference between two figures, where one of them is not a figure.
     *
     * The gap between recorded and estimated tax is the point of a tax position, and it exists
     * only when both sides do. Where one is unavailable the difference is unavailable too: it is
     * never the other side on its own, which would silently report the whole of the recorded tax
     * as a discrepancy, and never zero, which would report agreement that was never tested.
     */
    public const NOTHING_TO_COMPARE = 'nothing_to_compare';

    /**
     * Rates are in force, and which one these goods fall under was not settled from the records.
     *
     * A jurisdiction states several — standard, reduced, zero — and each is a rule with its own
     * approved applicability. This says the rules were asked and the question did not resolve:
     * none covered the goods, or several covered them and disagreed, or one could not be answered
     * from what Odoo records about them. Which of the three it was travels in the detail, because
     * each has a different remedy and only one of them is the curator's.
     *
     * Distinct from {@see self::NO_RATE_RULE_IN_FORCE}, which says there is no rate to apply at
     * all. Keeping them apart is what tells a reader whether the gap is in the pack or in the
     * match between the pack and the goods — and **neither is ever closed by picking a rate**,
     * which is the whole reason this reason exists rather than a default.
     */
    public const RATE_NOT_SETTLED = 'rate_not_settled';

    /**
     * This platform holds no record of the thing the figure is measured on.
     *
     * Not "no data this period" — {@see self::NO_ACTIVITY} says that. This says the KIND of
     * record does not exist in the mirror at all, so no period will ever produce one until
     * something upstream changes.
     *
     * Added for §10's other tax types, which is where the distinction has teeth. The Odoo mirror
     * holds invoices, lines, taxes, partners, purchase orders and movements. It holds no
     * employees and no payroll runs, so a payroll tax base cannot be measured; it holds no
     * customs values and no tariff codes, so a customs base cannot be either; and the profit it
     * holds is accounting profit, which is not what an income tax is charged on. The approved rules
     * for all three may well be in force, and are reported — what is absent is the base, not the law.
     *
     * The remedy is not in this platform's hands, which is exactly why it has its own reason: a
     * reader seeing {@see self::DATA_NOT_AVAILABLE} reasonably goes looking for a sync problem,
     * and there is none to find.
     */
    public const BASE_NOT_MIRRORED = 'base_not_mirrored';

    /**
     * Documents charged tax and the lines saying how much have not been copied from Odoo.
     *
     * Not {@see self::BASE_NOT_MIRRORED}, which is about records this platform never keeps: these it
     * does keep, and another run of the step that reads them settles it. Adding up the lines that did
     * arrive would state a tax lower than the one posted, and nought where none arrived.
     */
    public const TAX_LINES_NOT_MIRRORED = 'tax_lines_not_mirrored';

    /**
     * Rules are in force and the answer they give is not one.
     *
     * Two of them state different shares, one has two versions claiming the same day, or whether one
     * covers this business turns on a fact nobody recorded. {@see self::RATE_NOT_SETTLED} is the
     * same doubt about a sale; this is about anything else a rule decides.
     */
    public const RULES_DO_NOT_SETTLE_IT = 'rules_do_not_settle_it';

    /**
     * A total with a hole in it.
     *
     * The lines above it say which one and why. Adding up the rest would print a number somebody
     * could file, and nothing on it would say what was left out.
     */
    public const WORKED_OUT_FROM_AN_UNKNOWN = 'worked_out_from_an_unknown';

    /**
     * Something a person has to enter on this platform, and nobody has.
     *
     * Not {@see self::DATA_NOT_AVAILABLE}, which sends a reader to Odoo.
     */
    public const NOBODY_RECORDED_IT = 'nobody_recorded_it';

    /**
     * A figure for the company's own year, where nobody has said when that year opens.
     *
     * Not a gap in Odoo, which has no such field here: a person records it once on the company.
     */
    public const FINANCIAL_YEAR_NOT_RECORDED = 'financial_year_not_recorded';

    /**
     * Whether a business is registered for a tax somewhere is on no record.
     *
     * Neither registered nor unregistered. Which of the two it is decides whether a tax is owed at
     * all, so nothing is worked out as though the question had been answered.
     */
    public const NO_REGISTRATION_ON_RECORD = 'no_registration_on_record';

    /**
     * Taxes are recorded under names nobody has placed on a line of a return.
     *
     * Their amounts are held. Whether one may be recovered, or is a reverse charge, or was withheld
     * from a supplier is what the owner of the books has to say.
     */
    public const TAXES_NOT_SORTED = 'taxes_not_sorted';

    /**
     * The books a figure would add up lie in more than one Odoo account.
     *
     * Every amount is there and every rate may be too. How two accounts are to be brought together is
     * the owner's to decide, so until they have, each account is read by itself.
     */
    public const BOOKS_IN_SEVERAL_ACCOUNTS = 'books_in_several_accounts';

    /**
     * The figure would come out of entries a company brought in for itself, and an entry has no place
     * for it: what tax was charged on a sale, or which country a customer is in.
     */
    public const NOT_SAID_BY_OWN_ENTRIES = 'not_said_by_own_entries';

    /**
     * Some months of the span have no entry in the company's own books, and nobody said that there was
     * nothing to book. What they would add is not known, and it is not nought.
     */
    public const MONTHS_WITHOUT_ENTRIES = 'months_without_entries';

    /** Nobody who is asked tells it: no store, bank, carrier or platform of these companies ever said anything of it. */
    public const NO_SOURCE_TELLS_IT = 'no_source_tells_it';

    /** The books of the mirror hold nothing of these companies, because none of them is kept in Odoo. */
    public const NO_ACCOUNTS_CONNECTED = 'no_accounts_connected';

    /**
     * Why a figure is not there, said once.
     *
     * {@see self::describe()} puts the general sentence before the particular one. In a cell that is
     * the same thing twice for some reasons, so for those only the particular one is used.
     *
     * @return array{en: string, ar: string}
     */
    public static function because(Metric $figure): array
    {
        // The general sentence of these says nothing that the particular one beside it does not.
        $saidByItsDetail = in_array($figure->reason, [
            self::DATA_NOT_AVAILABLE, self::NO_RATE_RULE_IN_FORCE, self::RATE_NOT_SETTLED,
            self::RULES_DO_NOT_SETTLE_IT, self::WORKED_OUT_FROM_AN_UNKNOWN, self::NOBODY_RECORDED_IT,
            self::BOOKS_IN_SEVERAL_ACCOUNTS, self::NOT_SAID_BY_OWN_ENTRIES, self::MONTHS_WITHOUT_ENTRIES,
        ], true);

        return $saidByItsDetail && $figure->detail !== null && $figure->detailAr !== null
            ? ['en' => $figure->detail, 'ar' => $figure->detailAr]
            : self::describe((string) $figure->reason, $figure->detail, $figure->detailAr);
    }

    /** Whether it is one of the reasons, and so has a sentence of its own. */
    public static function isKnown(string $reason): bool
    {
        return in_array($reason, (new \ReflectionClass(self::class))->getConstants(), true);
    }

    /**
     * Wording shown to the owner. Deliberately plain: it says what is missing and, where
     * there is one, what would fix it.
     *
     * A detail is appended to both sentences, and when no Arabic detail is given the English one
     * is appended to the Arabic sentence as well. That is deliberate and it is not the end state.
     * Until this took the second argument, `$base['en']` got the detail and `$base['ar']` did not,
     * so an Arabic reader — the product's default reader — was told "this figure is not available"
     * with the specific cause stripped out, on the very figures where the cause is the actionable
     * part: which currency has no rate, how many subscriptions carry no amount, what would fix it
     * in Odoo. Losing the cause is worse than reading one clause in the wrong language, and a
     * mixed sentence is visible to whoever next reads the screen, where silence was not. Call
     * sites that have an Arabic sentence to give should give it.
     *
     * @return array{en: string, ar: string}
     */
    public static function describe(string $reason, ?string $detail = null, ?string $detailAr = null): array
    {
        $base = match ($reason) {
            self::MISSING_EXCHANGE_RATE => [
                'en' => 'No exchange rate is recorded for part of this period, so these amounts cannot be combined.',
                'ar' => 'لا يوجد سعر صرف مسجل لجزء من هذه الفترة، لذلك لا يمكن جمع هذه المبالغ.',
            ],
            self::DATA_NOT_AVAILABLE => [
                'en' => 'This figure needs data that is not available in your Odoo database.',
                'ar' => 'يحتاج هذا الرقم إلى بيانات غير متوفرة في قاعدة بيانات أودو لديك.',
            ],
            self::NO_COST_BASIS => [
                'en' => 'No product cost is recorded, so profit cannot be calculated.',
                'ar' => 'لا توجد تكلفة مسجلة للمنتجات، لذلك لا يمكن احتساب الربح.',
            ],
            self::NO_ORDERS => [
                'en' => 'There were no orders in this period.',
                'ar' => 'لا توجد طلبات في هذه الفترة.',
            ],
            // Deliberately says nothing about *how many* periods there are. This reason answers
            // a zero denominator wherever one turns up — a target that expects nothing yet, a
            // ratio whose bottom is nought in one group, a budget period that has not begun —
            // and only `Delta` is comparing two periods at all. The sentence used to assert the
            // comparison as a fact and then let the caller's detail contradict it in the next
            // breath: "No activity in either period. The denominator of this ratio is zero in
            // this group." `Delta` now supplies the two-period wording as its own detail.
            self::NO_ACTIVITY => [
                'en' => 'There is nothing here to measure against.',
                'ar' => 'لا يوجد هنا ما يُقاس عليه.',
            ],
            self::NEW_ACTIVITY => [
                'en' => 'New — there was nothing in the comparison period.',
                'ar' => 'جديد — لم يكن هناك نشاط في فترة المقارنة.',
            ],
            self::VALUATION_NOT_AVAILABLE => [
                'en' => 'Stock valuation is not recorded in your Odoo database.',
                'ar' => 'تقييم المخزون غير مسجل في قاعدة بيانات أودو لديك.',
            ],
            self::LINES_NOT_CLASSIFIED => [
                'en' => 'The invoice lines behind this figure record no kind of line, so a sale '
                    .'cannot be told from the cost of that sale. A reconciliation of the invoice '
                    .'lines settles it.',
                'ar' => 'سطور الفواتير التي خلف هذا الرقم لا تسجّل نوع السطر، فلا يمكن تمييز البيع '
                    .'من تكلفته. ومطابقة سطور الفواتير تحسم ذلك.',
            ],
            self::ACCOUNTS_NOT_CLASSIFIED => [
                'en' => 'Your chart of accounts does not classify the accounts this figure needs.',
                'ar' => 'شجرة الحسابات لديك لا تصنّف الحسابات التي يحتاجها هذا الرقم.',
            ],
            self::RESULT_TOO_LARGE => [
                'en' => 'This grouping produces more rows than can be totalled at once. Choose a coarser time grain, a narrower period, or fewer groupings.',
                'ar' => 'ينتج عن هذا التجميع صفوف أكثر مما يمكن جمعه دفعة واحدة. اختر فترة زمنية أخشن، أو مدة أضيق، أو عدداً أقل من التجميعات.',
            ],
            self::INSUFFICIENT_HISTORY => [
                'en' => 'There is not enough history behind this period to say anything reliable.',
                'ar' => 'لا يوجد تاريخ كافٍ خلف هذه الفترة لقول شيء موثوق.',
            ],
            self::DIMENSION_NOT_AVAILABLE => [
                'en' => 'The field this grouping needs is not imported from Odoo.',
                'ar' => 'الحقل الذي يحتاجه هذا التجميع غير مستورد من أودو.',
            ],
            self::NO_SUBSCRIPTION_SOURCE => [
                'en' => 'No subscription records were found in this Odoo database, so recurring revenue cannot be measured from it.',
                'ar' => 'لم يُعثر على سجلات اشتراكات في قاعدة بيانات أودو هذه، لذلك لا يمكن قياس الإيراد المتكرر منها.',
            ],
            self::NO_COMPANY_IN_SCOPE => [
                'en' => 'No company is selected.',
                'ar' => 'لم يتم اختيار أي شركة.',
            ],
            self::NOT_PERMITTED => [
                'en' => 'You do not have permission to see this figure.',
                'ar' => 'ليس لديك صلاحية لعرض هذا الرقم.',
            ],
            self::NEVER_SYNCED => [
                'en' => 'This data has not been synchronised from Odoo yet.',
                'ar' => 'لم تتم مزامنة هذه البيانات من أودو بعد.',
            ],
            self::BEFORE_COVERAGE => [
                'en' => 'The imported history does not reach back to this period.',
                'ar' => 'لا يمتد التاريخ المستورد إلى هذه الفترة.',
            ],
            self::NO_TARGET_SET => [
                'en' => 'No target has been set for this period.',
                'ar' => 'لم يتم تحديد هدف لهذه الفترة.',
            ],
            self::UNITS_DO_NOT_CONVERT => [
                'en' => 'These quantities are recorded in units that cannot be converted into one another, so they are not added together.',
                'ar' => 'هذه الكميات مسجَّلة بوحدات قياس لا يمكن تحويل بعضها إلى بعض، لذلك لا تُجمع معاً.',
            ],
            self::MEASURED_IN_POINTS => [
                'en' => 'This figure is a percentage, so its change is shown in percentage points.',
                'ar' => 'هذا الرقم نسبة مئوية، لذلك يُعرض تغيّره بنقاط مئوية.',
            ],
            self::RECURRING_AMOUNT_NOT_RECORDED => [
                'en' => 'This Odoo database keeps the subscriptions but records no monthly amount against them, so recurring revenue cannot be measured from it.',
                'ar' => 'تحتفظ قاعدة بيانات أودو هذه بالاشتراكات لكنها لا تسجّل مبلغاً شهرياً مقابلها، لذلك لا يمكن قياس الإيراد المتكرر منها.',
            ],
            self::NO_LEGAL_COVERAGE => [
                'en' => 'No compliance pack covers the jurisdictions in scope, so compliance is unknown rather than complete.',
                'ar' => 'لا توجد حزمة امتثال تغطي النطاقات القضائية المختارة، لذلك الامتثال غير معروف وليس مكتملاً.',
            ],
            self::NO_OBLIGATIONS_ON_RECORD => [
                'en' => 'No obligations have been worked out for this scope yet, so there is nothing to measure compliance against.',
                'ar' => 'لم تُستخرج أي التزامات لهذا النطاق بعد، لذلك لا يوجد ما يُقاس عليه الامتثال.',
            ],
            self::NOT_YET_MEASURED => [
                'en' => 'This figure is not measured yet. It is left empty rather than shown as a zero, which would read as a measurement.',
                'ar' => 'لا يُحتسب هذا الرقم بعد. يُترك فارغاً بدل عرضه صفراً، لأن الصفر يُقرأ على أنه قياس.',
            ],
            self::NO_LOSS_RELIEF_RULE_IN_FORCE => [
                'en' => 'No approved loss relief rule states how long a loss may be carried or how much of a profit it may absorb in this jurisdiction over this period, so the schedule stops rather than assume either. A missing expiry is not the same as no expiry.',
                'ar' => 'لا توجد قاعدة معتمدة لترحيل الخسائر تنصّ على مدّة ترحيل الخسارة ولا على نسبة الربح التي تستوعبها في هذه الولاية خلال هذه الفترة، فيتوقّف الجدول بدل افتراض أيٍّ منهما. وغياب أمد الانقضاء ليس كعدم وجوده.',
            ],
            self::LOSS_RELIEF_NOT_SETTLED => [
                'en' => 'The approved loss relief rules for this tax disagree, or whether one applies to this entity cannot be settled from what is recorded, so the schedule stops there. No rule is chosen on the business’s behalf.',
                'ar' => 'القواعد المعتمدة لترحيل خسائر هذه الضريبة متعارضة، أو يتعذّر من السجلات حسم انطباق إحداها على هذا الكيان، فيتوقّف الجدول عندها. ولا تُختار قاعدة نيابةً عن المنشأة.',
            ],
            self::TAXABLE_RESULT_NOT_RECORDED => [
                'en' => 'No approved taxable result covers part of this span, so what was carried through it is unknown. It is not taken as nought: a loss or a profit nobody recorded changes every balance after it.',
                'ar' => 'لا توجد نتيجة خاضعة للضريبة معتمدة عن جزء من هذه المدة، فما رُحِّل خلالها غير معروف. ولا يُعدّ صفراً، لأن خسارةً أو ربحاً لم يُسجَّل يغيّر كل رصيد بعده.',
            ],
            self::NO_CREDIT_ON_REGISTER => [
                'en' => 'No approved credit against this tax is on the register for this period, so none is applied. That means nothing has been recorded, not that nothing could be claimed.',
                'ar' => 'لا يوجد في السجل ائتمان ضريبي معتمد على هذه الضريبة لهذه الفترة، فلا يُطبَّق شيء. وهذا يعني أنه لم يُسجَّل شيء، لا أنه لا يمكن المطالبة بشيء.',
            ],
            self::NO_RATE_RULE_IN_FORCE => [
                'en' => 'No approved rule states a rate for this tax over this period, so nothing is estimated. The tax actually recorded is shown on its own.',
                'ar' => 'لا توجد قاعدة معتمدة تنصّ على نسبة لهذه الضريبة في هذه الفترة، فلا يُقدَّر شيء. وتُعرض الضريبة المسجَّلة فعلاً وحدها.',
            ],
            self::NOTHING_TO_COMPARE => [
                'en' => 'One side of this comparison is not available, so there is no difference to state.',
                'ar' => 'أحد طرفي هذه المقارنة غير متاح، فلا يمكن بيان الفرق.',
            ],
            self::RATE_NOT_SETTLED => [
                'en' => 'Which approved rate these sales fall under was not settled from the records, so nothing is estimated for them. No rate is chosen on their behalf.',
                'ar' => 'لم تُحدَّد من السجلات النسبة المعتمدة التي تخضع لها هذه المبيعات، فلا يُقدَّر لها شيء. ولا تُختار عنها نسبة.',
            ],
            self::BASE_NOT_MIRRORED => [
                'en' => 'This platform holds no records of the kind this figure is measured on, so it cannot be worked out from any period. The rules may still be in force; what is missing is the base, not the law.',
                'ar' => 'لا تحتفظ هذه المنصة بسجلات من النوع الذي يُقاس عليه هذا الرقم، فلا يمكن استخراجه من أي فترة. وقد تكون القواعد سارية؛ فالناقص هو الوعاء لا الحكم.',
            ],
            self::TAX_LINES_NOT_MIRRORED => [
                'en' => 'Some documents of this period charged tax in Odoo and their tax lines have not been copied here, so the tax posted is not known in full and no part of it is shown as the whole. Synchronising the invoice taxes again settles it.',
                'ar' => 'حُمِّلت ضريبة في أودو على بعض مستندات هذه الفترة ولم تُنسخ سطورها الضريبية إلى هنا، فالضريبة المرحَّلة غير معروفة كاملةً، ولا يُعرض جزء منها على أنه الكل. وتُحسم بمزامنة ضرائب الفواتير من جديد.',
            ],
            self::RULES_DO_NOT_SETTLE_IT => [
                'en' => 'The approved rules do not settle this figure, and none is chosen on the business’s behalf.',
                'ar' => 'لا تحسم القواعد المعتمدة هذا الرقم، ولا تُختار قاعدة نيابةً عن المنشأة.',
            ],
            self::WORKED_OUT_FROM_AN_UNKNOWN => [
                'en' => 'A figure this one is worked out from is not known, so this one is not either.',
                'ar' => 'أحد الأرقام التي يُحتسب منها هذا الرقم غير معروف، فهو غير معروف كذلك.',
            ],
            self::NOBODY_RECORDED_IT => [
                'en' => 'Nobody has recorded this here yet, so it is left empty and not read as nought.',
                'ar' => 'لم يسجّل أحد هذا هنا بعد، فيُترك فارغاً ولا يُقرأ صفراً.',
            ],
            self::FINANCIAL_YEAR_NOT_RECORDED => [
                'en' => 'Nobody has recorded when this company\'s financial year opens, so a figure for the year has no first day. Record it on the company\'s page and the figure appears.',
                'ar' => 'لم يدوّن أحد متى تبدأ السنة المالية لهذه الشركة، فلا أول يوم لأي رقم عن السنة. دوّنه في صفحة الشركة ليظهر الرقم.',
            ],
            self::NO_REGISTRATION_ON_RECORD => [
                'en' => 'No registration for this tax is on record, and nothing here says the business is not registered.',
                'ar' => 'لا يوجد في السجل تسجيل لهذه الضريبة، ولا شيء هنا يقول إن المنشأة غير مسجَّلة.',
            ],
            self::TAXES_NOT_SORTED => [
                'en' => 'Some taxes have not been placed on a line of the return, so what they are is not known.',
                'ar' => 'لم توضع بعض الضرائب في بند من بنود الإقرار، فلا يُعرف ما هي.',
            ],
            self::BOOKS_IN_SEVERAL_ACCOUNTS => [
                'en' => 'These books are kept in more than one Odoo account, and amounts from different accounts are not added together.',
                'ar' => 'هذه الدفاتر في أكثر من حساب على أودو، ولا تُجمع مبالغ حسابات مختلفة معاً.',
            ],
            self::NOT_SAID_BY_OWN_ENTRIES => [
                'en' => 'These figures would come out of the entries of the company\'s own books, and an entry does not say this.',
                'ar' => 'كان هذا الرقم سيُستخرج من قيود دفاتر الشركة نفسها، والقيد لا يذكر هذا.',
            ],
            self::NO_SOURCE_TELLS_IT => [
                'en' => 'No connected source of these companies tells anything of this.',
                'ar' => 'لا يوجد مصدر متصل لهذه الشركات يذكر شيئاً عن هذا.',
            ],
            self::NO_ACCOUNTS_CONNECTED => [
                'en' => 'This company is not kept in Odoo here, so nothing of its accounting, tax or compliance is known from the books.',
                'ar' => 'هذه الشركة غير مرتبطة بأودو هنا، فلا يُعرف من الدفاتر شيء عن محاسبتها أو ضريبتها أو امتثالها.',
            ],
            self::MONTHS_WITHOUT_ENTRIES => [
                'en' => 'The entries of the company\'s own books say nothing of some of these months, so what the whole comes to is not known.',
                'ar' => 'لا تذكر قيود دفاتر الشركة نفسها شيئاً عن بعض هذه الأشهر، فلا يُعرف كم يبلغ المجموع.',
            ],
            default => [
                'en' => 'This figure is not available.',
                'ar' => 'هذا الرقم غير متوفر.',
            ],
        };

        if ($detail !== null && $detail !== '') {
            $base['en'] .= ' '.$detail;
        }

        $arabic = $detailAr !== null && $detailAr !== '' ? $detailAr : $detail;

        if ($arabic !== null && $arabic !== '') {
            $base['ar'] .= ' '.$arabic;
        }

        return $base;
    }
}
