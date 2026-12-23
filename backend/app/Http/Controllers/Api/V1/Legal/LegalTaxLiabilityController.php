<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Legal\Tax\TaxLiabilityEvents;
use App\Domain\Legal\Tax\TaxSettlementWords;
use App\Http\Controllers\Controller;
use App\Http\Support\TaxRegisterView;
use App\Http\Support\TaxSettlementView;
use App\Models\LegalEntity;
use App\Models\LegalTaxLiabilityEvent;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * What changed a tax liability without being a payment, and whether the registers it is on are turned on.
 *
 * A liability leaves the figures when it is paid, or by one of these with its paper, its day and the
 * person who recorded it. There is no other address that takes one off.
 */
final class LegalTaxLiabilityController extends Controller
{
    public function __construct(private readonly TaxLiabilityEvents $register) {}

    /** The tax registers of one entity: on or off, since when, by whom and why, with every decision before. */
    public function registers(LegalEntity $entity, TaxRegisterView $view): JsonResponse
    {
        return response()->json(['data' => array_map(static fn (string $register): array => [
            ...$view->state($entity, $register),
            'history' => $view->history($entity, $register),
        ], TaxRegisterView::ALL)]);
    }

    /** Put on record what happened. All but a penalty waits for somebody else before it counts. */
    public function store(Request $request, LegalEntity $entity): JsonResponse
    {
        [$event, $problems] = $this->register->record($entity, $request->validate([
            ...LegalTaxSettlementController::liabilityRules($entity),
            'kind' => ['required', Rule::in(LegalTaxLiabilityEvent::KINDS)],
            'happened_on' => ['required', 'date_format:Y-m-d'],
            'due_on' => ['nullable', 'date_format:Y-m-d'],
            'reference' => ['nullable', 'string', 'max:160'],
            'reason' => ['required', 'string', 'min:12', 'max:4000'],
            'document_id' => ['nullable', 'integer'],
            'correspondence_id' => ['nullable', 'integer'],
        ]), $this->by($request));

        return $event === null ? self::refused($problems) : response()->json(['data' => $this->told($event, $request)], 201);
    }

    /** It did not happen, or not like that. The row stays, and one that added to what is owed waits for a second person. */
    public function withdraw(Request $request, LegalTaxLiabilityEvent $event): JsonResponse
    {
        $reason = (string) $request->validate(['reason' => ['required', 'string', 'min:12', 'max:2000']])['reason'];
        [$held, $problems] = $this->register->takeBack($event, $reason, $this->by($request));

        return $held === null ? self::refused($problems) : response()->json(['data' => $this->told($held, $request)]);
    }

    /** @return array<string, mixed> */
    private function told(LegalTaxLiabilityEvent $event, Request $request): array
    {
        return TaxSettlementView::event(
            $event->refresh()->load(['jurisdiction', 'authority', 'recorder', 'withdrawer', 'document', 'correspondence', 'approval', 'takeBackRequest']),
            $this->by($request),
        );
    }

    private function by(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }

    /** @param  list<string>  $problems */
    private static function refused(array $problems): JsonResponse
    {
        $said = TaxSettlementWords::explain($problems);

        return response()->json([
            'message' => implode(' ', array_column($said, app()->getLocale() === 'ar' ? 'ar' : 'en')),
            'problems' => $problems,
            'details' => $said,
        ], 422);
    }
}
