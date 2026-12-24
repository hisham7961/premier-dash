<?php

declare(strict_types=1);

namespace App\Domain\Odoo;

use App\Models\OdooCapability;

/**
 * Which Odoo models we read, which fields we want, and which of those are optional.
 *
 * `required` fields must exist or the model cannot be synchronised — the owner sees a clear
 * message naming the field. `optional` fields are capability-detected: when the Odoo
 * database does not expose one (module not installed, field renamed in 19, or the
 * integration user cannot read it) the dependent feature is disabled gracefully rather than
 * showing a fabricated value.
 *
 * Names are those of the newest release, with the older ones beside them. Which release uses which,
 * for a field and for a model, is said in {@see ReleaseNames}, and a required field that stands under
 * an older name is not missing.
 *
 * Field names are verified against the connected database at runtime by
 * `odoo:discover`, which calls fields_get and stores the result in odoo_capabilities.
 * Nothing here is assumed to be present.
 */
final class ModelRegistry
{
    /**
     * @return array<string, array{
     *     required: list<string>,
     *     optional: list<string>,
     *     order: string,
     *     tier: string,
     *     company_field: ?string,
     *     company_dependent?: list<string>,
     *     per_company_context?: bool,
     *     module?: string,
     *     may_be_left_out?: bool,
     *     only_without?: array<string, string>,
     * }>
     */
    public static function all(): array
    {
        return [
            // Not mirrored: read once by the version probe, and registered here because the
            // transport refuses any model this list does not name. Its ACL in Odoo is
            // restricted to the system group, so a correctly-minimal integration user will
            // be refused — which is handled, and means the connection test reports the
            // version as unknown rather than failing.
            'ir.module.module' => [
                'required' => ['id', 'name'],
                'optional' => ['latest_version', 'state'],
                'order' => 'id asc',
                'tier' => 'probe',
                'company_field' => null,
            ],
            'res.company' => [
                'required' => ['id', 'name', 'currency_id'],
                /*
                 * `logo` was here and is gone. It fetched a base64 image on every company read
                 * and `CompanyMapper` discarded it — the mirror has no column to put it in, and
                 * `companies.logo_path`, which the first migration batch created for it, was
                 * dropped by `2026_12_28_090000_four_image_columns_no_writer_was_ever_built_for`
                 * along with the other three. If V4 mirrors images, this comes back with a
                 * mapper, a disk and a retention story beside it.
                 */
                'optional' => ['country_id', 'parent_id', 'vat', 'email', 'phone', 'sequence', 'active', 'write_date'],
                'order' => 'id asc',
                'tier' => 'core',
                'company_field' => 'id',
            ],
            'res.currency' => [
                'required' => ['id', 'name'],
                'optional' => ['symbol', 'decimal_places', 'rounding', 'position', 'active', 'full_name', 'write_date'],
                'order' => 'id asc',
                'tier' => 'core',
                'company_field' => null,
            ],
            'res.currency.rate' => [
                'required' => ['id', 'currency_id', 'name'],
                // Odoo has moved between `rate` / `inverse_company_rate` / `company_rate`
                // across versions, so all variants are optional and probed.
                'optional' => ['rate', 'company_rate', 'inverse_company_rate', 'company_id', 'write_date'],
                'order' => 'name asc, id asc',
                'tier' => 'core',
                'company_field' => 'company_id',
            ],
            'res.partner' => [
                'required' => ['id', 'name'],
                'optional' => [
                    'display_name', 'commercial_partner_id', 'parent_id', 'company_id', 'is_company',
                    'customer_rank', 'supplier_rank', 'email', 'phone', 'mobile', 'vat',
                    'street', 'street2', 'city', 'state_id', 'zip', 'country_id', 'lang',
                    'active', 'create_date', 'write_date',
                ],
                'order' => 'write_date asc, id asc',
                'tier' => 'master',
                'company_field' => 'company_id',
            ],
            'uom.uom' => [
                'required' => ['id', 'name'],
                // Two schemes, and the database decides which one answers (capability
                // discovery drops whichever is absent):
                //  - up to 18.0: `category_id` makes units comparable, `factor` is the
                //    reference-per-unit ratio and `factor_inv` its inverse, `uom_type` marks
                //    the reference unit;
                //  - 19.0 removed all four (and `uom.category` itself). A unit is defined
                //    against `relative_uom_id` by `relative_factor`, `factor` became the
                //    unit's size in the ROOT unit of its tree (the inverse of the old
                //    meaning), and `parent_path` names that tree.
                // Every one is optional: a unit without a usable ratio is mirrored as
                // unconvertible rather than failing the sync.
                'optional' => [
                    'category_id', 'factor', 'factor_inv', 'uom_type',
                    'relative_uom_id', 'relative_factor', 'parent_path',
                    'rounding', 'active', 'write_date',
                ],
                'order' => 'id asc',
                'tier' => 'master',
                'company_field' => null,
            ],
            /*
             * The plans behind Odoo 17-and-newer subscriptions, mirrored (V3 §17).
             *
             * A plan is what says how often a subscription bills, and monthly recurring revenue
             * cannot be worked out without it: `BillingPeriod` reads `billing_period_unit` and
             * `billing_period_value` from here. It is master data — a handful of rows, shared by
             * every company on the database, changed rarely — so it syncs with the other masters,
             * before the orders that point at it.
             *
             * `module` says which Odoo module brings it. The model is absent from a database
             * without that module, and `SyncRunner` already handles that: the step is reported
             * skipped, with the model named, rather than failed. The marker exists so the
             * architecture tests know the Odoo 19 fixture — a base install, with no enterprise
             * subscription module in it — cannot be expected to contain this model's fields.
             */
            'sale.subscription.plan' => [
                'required' => ['id', 'name'],
                'optional' => ['billing_period_value', 'billing_period_unit', 'auto_close_limit', 'user_closable', 'active', 'write_date'],
                'order' => 'id asc',
                'tier' => 'master',
                'company_field' => null,
                'module' => 'sale_subscription',
            ],
            'product.category' => [
                'required' => ['id', 'name'],
                // `active` because `ProductCategoryMapper` writes the column from it. Standard
                // Odoo does not expose it on this model, which is why it is optional: where it
                // is absent nothing is asked for and the mapper's own default of active stands,
                // and where a database does carry it an archived category is mirrored as one
                // rather than read as active because the field was never requested.
                'optional' => ['complete_name', 'parent_id', 'active', 'write_date'],
                'order' => 'id asc',
                'tier' => 'master',
                'company_field' => null,
            ],
            'product.product' => [
                'required' => ['id', 'name'],
                'optional' => [
                    'product_tmpl_id', 'default_code', 'barcode', 'categ_id', 'company_id',
                    'type', 'is_storable', 'uom_id', 'lst_price', 'list_price', 'standard_price',
                    'currency_id', 'active', 'product_template_attribute_value_ids', 'write_date',
                ],
                'order' => 'write_date asc, id asc',
                'tier' => 'master',
                'company_field' => 'company_id',
                // Odoo answers a company-dependent field from allowed_company_ids[0], so
                // reading these for several companies at once returns the FIRST company's
                // value for all of them. The sync reads them again, once per company.
                'company_dependent' => ['standard_price'],
            ],
            'product.template' => [
                'required' => ['id', 'name'],
                'optional' => ['default_code', 'barcode', 'categ_id', 'company_id', 'type', 'list_price', 'standard_price', 'active', 'write_date'],
                'order' => 'write_date asc, id asc',
                'tier' => 'master',
                'company_field' => 'company_id',
                'company_dependent' => ['standard_price'],
            ],
            'sale.order' => [
                'required' => ['id', 'name', 'company_id', 'partner_id', 'date_order', 'state', 'currency_id', 'amount_total'],
                'optional' => [
                    'amount_untaxed', 'amount_tax', 'invoice_status', 'delivery_status',
                    'commitment_date', 'user_id', 'team_id', 'client_order_ref', 'note',
                    'partner_invoice_id', 'create_date', 'write_date',
                    /*
                     * Subscriptions, on the shape Odoo 17 and newer use (V3 §17).
                     *
                     * From 17.0 a subscription is not a model of its own: it is a `sale.order`
                     * that says it is one. The fields arrive with the enterprise
                     * `sale_subscription` module, so a community database — and an enterprise
                     * one without the Subscriptions app — has none of them, which is why every
                     * one is optional. `CapabilityDiscovery::fieldsFor` asks for a field only
                     * when `fields_get` returned it, so the request made of a database without
                     * the module is byte-for-byte the request made before this existed, and the
                     * mirror's subscription columns stay null rather than false.
                     *
                     * `recurrence_id` is 16.4's name for what 17.0 renamed `plan_id` (the model
                     * behind it was `sale.temporal.recurrence`, renamed `sale.subscription.plan`
                     * in the same release). Both are listed and probed, as with
                     * `product_uom_id`/`product_uom` on the lines, so one mirror serves both.
                     */
                    'is_subscription', 'subscription_state', 'plan_id', 'recurrence_id',
                    'recurring_monthly', 'next_invoice_date', 'start_date', 'end_date',
                    'first_contract_date',
                    /*
                     * The order a renewal came from — Odoo labels `subscription_id` "Parent
                     * Contract". Odoo's renewal flow raises a SUCCESSOR order and moves the
                     * predecessor to `5_renewed`, so without this link the bridge cannot tell
                     * revenue that moved from revenue that left and reports a renewed month as
                     * total churn. See
                     * `2026_12_26_090000_mirror_the_parent_contract_a_renewal_came_from` for how
                     * the field name was established, and `SubscriptionMovement::bridge()` for
                     * what is done with it. Optional like the rest, so a database without the
                     * module is asked for nothing new.
                     */
                    'subscription_id',
                ],
                'order' => 'write_date asc, id asc',
                'tier' => 'transaction',
                'company_field' => 'company_id',
            ],
            'sale.order.line' => [
                'required' => ['id', 'order_id', 'company_id', 'product_uom_qty', 'price_subtotal'],
                'optional' => [
                    'product_id', 'name', 'qty_delivered', 'qty_invoiced', 'price_unit',
                    'discount', 'price_total', 'price_tax', 'currency_id', 'sequence',
                    'display_type', 'purchase_price', 'margin', 'write_date',
                    // The unit this line was written in, which is not always the product's
                    // default. Odoo 19 renamed the field from `product_uom` to
                    // `product_uom_id`; both are probed and the mapper reads whichever came
                    // back, so one mirror serves both versions.
                    'product_uom_id', 'product_uom',
                    // Whether this line is a down payment and not goods. It belongs to the sales app, and
                    // an instance without it is not asked: the lines then say that nobody answered.
                    'is_downpayment',
                ],
                'order' => 'write_date asc, id asc',
                'tier' => 'transaction',
                'company_field' => 'company_id',
            ],
            'account.account' => [
                'required' => ['id', 'code', 'name', 'account_type'],
                // 18.0 replaced `company_id` with the many2many `company_ids` (a chart can be
                // shared), and 19.0 replaced `deprecated` with `active`. Both pairs are probed.
                // Up to 15.0 the kind is a record of its own behind `user_type_id`, with
                // `internal_type` beside it: see AccountKind.
                'optional' => ['company_id', 'company_ids', 'internal_group', 'user_type_id', 'internal_type', 'reconcile', 'deprecated', 'active', 'currency_id', 'write_date'],
                'order' => 'id asc',
                'tier' => 'core',
                'company_field' => 'company_id',
                // `code` is computed in the context of `env.company.root_id` — the FIRST of
                // allowed_company_ids. Read for three independent companies at once, an
                // account of the second or third company comes back with the first one's
                // (usually empty) code. Read one company at a time instead.
                'per_company_context' => true,
            ],
            'account.journal' => [
                'required' => ['id', 'name', 'type', 'company_id'],
                'optional' => ['code', 'currency_id', 'default_account_id', 'active', 'write_date'],
                'order' => 'id asc',
                'tier' => 'core',
                'company_field' => 'company_id',
            ],
            'account.tax.group' => [
                'required' => ['id', 'name'],
                // Up to 16.0 a group belongs to no company but to all of them.
                'optional' => ['company_id', 'sequence', 'country_id', 'country_code', 'write_date'],
                'order' => 'id asc',
                'tier' => 'core',
                'company_field' => 'company_id',
            ],
            'account.tax' => [
                'required' => ['id', 'name', 'company_id', 'amount_type', 'type_tax_use'],
                'optional' => [
                    'amount', 'tax_group_id', 'invoice_label', 'tax_scope', 'active',
                    'sequence', 'country_id', 'country_code', 'include_base_amount',
                    // Odoo 19 computes `price_include` from the tax's own override and the
                    // company default. Both are read: an instance that serves neither leaves
                    // the question open rather than being answered as "excluded".
                    'price_include', 'price_include_override',
                    // The label on an invoice, up to 16.0. The same name has meant a longer text
                    // since, which nothing here reads.
                    'description',
                    'write_date',
                ],
                'only_without' => ['description' => 'invoice_label'],
                'order' => 'id asc',
                'tier' => 'core',
                'company_field' => 'company_id',
            ],
            'account.fiscal.position' => [
                'required' => ['id', 'name', 'company_id'],
                'optional' => [
                    'country_id', 'country_code', 'foreign_vat', 'auto_apply',
                    'vat_required', 'active', 'sequence', 'write_date',
                ],
                'order' => 'id asc',
                'tier' => 'core',
                'company_field' => 'company_id',
            ],
            'account.move' => [
                'required' => ['id', 'company_id', 'move_type', 'state', 'date', 'currency_id'],
                'optional' => [
                    'name', 'payment_state', 'partner_id', 'commercial_partner_id',
                    'invoice_date', 'invoice_date_due', 'amount_untaxed', 'amount_tax',
                    'amount_total', 'amount_residual', 'amount_untaxed_signed',
                    'amount_total_signed', 'amount_residual_signed', 'journal_id',
                    'invoice_origin', 'ref', 'reversed_entry_id', 'invoice_user_id',
                    'fiscal_position_id',
                    'create_date', 'write_date',
                ],
                'order' => 'write_date asc, id asc',
                'tier' => 'transaction',
                'company_field' => 'company_id',
            ],
            'account.move.line' => [
                'required' => ['id', 'move_id', 'company_id', 'account_id', 'date', 'debit', 'credit', 'balance'],
                'optional' => [
                    'name', 'move_name', 'move_type', 'parent_state', 'journal_id',
                    'partner_id', 'product_id', 'date_maturity', 'amount_currency',
                    'currency_id', 'company_currency_id', 'amount_residual',
                    'amount_residual_currency', 'full_reconcile_id', 'matching_number',
                    'reconciled', 'account_type', 'display_type', 'write_date',
                    // Up to 15.0 the only field that tells the cost of a sale from the sale itself.
                    'exclude_from_invoice_tab',
                    // Document-line figures. The ledger half of this model does not use
                    // them, but `invoice_items` is mapped from the same model and reads all
                    // five: without them Odoo simply omits the keys and every mirrored
                    // invoice line was written with a quantity and a price of zero.
                    'quantity', 'price_unit', 'discount', 'price_subtotal', 'price_total',
                    // The tax half. `tax_ids` says which taxes applied to a product line;
                    // `tax_line_id` marks a line that *is* a tax, and carries the base and
                    // amount Odoo actually posted for it.
                    'tax_ids', 'tax_line_id', 'tax_group_id', 'tax_base_amount',
                    // Which part of a tax the line is, where the tax is shared out between accounts or
                    // the buyer owes it, because every part names the whole base. The second is there up
                    // to Odoo 18, and says that a base is written the way the document reads.
                    'tax_repartition_line_id', 'tax_tag_invert',
                    // The invoice line's own unit, for the same reason as sale.order.line. It is
                    // `product_uom_id` in every release read; the other two are asked for where a
                    // database has them all the same.
                    'product_uom_id', 'product_uom',
                    'product_uom_qty',
                    // Whether Odoo calls this line a down payment. A deposit is an ordinary
                    // `display_type = 'product'` line at quantity 1 against a deposit service
                    // product, so nothing else on the line tells it from a carton — and the
                    // quantity measures have to tell them apart. Optional: Odoo has it on an
                    // invoice line from release 16 on, where the sales app is installed. An
                    // instance without it is not asked, the column stays null, the Data Quality
                    // Center reports those rows as unverified, and every quantity that counts
                    // them says that it is an estimate.
                    'is_downpayment',
                ],
                'order' => 'write_date asc, id asc',
                'tier' => 'transaction',
                'company_field' => 'company_id',
            ],
            'account.payment' => [
                'required' => ['id', 'company_id', 'amount', 'currency_id', 'state'],
                // Odoo tells you an internal transfer apart differently either side of
                // 18.0: `is_internal_transfer` was a stored boolean up to 17.0 and removed
                // in 18.0, and 18.0/19.0 leave only the cross reference between the two
                // halves of the pair. Both are listed and probed, as with the currency rate
                // fields above, so the deployment decides which one answers. Reading
                // neither leaves the status unknown rather than false — see PaymentMapper.
                'optional' => [
                    'name', 'payment_type', 'partner_type', 'partner_id', 'date',
                    'journal_id', 'move_id', 'is_internal_transfer',
                    'paired_internal_transfer_payment_id', 'is_reconciled',
                    'memo', 'ref', 'write_date',
                ],
                'order' => 'write_date asc, id asc',
                'tier' => 'transaction',
                'company_field' => 'company_id',
            ],
            'account.partial.reconcile' => [
                'required' => ['id', 'debit_move_id', 'credit_move_id', 'amount'],
                'optional' => ['company_id', 'max_date', 'full_reconcile_id', 'debit_amount_currency', 'credit_amount_currency', 'credit_currency_id', 'write_date'],
                'order' => 'id asc',
                'tier' => 'transaction',
                'company_field' => 'company_id',
            ],

            /*
             * What the bank recorded, for the one comparison the ledger cannot make with itself.
             *
             * The names are the same in Odoo 17, 18 and 19. The payer, the number of their account and
             * the words on the line are not asked for: the comparison does not need them, and nobody
             * has decided who may read them. That goes for the number and the reference of a statement
             * too, which an import often fills with an account number.
             */
            'account.bank.statement' => [
                'required' => ['id', 'journal_id', 'company_id', 'balance_start', 'balance_end_real'],
                'optional' => ['date', 'first_line_index', 'currency_id', 'balance_end', 'write_date'],
                'order' => 'write_date asc, id asc',
                'tier' => 'transaction',
                'company_field' => 'company_id',
                'may_be_left_out' => true,
            ],
            'account.bank.statement.line' => [
                'required' => ['id', 'journal_id', 'company_id', 'date', 'amount', 'is_reconciled'],
                'optional' => [
                    'move_id', 'statement_id', 'internal_index', 'currency_id',
                    'foreign_currency_id', 'amount_currency', 'amount_residual', 'write_date',
                ],
                'order' => 'write_date asc, id asc',
                'tier' => 'transaction',
                'company_field' => 'company_id',
                'may_be_left_out' => true,
            ],
            /*
             * That a file hangs on a record, and on which. Never its name, its type or its contents.
             *
             * There is no company field to narrow by: the one Odoo keeps here is the company of whoever
             * uploaded the file. The mapper takes the company from the document instead.
             */
            'ir.attachment' => [
                'required' => ['id', 'res_model', 'res_id', 'res_field'],
                'optional' => ['create_date', 'write_date'],
                'order' => 'write_date asc, id asc',
                'tier' => 'transaction',
                'company_field' => null,
                'may_be_left_out' => true,
            ],
            'stock.warehouse' => [
                'required' => ['id', 'name', 'company_id'],
                'optional' => ['code', 'view_location_id', 'lot_stock_id', 'active', 'write_date'],
                'order' => 'id asc',
                'tier' => 'inventory',
                'company_field' => 'company_id',
            ],
            'stock.location' => [
                'required' => ['id', 'name', 'usage'],
                'optional' => ['complete_name', 'location_id', 'warehouse_id', 'company_id', 'active', 'write_date'],
                'order' => 'id asc',
                'tier' => 'inventory',
                'company_field' => 'company_id',
            ],
            'stock.quant' => [
                'required' => ['id', 'product_id', 'location_id', 'quantity'],
                'optional' => [
                    'company_id', 'reserved_quantity', 'available_quantity', 'lot_id',
                    'warehouse_id', 'inventory_date', 'value', 'currency_id', 'write_date',
                    // The counted quantity from a physical count. `QuantMapper` has always
                    // written a column from it and it was never requested, so the column was
                    // null on every row ever mirrored — a schema promising data it never
                    // receives, which reads as "Odoo reports no counted quantity" rather than
                    // "we never asked". Optional, so a database that does not expose it is
                    // simply not asked, which is what made this safe to add.
                    'inventory_quantity',
                ],
                'order' => 'write_date asc, id asc',
                'tier' => 'inventory',
                'company_field' => 'company_id',
            ],
            'stock.lot' => [
                'required' => ['id', 'name'],
                'optional' => ['product_id', 'company_id', 'expiration_date', 'removal_date', 'product_qty', 'write_date'],
                'order' => 'id asc',
                'tier' => 'inventory',
                'company_field' => 'company_id',
            ],
            'stock.picking' => [
                'required' => ['id', 'name', 'company_id', 'state'],
                'optional' => ['partner_id', 'picking_type_code', 'scheduled_date', 'date_done', 'origin', 'sale_id', 'purchase_id', 'write_date'],
                'order' => 'write_date asc, id asc',
                'tier' => 'inventory',
                'company_field' => 'company_id',
            ],
            'stock.move' => [
                'required' => ['id', 'product_id', 'company_id', 'state', 'date'],
                'optional' => [
                    'reference', 'quantity', 'product_uom_qty', 'location_id',
                    'location_dest_id', 'picking_id', 'origin', 'partner_id',
                    'origin_returned_move_id', 'write_date',
                    // What was moved, up to 16.0.
                    'quantity_done',
                    // The unit: the first name up to 19.0, the second from 20.0.
                    'product_uom', 'uom_id', 'product_uom_id',
                ],
                'order' => 'write_date asc, id asc',
                'tier' => 'inventory',
                'company_field' => 'company_id',
            ],
            'purchase.order' => [
                'required' => ['id', 'name', 'company_id', 'partner_id', 'date_order', 'state', 'currency_id', 'amount_total'],
                'optional' => ['amount_untaxed', 'amount_tax', 'invoice_status', 'receipt_status', 'date_approve', 'date_planned', 'user_id', 'partner_ref', 'create_date', 'write_date'],
                'order' => 'write_date asc, id asc',
                'tier' => 'transaction',
                'company_field' => 'company_id',
            ],
            'purchase.order.line' => [
                'required' => ['id', 'order_id', 'company_id', 'product_qty', 'price_subtotal'],
                'optional' => ['product_id', 'name', 'qty_received', 'qty_invoiced', 'price_unit', 'discount', 'price_total', 'price_tax', 'currency_id', 'date_planned', 'display_type', 'write_date',
                    // Three names for one unit: up to 18.0, in 19.0, and from 20.0.
                    'product_uom', 'product_uom_id', 'uom_id'],
                'order' => 'write_date asc, id asc',
                'tier' => 'transaction',
                'company_field' => 'company_id',
            ],

            /*
             * Asked about, and deliberately not mirrored.
             *
             * Registered so the subscription probe may ask whether they exist at all: the
             * transport refuses any model this list does not name, and §17 requires the source
             * to be *discovered* rather than assumed. `sale.subscription` and
             * `sale.subscription.template` are the Odoo 16-and-older enterprise shape; the two
             * `contract.*` models belong to the community `contract` module. A database that has
             * none answers every one of these with a 404, recorded as an answer rather than
             * treated as a failure. Required fields are kept to `id` and `name` deliberately:
             * this probe asks whether the model is there, and a field rename between versions
             * must not make the answer "no".
             *
             * The mirror reads the 17-and-newer shape and only that one — `sale.order` carrying
             * `is_subscription`, with `sale.subscription.plan` beside it in the master tier.
             * These four stay here because the fields below cannot be checked against anything:
             * `sale_subscription` is an enterprise module and is not in the public Odoo source,
             * the contract module's field names move between its own releases, and §58 forbids
             * inventing an Odoo capability. A database on one of these shapes is told, in
             * `SubscriptionAvailability`'s own words, which shape it has and that this platform
             * does not read it — which is a different sentence from "you have no subscriptions",
             * and the one that is true.
             */
            'sale.subscription' => [
                'required' => ['id', 'name'],
                'optional' => [
                    'company_id', 'partner_id', 'currency_id', 'code', 'stage_id', 'stage_category',
                    'date_start', 'date', 'next_invoice_date', 'recurring_total', 'recurring_monthly',
                    'recurring_rule_type', 'recurring_interval', 'template_id', 'pricelist_id',
                    'to_renew', 'close_reason_id', 'create_date', 'write_date',
                ],
                'order' => 'write_date asc, id asc',
                'tier' => 'discovery',
                'company_field' => 'company_id',
            ],
            'sale.subscription.template' => [
                'required' => ['id', 'name'],
                'optional' => ['code', 'recurring_rule_type', 'recurring_rule_count', 'recurring_interval', 'active', 'write_date'],
                'order' => 'id asc',
                'tier' => 'discovery',
                'company_field' => null,
            ],
            'contract.contract' => [
                'required' => ['id', 'name'],
                'optional' => [
                    'company_id', 'partner_id', 'currency_id', 'contract_type', 'date_start', 'date_end',
                    'recurring_next_date', 'active', 'create_date', 'write_date',
                ],
                'order' => 'write_date asc, id asc',
                'tier' => 'discovery',
                'company_field' => 'company_id',
            ],
            'contract.line' => [
                'required' => ['id', 'contract_id'],
                'optional' => [
                    'product_id', 'name', 'quantity', 'price_unit', 'price_subtotal', 'discount',
                    'recurring_rule_type', 'recurring_interval', 'recurring_next_date',
                    'date_start', 'date_end', 'company_id', 'write_date',
                ],
                'order' => 'write_date asc, id asc',
                'tier' => 'discovery',
                'company_field' => 'company_id',
            ],
        ];
    }

