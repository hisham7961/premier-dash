<?php

declare(strict_types=1);

namespace App\Domain\Legal\Modules\Records;

use App\Domain\Support\Figures;
use App\Models\ComplianceRecord;
use App\Models\ComplianceRecordLink;
use Carbon\CarbonImmutable;

/**
 * What a record says about itself that somebody should look at.
 *
 * Each is read from what was recorded and asks for a person. None says a law was broken: more
 * installations than were bought, or data in a place nobody agreed to, is a fact about the
 * register, and what follows from it is somebody's judgement.
 */
final class RecordFindings
{
    public const OVER_DEPLOYED = 'over_deployed';

    public const LICENCE_NEEDS_REVIEW = 'licence_needs_review';

    public const LICENCE_NOT_KNOWN = 'licence_not_known';

    public const PLACE_MISMATCH = 'place_mismatch';

    public const PLACE_UNCERTAIN = 'place_uncertain';

    public const TRANSFER_UNRESOLVED = 'transfer_unresolved';

    public const NO_CURRENT_AGREEMENT = 'no_current_agreement';

    public const NOT_CLASSED = 'not_classed';

    public const NOT_AWARE_YET = 'no_awareness_time';

    public const FINDINGS_OPEN = 'findings_open';

    public const NO_PROOF_KEPT = 'no_proof_kept';

    public const AWAITING_DECISION = 'awaiting_decision';

    public const DECISION_REFUSED = 'decision_refused';

    public const NOT_CONFIRMED = 'not_confirmed';

    public const READ_IN_ITS_PAPER = 'read_in_its_paper';

    /** Roles under which a provider handles personal data for the business. */
    private const HANDLES_DATA = ['processor', 'subprocessor', 'joint_controller', 'not_determined'];

    /**
     * @return list<array{key: string, en: string, ar: string}>
     */
    public static function of(ComplianceRecord $record, ?CarbonImmutable $today = null): array
    {
        if (! $record->isLive()) {
            return [];
        }

        $data = is_array($record->data) ? $record->data : [];

        $found = match ($record->kind) {
            'software_licence' => self::deployment($data),
            'software_component' => self::openSource($data),
            'residency_record' => self::place($data),
            'data_transfer' => self::transfer($record, $data, $today),
            'service_dependency' => self::agreement($record, $data, $today),
            'digital_service' => isset($data['classification']) ? [] : [self::say(self::NOT_CLASSED,
                'Nobody has classed this service in this market, so no duties can be listed for it.',
                'لم تُصنَّف هذه الخدمة في هذا السوق بعد، فلا يمكن إدراج أي واجبات لها.')],
            'breach' => self::breach($record),
            'security_assessment' => ($data['open_findings'] ?? 0) > 0 ? [self::say(self::FINDINGS_OPEN,
                sprintf('Findings still open: %d.', $data['open_findings']),
                sprintf('ملاحظات لم تُغلق بعد: %d.', $data['open_findings']))] : [],
            'digital_agreement' => ($data['proof_kept'] ?? []) === ['none'] ? [self::say(self::NO_PROOF_KEPT,
                'No proof of acceptance is kept.',
                'لا يُحفظ أي دليل على القبول.')] : [],
            default => [],
        };

        return [...$found, ...self::decision($record)];
    }

    /**
     * How much was read in the paper an entry rests on that nobody has compared with the entry.
     *
     * Beside the others and not among them, because it is asked of the paper and not of the entry.
     *
     * @return array{key: string, en: string, ar: string}
     */
    public static function readInItsPaper(int $waiting): array
    {
        return self::say(self::READ_IN_ITS_PAPER,
            sprintf('Read in its document and not compared with this entry yet: %d.', $waiting),
            sprintf('ما قُرئ في مستنده ولم يُقارَن بهذا القيد بعد: %d.', $waiting));
    }

