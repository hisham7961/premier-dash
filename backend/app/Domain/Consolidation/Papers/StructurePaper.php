<?php

declare(strict_types=1);

namespace App\Domain\Consolidation\Papers;

use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Consolidation\Matching\Duplicates;
use App\Models\ConsolidationGroup;
use App\Models\ConsolidationMember;
use App\Models\ConsolidationPairRuling;
use App\Models\ConsolidationStructure;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Model;

/** Who belongs to a group, how much of each is the group's, and how each is taken in. */
final readonly class StructurePaper implements Paper
{
    public function __construct(private Duplicates $duplicates) {}

    public function model(): string
    {
        return ConsolidationStructure::class;
    }

    public function operation(): string
    {
        return ApprovalOperation::CONSOLIDATION_STRUCTURE_APPROVE;
    }

    public function called(): string
    {
        return 'structure';
    }

    public function refuses(ConsolidationGroup $group, array $given): array
    {
        $listed = $group->companyIds();
        $members = $given['members'] ?? [];
        $companies = array_map(static fn (array $one): int => (int) $one['company_id'], $members);
        $problems = [];

        foreach ($members as $one) {
            $control = (string) $one['control'];
            $problems[] = match (true) {
                ! in_array((int) $one['company_id'], $listed, true) => 'company_not_of_the_group',
                ($control === ConsolidationMember::HEAD) !== ((int) $one['company_id'] === (int) $group->company_id) => 'head_is_the_company_of_the_group',
                $control === ConsolidationMember::HEAD && ! BigDecimal::of((string) $one['ownership'])->isEqualTo(100) => 'head_is_owned_whole',
                ! in_array($one['method'], ConsolidationMember::METHODS_OF[$control], true) => 'method_does_not_follow_control',
                ($one['joined_on'] ?? null) !== null && ($one['left_on'] ?? null) !== null && $one['left_on'] < $one['joined_on'] => 'left_before_it_joined',
                default => null,
            };
        }

        if (count($companies) !== count(array_unique($companies))) {
            $problems[] = 'company_stated_twice';
        }

        $pairs = [];

        foreach ($given['rulings'] ?? [] as $one) {
            [$first, $second] = self::pair($one);
            $counts = ($one['counts_company_id'] ?? null) === null ? null : (int) $one['counts_company_id'];
            $pairs[] = $first.':'.$second;
            $problems[] = match (true) {
                $first === $second, array_diff([$first, $second], $listed) !== [] => 'company_not_of_the_group',
                $one['verdict'] === ConsolidationPairRuling::SAME && ! in_array($counts, [$first, $second], true) => 'say_which_one_counts',
                default => null,
            };
        }

        if (count($pairs) !== count(array_unique($pairs))) {
            $problems[] = 'pair_stated_twice';
        }

        return array_values(array_unique(array_filter($problems)));
    }

    public function write(Model $paper, array $given): void
    {
        $paper->fill(['effective_from' => $given['effective_from'], 'note' => $given['note'] ?? null])->save();
        $paper->members()->delete();
        $paper->rulings()->delete();

        foreach ($given['members'] ?? [] as $one) {
            ConsolidationMember::query()->create([
                'consolidation_structure_id' => $paper->id,
                'company_id' => (int) $one['company_id'],
                'ownership' => (string) $one['ownership'],
                'control' => $one['control'],
                'method' => $one['method'],
                'joined_on' => $one['joined_on'] ?? null,
                'left_on' => $one['left_on'] ?? null,
                'investment' => $one['investment'] ?? null,
                'basis' => $one['basis'] ?? null,
            ]);
        }

        foreach ($given['rulings'] ?? [] as $one) {
            [$first, $second] = self::pair($one);
            ConsolidationPairRuling::query()->create([
                'consolidation_structure_id' => $paper->id,
                'company_id' => $first,
                'other_company_id' => $second,
                'verdict' => $one['verdict'],
                'counts_company_id' => $one['verdict'] === ConsolidationPairRuling::SAME ? (int) $one['counts_company_id'] : null,
                'basis' => $one['basis'] ?? null,
            ]);
        }

        $paper->unsetRelations();
    }

    public function missing(Model $paper): array
    {
        /** @var ConsolidationStructure $paper */
        $listed = $paper->group->companyIds();
        $members = $paper->members->keyBy(static fn (ConsolidationMember $one): int => (int) $one->company_id);
        $rulings = $paper->rulings->keyBy(static fn (ConsolidationPairRuling $one): string => $one->company_id.':'.$one->other_company_id);
        $problems = array_diff($listed, $members->keys()->all()) === [] ? [] : ['company_not_stated'];

        foreach ($members as $one) {
            if ($one->method === ConsolidationMember::EXCLUDED && trim((string) $one->basis) === '') {
                $problems[] = 'left_out_without_a_reason';
            }

            if (in_array($one->method, [ConsolidationMember::PROPORTIONATE, ConsolidationMember::EQUITY], true) && BigDecimal::of((string) $one->ownership)->isZero()) {
                $problems[] = 'no_share_to_take_in';
            }
        }

        foreach ($this->duplicates->among($listed) as $pair) {
            if (! $rulings->has($pair['company'].':'.$pair['other'])) {
                $problems[] = 'kept_twice_and_nobody_said';
            }
        }

        foreach ($rulings as $ruling) {
            $copy = self::copy($ruling);

            if ($copy !== null && $members->get($copy)?->method !== ConsolidationMember::EXCLUDED) {
                $problems[] = 'the_copy_is_left_out';
            }
        }

        return array_values(array_unique($problems));
    }

    public function payload(Model $paper): array
    {
        /** @var ConsolidationStructure $paper */
        return [
            'group' => (int) $paper->consolidation_group_id,
            'version' => (int) $paper->version,
            'effective_from' => $paper->effective_from->toDateString(),
            'note' => $paper->note,
            'members' => $paper->members->sortBy('company_id')->map(static fn (ConsolidationMember $one): array => [
                'company_id' => (int) $one->company_id,
                'ownership' => self::plain((string) $one->ownership),
                'control' => $one->control,
                'method' => $one->method,
                'joined_on' => $one->joined_on?->toDateString(),
                'left_on' => $one->left_on?->toDateString(),
                'investment' => $one->investment,
                'basis' => $one->basis,
            ])->values()->all(),
            'rulings' => $paper->rulings->sortBy(['company_id', 'other_company_id'])->map(static fn (ConsolidationPairRuling $one): array => [
                'company_id' => (int) $one->company_id,
                'other_company_id' => (int) $one->other_company_id,
                'verdict' => $one->verdict,
                'counts_company_id' => $one->counts_company_id === null ? null : (int) $one->counts_company_id,
                'basis' => $one->basis,
            ])->values()->all(),
        ];
    }

    /** The one of a pair that is left out because the other is the same company, or null where they are two. */
    public static function copy(ConsolidationPairRuling $ruling): ?int
    {
        return $ruling->verdict !== ConsolidationPairRuling::SAME ? null
            : (int) ((int) $ruling->counts_company_id === (int) $ruling->company_id ? $ruling->other_company_id : $ruling->company_id);
    }

    /** Without the noughts the column adds, so the same share always reads and signs the same. */
    private static function plain(string $share): string
    {
        return (string) BigDecimal::of($share)->toScale(6, RoundingMode::HalfUp)->strippedOfTrailingZeros();
    }

    /**
     * @param  array<string, mixed>  $one
     * @return array{0: int, 1: int}
     */
    private static function pair(array $one): array
    {
        $pair = [(int) $one['company_id'], (int) $one['other_company_id']];
        sort($pair);

        return $pair;
    }
}