    /**
     * What is asked of a model, whichever of its names is given.
     *
     * @return array{required:list<string>, optional:list<string>, order:string, tier:string, company_field:?string, company_dependent?:list<string>, per_company_context?:bool, module?:string, may_be_left_out?:bool, only_without?:array<string, string>}|null
     */
    public static function get(string $model): ?array
    {
        return self::all()[ReleaseNames::registeredAs($model)] ?? null;
    }

    public static function isKnown(string $model): bool
    {
        return self::get($model) !== null;
    }

    /**
     * The fields a model cannot be copied without and this database does not offer under any name.
     *
     * @param  array<string, mixed>  $fields  as `fields_get` answered
     * @return list<string>
     */
    public static function missingFrom(string $model, array $fields): array
    {
        return array_values(array_filter(
            self::get($model)['required'] ?? [],
            static fn (string $field): bool => ! isset($fields[$field]) && ! ReleaseNames::saidOtherwise($model, $field, $fields),
        ));
    }

    /**
     * The other wanted fields this database does not offer under any name.
     *
     * @param  array<string, mixed>  $fields  as `fields_get` answered
     * @return list<string>
     */
    public static function notOffered(string $model, array $fields): array
    {
        return array_values(array_filter(
            self::get($model)['optional'] ?? [],
            static fn (string $field): bool => ! isset($fields[$field]) && ! ReleaseNames::saidOtherwise($model, $field, $fields),
        ));
    }

