<?php

declare(strict_types=1);

namespace App\Domain\Legal\Filings;

use App\Domain\Access\AuditLogger;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Models\Approval;
use App\Models\LegalAuthority;
use App\Models\LegalFormDefinition;
use App\Models\LegalTaxonomy;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * The forms and taxonomies authorities publish, as described here, version by version.
 *
 * A version is written as a draft, approved whole by somebody who may approve rules and did not
 * write it, and never edited after that. What the authority changes is another version beside it.
 *
 * One that was made up to try the software says so from the start. That is part of what it is, like
 * its number: it is never changed, and an invented version stands beside the authority's own.
 */
final class PublishedLibrary
{
    public const DESCRIBED = 'legal.filing_reference_described';

    public const CHANGED = 'legal.filing_reference_changed';

    public const REMOVED = 'legal.filing_reference_removed';

    public const APPROVAL_REQUESTED = 'legal.filing_reference_approval_requested';

    public const RETIRED = 'legal.filing_reference_retired';

    /** What is asked for when one is to be taken into use. */
    public const OPERATIONS = [
        LegalFormDefinition::class => ApprovalOperation::FILING_FORM_ADOPT,
        LegalTaxonomy::class => ApprovalOperation::TAXONOMY_ADOPT,
    ];

    public function __construct(
        private readonly ApprovalGate $approvals,
        private readonly FilingFigures $figures,
        private readonly AuditLogger $audit = new AuditLogger,
    ) {}

