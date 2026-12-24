<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Legal\Officer\AutonomyCatalogue;
use App\Domain\Legal\Officer\OfficerWords;
use App\Domain\Legal\Outward\OutwardActs;
use App\Domain\Legal\Outward\OutwardCarriers;
use App\Domain\Legal\Outward\OutwardOutcomes;
use App\Domain\Legal\Registry\LegalRecords;
use App\Domain\Legal\Work\WorkAbout;
use App\Models\Approval;
use App\Models\LegalEntity;
use App\Models\LegalOutwardAttempt;
use App\Models\LegalOutwardOutcome;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Everything of one entity's that has to do with the outside: what somebody allowed, what was done, and
 * what was tried from here and stopped.
 *
 * What an approval says word for word is on the approval's own page, for whoever may read it there. Here
 * it is named, and a line about a record the reader may not open is counted and not shown.
 */
final class OutwardView
{
    /** How many of each are shown. Whether there are more is said beside them. */
    public const SHOWN = 50;

    /** @var array<string, array<int, array{title: ?string, title_ar: ?string, to: ?string}>> */
    private array $names = [];

    /** @var array<string, int> */
    private array $notNamed = ['allowed' => 0, 'done' => 0, 'tried' => 0];

    /** @var array<string, bool> */
    private array $more = [];

    public function __construct(
        private readonly OutwardCarriers $carriers,
        private readonly CompanyContext $companies,
        private readonly RecordNames $records,
    ) {}

    /** @return array{data: array<string, mixed>, meta: array<string, mixed>} */
    public function of(LegalEntity $entity, User $reader): array
    {
        $approvals = $this->newest('allowed', Approval::query()
            ->where('legal_entity_id', '=', $entity->id)
            ->whereIn('operation', array_map(static fn (string $one): string => (string) AutonomyCatalogue::approvalFor($one), OutwardOutcomes::OPERATIONS))
            ->whereIn('status', [Approval::PENDING, Approval::APPROVED])
            ->whereNull('consumed_at')
            ->with(['requester:id,name', 'decider:id,name']));
        $done = $this->newest('done', $this->reached(LegalOutwardOutcome::query(), $entity)->with('recorder:id,name'));
        $tried = $this->newest('tried', $this->reached(LegalOutwardAttempt::query(), $entity)->with('actor:id,name'));

        $this->names = $this->named($approvals, $done, $tried, $reader);
        $work = WorkAbout::openOn($tried, $reader);

        return [
            'data' => [
                'allowed' => $approvals->map(fn (Approval $row): ?array => $this->allowed($row, $reader))->filter()->values()->all(),
                'done' => $done->map(fn (LegalOutwardOutcome $row): ?array => $this->done($row, $reader))->filter()->values()->all(),
                // With who is finding out what became of it, where nobody has heard back.
                'tried' => $tried->map(function (LegalOutwardAttempt $row) use ($work): ?array {
                    $line = $this->tried($row);

                    return $line === null ? null : $line + ['work' => $work[(int) $row->id] ?? null];
                })->filter()->values()->all(),
            ],
            'meta' => [
                'operations' => $this->operations(),
                'may_ask' => $reader->hasPermission(Permissions::LEGAL_MANAGE_OBLIGATIONS),
                'may_try' => $reader->hasPermission(Permissions::LEGAL_APPROVE_ACTIONS),
                'shown' => self::SHOWN,
                'more' => $this->more,
                'not_named' => $this->notNamed,
            ],
        ];
    }

