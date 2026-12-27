<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Enterprise\Terms;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\CompanyContext;
use App\Domain\Access\EntityClock;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Enterprise\Center\EnterpriseScope;
use App\Domain\Enterprise\Terms\Comparison;
use App\Domain\Enterprise\Terms\Credits;
use App\Domain\Enterprise\Terms\Drafts;
use App\Domain\Enterprise\Terms\NotAgreed;
use App\Domain\Enterprise\Terms\PriceTable;
use App\Domain\Enterprise\Terms\Reading\Passaged;
use App\Domain\Enterprise\Terms\Reading\Place;
use App\Domain\Enterprise\Terms\Reckoning;
use App\Domain\Enterprise\Terms\SuppliersInTheBooks;
use App\Domain\Enterprise\Terms\Terms;
use App\Domain\Enterprise\Terms\WhatStandsOut;
use App\Domain\Enterprise\Trust\FigureNow;
use App\Domain\Fabric\Contracts\Span;
use App\Domain\Legal\Documents\DocumentCategory;
use App\Domain\Legal\Documents\DocumentDisclosure;
use App\Http\Controllers\Controller;
use App\Http\Requests\Enterprise\Terms\ChangeTermRequest;
use App\Http\Requests\Enterprise\Terms\CreditTermRequest;
use App\Http\Support\Enterprise\TermInWords;
use App\Http\Support\Refusal;
use App\Models\ConnectSource;
use App\Models\EnterpriseTerm;
use App\Models\EnterpriseTermCredit;
use App\Models\FabricEntity;
use App\Models\LegalDocument;
use App\Models\User;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** The terms of the contracts of one company. Of a contract the reader may not open nothing is told, not that it is there. */
final class TermsController extends Controller
{
    private const int MOST = 300;

    public function __construct(private readonly EnterpriseScope $scope, private readonly Drafts $drafts, private readonly Reckoning $reckoning, private readonly WhatStandsOut $beside, private readonly Credits $credits, private readonly EntityClock $clock, private readonly AuditLogger $trail) {}

    public function index(Request $request): JsonResponse
    {
        $asked = $request->validate(['state' => ['nullable', 'array'], 'state.*' => [Rule::in(EnterpriseTerm::STATES)], 'paper' => ['nullable', 'integer', 'min:1'], 'supplier' => ['nullable', 'regex:'.ChangeTermRequest::SUPPLIER], 'source' => ['nullable', 'integer', 'min:1']]);
        $company = $this->scope->company();
        $keeps = CompanyAuthority::holdsForEntity($request->user(), Permissions::ENTERPRISE_KEEP_TERMS, (int) $company->id);
        $terms = EnterpriseTerm::query()->where('legal_entity_id', $company->id)->with([...Terms::WITH, 'approval', 'readBy:id,name', 'verifiedBy:id,name'])
            // A draft is no term yet, and only whoever keeps the terms is told of it.
            ->whereIn('state', array_values(array_intersect($asked['state'] ?? EnterpriseTerm::STATES, $keeps ? EnterpriseTerm::STATES : EnterpriseTerm::SPEAK)))
            ->when($asked['paper'] ?? null, static fn (object $its, mixed $id): object => $its->where('legal_document_id', (int) $id))->when($asked['supplier'] ?? null, static fn (object $its, mixed $id): object => $its->where(...(is_numeric($id) ? ['fabric_entity_id', (int) $id] : ['supplier_key', $id])))->when($asked['source'] ?? null, static fn (object $its, mixed $id): object => $its->where('connect_source_id', (int) $id))
            ->orderByRaw("case state when 'draft' then 0 when 'verified' then 1 when 'dropped' then 3 else 2 end")->orderBy('legal_document_id')->orderBy('passage_at')->orderBy('id')->limit(self::MOST)->get();
        $isWhole = $terms->count() < self::MOST;
        $terms = $terms->filter(static fn (EnterpriseTerm $one): bool => Terms::isShown($one, $request->user()));

        return response()->json(['data' => $terms->map(static fn (EnterpriseTerm $one): array => TermInWords::short($one))->values()->all(), 'meta' => [
            'may_keep' => $keeps, 'kinds' => TermInWords::choices('kinds', EnterpriseTerm::KINDS), 'states' => TermInWords::choices('states', $keeps ? EnterpriseTerm::STATES : EnterpriseTerm::SPEAK),
            'papers' => $keeps ? $this->contracts($request->user()) : [], 'is_whole' => $isWhole,
        ]]);
    }