    /**
     * @param  class-string<LegalFormDefinition|LegalTaxonomy>  $kind
     * @param  array<string, mixed>  $input
     * @return array{0: LegalFormDefinition|LegalTaxonomy|null, 1: list<string>}
     */
    public function describe(string $kind, array $input, User $by): array
    {
        $authority = LegalAuthority::query()->find((int) ($input['authority_id'] ?? 0));

        if ($authority === null) {
            return [null, ['unknown:authority']];
        }

        $invented = (bool) ($input['test_only'] ?? false);
        $there = $kind::query()
            ->where('authority_id', '=', $authority->id)
            ->where('code', '=', $input['code'])
            ->where('version', '=', $input['version'])
            ->where('test_only', '=', $invented)
            ->exists();
        $problems = [...$this->problemsWith($input), ...($there ? ['version_exists'] : [])];

        if ($problems !== []) {
            return [null, $problems];
        }

        $row = $kind::query()->create([
            ...$this->writable($kind, $input),
            'jurisdiction_id' => $authority->jurisdiction_id,
            'authority_id' => $authority->id,
            'code' => $input['code'],
            'version' => $input['version'],
            'test_only' => $invented,
            'status' => $kind::DRAFT,
            'created_by' => $by->id,
            'writers' => [(int) $by->id],
        ]);

        $this->audit->log(self::DESCRIBED, $row, ['code' => $row->code, 'version' => $row->version, 'test_only' => $invented], actor: $by);

        return [$row, []];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return list<string>
     */
    public function change(LegalFormDefinition|LegalTaxonomy $row, array $input, User $by): array
    {
        $problems = [...self::problemsChanging($row), ...$this->problemsWith([
            'effective_from' => $row->effective_from->toDateString(),
            'effective_to' => $row->effective_to?->toDateString(),
            ...$input,
        ])];

        if ($problems !== []) {
            return $problems;
        }

        $before = $row->writtenBy($by)->getAttributes();
        $row->forceFill($this->writable($row::class, $input))->save();
        $this->audit->log(self::CHANGED, $row, ['fields' => array_keys(array_diff_assoc($row->getAttributes(), $before))], actor: $by);

        return [];
    }

    /** Only what nothing has been made from: a version that was ever approved is retired instead. @return list<string> */
    public function remove(LegalFormDefinition|LegalTaxonomy $row, User $by): array
    {
        $problems = self::problemsChanging($row);

        if ($problems !== []) {
            return $problems;
        }

        $this->audit->log(self::REMOVED, $row, ['code' => $row->code, 'version' => $row->version], actor: $by);
        $row->delete();

        return [];
    }

    /**
     * Ask for a version to be taken into use.
     *
     * @return array{0: ?Approval, 1: list<string>}
     */
    public function requestApproval(LegalFormDefinition|LegalTaxonomy $row, User $by): array
    {
        $problems = [...self::problemsChanging($row), ...$this->problemsAsking($row, $by)];

        if ($problems !== []) {
            return [null, $problems];
        }

        [$approval, $problems] = $this->approvals->request(
            operation: self::OPERATIONS[$row::class],
            by: $by,
            payload: $row->approvalPayload(),
            jurisdictionId: (int) $row->jurisdiction_id,
            subjectType: $row::class,
            subjectId: (int) $row->id,
            subjectVersion: $row->definitionDigest(),
        );

        if ($approval !== null) {
            $this->audit->log(self::APPROVAL_REQUESTED, $row, ['approval_id' => (int) $approval->id], actor: $by);
        }

        return [$approval, $problems];
    }

    /** Use it for nothing new. What was made from it still names it. @return list<string> */
    public function retire(LegalFormDefinition|LegalTaxonomy $row, User $by): array
    {
        if (! $row->isApproved()) {
            return [$row instanceof LegalTaxonomy ? 'taxonomy_not_approved' : 'form_not_approved'];
        }

        $row->forceFill(['status' => $row::RETIRED])->save();
        $this->audit->log(self::RETIRED, $row, ['code' => $row->code, 'version' => $row->version], actor: $by);

        return [];
    }

    /**
     * What a draft still needs before this reader can ask for it to be approved, in words. Nothing
     * for one that is past that.
     *
     * @return list<array{code: string, message: string, message_ar: string}>
     */
    public function stillNeeds(LegalFormDefinition|LegalTaxonomy $row, User $asks): array
    {
        return self::problemsChanging($row) === [] ? FilingWords::say($this->problemsAsking($row, $asks)) : [];
    }

    /**
     * How many people here may take it into use: they may approve rules, and neither wrote in it
     * nor ask for it.
     */
    public static function othersWhoMayApprove(LegalFormDefinition|LegalTaxonomy $row, ?int $askedBy): int
    {
        $needed = (string) ApprovalOperation::permissionFor(self::OPERATIONS[$row::class]);

        return User::query()
            ->where('is_active', true)
            ->with(['role.permissions', 'permissionOverrides'])
            ->get()
            ->filter(static fn (User $person): bool => (int) $person->id !== $askedBy
                && ! $row->wasWrittenBy($person)
                && $person->hasPermission($needed))
            ->count();
    }

    /** A request that nobody here could ever grant is not made. @return list<string> */
    private function problemsAsking(LegalFormDefinition|LegalTaxonomy $row, User $asks): array
    {
        return [
            ...$this->problemsAdopting($row),
            ...(self::othersWhoMayApprove($row, (int) $asks->id) === 0 ? ['nobody_else_to_approve'] : []),
        ];
    }

    /** What has to be in it before anybody is asked to approve it. @return list<string> */
    public function problemsAdopting(LegalFormDefinition|LegalTaxonomy $row): array
    {
        if ($row instanceof LegalFormDefinition) {
            return FormField::problems(array_map(FormField::read(...), $row->fields), array_keys($this->figures->catalogue()));
        }

        return TaxonomyLibrary::problemsAdopting($row);
    }

    /** @return list<string> */
    public static function problemsChanging(LegalFormDefinition|LegalTaxonomy $row): array
    {
        return match (true) {
            $row->status !== $row::DRAFT => ['approved_does_not_change'],
            $row->requestWaiting() !== null => ['waiting_for_a_decision'],
            default => [],
        };
    }

    /**
     * @param  array<string, mixed>  $input
     * @return list<string>
     */
    private function problemsWith(array $input): array
    {
        $to = $input['effective_to'] ?? null;
        $fields = array_map(FormField::read(...), array_values((array) ($input['fields'] ?? [])));

        return [
            ...($to !== null && CarbonImmutable::parse((string) $to)->lt(CarbonImmutable::parse((string) $input['effective_from'])) ? ['runs_backwards'] : []),
            // A form may be saved half described. What is described has to be right.
            ...($fields === [] ? [] : FormField::problems($fields, array_keys($this->figures->catalogue()))),
        ];
    }

    /**
     * @param  class-string<LegalFormDefinition|LegalTaxonomy>  $kind
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function writable(string $kind, array $input): array
    {
        $row = array_intersect_key($input, array_flip(['title', 'title_ar', 'published_at', 'effective_from', 'effective_to']));

        if ($kind === LegalTaxonomy::class) {
            return [...$row, ...array_intersect_key($input, ['entry_point' => true])];
        }

        return array_key_exists('fields', $input)
            // Kept as they are read, so what is approved is what is used and nothing else is in it.
            ? [...$row, 'fields' => array_map(static fn (array $field): array => FormField::read($field)->toArray(), array_values((array) $input['fields']))]
            : $row;
    }
}