    /** @return array<string, mixed>|null */
    public function tried(LegalOutwardAttempt $row): ?array
    {
        $about = $this->about('tried', $row->subject_kind, $row->subject_id === null ? null : (int) $row->subject_id);

        return $about === false ? null : [
            'id' => (int) $row->id,
            'operation' => self::operation((string) $row->operation),
            'state' => OfficerWords::of('attempt_state', (string) $row->state),
            'made_by' => OfficerWords::of('attempt_by', (string) $row->made_by),
            'by' => $row->actor?->only(['id', 'name']),
            'about' => $about,
            'reasons' => array_map(OfficerWords::why(...), array_values((array) $row->reasons)),
            'approval' => self::approval($row->approval_id),
            'at' => $row->attempted_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed>|null */
    private function allowed(Approval $row, User $reader): ?array
    {
        $operation = (string) OutwardOutcomes::operationOf((string) $row->operation);
        $about = $this->about('allowed', $row->subject_type === null ? null : LegalRecords::keyOf((string) $row->subject_type), $row->subject_id === null ? null : (int) $row->subject_id);

        return $about === false ? null : [
            'id' => (int) $row->id,
            'operation' => self::operation($operation),
            'state' => OfficerWords::of('allowed_state', match (true) {
                $row->isPending() => 'waiting',
                $row->hasExpired() => 'expired',
                default => 'allowed',
            }),
            'about' => $about,
            'asked_by' => $row->requester?->only(['id', 'name']),
            'asked_at' => $row->requested_at?->toIso8601String(),
            'decided_by' => $row->decider?->only(['id', 'name']),
            'decided_at' => $row->decided_at?->toIso8601String(),
            'expires_at' => $row->expires_at?->toIso8601String(),
            // The act itself is done outside. What is done here is to write down that it was.
            'may_record' => $row->isUsable() && app(ApprovalGate::class)->stillGivenBy($row) && $reader->hasPermission(Permissions::LEGAL_MANAGE_OBLIGATIONS),
            'to' => self::approval($row->id)['to'] ?? null,
        ];
    }

    /** @return array<string, mixed>|null */
    private function done(LegalOutwardOutcome $row, User $reader): ?array
    {
        $about = $this->about('done', $row->subject_kind, $row->subject_id === null ? null : (int) $row->subject_id);
        $words = $reader->hasPermission(Permissions::LEGAL_VIEW_SENSITIVE_PARTIES);

        return $about === false ? null : [
            'id' => (int) $row->id,
            'operation' => self::operation((string) $row->operation),
            'about' => $about,
            'done_on' => $row->done_on?->toDateString(),
            // Null as well where the paper is not this reader's to open.
            'evidence' => $this->names['document'][(int) $row->evidence_document_id] ?? null,
            'reference' => $words ? $row->reference : null,
            'reference_withheld' => ! $words && $row->reference !== null,
            'recorded_by' => $row->recorder?->only(['id', 'name']),
            'recorded_at' => $row->created_at?->toIso8601String(),
            'approval' => self::approval($row->approval_id),
        ];
    }

    /**
     * What a line is about, null where it is about nothing on file, or false where the reader may not know.
     *
     * @return array<string, mixed>|null|false
     */
    private function about(string $list, ?string $kind, ?int $id): array|null|false
    {
        if ($kind === null || $id === null || ! LegalRecords::has($kind)) {
            return null;
        }

        $name = $this->names[$kind][$id] ?? null;

        if ($name === null) {
            $this->notNamed[$list]++;

            return false;
        }

        $what = LegalRecords::get($kind);

        return ['kind' => ['code' => $kind, 'en' => $what->label, 'ar' => $what->labelAr], 'id' => $id] + $name;
    }

    /** @return array{code: string, en: string, ar: string} */
    private static function operation(string $code): array
    {
        // One nobody listed was refused by name, so its name is what there is to show.
        return AutonomyCatalogue::has($code) ? OfficerWords::of('operation', $code) : ['code' => $code, 'en' => $code, 'ar' => $code];
    }

    /** @return array{id: int, to: string}|null */
    private static function approval(mixed $id): ?array
    {
        return $id === null ? null : ['id' => (int) $id, 'to' => '/legal/approvals?request='.(int) $id];
    }

    /** @return list<array<string, mixed>> the acts that reach outside, and what each can be about */
    private function operations(): array
    {
        $about = OutwardActs::about();

        return array_values(array_map(fn (array $one): array => $one + [
            // Shipped with none, so the answer to an attempt is always that nothing here can reach the other side.
            'connected' => $this->carriers->for((string) $one['key']) !== null,
            'asked_for_here' => in_array($one['key'], OutwardOutcomes::OPERATIONS, true),
            'can_be_about' => array_map(
                static fn (string $kind): array => ['code' => $kind, 'en' => LegalRecords::get($kind)->label, 'ar' => LegalRecords::get($kind)->labelAr],
                $about[$one['key']] ?? [],
            ),
        ], array_filter(AutonomyCatalogue::manifest(), static fn (array $one): bool => $one['class'] === AutonomyCatalogue::APPROVAL_REQUIRED)));
    }

    /**
     * What stands under a company the reader was not given is not theirs to count either.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $rows
     * @return Builder<TModel>
     */
    private function reached(Builder $rows, LegalEntity $entity): Builder
    {
        return $rows->where('legal_entity_id', '=', $entity->id)->where(fn (Builder $either): Builder => $either
            ->whereNull('company_id')
            ->orWhereIn('company_id', $this->companies->grantedIds()));
    }

    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $rows
     * @return Collection<int, TModel>
     */
    private function newest(string $list, Builder $rows): Collection
    {
        $found = $rows->latest('id')->limit(self::SHOWN + 1)->get();
        $this->more[$list] = $found->count() > self::SHOWN;

        return $found->take(self::SHOWN);
    }

    /**
     * @param  Collection<int, Approval>  $approvals
     * @param  Collection<int, LegalOutwardOutcome>  $done
     * @param  Collection<int, LegalOutwardAttempt>  $tried
     * @return array<string, array<int, array{title: ?string, title_ar: ?string, to: ?string}>>
     */
    private function named(Collection $approvals, Collection $done, Collection $tried, User $reader): array
    {
        $asked = [];

        foreach ($approvals as $row) {
            $asked[$row->subject_type === null ? '' : (string) LegalRecords::keyOf((string) $row->subject_type)][] = (int) $row->subject_id;
        }

        foreach ([...$done, ...$tried] as $row) {
            $asked[(string) $row->subject_kind][] = (int) $row->subject_id;
        }

        foreach ($done as $row) {
            $asked['document'][] = (int) $row->evidence_document_id;
        }

        unset($asked['']);
        $names = [];

        foreach ($asked as $kind => $ids) {
            $names[$kind] = $this->records->of((string) $kind, $ids, $reader);
        }

        return $names;
    }
}
