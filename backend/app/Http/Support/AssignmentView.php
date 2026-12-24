<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Access\AdviserAssignments;
use App\Domain\Legal\Modules\Reports\ComplianceReports;
use App\Domain\Legal\RecordPage;
use App\Domain\Reporting\ExportNames;
use App\Models\AdviserAssignment;
use App\Models\LegalDataRoom;
use App\Models\ReportExport;
use App\Models\User;
use App\Models\UserLegalEntityAccess;
use Illuminate\Database\Eloquent\Collection;

/**
 * What was given to an adviser, as either side of the engagement reads it.
 *
 * Each record is named as its own page would name it to this reader. One the reader may not open any
 * more has no name, and the line still says that something of its kind was given.
 */
final readonly class AssignmentView
{
    /** What each kind is called in the one list of records. */
    private const NAMED_AS = ['obligation' => 'duty'];

    /** Where a page about the whole entity stands. A compliance report has its place among the adviser's own pages. */
    private const PAGES = [
        'compliance_standing' => '/legal/status',
        'tax_position' => '/legal/tax-position',
        'tax_registrations' => '/legal/tax-registrations',
        'tax_thresholds' => '/legal/thresholds',
        'corporate_file' => '/legal/entities/{entity}',
        'governance' => '/legal/governance',
        'risk_picture' => '/legal/risks',
        'law' => '/legal/rules',
    ];

    private const WITH = ['givenBy:id,name,deleted_at', 'revokedBy:id,name,deleted_at'];

    public function __construct(private RecordNames $names, private ComplianceReports $reports) {}

    /**
     * What stands or stood under one engagement, what stands first.
     *
     * @return list<array<string, mixed>>
     */
    public function under(UserLegalEntityAccess $engagement, User $reader): array
    {
        $rows = AdviserAssignment::query()
            ->where('legal_entity_id', $engagement->legal_entity_id)->where('engagement_id', $engagement->id)
            // For the adviser what is over is not there any more. The business keeps the whole list.
            ->when($reader->isFromOutside(), static fn ($given) => $given->standing())
            ->with(self::WITH)
            ->orderByRaw('revoked_at is not null, id desc')->limit(500)->get();

        return $this->rows($rows, $reader);
    }

    /**
     * @param  Collection<int, AdviserAssignment>  $given
     * @return list<array<string, mixed>>
     */
    public function rows(Collection $given, User $reader): array
    {
        $given->loadMissing(self::WITH);
        $named = $given->whereNotNull('subject_id')->groupBy('subject_kind')
            ->map(fn (Collection $some, string $kind): array => $this->namesOf($kind, $some->pluck('subject_id')->map(intval(...))->all(), $reader));

        return $given->map(function (AdviserAssignment $one) use ($named, $reader): array {
            $kind = (string) $one->subject_kind;
            $name = $kind === AdviserAssignment::REGISTER
                ? $this->page((string) $one->register_key, (int) $one->legal_entity_id)
                : self::onTheirPages($one, $named[$kind][(int) $one->subject_id] ?? ['title' => null, 'title_ar' => null, 'to' => null], $reader);
            $state = $one->state();

            return [
                'id' => (int) $one->id,
                'kind' => $kind,
                'kind_label' => Words::name('legal_advisers.assigned.'.$kind),
                'subject_id' => $one->subject_id === null ? null : (int) $one->subject_id,
                'page' => $one->register_key,
                'title' => $name['title'],
                'title_ar' => $name['title_ar'] ?? $name['title'],
                'to' => $state === AdviserAssignment::STANDING ? $name['to'] : null,
                'purpose' => $one->purpose,
                'copies' => (bool) $one->may_take_copy,
                'from' => $one->starts_at->toIso8601String(),
                'until' => $one->expires_at->toIso8601String(),
                'state' => $state,
                'state_label' => Words::name('legal_advisers.assignment_state.'.$state),
                'because' => $one->origin === AdviserAssignment::GIVEN ? null : Words::text('legal_advisers.assigned_because.'.$one->origin),
                'given_by' => $one->givenBy?->name,
                'given_at' => $one->created_at?->toIso8601String(),
            ] + ($reader->isFromOutside() ? [] : [
                'ended_at' => $one->revoked_at?->toIso8601String(),
                'ended_by' => $one->revokedBy?->name,
                'ended_because' => $one->revoked_reason,
            ]);
        })->values()->all();
    }

    /**
     * Where an adviser reads it. A room is entered from their own pages, and so is a paper where the
     * register is not theirs to open.
     *
     * @param  array{title: ?string, title_ar: ?string, to: ?string}  $name
     * @return array{title: ?string, title_ar: ?string, to: ?string}
     */
    private static function onTheirPages(AdviserAssignment $one, array $name, User $reader): array
    {
        if (! $reader->isFromOutside()) {
            return $name;
        }

        $at = match (true) {
            $one->subject_kind === 'data_room' => '/legal/portal/rooms/'.$one->subject_id,
            $one->origin === AdviserAssignment::HANDED_OVER => '/legal/portal/papers',
            default => null,
        };

        return $at === null ? $name : ['to' => RecordPage::of($at, (int) $one->legal_entity_id)] + $name;
    }

    /**
     * The kinds that can be given and the pages that have a name, each under the part an engagement has to
     * name for it.
     *
     * @return array{kinds: list<array<string, mixed>>, pages: list<array<string, mixed>>}
     */
    public function choices(): array
    {
        $kinds = [];

        foreach (AdviserAssignment::AREA_OF as $kind => $area) {
            $kinds[] = ['key' => $kind, 'area' => $area] + Words::name('legal_advisers.assigned.'.$kind);
        }

        $pages = array_map(fn (string $key): array => $this->named($key), array_keys(AdviserAssignments::REGISTERS));

        foreach ($this->reports->describe() as $report) {
            $pages[] = $this->named(AdviserAssignments::REPORT.$report['key']);
        }

        return ['kinds' => $kinds, 'pages' => $pages];
    }

    public function isAPage(string $key): bool
    {
        return isset(AdviserAssignments::REGISTERS[$key])
            || (str_starts_with($key, AdviserAssignments::REPORT) && ComplianceReports::exists(substr($key, strlen(AdviserAssignments::REPORT))));
    }

    /** @return array{name: string, name_ar: string} */
    public function pageCalled(string $key): array
    {
        if (! $this->isAPage($key)) {
            return ['name' => $key, 'name_ar' => $key];
        }

        $page = $this->page($key, 0);

        return ['name' => $page['title'], 'name_ar' => $page['title_ar']];
    }

    /** @return array<string, mixed> */
    private function named(string $key): array
    {
        $page = $this->page($key, 0);

        return ['key' => $key, 'area' => AdviserAssignments::areaOfRegister($key), 'name' => $page['title'], 'name_ar' => $page['title_ar']]
            + (str_starts_with($key, AdviserAssignments::REPORT) ? ['means' => null, 'means_ar' => null] : [
                'means' => __('legal_advisers.page_means.'.$key, locale: 'en'), 'means_ar' => __('legal_advisers.page_means.'.$key, locale: 'ar'),
            ]);
    }

    /** @return array{title: string, title_ar: string, to: string} */
    private function page(string $key, int $entity): array
    {
        if (str_starts_with($key, AdviserAssignments::REPORT)) {
            $of = substr($key, strlen(AdviserAssignments::REPORT));
            $report = array_column($this->reports->describe(), null, 'key')[$of] ?? ['label' => $of, 'label_ar' => $of];

            return ['title' => $report['label'], 'title_ar' => $report['label_ar'], 'to' => (string) RecordPage::of('/legal/portal/reports?report='.$of, $entity)];
        }

        return [
            'title' => (string) __('legal_advisers.page.'.$key, locale: 'en'),
            'title_ar' => (string) __('legal_advisers.page.'.$key, locale: 'ar'),
            'to' => (string) RecordPage::of(str_replace('{entity}', (string) $entity, self::PAGES[$key]), $entity),
        ];
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, array{title: ?string, title_ar: ?string, to: ?string}>
     */
    private function namesOf(string $kind, array $ids, User $reader): array
    {
        // They were let into the room, and read its name inside.
        if ($kind === 'data_room' && $reader->isFromOutside()) {
            return LegalDataRoom::query()->whereKey($ids)->get(['id', 'name'])->mapWithKeys(static fn (LegalDataRoom $room): array => [
                (int) $room->id => ['title' => $room->name, 'title_ar' => null, 'to' => null],
            ])->all();
        }

        if ($kind !== 'report') {
            return $this->names->of(self::NAMED_AS[$kind] ?? $kind, $ids, $reader);
        }

        return ReportExport::query()->whereKey($ids)->get()->mapWithKeys(static fn (ReportExport $file): array => [
            (int) $file->id => ['title' => ExportNames::of($file)['en'], 'title_ar' => ExportNames::of($file)['ar'], 'to' => null],
        ])->all();
    }
}
