<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Workforce\Work;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Reporting\MissingPdfBrowser;
use App\Domain\Reporting\ReportMeta;
use App\Domain\Reporting\ReportRunner;
use App\Domain\Reporting\ReportWriter;
use App\Domain\Workforce\Offices\OfficeClock;
use App\Domain\Workforce\Work\ResultFile;
use App\Domain\Workforce\Work\ResultList;
use App\Http\Controllers\Controller;
use App\Http\Requests\Workforce\Work\ResultFileRequest;
use App\Http\Requests\Workforce\Work\ResultsRequest;
use App\Http\Support\Refusal;
use App\Http\Support\WorkforceOrderView;
use App\Http\Support\WorkforceWorkView;
use App\Models\User;
use App\Models\WorkforceDeliverable;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** What came out of the work of an office. Every reading asks for the rights the result rests on, and so does its file. */
final class ResultsController extends Controller
{
    public function index(ResultsRequest $request, WorkforceOffice $office): JsonResponse
    {
        [$page, $withheld] = ResultList::page($office, $request->validated(), $request->user());
        $closed = $this->closed(array_filter(array_map(static fn (WorkforceDeliverable $one): ?WorkforceOrder => $one->order, $page->items())), $request->user());

        return response()->json([
            'data' => array_map(static fn (WorkforceDeliverable $one): array => WorkforceWorkView::line($one, $one->order === null || isset($closed[(int) $one->order->task_id])), $page->items()),
            // How many there are that the reader may not open: a number, and nothing of what they say.
            'meta' => ['total' => $page->total(), 'page' => $page->currentPage(), 'pages' => $page->lastPage(), 'withheld' => $withheld],
        ]);
    }

    public function show(Request $request, WorkforceOffice $office, int $result): JsonResponse
    {
        $made = $this->found($office, $result, $request->user());

        return $made === null ? Refusal::notFound(RunsController::WORDS) : response()->json(['data' => WorkforceWorkView::whole($made, $request->user())]);
    }

    public function file(ResultFileRequest $request, WorkforceOffice $office, int $result, ReportRunner $runner): JsonResponse
    {
        [$format, $table, $reader] = [$request->validated('format'), $request->validated('table'), $request->user()];
        $made = $this->found($office, $result, $reader);

        if ($made === null || ($table !== null && ResultFile::table($made->result(), $table) === null)) {
            return Refusal::notFound(RunsController::WORDS);
        }

        if ($format === 'pdf' && ReportWriter::browser() === null) {
            return response()->json([...MissingPdfBrowser::answer(), 'formats' => ['csv', 'xlsx']], 503);
        }

        $books = array_values(array_unique(array_merge(...array_map(CompanyAuthority::companiesBehind(...), $office->companyIds()))));
        $day = $made->created_at->setTimezone(app(OfficeClock::class)->zone($office))->toDateString();
        $file = $runner->runView(
            $reader, $format,
            // `relies_on` is asked again when the file is fetched, for each of these companies.
            ['view' => ResultFile::VIEW, 'companies' => $books, 'legal_entity_ids' => $office->companyIds(), 'from' => $day, 'to' => $day, 'result_id' => (int) $made->id, 'digest' => $made->digest, 'relies_on' => $made->needs],
            ['locale' => app()->getLocale(), 'period' => ReportMeta::period($day, $day, app()->getLocale()), 'generated' => CarbonImmutable::now(BusinessTime::zone())->format('Y-m-d H:i'), 'companies' => $office->displayName(app()->getLocale())],
            static fn (string $locale): array => ResultFile::build($made, $table, $locale),
        );

        return response()->json(['data' => [
            'id' => $file->id, 'format' => $file->format, 'status' => $file->status, 'row_count' => $file->row_count, 'file_size' => $file->file_size, 'expires_at' => $file->expires_at?->toIso8601String(),
            'download_url' => $file->status === 'completed' ? url('/api/v1/exports/download/'.$file->download_token) : null,
        ]], 201);
    }

    /** What is not there and what is not open to them are told in the same words. */
    private function found(WorkforceOffice $office, int $result, User $reader): ?WorkforceDeliverable
    {
        $made = WorkforceDeliverable::query()->with([...ResultList::WITH, 'version', 'settledBy:id,name', 'settledByEmployee.employee'])->where('office_id', $office->id)
            ->whereHas('order', static fn ($its) => $its->seenBy($reader))->find($result);

        return $made === null || $made->order === null || $this->closed([$made->order], $reader) !== [] ? null : $made;
    }

    /**
     * @param  iterable<WorkforceOrder>  $orders
     * @return array<int, true>
     */
    private function closed(iterable $orders, User $reader): array
    {
        return WorkforceOrderView::closed($orders, $reader);
    }
}