    public function show(Request $request, int $entity, int $term): JsonResponse
    {
        $asked = $request->validate(['start' => ['nullable', 'date_format:Y-m-d', 'required_with:end'], 'end' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start', 'required_with:start']]);
        $one = $this->one($request, $term);

        if ($one === null) {
            return Refusal::notFound('enterprise_terms');
        }

        return response()->json(['data' => $this->told($one, $request->user(), $asked['start'] ?? null, $asked['end'] ?? null)]);
    }

    /** What a form of any kind asks for. */
    public function choices(): JsonResponse
    {
        $company = $this->scope->company();

        return response()->json(['data' => [
            'forms' => TermInWords::forms(), 'currency' => FigureNow::currencyOf($company), 'owes' => TermInWords::choices('owes', [EnterpriseTerm::THEY, EnterpriseTerm::WE]), 'tables' => PriceTable::toChoose($company),
        ]]);
    }

    /** With whom something can be agreed: a supplier, or a source that takes or serves something, by a part of the name. */
    public function partners(Request $request): JsonResponse
    {
        $part = '%'.addcslashes((string) ($request->validate(['search' => ['nullable', 'string', 'max:100']])['search'] ?? ''), '\\%_').'%';
        $company = $this->scope->company();

        return response()->json(['data' => [
            'suppliers' => [...FabricEntity::query()->where('legal_entity_id', $company->id)->where('kind', 'supplier')->whereNull('joined_into_id')->where('name', 'ilike', $part)->orderBy('name')->orderBy('id')->limit(20)->get(['id', 'name'])->map(static fn (FabricEntity $one): array => ['value' => (int) $one->id, 'title' => $one->name])->all(),
                ...($request->user()->hasPermission(Permissions::PURCHASES_VIEW) ? SuppliersInTheBooks::named((int) $company->id, $part) : [])],
            'sources' => ConnectSource::query()->where('legal_entity_id', $company->id)->where('state', ConnectSource::GIVEN)->where('kind', '<>', 'table')->where('name', 'ilike', $part)->orderBy('name')->limit(50)->get(['id', 'legal_entity_id', 'name', 'kind'])
                ->map(static fn (ConnectSource $one): array => ['value' => (int) $one->id, 'title' => $one->name, 'kind' => $one->kind, 'services' => TermInWords::servicesOf($one)])->all(),
        ]]);
    }

    public function articles(Request $request): JsonResponse
    {
        $asked = $request->validate(['search' => ['nullable', 'string', 'max:100'], 'ids' => ['nullable', 'array', 'max:200'], 'ids.*' => ['integer', 'min:1']]);
        $found = FabricEntity::query()->where('legal_entity_id', $this->scope->company()->id)->where('kind', 'product')->whereNull('joined_into_id')->whereNotNull('name')
            ->when($asked['ids'] ?? null, static fn (object $its, array $ids): object => $its->whereKey($ids), static fn (object $its): object => $its->where('name', 'ilike', '%'.addcslashes((string) ($asked['search'] ?? ''), '\\%_').'%')->limit(20))->orderBy('name')->orderBy('id')->get(['id', 'name']);

        return response()->json(['data' => $found->map(static fn (FabricEntity $one): array => ['value' => (int) $one->id, 'title' => $one->name])->all()]);
    }

    /**
     * One contract sentence by sentence. All of its text is the contract itself: it is given to whoever may take the file away,
     * and is written down as that is.
     */
    public function paper(Request $request, int $entity, int $paper): JsonResponse
    {
        $one = $this->contract($request, $paper);

        if ($one === null) {
            return Refusal::notFound('enterprise_terms');
        }

        $why = $this->drafts->whyNot($one) ?? (DocumentDisclosure::visibleTo($request->user())->mayHandOn($one) ? null : 'text_is_the_file');
        $isGiven = $why === null && $one->latestExtraction->text !== null;
        $isGiven && $this->trail->log('legal.document.downloaded', $one, [], [
            'legal_entity_id' => (int) $one->legal_entity_id, 'classification' => (string) $one->classification, 'sha256' => (string) ($one->attachment->sha256 ?? $one->latestExtraction->source_sha256), 'as' => 'text', 'via' => 'enterprise.terms',
        ], $request->user());

        return response()->json(['data' => [
            ...TermInWords::paper($one), 'why_not' => $why === null ? null : TermInWords::whyNotRead($why),
            'sentences' => ! $isGiven ? [] : array_map(static fn (Place $its): array => ['at' => $its->at, 'words' => $its->words, 'line' => $its->line, 'page' => $its->page, 'section' => $its->section], Passaged::of($one->latestExtraction)),
        ]]);
    }

    public function read(Request $request, int $entity, int $paper): JsonResponse
    {
        $one = $this->contract($request, $paper);

        return $one === null ? Refusal::notFound('enterprise_terms') : $this->unlessNotAgreed(fn (): array => $this->drafts->read($this->scope->company(), $one, $request->user()));
    }

    public function write(Request $request, int $entity, int $paper): JsonResponse
    {
        $asked = $request->validate(['at' => ['required', 'integer', 'min:0'], 'kind' => ['required', Rule::in(EnterpriseTerm::KINDS)]]);
        $one = $this->contract($request, $paper);

        if ($one !== null && ! DocumentDisclosure::visibleTo($request->user())->mayHandOn($one)) {
            // One sentence after the other would be all of the text.
            return Refusal::because(['text_is_the_file'], 'enterprise_terms');
        }

        return $one === null ? Refusal::notFound('enterprise_terms') : $this->unlessNotAgreed(fn (): array => $this->told($this->drafts->write($this->scope->company(), $one, (int) $asked['at'], $asked['kind'], $request->user()), $request->user()), 201);
    }

    public function change(ChangeTermRequest $request, int $entity, int $term): JsonResponse
    {
        return $this->on($request, $term, fn (EnterpriseTerm $one): EnterpriseTerm => $this->drafts->change($one, $request->said(), (int) $request->validated('version'), $request->user()));
    }

    public function drop(Request $request, int $entity, int $term): JsonResponse
    {
        $seen = self::seen($request);

        return $this->on($request, $term, fn (EnterpriseTerm $one): EnterpriseTerm => $this->drafts->drop($one, $seen, $request->user()));
    }

    public function takeUp(Request $request, int $entity, int $term): JsonResponse
    {
        return $this->on($request, $term, fn (EnterpriseTerm $one): EnterpriseTerm => $this->drafts->takeUp($one, $request->user()));
    }

    public function ask(Request $request, int $entity, int $term): JsonResponse
    {
        $seen = self::seen($request);

        return $this->on($request, $term, fn (EnterpriseTerm $one): EnterpriseTerm => $this->drafts->ask($one, $seen, $request->user()));
    }

    public function end(Request $request, int $entity, int $term): JsonResponse
    {
        $lastDay = $request->validate(['last_day' => ['required', 'date_format:Y-m-d']])['last_day'];

        return $this->on($request, $term, fn (EnterpriseTerm $one): EnterpriseTerm => $this->drafts->end($this->scope->company(), $one, $lastDay, $request->user()));
    }

    public function credit(CreditTermRequest $request, int $entity, int $term): JsonResponse
    {
        return $this->on($request, $term, fn (EnterpriseTerm $one): EnterpriseTermCredit => $this->credits->say($one, $request->said(), $request->user()));
    }

    public function takeBack(Request $request, int $entity, int $term, int $credit): JsonResponse
    {
        return $this->on($request, $term, function (EnterpriseTerm $one) use ($credit, $request): void {
            $this->credits->takeBack($one, EnterpriseTermCredit::query()->where('enterprise_term_id', $one->id)->findOrFail($credit), $request->user());
        });
    }

    private static function seen(Request $request): int
    {
        return (int) $request->validate(['version' => ['required', 'integer', 'min:0']])['version'];
    }

    /** @param  Closure(EnterpriseTerm): mixed  $does */
    private function on(Request $request, int $term, Closure $does): JsonResponse
    {
        $one = $this->one($request, $term);

        return $one === null ? Refusal::notFound('enterprise_terms') : $this->unlessNotAgreed(function () use ($does, $one, $request): array {
            $does($one);

            return $this->told($one, $request->user());
        });
    }

    /** @param  Closure(): array<string, mixed>  $does */
    private function unlessNotAgreed(Closure $does, int $status = 200): JsonResponse
    {
        try {
            return response()->json(['data' => $does()], $status);
        } catch (NotAgreed $not) {
            return Refusal::because($not->problems, 'enterprise_terms', $not->status());
        }
    }

    /** One of this company whose contract the reader may open; a draft only for whoever keeps the terms. */
    private function one(Request $request, int $term): ?EnterpriseTerm
    {
        $company = (int) $this->scope->company()->id;
        $one = EnterpriseTerm::query()->where('legal_entity_id', $company)->with(Terms::WITH)->find($term);

        return $one !== null && Terms::isShown($one, $request->user()) && (in_array($one->state, EnterpriseTerm::SPEAK, true) || CompanyAuthority::holdsForEntity($request->user(), Permissions::ENTERPRISE_KEEP_TERMS, $company)) ? $one : null;
    }

    private function contract(Request $request, int $paper): ?LegalDocument
    {
        $one = LegalDocument::query()->with(['attachment', 'latestExtraction'])->openToWhoeverAsks()->where('legal_entity_id', $this->scope->company()->id)->find($paper);

        return Terms::opens($one, $request->user()) ? $one : null;
    }

    /** @return list<array<string, mixed>> the contracts of the company that this reader may open */
    private function contracts(User $reader): array
    {
        return LegalDocument::query()->with('attachment')->where('legal_entity_id', $this->scope->company()->id)->where('classification', DocumentCategory::CONTRACT)->whereNull('superseded_by_id')->orderByDesc('id')->limit(self::MOST)->get()
            ->filter(static fn (LegalDocument $one): bool => Terms::opens($one, $reader))->map(TermInWords::paper(...))->values()->all();
    }

    /** @return array<string, mixed> */
    private function told(EnterpriseTerm $term, User $reader, ?string $from = null, ?string $to = null): array
    {
        $one = $term->refresh()->load([...Terms::WITH, 'approval', 'readBy:id,name', 'verifiedBy:id,name', 'replaces', 'credits']);
        $company = $this->scope->company();
        $today = $this->clock->today($company);
        $speaks = in_array($one->state, EnterpriseTerm::SPEAK, true);
        // From the first day of the year the term began in or of the last year, so that a year that ended is still seen.
        [$from, $to] = [$from ?? $today->subYear()->startOfYear()->toDateString(), $to ?? $today->toDateString()];
        $keeps = CompanyAuthority::holdsForEntity($reader, Permissions::ENTERPRISE_KEEP_TERMS, (int) $company->id);
        $beside = $speaks ? $this->beside->in($company, MetricContext::from(app(CompanyContext::class), DateRange::of($from, $to), FigureNow::currencyOf($company)), $reader) : null;

        return [
            ...TermInWords::whole($one, $reader), 'may_keep' => $keeps, 'days' => ['from' => $from, 'to' => $to],
            'reckoning' => $speaks && in_array($one->kind, EnterpriseTerm::COUNTED, true) ? TermInWords::reckoned($this->reckoning->of($one, new Span(CarbonImmutable::parse($from), CarbonImmutable::parse($to)), $reader)) : null,
            'beside' => $beside === null ? [] : array_values(array_map(TermInWords::aside(...), array_filter($beside->found, static fn (object $its): bool => $its->term->id === $one->id))),
            'gaps' => $beside === null ? [] : array_values(array_map(Comparison::gap(...), array_filter($beside->gaps, static fn (array $its): bool => $its['term']->id === $one->id))),
            'credits' => $one->credits->map(TermInWords::credit(...))->values()->all(), 'credit_notes' => $speaks && $keeps && in_array($one->kind, [EnterpriseTerm::REBATE, EnterpriseTerm::BONUS, EnterpriseTerm::CREDIT], true) ? Credits::open($one, $reader) : [],
            'could_replace' => $one->isDraft() && $keeps ? $this->couldReplace($one, $reader) : [],
        ];
    }

    /** @return list<array{value: int, title: string}> the terms of the same kind that hold, whose place a draft could take */
    private function couldReplace(EnterpriseTerm $term, User $reader): array
    {
        return EnterpriseTerm::query()->where('legal_entity_id', $term->legal_entity_id)->where('kind', $term->kind)->where('state', EnterpriseTerm::VERIFIED)->with(Terms::WITH)->orderBy('id')->get()->filter(static fn (EnterpriseTerm $one): bool => Terms::isShown($one, $reader))
            ->map(static fn (EnterpriseTerm $one): array => ['value' => (int) $one->id, 'title' => $one->agreedWith().', '.$one->holds_from->toDateString()])->values()->all();
    }
}
