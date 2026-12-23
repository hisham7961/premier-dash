<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Legal\Derived\OwnBooks;
use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\Monitoring\RuleProvenance;
use App\Domain\Legal\Tax\InReadersCurrency;
use App\Domain\Legal\Tax\RateDecision;
use App\Domain\Legal\Tax\TaxDisclosure;
use App\Domain\Legal\Tax\TaxPosition;
use App\Http\Controllers\Controller;
use App\Models\LegalEntity;
use App\Providers\Legal\TaxesAbroad;
use App\Providers\Legal\TaxMissingData;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * One legal entity's tax position over one period — V4 §10 and §12.
 *
 * The engine is {@see TaxPosition}; this is the period, the permission and the sentences.
 *
 * ## The entity is in the path, and the scope decides whether it exists
 *
 * A tax position is a filing position: it belongs to the entity that files, not to a selection of
 * companies. So the entity is bound from the path and `LegalEntityScope` on the model decides
 * whether this reader reaches it — an entity outside the scope was never in the query and answers
 * 404, exactly as the directory does. Which of the entity's companies are counted is not the
 * caller's to choose either: only those linked with a verified link, because attributing tax on a
 * proposed link is how a figure becomes evidence in the wrong file.
 *
 * ## Two grants, two halves, and a reader holding one gets the other named
 *
 * `legal.view` reaches the route. The recorded figures cost `finance.view_tax` and the modelled
 * ones `legal.view_financial_exposure`, and either costs `tax.view_exposure` besides;
 * {@see TaxDisclosure} says why each. A reader holding
 * neither is refused outright rather than served a body of refusals, because a position where
 * every figure is withheld answers no question the reader asked.
 *
 * ## The period is required and is not defaulted
 *
 * A tax position is *of a period* — the quarter being filed, the year being closed. Defaulting it
 * to this month or to the shared filter's range would put a figure on the screen under a period
 * nobody chose, and the first thing anyone does with a tax figure is copy it onto a return. So
 * `from` and `to` are required, and the reply repeats them.
 */
class LegalTaxPositionController extends Controller
{
    public function __construct(
        private readonly TaxPosition $position,
        private readonly InReadersCurrency $readers,
        private readonly TaxMissingData $missing,
    ) {}

    public function show(Request $request, LegalEntity $entity): JsonResponse
    {
        $disclosure = TaxDisclosure::demandedOf($request->user());
        $period = $this->period($request);

        $position = $this->position->for($entity, $period['from'], $period['to'], $disclosure);
        // The books are all kept in one currency or the position states no figure, so any of them
        // answers for what that currency was worth. An entity that is not on Odoo keeps its own.
        $book = EntityBooks::anyOf($entity) ?? (OwnBooks::areRead($entity) ? $entity : null);

        return response()->json([
            'data' => [
                ...$position,
                // Its figures are of the entity's own country. The others are worked out at an address of their own.
                'registered_abroad' => TaxesAbroad::registered($entity, $period['from'], $period['to']),
                'missing_data' => $this->missing->of($entity, $period['from'], $period['to'], $position, $disclosure),
                'in_your_currency' => $book === null ? null : $this->readers->of(
                    $position['figures'], $request->user()->effectiveReportingCurrency(), $period['to'], $book,
                ),
            ],
            'meta' => [
                'rule_trust' => (object) RuleProvenance::of(array_column($position['basis']['rates_in_force'], 'rule_version_id')),
                'recorded_note' => __('legal.tax_position_recorded_is_what_odoo_posted'),
                'estimate_note' => __('legal.tax_position_estimate_is_not_a_filing'),
                // The sentence that keeps the two bases apart. A reader comparing them is owed the
                // knowledge that one exists only where a tax applied and the other covers the sale
                // either way, or a difference between them reads as an error in one of them.
                'base_note' => __('legal.tax_position_two_bases_two_sources'),
                'max_shapes' => RateDecision::MAX_SIGNATURES,
                'may_read_recorded' => $disclosure->recorded,
                'may_read_modelled' => $disclosure->modelled,
            ],
        ]);
    }

    /**
     * The period asked for, as two dates that make one.
     *
     * @return array{from: string, to: string}
     *
     * @throws ValidationException
     */
    private function period(Request $request): array
    {
        $validated = $request->validate([
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        $from = CarbonImmutable::parse($validated['from']);
        $to = CarbonImmutable::parse($validated['to']);

        // A period longer than three years is almost always a mistyped year, and the classification
        // walks every sale in it. Refused with the reason rather than answered slowly, which is the
        // same judgement `RateDecision`'s shape cap makes about the other axis.
        if ($from->diffInDays($to) > 1096) {
            throw ValidationException::withMessages([
                'to' => __('legal.tax_position_period_is_too_long'),
            ]);
        }

        return ['from' => $validated['from'], 'to' => $validated['to']];
    }
}
