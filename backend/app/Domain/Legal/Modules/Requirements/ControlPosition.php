<?php

declare(strict_types=1);

namespace App\Domain\Legal\Modules\Requirements;

use App\Domain\Access\EntityClock;
use App\Domain\Legal\Modules\Controls\ControlVocabulary;
use App\Domain\Legal\Modules\Controls\InternalControls;
use App\Models\ComplianceControl;
use App\Models\ComplianceControlTest;
use App\Models\ComplianceRequirement;
use Carbon\CarbonImmutable;

/**
 * Whether the controls linked to a requirement are working, and never whether it is met.
 *
 * A requirement nobody has linked a control to is "not known", which is not the same as failing:
 * the control may exist and nobody has written it down.
 */
final readonly class ControlPosition
{
    public const UNKNOWN = 'unknown';

    /** Every linked control was found working at its last test, inside the window. */
    public const WORKING = 'working';

    /** At least one was found not working at its last test. */
    public const FAILING = 'failing';

    /** Linked, and at least one is incompletely defined or has no recent test. */
    public const NOT_TESTED = 'not_tested';

    /** @param  list<array<string, mixed>>  $controls */
    private function __construct(
        public string $state,
        public array $controls,
    ) {}

    public static function of(ComplianceRequirement $requirement, ?CarbonImmutable $asOf = null): self
    {
        $asOf ??= (new EntityClock)->date($requirement->loadMissing('legalEntity')->legalEntity);
        $since = $asOf->subDays(InternalControls::DEFAULT_WINDOW_DAYS)->toDateString();
        $lines = [];
        $states = [];

        foreach ($requirement->controls as $control) {
            $state = self::stateOf($control, $since);
            $states[] = $state;

            $lines[] = [
                'id' => (int) $control->id,
                'key' => $control->control_key,
                'title' => $control->title,
                'title_ar' => $control->title_ar,
                'state' => $state,
            ];
        }

        return new self(match (true) {
            $states === [] => self::UNKNOWN,
            in_array(self::FAILING, $states, true) => self::FAILING,
            in_array(self::NOT_TESTED, $states, true) => self::NOT_TESTED,
            default => self::WORKING,
        }, $lines);
    }

    private static function stateOf(ComplianceControl $control, string $since): string
    {
        if ($control->status !== ControlVocabulary::ACTIVE || ! $control->isComplete()) {
            return self::NOT_TESTED;
        }

        $last = $control->tests
            ->sortByDesc(static fn (ComplianceControlTest $test): string => $test->tested_on->toDateString().'#'.str_pad((string) $test->id, 20, '0', STR_PAD_LEFT))
            ->first();

        if ($last === null || ! $last->wasEvaluated() || $last->tested_on->toDateString() < $since) {
            return self::NOT_TESTED;
        }

        return $last->isEffective() ? self::WORKING : self::FAILING;
    }

    /** @return array<string, array{en: string, ar: string}> */
    public static function labels(): array
    {
        return [
            self::UNKNOWN => ['en' => 'No control is linked, so this is not known', 'ar' => 'لا يوجد ضابط مرتبط، فالأمر غير معروف'],
            self::WORKING => ['en' => 'Controls working at the last test', 'ar' => 'الضوابط فعّالة في آخر اختبار'],
            self::FAILING => ['en' => 'A control failed its last test', 'ar' => 'أخفق أحد الضوابط في آخر اختبار'],
            self::NOT_TESTED => ['en' => 'Not tested in the last year', 'ar' => 'لم تُختبر خلال السنة الأخيرة'],
        ];
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        $words = self::labels()[$this->state];

        return ['state' => $this->state, 'label' => $words['en'], 'label_ar' => $words['ar'], 'controls' => $this->controls];
    }
}
