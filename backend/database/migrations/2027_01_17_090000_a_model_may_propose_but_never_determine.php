<?php

declare(strict_types=1);

use App\Domain\Legal\Risk\RiskVocabulary;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What a model may and may not write about a risk — V4 §21 R21.19 and R21.22, §33, §35.
 *
 * M6a drew half of this line: `legal_risks_a_proposal_is_never_established` keeps an `ai_proposed`
 * row at `possible`, so no model's reading can be dressed up as a reviewer's finding. The other
 * half was open, and it is the one that costs money.
 *
 * ## A model may not write an imposed penalty
 *
 * Nothing stopped an `ai_proposed` row carrying `penalty_basis = 'actual'` — a figure a model read
 * out of a document, recorded as a penalty an authority imposed. The determination would still read
 * `possible`, so every other guard would hold, while the roll-up's imposed total — the one figure
 * in this module published as a liability rather than an estimate — would carry it.
 *
 * R21.22 asks for exactly this refusal: *"generated content can never write a confirmed penalty or
 * a determination."* The basis a model may write is one that says it is modelled.
 *
 * ## A generated narrative cites what it was generated from
 *
 * R21.22's other clause: *"every generated sentence carries its source citations and an uncertainty
 * statement."* A risk a model proposed and that cites nothing is a sentence with a legal claim in
 * it and no way to check it — the shape §29's guardrails exist to refuse. So an `ai_proposed` risk
 * must name either the rule version it read or the source text and the place in it.
 *
 * A person's risk is not held to this. A compliance officer who knows a return was filed late does
 * not need a citation to say so, and demanding one would get a placeholder typed.
 *
 * ## `citations` records what was quoted
 *
 * Where a narrative quotes a passage, the passage and where it came from are stored rather than
 * left in the prose, so a reader can see what the sentence rests on and a later reader can check
 * whether the document still says it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('legal_risks', function (Blueprint $table): void {
            /*
             * What a generated narrative quoted, and from where. A list of
             * `{source_version_id, locator, digest, quote}`, stored rather than interpolated into
             * the description: a citation inside prose is a citation nothing can check.
             */
            $table->jsonb('citations')->default(DB::raw("'[]'::jsonb"))->after('condition_trace');
        });

        /*
         * §35 and R21.22 together. `actual` means an authority imposed the amount and `confirmed`
         * means the business agreed it; both are statements about what somebody outside this
         * platform did, and a model has not spoken to them. The bases a proposal may carry are the
         * two that say the figure is modelled.
         */
        $this->check('legal_risks', 'legal_risks_a_proposal_is_never_an_imposed_penalty', sprintf(
            'provenance <> %s OR penalty_basis IS NULL OR penalty_basis IN (%s)',
            "'ai_proposed'",
            self::quoted([RiskVocabulary::ESTIMATED_FROM_A_RULE, RiskVocabulary::ASSUMED]),
        ));

        // And it may not name an authority's determining document either: a model that read a
        // decision has read a document, not received one.
        $this->check('legal_risks', 'legal_risks_a_proposal_cites_no_determining_document', <<<'SQL'
            provenance <> 'ai_proposed' OR determining_document IS NULL
        SQL);

        /*
         * R21.22's citation clause. A proposal names the rule version it applied or the text it
         * read; a person's risk needs neither, because a compliance officer saying a return was
         * filed late is not making a claim about a document.
         */
        $this->check('legal_risks', 'legal_risks_a_proposal_says_what_it_read', <<<'SQL'
            provenance <> 'ai_proposed'
            OR legal_rule_version_id IS NOT NULL
            OR legal_source_version_id IS NOT NULL
        SQL);
    }

    public function down(): void
    {
        foreach ([
            'legal_risks_a_proposal_is_never_an_imposed_penalty',
            'legal_risks_a_proposal_cites_no_determining_document',
            'legal_risks_a_proposal_says_what_it_read',
        ] as $constraint) {
            DB::statement('ALTER TABLE legal_risks DROP CONSTRAINT IF EXISTS '.$constraint);
        }

        Schema::table('legal_risks', function (Blueprint $table): void {
            $table->dropColumn('citations');
        });
    }

    /** @param  list<string>  $values */
    private static function quoted(array $values): string
    {
        return implode(', ', array_map(static fn (string $value): string => "'".$value."'", $values));
    }

    private function check(string $table, string $name, string $expression): void
    {
        DB::statement(sprintf(
            'ALTER TABLE %s ADD CONSTRAINT %s CHECK (%s)',
            $table,
            $name,
            trim(preg_replace('/\s+/', ' ', $expression) ?? $expression),
        ));
    }
};
