<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Strategy\Office;

use App\Domain\Access\EntityClock;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Reporting\MissingPdfBrowser;
use App\Domain\Reporting\ReportMeta;
use App\Domain\Reporting\ReportRunner;
use App\Domain\Reporting\ReportWriter;
use App\Domain\Strategy\Center\CompaniesInReach;
use App\Domain\Strategy\Office\BriefFile;
use App\Domain\Strategy\Office\BriefKinds;
use App\Domain\Strategy\Office\BriefRead;
use App\Domain\Strategy\Office\BriefReader;
use App\Domain\Strategy\Office\BriefSettings;
use App\Domain\Strategy\Office\BriefWork;
use App\Domain\Strategy\Office\OfficeTold;
use App\Domain\Strategy\Ports\PutsIntoWords;
use App\Domain\Strategy\Ports\TaskAsk;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Http\Controllers\Controller;
use App\Http\Requests\Strategy\Office\AskForABriefRequest;
use App\Http\Requests\Strategy\Office\BriefReportRequest;
use App\Http\Requests\Strategy\Office\BringADecisionRequest;
use App\Http\Requests\Strategy\Office\GiveATaskRequest;
use App\Http\Requests\Strategy\Office\ListBriefsRequest;
use App\Http\Requests\Strategy\Office\PutBriefIntoWordsRequest;
use App\Http\Resources\Strategy\OfficeAnswer;
use App\Http\Support\Refusal;
use App\Jobs\Strategy\WriteABrief;
use App\Models\LegalEntity;
use App\Models\StrategyBrief;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The briefs of a company: every one that was written, one to read, and what comes out of it. */
final class BriefController extends Controller
{
    private const PER_PAGE = 25;

    /** How far back somebody may ask for a brief. What the parts keep of older days is not enough to speak of them. */
    private const DAYS_BACK = 400;

    public function __construct(private readonly BriefReader $briefs) {}

    public function index(ListBriefsRequest $request, LegalEntity $entity): JsonResponse
    {
        [$kind, $slot] = [$request->validated('kind'), $request->validated('slot')];

        $page = StrategyBrief::query()->select(OfficeTold::OF_A_LIST)
            ->when($kind !== null, static fn ($all) => $all->where('kind', $kind))->when($slot !== null, static fn ($all) => $all->where('slot', $slot))
            ->when($request->validated('from') !== null, static fn ($all) => $all->where('days_to', '>=', $request->validated('from')))
            ->when($request->validated('to') !== null, static fn ($all) => $all->where('days_from', '<=', $request->validated('to')))
            ->when($request->validated('answered') === 'no', static fn ($all) => $all->whereDoesntHave('marks', static fn ($marks) => $marks->whereNotNull('acknowledged_at')))
            ->orderByDesc('days_to')->orderByDesc('id')->paginate((int) $request->validated('per_page', self::PER_PAGE));
        $marks = $this->briefs->marks(collect($page->items()), $request->user());
        $about = $this->briefs->about(collect($page->items()), $request->user());

        return response()->json([
            'data' => array_map(static fn (StrategyBrief $one): array => [...OfficeAnswer::brief($one, $marks[$one->id]), 'about' => $about[(int) $one->id] ?? null], $page->items()),
            'meta' => [
                'total' => $page->total(), 'current_page' => $page->currentPage(), 'per_page' => $page->perPage(), 'last_page' => $page->lastPage(),
                'asked' => $kind === null || $slot === null ? null : WriteABrief::stateOf((int) $entity->id, $kind, $slot),
            ],
        ]);
    }

    /** Ask for a brief to be written now. It is worked out behind the request, and asking twice is asking once. */
    public function store(AskForABriefRequest $request, LegalEntity $entity, EntityClock $clock): JsonResponse
    {
        $today = $clock->today($entity);
        $day = $request->validated('on') === null ? $today : CarbonImmutable::parse($request->validated('on'), $today->timezone)->startOfDay();

        if ($day->greaterThan($today)) {
            return Refusal::because(['the_days_are_not_over'], 'strategy_office');
        }

        if ($day->lessThan($today->subDays(self::DAYS_BACK))) {
            return Refusal::because(['too_long_ago'], 'strategy_office');
        }

        $days = BriefKinds::days($request->validated('kind'), $day);
        WriteABrief::ask((int) $entity->id, $request->validated('kind'), $days, (int) $request->user()->id);

        return response()->json(['data' => ['kind' => $request->validated('kind'), 'slot' => BriefKinds::slot($days), 'from' => $days->startDate(), 'to' => $days->endDate()]], 202);
    }

    public function show(Request $request, LegalEntity $entity, StrategyBrief $brief, BriefSettings $settings): JsonResponse
    {
        $reader = $request->user();
        $this->briefs->seen($brief, $reader);

        return $this->told($brief, $reader, $this->briefs->read($brief, $reader, $settings->of((int) $entity->id, $reader)->puts_first));
    }

