<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Access\EngagementInForce;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Legal\Advisers\AdviceSubject;
use App\Domain\Legal\Advisers\OpensReports;
use App\Domain\Legal\Registry\LegalRecords;
use App\Domain\Reporting\ExportNames;
use App\Models\LegalDocument;
use App\Models\LegalFiling;
use App\Models\LegalObligation;
use App\Models\LegalRuleVersion;
use App\Models\ReportExport;
use App\Models\User;
use App\Models\UserLegalEntityAccess;
use Illuminate\Database\Eloquent\Builder;

/**
 * What an adviser can be asked about under one engagement, to choose from, and whether a report can
 * be given to them.
 */
final class AskableRecords implements OpensReports
{
    private const MOST = 50;

    public function __construct(
        private readonly EngagementInForce $engagements,
        private readonly RecordNames $names,
        private readonly LegalDocumentView $papers,
    ) {}

    /**
     * The latest records of one kind, as rows to choose from.
     *
     * @return list<array<string, mixed>>
     */
    public function of(string $kind, UserLegalEntityAccess $engagement, User $asker, ?string $words): array
    {
        $entity = (int) $engagement->legal_entity_id;

        return match ($kind) {
            AdviceSubject::OBLIGATION => LegalObligation::query()
                ->where('legal_entity_id', $entity)
                ->with('rule:id,title,title_ar')
                ->when(filled($words), static fn (Builder $rows) => self::dutyCalled($rows, $words))
                ->orderByRaw('due_on is null, due_on desc')
                ->limit(self::MOST)
                ->get()
                ->map(static fn (LegalObligation $one): array => self::row($kind, (int) $one->id, $one->called()['en'], $one->called()['ar'], [
                    'period' => $one->period_key, 'due_on' => $one->due_on?->toDateString(),
                ]))->all(),
            AdviceSubject::FILING => LegalFiling::query()
                ->where('legal_entity_id', $entity)
                ->with('obligation.rule:id,title,title_ar')
                ->when(filled($words), static fn (Builder $rows) => $rows->where(static fn (Builder $one) => $one
                    ->where('form_code', 'ilike', self::like($words))
                    ->orWhereHas('obligation', static fn (Builder $duty) => self::dutyCalled($duty, $words))))
                ->orderByDesc('id')
                ->limit(self::MOST)
                ->get()
                ->map(static fn (LegalFiling $one): array => self::row(
                    $kind,
                    (int) $one->id,
                    $one->obligation?->called()['en'] ?? (string) $one->form_code,
                    $one->obligation?->called()['ar'] ?? (string) $one->form_code,
                    ['from' => $one->period_from?->toDateString(), 'until' => $one->period_to?->toDateString(), 'version' => (int) $one->version],
                ))->all(),
            AdviceSubject::RULE_VERSION => LegalRuleVersion::query()
                ->with('rule:id,title,title_ar')
                ->when(filled($words), static fn ($rows) => $rows->whereHas('rule', static fn ($rule) => $rule->where('title', 'ilike', self::like($words))->orWhere('title_ar', 'ilike', self::like($words))))
                ->orderByDesc('id')
                ->limit(self::MOST)
                ->get()
                ->map(static fn (LegalRuleVersion $one): array => self::row(
                    $kind,
                    (int) $one->id,
                    (string) ($one->rule?->title ?? $one->version_label),
                    (string) ($one->rule?->title_ar ?: $one->rule?->title ?? $one->version_label),
                    ['version' => $one->version_label, 'from' => $one->effective_from?->toDateString()],
                ))->all(),
            AdviceSubject::REPORT => ReportExport::query()
                ->where('user_id', $asker->id)
                ->where('status', ReportExport::COMPLETED)
                ->whereNotNull('content_sha256')
                ->orderByDesc('id')
                ->limit(200)
                ->get()
                // Another entity's report is not offered, and neither is one that is gone or that
                // holds what the engagement does not open.
                ->filter(fn (ReportExport $file): bool => $file->legalEntityIds() === [$entity]
                    && (blank($words) || mb_stripos(implode(' ', ExportNames::of($file)), trim($words)) !== false)
                    && $this->problemsGiving($file, $engagement) === [])
                ->take(self::MOST)
                ->map(static fn (ReportExport $file): array => self::row($kind, (int) $file->id, ExportNames::of($file)['en'], ExportNames::of($file)['ar'], [
                    // Two of one name were made on one day as often as not, so the moment tells them apart.
                    'format' => (string) $file->format, 'made_at' => $file->created_at?->toIso8601String(),
                ]))->values()->all(),
            default => [],
        };
    }

    /** What each kind that is only read, and never put to an adviser as a question, is called in the one list of records. */
    private const READ_ONLY = ['document' => 'document', 'letter' => 'letter', 'case' => 'case', 'risk' => 'risk', 'registration' => 'registration', 'data_room' => 'data_room'];

