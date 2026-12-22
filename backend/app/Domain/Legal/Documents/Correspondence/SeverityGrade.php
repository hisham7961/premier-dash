<?php

declare(strict_types=1);

namespace App\Domain\Legal\Documents\Correspondence;

use App\Domain\Legal\Documents\CorrespondenceVocabulary;
use App\Models\LegalCorrespondence;
use Carbon\CarbonImmutable;

/**
 * How serious a letter is, worked out from three things and saying which.
 *
 * What kind of letter it is, how long is left to answer, and whether it puts a figure on what it
 * wants. Two letters alike in those are graded alike. The size of the figure is not weighed: a
 * threshold for "large" would be this platform's invention, in whichever currency it was written.
 */
final class SeverityGrade
{
    /**
     * @return array{severity: string, severity_reason: string, severity_reason_ar: string, severity_inputs: array<string, mixed>}
     */
    public static function of(LegalCorrespondence $letter, bool $answered = false, ?CarbonImmutable $now = null): array
    {
        $kind = (string) $letter->classification;
        $weight = CorrespondenceVocabulary::CLASSIFICATION_WEIGHT[$kind] ?? 1;
        // An answered letter has no day left to miss, however long ago the one it gave went by.
        $left = $letter->deadlineIsActionable() && ! $answered ? ResponseDeadline::daysLeft($letter, $now) : null;
        $exposed = $letter->stated_amount !== null;

        // A clock nobody has checked weighs what a distant one does. Less, and a grave letter whose
        // deadline is unread would look safer than the same letter with months to run.
        $urgency = match (true) {
            $left === null => 1,
            $left <= 3 => 3,
            $left <= 14 => 2,
            default => 1,
        };

        $score = $weight + $urgency + ($exposed ? 1 : 0);

        $severity = match (true) {
            $weight === 0 => CorrespondenceVocabulary::NONE,
            $score >= 6 => CorrespondenceVocabulary::CRITICAL,
            $score >= 4 => CorrespondenceVocabulary::HIGH,
            // Low is only said of a letter whose clock somebody has checked.
            $score >= 3 || ($left === null && ! $answered) => CorrespondenceVocabulary::MEDIUM,
            default => CorrespondenceVocabulary::LOW,
        };

        $label = CorrespondenceVocabulary::classificationLabels()[$kind] ?? ['en' => $kind, 'ar' => $kind];

        return [
            'severity' => $severity,
            'severity_reason' => sprintf(
                'Graded from the kind of letter (%s), %s, and %s.',
                $label['en'],
                match (true) {
                    $answered => 'an answer already sent',
                    $left === null => 'no reviewed response deadline',
                    $left < 0 => Days::en(-$left).' past the confirmed deadline',
                    $left === 0 => 'a confirmed deadline that falls today',
                    default => Days::en($left).' left to the confirmed deadline',
                },
                $exposed ? 'an amount the letter states' : 'no amount recorded from it',
            ),
            'severity_reason_ar' => sprintf(
                'قُدِّرت من نوع الرسالة (%s)، ومن %s، ومن %s.',
                $label['ar'],
                match (true) {
                    $answered => 'إرسال الرد عليها',
                    $left === null => 'عدم وجود موعد رد مؤكَّد',
                    $left < 0 => 'انقضاء الموعد المؤكَّد منذ '.Days::ar(-$left),
                    $left === 0 => 'حلول الموعد المؤكَّد اليوم',
                    default => 'بقاء '.Days::ar($left).' على الموعد المؤكَّد',
                },
                $exposed ? 'وجود مبلغ تذكره الرسالة' : 'عدم تسجيل أي مبلغ منها',
            ),
            'severity_inputs' => [
                'classification' => $kind,
                'classification_weight' => $weight,
                'days_to_deadline' => $left,
                'answered' => $answered,
                'deadline_reviewed' => $letter->deadlineIsActionable(),
                'deadline_state' => (string) $letter->response_due_state,
                'urgency_weight' => $urgency,
                'amount_stated' => $exposed,
                'as_of' => ($now ?? CarbonImmutable::now())
                    ->setTimezone($letter->response_due_zone ?? config('premier.business_timezone', 'Asia/Kuwait'))
                    ->toDateString(),
            ],
        ];
    }
}