    public function acknowledge(Request $request, LegalEntity $entity, StrategyBrief $brief): JsonResponse
    {
        $this->briefs->acknowledge($brief, $request->user());

        return response()->json(['data' => $this->briefs->marks(collect([$brief]), $request->user())[$brief->id]]);
    }

    public function task(GiveATaskRequest $request, LegalEntity $entity, StrategyBrief $brief, BriefWork $work): JsonResponse
    {
        $for = CompaniesInReach::person($request->validated('for'), (int) $entity->id);

        if ($request->validated('for') !== null && $for === null) {
            return Refusal::because(['nobody_who_may_see_it'], 'strategy_office');
        }

        [$number, $problems, $wasThere] = $work->task($brief, new TaskAsk($request->validated('title'), $request->validated('detail'), $request->validated('target_on')), $request->user(), $for);

        return $number === null ? Refusal::because($problems, 'strategy_bridges') : response()->json(['data' => ['task_id' => $number, 'was_there' => $wasThere]], $wasThere ? 200 : 201);
    }

    public function decision(BringADecisionRequest $request, LegalEntity $entity, StrategyBrief $brief, BriefWork $work, CompanyKnowledge $knowledge): JsonResponse
    {
        $key = $request->validated('fact');
        $fact = $key === null ? null : $this->briefs->read($brief, $request->user())->fact($key);

        if ($key !== null && $fact === null) {
            return Refusal::because(['no_such_fact'], 'strategy_office');
        }

        [$number, $problems] = $work->decision(
            $knowledge->of($entity), $brief, $request->validated('question'), $request->validated('kind'), $fact,
            $key === null ? $brief->needs : self::needsOf($brief, $key), $request->validated('decide_by'), $request->user(),
        );

        return $number === null ? Refusal::because($problems, 'strategy_office') : response()->json(['data' => ['decision_id' => $number]], 201);
    }

    /** The finished brief put into words by a model, as this reader may read it. Without one the brief stands as it is. */
    public function words(PutBriefIntoWordsRequest $request, LegalEntity $entity, StrategyBrief $brief, PutsIntoWords $words, BriefSettings $settings): JsonResponse
    {
        $said = $words->about($this->briefs->read($brief, $request->user()), $request->user(), $request->validated('language') ?? $settings->of((int) $entity->id, $request->user())->language ?? app()->getLocale());

        return $said === null ? Refusal::because(['no_words_now'], 'strategy_office', 503) : response()->json(['data' => [
            'text' => $said->text, 'language' => $said->language, 'model' => $said->model, 'provider' => $said->provider, 'written_at' => $said->writtenAt->format(DATE_ATOM),
        ]]);
    }

    public function report(BriefReportRequest $request, LegalEntity $entity, StrategyBrief $brief, BriefFile $file, ReportRunner $runner): JsonResponse
    {
        [$format, $reader] = [$request->validated('format'), $request->user()];

        if ($format === 'pdf' && ReportWriter::browser() === null) {
            return response()->json([...MissingPdfBrowser::answer(), 'formats' => ['csv', 'xlsx']], 503);
        }

        [$from, $to] = [$brief->days_from->toDateString(), $brief->days_to->toDateString()];
        $read = $this->briefs->read($brief->loadMissing('legalEntity'), $reader);
        $export = $runner->runView(
            $reader, $format,
            ['view' => BriefFile::VIEW, 'legal_entity_id' => (int) $entity->id, 'from' => $from, 'to' => $to, 'brief_id' => (int) $brief->id, 'relies_on' => $read->needs()],
            ['locale' => app()->getLocale(), 'period' => ReportMeta::period($from, $to, app()->getLocale()), 'generated' => CarbonImmutable::now(BusinessTime::zone())->format('Y-m-d H:i'), 'synced' => null],
            static fn (string $locale): array => $file->build($read, $locale),
        );

        return response()->json(['data' => [
            'id' => $export->id, 'format' => $export->format, 'status' => $export->status, 'row_count' => $export->row_count, 'file_size' => $export->file_size, 'expires_at' => $export->expires_at?->toIso8601String(),
            'download_url' => $export->status === 'completed' ? url('/api/v1/exports/download/'.$export->download_token) : null, 'some_are_withheld' => $read->withheld,
        ]], 201);
    }

    private function told(StrategyBrief $brief, User $reader, BriefRead $read): JsonResponse
    {
        $later = $brief->isOfAnEvent() ? null : StrategyBrief::query()->where('kind', $brief->kind)->where('slot', $brief->slot)->where('edition', '>', $brief->edition)->max('id');

        return response()->json(['data' => OfficeAnswer::whole($read, $this->briefs->marks(collect([$brief]), $reader)[$brief->id], $later === null ? null : (int) $later)]);
    }

    /** @return list<string> */
    private static function needsOf(StrategyBrief $brief, string $key): array
    {
        return array_values(array_find(array_merge(...array_column($brief->sections, 'facts')), static fn (array $one): bool => $one['key'] === $key)['needs'] ?? []);
    }
}