    /** @return list<array{key: string, en: string, ar: string}> */
    private static function decision(ComplianceRecord $record): array
    {
        if ($record->awaitsConfirmation()) {
            return [self::say(self::NOT_CONFIRMED,
                'Read from a document by a machine and not confirmed by a person. Do not rely on it yet.',
                'قرأته الآلة من مستند ولم يؤكده شخص بعد. لا تعتمد عليه حتى يُؤكَّد.')];
        }

        if ($record->definition()?->decided !== true) {
            return [];
        }

        return match (RecordDecision::of($record)->state) {
            RecordVocabulary::DECISION_APPROVED => [],
            RecordVocabulary::DECISION_REFUSED => [self::say(self::DECISION_REFUSED,
                'It was refused and does not count.', 'رُفض ولا يُعتدّ به.')],
            default => [self::say(self::AWAITING_DECISION,
                'It does not count until somebody other than the person who recorded it approves it.',
                'لا يُعتدّ به حتى يعتمده شخص غير الذي سجّله.')],
        };
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<array{key: string, en: string, ar: string}>
     */
    private static function deployment(array $data): array
    {
        $entitled = $data['entitled'] ?? null;
        $deployed = $data['deployed'] ?? null;

        if (! is_int($entitled) || ! is_int($deployed) || $deployed <= $entitled) {
            return [];
        }

        return [self::say(self::OVER_DEPLOYED,
            sprintf('More is in use than was bought: %d against %d.', $deployed, $entitled),
            sprintf('المستخدم أكثر من المستحق: %d مقابل %d.', $deployed, $entitled))];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<array{key: string, en: string, ar: string}>
     */
    private static function openSource(array $data): array
    {
        if (isset($data['determination'])) {
            return [];
        }

        $spdx = (string) ($data['spdx_id'] ?? '');

        if (OpenSourceTerms::of($spdx) === null) {
            return [self::say(self::LICENCE_NOT_KNOWN,
                'This licence identifier is not one we recognise. Somebody has to read the licence.',
                'معرّف الرخصة غير معروف لدينا. يجب أن يقرأ أحدهم الرخصة.')];
        }

        return match (OpenSourceTerms::conflictWith($spdx, (string) ($data['distribution'] ?? ''))) {
            'same_licence' => [self::say(self::LICENCE_NEEDS_REVIEW,
                'Needs review: this licence may ask that the product carrying it use the same licence. No determination is recorded.',
                'يحتاج مراجعة: قد تشترط هذه الرخصة أن يحمل المنتج الذي يتضمن المكوّن الرخصة نفسها. لم يُسجَّل أي قرار.')],
            'network_use' => [self::say(self::LICENCE_NEEDS_REVIEW,
                'Needs review: this licence may ask that people using the service over a network be offered the source. No determination is recorded.',
                'يحتاج مراجعة: قد تشترط هذه الرخصة إتاحة المصدر لمن يستخدم الخدمة عبر الشبكة. لم يُسجَّل أي قرار.')],
            default => [],
        };
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<array{key: string, en: string, ar: string}>
     */
    private static function place(array $data): array
    {
        $actual = $data['actual_place'] ?? null;
        $required = $data['required_places'] ?? [];

        if (! is_string($actual) || ! is_array($required) || $required === []) {
            return [];
        }

        $rule = Figures::name((string) ($data['asked_by_reference'] ?? ''));
        $here = Places::named($actual);
        $allowed = array_map(Places::named(...), $required);
        $en = implode(' or ', array_column($allowed, 'name'));
        $ar = implode(' أو ', array_column($allowed, 'name_ar'));

        return match (Places::within($actual, $required)) {
            true => [],
            null => [self::say(self::PLACE_UNCERTAIN,
                sprintf('Stored in %s, and it has to be in %s. Record the country to be sure. Asked for by: %s.', $here['name'], $en, $rule),
                sprintf('محفوظة في %s ويجب أن تكون في %s. سجّل الدولة للتأكد. الجهة الطالبة: %s.', $here['name_ar'], $ar, $rule))],
            false => [self::say(self::PLACE_MISMATCH,
                sprintf('Stored in %s, but it has to be in %s. Asked for by: %s.', $here['name'], $en, $rule),
                sprintf('محفوظة في %s، ويجب أن تكون في %s. الجهة الطالبة: %s.', $here['name_ar'], $ar, $rule))],
        };
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<array{key: string, en: string, ar: string}>
     */
    private static function transfer(ComplianceRecord $record, array $data, ?CarbonImmutable $today): array
    {
        if (($data['mechanism'] ?? 'unknown') === 'unknown') {
            return [self::say(self::TRANSFER_UNRESOLVED,
                'Unresolved: nobody has recorded what allows this transfer.',
                'غير محسوم: لم يُسجَّل ما الذي يجيز هذا النقل.')];
        }

        return RecordPosition::of($record, $today)->standing === RecordVocabulary::STANDING_EXPIRED
            ? [self::say(self::TRANSFER_UNRESOLVED,
                'Unresolved: the mechanism that allowed this transfer has run out.',
                'غير محسوم: انتهت الآلية التي كانت تجيز هذا النقل.')]
            : [];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<array{key: string, en: string, ar: string}>
     */
    private static function agreement(ComplianceRecord $record, array $data, ?CarbonImmutable $today): array
    {
        if (! in_array($data['role'] ?? null, self::HANDLES_DATA, true)) {
            return [];
        }

        $current = $record->links
            ->filter(static fn (ComplianceRecordLink $link): bool => $link->relation === 'agreement')
            ->contains(static fn (ComplianceRecordLink $link): bool => $link->linked instanceof ComplianceRecord
                && RecordPosition::counts($link->linked, $today));

        return $current ? [] : [self::say(self::NO_CURRENT_AGREEMENT,
            'No current data processing agreement is recorded for this provider.',
            'لا توجد اتفاقية معالجة بيانات سارية مسجلة لهذا المزوّد.')];
    }

    /** @return list<array{key: string, en: string, ar: string}> */
    private static function breach(ComplianceRecord $record): array
    {
        return $record->known_at !== null ? [] : [self::say(self::NOT_AWARE_YET,
            'Nobody has recorded when the business became aware, so no deadline can be stated.',
            'لم يُسجَّل وقت علم المنشأة، فلا يمكن ذكر أي موعد.')];
    }

    /** @return array{key: string, en: string, ar: string} */
    private static function say(string $key, string $en, string $ar): array
    {
        return ['key' => $key, 'en' => $en, 'ar' => $ar];
    }
}