    /**
     * What can be assigned under one engagement, as rows to choose from: whatever can be asked about, and
     * the papers, letters, cases, risks, registrations and rooms this person may open themselves.
     *
     * @return list<array<string, mixed>>
     */
    public function assignable(string $kind, UserLegalEntityAccess $engagement, User $giver, ?string $words): array
    {
        if (! isset(self::READ_ONLY[$kind])) {
            return $this->of($kind, $engagement, $giver, $words);
        }

        $rows = LegalRecords::get(self::READ_ONLY[$kind])->model::query()
            ->where('legal_entity_id', $engagement->legal_entity_id)
            // One that was replaced is read from the one that took its place.
            ->when($kind === 'document', static fn (Builder $papers) => $papers->whereNull('superseded_by_id'))
            ->orderByDesc('id')->limit(500)->pluck('id')->map(intval(...))->all();

        // Looked for in the names this person is shown, so that a search tells nothing of the others.
        $wanted = mb_strtolower(trim((string) $words));
        $named = array_filter(
            $this->openTo($giver, $kind, $rows),
            static fn (array $name): bool => $wanted === '' || str_contains(mb_strtolower($name['title'].' '.$name['title_ar']), $wanted),
        );
        krsort($named);

        return array_map(
            static fn (int $id): array => self::row($kind, $id, (string) $named[$id]['title'], (string) $named[$id]['title_ar'], []),
            array_slice(array_keys($named), 0, self::MOST),
        );
    }

    /**
     * Those of these records that this person may open and hand on, with what each is called. The others
     * are as unknown as a number nobody has.
     *
     * @param  list<int>  $ids
     * @return array<int, array{title: ?string, title_ar: ?string}>
     */
    public function mayGive(string $kind, array $ids, UserLegalEntityAccess $engagement, User $giver): array
    {
        if (isset(self::READ_ONLY[$kind])) {
            $here = LegalRecords::get(self::READ_ONLY[$kind])->model::query()
                ->where('legal_entity_id', $engagement->legal_entity_id)->whereKey($ids)->pluck('id')->map(intval(...))->all();

            return $this->openTo($giver, $kind, $here);
        }

        $found = [];

        foreach ($ids as $id) {
            $subject = AdviceSubject::find($kind, $id, (int) $engagement->legal_entity_id);

            if ($subject !== null && $subject->mayBeAskedAboutBy($giver)
                && (! $subject->record instanceof ReportExport || $this->problemsGiving($subject->record, $engagement) === [])) {
                $found[$id] = ['title' => $subject->title, 'title_ar' => $subject->titleAr];
            }
        }

        return $found;
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, array{title: ?string, title_ar: ?string}>
     */
    private function openTo(User $giver, string $kind, array $ids): array
    {
        $named = array_filter($this->names->of(self::READ_ONLY[$kind], $ids, $giver), static fn (array $name): bool => $name['title'] !== null);

        if ($kind === 'document') {
            // Handing a paper on takes being allowed its file.
            $papers = LegalDocument::query()->whereKey(array_keys($named))->with('attachment')->get()->keyBy('id');
            $named = array_filter($named, fn (int $id): bool => isset($papers[$id]) && $this->papers->mayHandOn($papers[$id], $giver), ARRAY_FILTER_USE_KEY);
        }

        return $named;
    }

    /**
     * Why a file cannot be given to the adviser, or nothing.
     *
     * @return list<string>
     */
    public function problemsGiving(ReportExport $file, UserLegalEntityAccess $engagement): array
    {
        if (! $file->isDownloadable()) {
            return ['report_not_ready'];
        }

        return match (true) {
            self::adviserOf($engagement) === null => ['not_an_adviser'],
            ! $this->opens($file, $engagement) => ['report_needs_more'],
            default => [],
        };
    }

    /**
     * Asked as the adviser and under this engagement: every company the file covers has to be opened to
     * them, and everything it holds.
     */
    public function opens(ReportExport $file, UserLegalEntityAccess $engagement): bool
    {
        $adviser = self::adviserOf($engagement);

        // An adviser reading their own review is held to this engagement already.
        if ($adviser === null || $this->engagements->isHeld($adviser)) {
            return $adviser !== null && $this->opensAllOf($file, $adviser);
        }

        $this->engagements->hold($adviser, $engagement);

        try {
            return $this->opensAllOf($file, $adviser);
        } finally {
            $this->engagements->release();
        }
    }

    private static function adviserOf(UserLegalEntityAccess $engagement): ?User
    {
        $adviser = $engagement->user()->with('role')->first();

        return $adviser instanceof User && $adviser->isFromOutside() ? $adviser : null;
    }

    private function opensAllOf(ReportExport $file, User $adviser): bool
    {
        $companies = array_map(intval(...), (array) ($file->filters['companies'] ?? []));

        return array_diff($companies, $this->engagements->companyIds($adviser)) === []
            && array_diff($file->legalEntityIds(), LegalEntityContext::grantedTo($adviser)) === []
            && ExportContents::readableBy($file, $adviser);
    }

    /** @param  array<string, mixed>  $said */
    private static function row(string $kind, int $id, string $title, string $titleAr, array $said): array
    {
        return ['kind' => $kind, 'id' => $id, 'title' => $title, 'title_ar' => $titleAr] + $said
            + ['period' => null, 'due_on' => null, 'from' => null, 'until' => null, 'version' => null, 'format' => null, 'made_at' => null];
    }

    /** A duty goes by the name of its rule or, where somebody recorded it by hand, by the one they gave it. */
    private static function dutyCalled(Builder $duties, string $words): Builder
    {
        $like = self::like($words);

        return $duties->where(static fn (Builder $one) => $one
            ->where('manual_title', 'ilike', $like)
            ->orWhere('manual_title_ar', 'ilike', $like)
            ->orWhereHas('rule', static fn (Builder $rule) => $rule->where('title', 'ilike', $like)->orWhere('title_ar', 'ilike', $like)));
    }

    private static function like(?string $words): string
    {
        return '%'.addcslashes(trim((string) $words), '%_\\').'%';
    }
}
