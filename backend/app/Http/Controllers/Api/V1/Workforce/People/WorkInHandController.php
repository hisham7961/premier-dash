<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Workforce\People;

use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Offices\OfficeClock;
use App\Domain\Workforce\Orders\OrderBoard;
use App\Http\Controllers\Api\V1\Workforce\Board\ActsOnOrders;
use App\Http\Controllers\Controller;
use App\Http\Requests\Workforce\Board\OrderActRequest;
use App\Http\Support\LegalDocumentView;
use App\Models\LegalDocument;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use Illuminate\Http\JsonResponse;

/** What a colleague says of work that was given to them: that they do it or not, what they ask, what shows it, and that it was done outside. */
final class WorkInHandController extends Controller
{
    use ActsOnOrders;

    public function __construct(private readonly OrderBoard $board, private readonly LegalDocumentView $papers, private readonly OfficeClock $clock) {}

    public function accept(OrderActRequest $request, WorkforceOffice $office, int $order): JsonResponse
    {
        return $this->act($request, $office, $order, 'accept', fn (WorkforceOrder $one, ActingFor $by, int $seen): array => $this->board->accept($one, $by, $seen));
    }

    public function decline(OrderActRequest $request, WorkforceOffice $office, int $order): JsonResponse
    {
        return $this->act($request, $office, $order, 'decline', fn (WorkforceOrder $one, ActingFor $by, int $seen): array => $this->board->decline($one, $by, $request->validated('why'), $seen));
    }

    public function askBack(OrderActRequest $request, WorkforceOffice $office, int $order): JsonResponse
    {
        return $this->act($request, $office, $order, 'ask_back', fn (WorkforceOrder $one, ActingFor $by, int $seen): array => $this->board->askBack($one, $by, $request->validated('question'), $seen));
    }

    public function attach(OrderActRequest $request, WorkforceOffice $office, int $order): JsonResponse
    {
        return $this->act($request, $office, $order, 'attach', fn (WorkforceOrder $one, ActingFor $by, int $seen): array => $this->wrong($request, $office) ?: $this->board->attach($one, $by, $request->validated('said'), $this->shown($request), $seen));
    }

    public function doneOutside(OrderActRequest $request, WorkforceOffice $office, int $order): JsonResponse
    {
        return $this->act($request, $office, $order, 'done_outside', fn (WorkforceOrder $one, ActingFor $by, int $seen): array => $this->wrong($request, $office) ?: $this->board->doneOutside($one, $by, $request->validated('said'), $this->shown($request), $seen));
    }

    /** @return array{document_id: int|null, reference: string|null, happened_on: string|null} */
    private function shown(OrderActRequest $request): array
    {
        return ['document_id' => (int) $request->validated('document_id') ?: null, 'reference' => trim((string) $request->validated('reference')) ?: null, 'happened_on' => $request->validated('happened_on')];
    }

    /** A paper of another company, or one they may not open, is not there. @return list<string> */
    private function wrong(OrderActRequest $request, WorkforceOffice $office): array
    {
        $paper = (int) $request->validated('document_id');
        $isHere = static fn (): bool => LegalDocument::query()->openToWhoeverAsks()->whereKey($paper)->whereIn('legal_entity_id', $office->companyIds())->exists();

        return array_keys(array_filter([
            'this_paper_is_not_there' => $paper !== 0 && ! ($isHere() && $this->papers->opens($paper)),
            'it_has_not_happened_yet' => (string) $request->validated('happened_on') > $this->clock->today($office)->toDateString(),
        ]));
    }
}