    /**
     * Whether an account is as healthy without this model as with it.
     *
     * Such a dataset serves one question. Where Odoo has no such model, or does not let the
     * integration user read it, that question says so, and nothing else changes: no failure, no
     * warning, and no second request until the capabilities are read again.
     */
    public static function mayBeLeftOut(string $model): bool
    {
        return self::get($model)['may_be_left_out'] ?? false;
    }

    /**
     * Whether a healthy account may have no such model at all.
     *
     * Besides what may be left out, that is what comes with an Odoo module of its own, and what is only
     * asked about. Where Odoo has such a model it is read, tried again and counted like any other, and a
     * user who may not read it is something to put right.
     */
    public static function mayBeAbsent(string $model): bool
    {
        $spec = self::get($model);

        return self::mayBeLeftOut($model) || isset($spec['module']) || ($spec['tier'] ?? null) === 'discovery';
    }

    /**
     * Whether an account is none the worse for what stands between it and this model.
     *
     * @param  string|null  $obstacle  as {@see OdooCapability::obstacle()} gives it, null where there is none
     */
    public static function doesWithout(string $model, ?string $obstacle): bool
    {
        return $obstacle !== null
            && (self::mayBeLeftOut($model) || ($obstacle === OdooCapability::NOT_INSTALLED && self::mayBeAbsent($model)));
    }

