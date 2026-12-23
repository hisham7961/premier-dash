<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * An answer, a review and a file that were kept before tax had permissions of its own.
 *
 * Each says what it takes to read it again, in the permissions of its day. Where it names tax by one of
 * those alone the permission is recognised when it is read. These are the ones that cannot be told apart
 * then: an estimate of tax beside a penalty, a tax registration beside a licence, and a tax number in a file.
 * Nothing is taken from anybody who may see tax, and nothing opens that was closed.
 */
return new class extends Migration
{
    private const EXPOSURE = 'tax.view_exposure';

    private const REGISTRATIONS = 'tax.view_registrations';

    /** The registrations that are with a tax authority, and what they are called in English. */
    private const TAXES = [
        'vat' => 'Value added tax', 'gst' => 'Goods and services tax', 'sales_tax' => 'Sales tax', 'corporate_tax' => 'Corporate tax',
        'income_tax' => 'Income tax', 'withholding' => 'Withholding tax', 'excise' => 'Excise tax', 'customs' => 'Customs',
        'digital_services' => 'Digital services tax',
    ];

    public function up(): void
    {
        $this->answers();
        $this->reviews();
        $this->files();

        // Who settles a question the rules left open is named beside it.
        foreach (['legal.manage_obligations' => 'tax.prepare_calculations', 'legal.approve_actions' => 'tax.review_calculations'] as $before => $now) {
            DB::table('cross_border_determinations')
                ->whereIn('question', ['withholding', 'tax_residence', 'economic_nexus', 'treaty_entitlement'])
                ->where('reviewer_permission', $before)
                ->update(['reviewer_permission' => $now]);
        }
    }

    /** What the assistant answered, by the tool it was looked up with. */
    private function answers(): void
    {
        $with = static fn (string $tool): string => json_encode([['tool' => $tool]], JSON_THROW_ON_ERROR);
        $needs = static fn (string $permission): array => [
            'required_permissions' => DB::raw("(required_permissions::jsonb || '\"{$permission}\"'::jsonb)::json"),
        ];

        DB::table('ai_messages')->whereNotNull('required_permissions')
            ->whereRaw("evidence::jsonb -> 'calls' @> ?::jsonb", [$with('legal_tax_due')])
            ->whereRaw('not required_permissions::jsonb @> to_jsonb(?::text)', [self::EXPOSURE])
            ->update($needs(self::EXPOSURE));

        DB::table('ai_messages')->whereNotNull('required_permissions')
            ->whereRaw("(evidence::jsonb -> 'calls' @> ?::jsonb or evidence::jsonb -> 'calls' @> ?::jsonb)", [$with('legal_standing'), $with('legal_missing_documents')])
            ->whereRaw('not required_permissions::jsonb @> to_jsonb(?::text)', [self::REGISTRATIONS])
            ->whereExists(static fn ($one) => $one->from('legal_entity_registrations')
                ->whereIn('kind', array_keys(self::TAXES))
                ->whereRaw('(ai_messages.legal_entity_ids is null or ai_messages.legal_entity_ids @> to_jsonb(legal_entity_registrations.legal_entity_id))'))
            ->update($needs(self::REGISTRATIONS));
    }

    /** The steps of a review that speak of amounts of tax, and one that named a tax registration that had ended. */
    private function reviews(): void
    {
        DB::table('legal_executive_steps')
            ->whereIn('step', ['taxes', 'liquidity', 'profitability'])
            ->whereRaw('(permissions @> to_jsonb(?::text) or permissions @> to_jsonb(?::text))', ['finance.view_tax', 'legal.view_financial_exposure'])
            ->whereRaw('not permissions @> to_jsonb(?::text)', [self::EXPOSURE])
            ->update(['permissions' => DB::raw("permissions || '\"".self::EXPOSURE."\"'::jsonb")]);

        DB::table('legal_executive_steps')
            ->where('step', 'duties')
            ->whereRaw('not permissions @> to_jsonb(?::text)', [self::REGISTRATIONS])
            ->where(static function ($any): void {
                foreach (self::TAXES as $name) {
                    $any->orWhereRaw('findings @> ?::jsonb', [json_encode([['code' => 'registration_lapsed', 'with' => ['what' => ['en' => $name]]]], JSON_THROW_ON_ERROR)]);
                }
            })
            ->update(['permissions' => DB::raw("permissions || '\"".self::REGISTRATIONS."\"'::jsonb")]);
    }

    /**
     * An annual report prints the tax number of its entity, a register of licences those of every company in
     * it, and a return the one its form or taxonomy asks for.
     */
    private function files(): void
    {
        $marked = "jsonb_set(%s, '{carries}', coalesce(%s -> 'carries', '[]'::jsonb) || '\"tax_numbers\"'::jsonb)";
        $unmarked = static fn (string $column): string => "jsonb_typeof({$column}) = 'object' and not coalesce({$column} -> 'carries', '[]'::jsonb) @> '\"tax_numbers\"'::jsonb";

        DB::table('report_exports')
            ->where('report_key', 'annual_report')
            ->whereRaw("filters -> 'legal_entity_id' is not null")
            ->whereRaw($unmarked('filters'))
            ->update(['filters' => DB::raw(sprintf($marked, 'filters', 'filters'))]);

        $taxes = "'".implode("', '", array_keys(self::TAXES))."'";

        DB::table('report_exports')
            ->where('report_key', 'legal_licences')
            ->whereRaw("jsonb_typeof(filters) = 'object' and not jsonb_exists(filters, 'tax_numbers_of')")
            ->update(['filters' => DB::raw("jsonb_set(filters, '{tax_numbers_of}', (
                select coalesce(jsonb_agg(distinct held.legal_entity_id), '[]'::jsonb) from legal_entity_registrations as held
                where held.kind in ({$taxes}) and filters -> 'legal_entity_ids' @> to_jsonb(held.legal_entity_id)
            ))")]);

        $named = DB::table('legal_filing_artifacts as made')
            ->join('legal_filings as filing', 'filing.id', '=', 'made.legal_filing_id')
            ->leftJoin('legal_form_definitions as form', 'form.id', '=', 'filing.form_definition_id')
            ->where(static function ($any): void {
                foreach (['entity.tax_identification_number', ...array_map(static fn (string $kind): string => 'registration.'.$kind, array_keys(self::TAXES))] as $fact) {
                    $any->orWhereRaw('form.fields @> ?::jsonb', [json_encode([['source' => 'fact', 'from' => $fact]], JSON_THROW_ON_ERROR)]);
                }

                $any->orWhereExists(static fn ($one) => $one->from('legal_taxonomy_mappings as mapping')
                    ->whereColumn('mapping.taxonomy_id', 'made.taxonomy_id')
                    ->whereIn('mapping.entity_identifier', ['tax_identification_number', ...array_keys(self::TAXES)]));
            })
            ->get(['made.id', 'made.report_export_id']);

        DB::table('legal_filing_artifacts')->whereIn('id', $named->pluck('id'))->whereRaw($unmarked('made_from'))
            ->update(['made_from' => DB::raw(sprintf($marked, 'made_from', 'made_from'))]);
        DB::table('report_exports')->whereIn('id', $named->pluck('report_export_id'))->whereRaw($unmarked('filters'))
            ->update(['filters' => DB::raw(sprintf($marked, 'filters', 'filters'))]);
    }

    /** What a kept answer asks for is not loosened again by going back. */
    public function down(): void {}
};
