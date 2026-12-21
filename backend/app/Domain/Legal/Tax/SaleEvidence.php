<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Domain\Legal\Obligations\FactEvidence;
use App\Domain\Legal\Rules\RuleInputs;

/**
 * What the mirror says about one sale, in the shape a rule may read.
 *
 * The `sale` half of {@see RuleInputs}, and the exact counterpart of
 * {@see FactEvidence} for the entity half: it takes a rule's
 * declared inputs and the raw values read off one sale, and returns the evidence the rule can
 * use together with a named reason for every input it could not answer.
 *
 * ## A gap is never filled
 *
 * The same discipline `FactEvidence` is built on, and it matters more here. Filling an absent
 * category with an empty string makes `product_category = ''` answer **no**, so a reduced-rate
 * rule reports that the reduced rate does not apply to goods nobody has classified — a
 * determinate answer about an unanswered question, which is what §9's "no implicit conversion of
 * unknown to not applicable" forbids. Absent here, `missing` at the evaluator, and `unknown` in
 * the verdict.
 *
 * ## Normalisation happens here, beside the catalogue that declares it
 *
 * Odoo's spellings are Odoo's. `product.template.type` says `consu` and has said `product`; a
 * boolean arrives from Postgres as `0`. {@see SaleAttribute} declares what each attribute means
 * and this translates the mirror into it, so a pack is written against the catalogue and not
 * against whichever Odoo version the mirror was filled from. A value Odoo serves that the
 * catalogue does not name is **not** guessed at: the rule answers `unknown` and the gap says the
 * platform does not recognise it, which is the sentence a curator needs when a new Odoo release
 * adds a product type.
 */
final class SaleEvidence
{
    /**
     * Evidence for a rule's `sale`-sourced inputs, from the raw attributes of one sale.
     *
     * Inputs of every other source are left alone: they are not this class's to answer, and
     * silently reporting them as gaps would make a rate rule that reads a company fact look like
     * a rule whose sale could not be read.
     *
     * @param  array<string, mixed>  $declared  the rule version's `inputs`, as stored
     * @param  array<string, mixed>  $sale  raw mirror values, keyed by `SaleAttribute`
     * @return array{0: array<string, mixed>, 1: array<string, string>}
     */
    public static function gather(array $declared, array $sale): array
    {
        $evidence = [];
        $gaps = [];

        foreach ($declared as $name => $input) {
            if (! is_string($name) || ! is_array($input)) {
                continue;
            }

            if ((string) ($input['source'] ?? '') !== RuleInputs::FROM_SALE) {
                continue;
            }

            [$value, $gap] = self::answer($input, $sale);

            if ($gap !== null) {
                $gaps[$name] = $gap;

                continue;
            }

            $evidence[$name] = $value;
        }

        return [$evidence, $gaps];
    }

    /**
     * One `sale`-sourced input, answered or explained.
     *
     * @param  array<string, mixed>  $input
     * @param  array<string, mixed>  $sale
     * @return array{0: mixed, 1: string|null}
     */
    private static function answer(array $input, array $sale): array
    {
        $key = (string) ($input['sale_key'] ?? '');
        $type = (string) ($input['type'] ?? '');

        if ($key === '' || ! SaleAttribute::exists($key)) {
            // The registry refuses an input of source `sale` with no known attribute, so this row
            // was changed outside it. Reported as a gap rather than thrown: one corrupted input
            // should make one rate unknown, not abort a whole period's classification.
            return [null, 'input_declares_no_known_sale_attribute'];
        }

        if (! SaleAttribute::answersType($key, $type)) {
            return [null, 'the_sale_attribute_does_not_answer_this_type'];
        }

        $raw = $sale[$key] ?? null;

        if ($raw === null || $raw === '') {
            return [null, 'nothing_is_recorded_on_the_sale_for_it'];
        }

        return self::normalise($key, $type, $raw);
    }

    /**
     * The mirror's value as the catalogue declares it, or why it is not usable.
     *
     * @return array{0: mixed, 1: string|null}
     */
    private static function normalise(string $key, string $type, mixed $raw): array
    {
        if ($key === SaleAttribute::PRODUCT_KIND) {
            $kind = SaleAttribute::KINDS_FROM_ODOO[(string) $raw] ?? null;

            return $kind === null
                ? [null, 'odoo_states_a_product_type_this_platform_does_not_name']
                : [$kind, null];
        }

        return match ($type) {
            // Postgres hands a boolean back as `true`/`false` through PDO on some drivers and as
            // `1`/`0`/`t`/`f` on others, and the evaluator refuses anything that is not a real
            // boolean. Narrowed here rather than cast in the query, so one list says what counts
            // as true for every attribute of this type.
            RuleInputs::BOOLEAN => [in_array($raw, [true, 1, '1', 't', 'true'], true), null],

            RuleInputs::COUNTRY_CODE => preg_match('/^[A-Za-z]{2}$/', (string) $raw) === 1
                ? [strtoupper((string) $raw), null]
                : [null, 'the_recorded_country_is_not_a_two_letter_code'],

            RuleInputs::STRING => is_scalar($raw) && (string) $raw !== ''
                ? [(string) $raw, null]
                : [null, 'the_recorded_value_is_not_readable_as_text'],

            // Every attribute in the catalogue answers one of the three types above. A fourth
            // would need its own branch, and reaching this arm means somebody declared an
            // attribute without writing one — a gap, so the rule answers `unknown` rather than
            // being handed a value nothing has checked.
            default => [null, 'this_platform_cannot_render_the_attribute_as_this_type'],
        };
    }

    /**
     * Whether a rule asks anything about the sale at all.
     *
     * A rate rule that declares no `sale` input is a rule about the entity, or about nothing —
     * `['always' => true]`, the single unconditional rate a simple jurisdiction states. Such a
     * rule answers the same for every line, which is worth knowing before a classification walks
     * every distinct sale in a period to ask it.
     *
     * @param  array<string, mixed>  $declared
     */
    public static function readsASale(array $declared): bool
    {
        foreach ($declared as $input) {
            if (is_array($input) && (string) ($input['source'] ?? '') === RuleInputs::FROM_SALE) {
                return true;
            }
        }

        return false;
    }
}