    /**
     * Whether something is copied from this model, as against only asking whether it is there.
     */
    public static function isCopied(string $model): bool
    {
        return ! in_array(self::get($model)['tier'] ?? 'probe', ['probe', 'discovery'], true);
    }

    /**
     * @return list<string>
     */
    public static function modelsThatMayBeLeftOut(): array
    {
        return array_values(array_filter(array_keys(self::all()), self::mayBeLeftOut(...)));
    }

    /**
     * Layer 2 of the read-only guarantee: only registered models are reachable at all.
     */
    public static function assertRegistered(string $model): void
    {
        if (! self::isKnown($model)) {
            throw new Exceptions\OdooMappingException(
                "Model '{$model}' is not registered. Premier Dashboard only reads models it maps explicitly."
            );
        }
    }

    /**
     * @return list<string>
     */
    public static function allFields(string $model): array
    {
        $spec = self::get($model);

        if ($spec === null) {
            return [];
        }

        return array_values(array_unique([...$spec['required'], ...$spec['optional']]));
    }

    /**
     * The field list to actually request, narrowed to what the connected database exposes.
     *
     * @param  array<string, mixed>  $availableFields  from odoo_capabilities.fields
     * @return list<string>
     */
    public static function fieldsToRequest(string $model, array $availableFields): array
    {
        $wanted = self::allFields($model);

        if ($availableFields === []) {
            // Never the whole static list: on Odoo 19 that list names fields that no longer
            // exist, and every one of them turns the call into a 500. With nothing known,
            // ask only for what the model cannot be mirrored without.
            return ModelRegistry::get($model)['required'] ?? ['id'];
        }

        return array_values(array_filter($wanted, fn (string $f) => isset($availableFields[$f])));
    }

    /**
     * @return list<string>
     */
    public static function modelsForTier(string $tier): array
    {
        return array_keys(array_filter(self::all(), fn (array $s) => $s['tier'] === $tier));
    }

    /**
     * Dependency order for synchronisation: masters before the transactions that
     * reference them, so a foreign key is never written before its target exists.
     *
     * @return list<string>
     */
    public static function syncOrder(): array
    {
        return [
            'res.company', 'res.currency', 'res.currency.rate',
            'account.account', 'account.journal',
            'account.tax.group', 'account.tax', 'account.fiscal.position',
            'res.partner', 'uom.uom', 'product.category', 'product.template', 'product.product',
            'sale.subscription.plan',
            'stock.warehouse', 'stock.location', 'stock.lot',
            'sale.order', 'sale.order.line',
            'purchase.order', 'purchase.order.line',
            'account.move', 'account.move.line', 'account.payment', 'account.partial.reconcile',
            'stock.picking', 'stock.move', 'stock.quant',
            // Nothing refers to these and nothing waits for them, so they are read after everything else.
            'account.bank.statement', 'account.bank.statement.line', 'ir.attachment',
        ];
    }
}
