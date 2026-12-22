<?php

declare(strict_types=1);

namespace App\Domain\Legal\Modules\Requirements;

use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Legal\Modules\ComplianceModule;
use App\Domain\Legal\Modules\Records\RecordDisclosure;
use App\Domain\Legal\Modules\Records\RecordField;
use App\Domain\Legal\Modules\Records\RecordKind;
use App\Domain\Legal\Modules\Records\RecordPosition;
use App\Domain\Legal\Modules\Records\RecordVocabulary;
use App\Domain\Legal\Modules\Requirements\RequirementVocabulary as Words;
use App\Models\ComplianceRecord;
use App\Models\ComplianceRequirement;
use App\Models\LegalEntity;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * What an entity has to hold beside what it holds: permits, insurance cover, a party's documents.
 *
 * What is needed comes only from requirements, whose last word names it: `permit.food_handling`
 * needs a permit of that type. A country with no approved rule is reported as not known. It is
 * never "nothing is missing", because nobody has said what would be.
 */
final readonly class RequiredVersusHeld
{
    public const HELD = 'held';

    public const LAPSED = 'lapsed';

    public const INCOMPLETE = 'incomplete';

    public const MISSING = 'missing';

    public const UNKNOWN = 'unknown';

    /** @var list<string> The worst first, which is the order they are listed in. */
    public const STATES = [self::MISSING, self::LAPSED, self::INCOMPLETE, self::UNKNOWN, self::HELD];

    public function __construct(private ModuleCoverage $coverage) {}

    /** The register whose entries answer a requirement of this module, where it keeps one. */
    public static function answeringKind(ComplianceModule $module): ?RecordKind
    {
        foreach ($module->kinds() as $kind) {
            if ($kind->answers !== null) {
                return $kind;
            }
        }

        return null;
    }

    /** @return list<array<string, mixed>> */
    public function of(LegalEntity $entity, ComplianceModule $module, ?CarbonImmutable $today = null): array
    {
        $kind = self::answeringKind($module);
        $field = $kind?->answers === null ? null : $kind->field($kind->answers);

        if ($kind === null || $field === null) {
            return [];
        }

        $today ??= BusinessTime::today();
        $held = ComplianceRecord::query()
            ->where('legal_entity_id', $entity->id)
            ->ofKind($kind->key)
            ->live()
            ->with(['amounts', 'links', 'approval'])
            ->orderBy('id')
            ->get();

        $needed = ComplianceRequirement::query()
            ->where('legal_entity_id', $entity->id)
            ->where('module_key', $module->key)
            ->current()
            ->where('applicability', '<>', Words::DOES_NOT_APPLY)
            ->with(['rule', 'subject', 'jurisdiction'])
            ->orderBy('id')
            ->get();

        $lines = [];

        foreach ($needed as $requirement) {
            $type = $this->typeNeeded($requirement, $kind, $field);
            $lines[] = $this->line($requirement, $type, $field, $type === null ? collect() : $this->answering($held, $requirement, $field, $type), $today);
        }

        foreach ($this->coverage->of($entity, $module) as $country) {
            if ($country['state'] !== ModuleCoverage::COVERED) {
                $lines[] = [
                    'type' => null, 'label' => null, 'label_ar' => null,
                    'jurisdiction' => $country['jurisdiction'],
                    'state' => self::UNKNOWN,
                    ...self::reason(ModuleCoverage::NO_APPROVED_RULE),
                    'requirement_id' => null, 'activity_codes' => [], 'records' => [], 'lacking' => [],
                ];
            }
        }

        usort($lines, static fn (array $a, array $b): int => array_search($a['state'], self::STATES, true) <=> array_search($b['state'], self::STATES, true));

        return $lines;
    }

    /**
     * Why a line is not known, or an entry does not answer it, in the words a reader sees.
     *
     * @return array{because: string|null, because_label: string|null, because_label_ar: string|null}
     */
    private static function reason(?string $because): array
    {
        $words = match ($because) {
            null => null,
            'not_known_whether_it_applies' => ['Whether this applies here has not been settled.', 'لم يُحسم هل ينطبق هذا هنا.'],
            'the_rule_does_not_name_a_type' => ['The rule does not name which of these it needs.', 'لا تسمّي القاعدة النوع المطلوب.'],
            'nobody_is_on_file' => ['Nobody is recorded yet, so there is nobody to check.', 'لم يُسجَّل أحد بعد، فلا يوجد من يُتحقَّق من مستنداته.'],
            'the_entry_names_no_country' => ['The entry does not say which country it covers.', 'لا يذكر القيد الدولة التي يغطيها.'],
            ModuleCoverage::NO_APPROVED_RULE => ['No approved rule covers this country, so what it needs is not known.', 'لا توجد قاعدة معتمدة لهذه الدولة، فالمطلوب فيها غير معروف.'],
        };

        return ['because' => $because, 'because_label' => $words[0] ?? null, 'because_label_ar' => $words[1] ?? null];
    }

    /** @return array<string, array{en: string, ar: string}> */
    public static function stateLabels(): array
    {
        return [
            self::MISSING => ['en' => 'Missing', 'ar' => 'غير موجود'],
            self::LAPSED => ['en' => 'Lapsed', 'ar' => 'منتهٍ'],
            self::INCOMPLETE => ['en' => 'Held, but the entry is incomplete', 'ar' => 'موجود، لكن بياناته ناقصة'],
            self::UNKNOWN => ['en' => 'Not known', 'ar' => 'غير معروف'],
            self::HELD => ['en' => 'Held', 'ar' => 'موجود'],
        ];
    }

    /** What is asked for: the last word of the rule, or the entry a person tied the requirement to. */
    private function typeNeeded(ComplianceRequirement $requirement, RecordKind $kind, RecordField $field): ?string
    {
        $known = array_keys($field->options);
        $segments = explode('.', (string) $requirement->rule?->key);
        $named = str_replace('-', '_', (string) end($segments));

        if (in_array($named, $known, true)) {
            return $named;
        }

        $subject = $requirement->subject;
        $value = $subject?->kind === $kind->key ? $subject->fieldValue($field->key) : null;

        return is_string($value) && in_array($value, $known, true) ? $value : null;
    }

    /**
     * @param  Collection<int, ComplianceRecord>  $held
     * @return Collection<int, ComplianceRecord>
     */
    private function answering(Collection $held, ComplianceRequirement $requirement, RecordField $field, string $type): Collection
    {
        $activities = $requirement->activity_codes ?? [];

        return $held->filter(static function (ComplianceRecord $record) use ($requirement, $field, $type, $activities): bool {
            $elsewhere = $requirement->jurisdiction_id !== null && $record->jurisdiction_id !== null
                && (int) $record->jurisdiction_id !== (int) $requirement->jurisdiction_id;
            $forSomethingElse = $activities !== [] && $record->activity_code !== null
                && ! in_array($record->activity_code, $activities, true);

            if ($elsewhere || $forSomethingElse) {
                return false;
            }

            // A person's file answers for every document it should hold, so all of them are looked at.
            return $field->type === RecordField::CHOICES || $record->fieldValue($field->key) === $type;
        })->values();
    }

    /**
     * @param  Collection<int, ComplianceRecord>  $answering
     * @return array<string, mixed>
     */
    private function line(ComplianceRequirement $requirement, ?string $type, RecordField $field, Collection $answering, CarbonImmutable $today): array
    {
        $option = $type === null ? null : ($field->options[$type] ?? null);
        $lacking = $field->type === RecordField::CHOICES
            ? $answering->reject(static fn (ComplianceRecord $record): bool => in_array($type, (array) $record->fieldValue($field->key), true))
            : collect();

        [$state, $because] = match (true) {
            $requirement->applicability === Words::UNDECIDED => [self::UNKNOWN, 'not_known_whether_it_applies'],
            $type === null => [self::UNKNOWN, 'the_rule_does_not_name_a_type'],
            $field->type === RecordField::CHOICES => [match (true) {
                $answering->isEmpty() => self::UNKNOWN,
                $lacking->isNotEmpty() => self::MISSING,
                default => self::HELD,
            }, $answering->isEmpty() ? 'nobody_is_on_file' : null],
            default => $this->stateOf($requirement, $answering, $today),
        };

        return [
            'type' => $type,
            'label' => $option[0] ?? $requirement->title,
            'label_ar' => $option[1] ?? ($requirement->title_ar ?? $requirement->title),
            'jurisdiction' => RecordDisclosure::place($requirement->jurisdiction),
            'state' => $state,
            ...self::reason($because),
            'requirement_id' => (int) $requirement->id,
            'activity_codes' => $requirement->activity_codes ?? [],
            'records' => $answering->map(static fn (ComplianceRecord $record): array => [
                'id' => (int) $record->id,
                'label' => $record->label,
                'label_ar' => $record->label_ar ?? $record->label,
                'reference' => $record->reference,
                'standing' => RecordPosition::of($record, $today)->standing,
                'ends_on' => $record->ends_on?->toDateString(),
            ])->values()->all(),
            'lacking' => $lacking->pluck('id')->map(intval(...))->values()->all(),
        ];
    }

    /**
     * @param  Collection<int, ComplianceRecord>  $answering
     * @return array{0: string, 1: string|null}
     */
    private function stateOf(ComplianceRequirement $requirement, Collection $answering, CarbonImmutable $today): array
    {
        if ($answering->isEmpty()) {
            return [self::MISSING, null];
        }

        $placed = $answering->filter(static fn (ComplianceRecord $record): bool => $requirement->jurisdiction_id === null || $record->jurisdiction_id !== null);

        if ($placed->contains(static fn (ComplianceRecord $record): bool => RecordPosition::counts($record, $today))) {
            return [self::HELD, null];
        }

        if ($placed->isEmpty()) {
            return [self::INCOMPLETE, 'the_entry_names_no_country'];
        }

        $standings = $placed->map(static fn (ComplianceRecord $record): string => RecordPosition::of($record, $today)->standing);

        return $standings->every(static fn (string $standing): bool => $standing === RecordVocabulary::STANDING_EXPIRED)
            ? [self::LAPSED, null]
            : [self::INCOMPLETE, null];
    }
}
