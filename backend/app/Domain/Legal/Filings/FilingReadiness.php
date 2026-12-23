<?php

declare(strict_types=1);

namespace App\Domain\Legal\Filings;

use App\Models\LegalFiling;
use App\Models\LegalFilingArtifact;
use App\Models\User;

/**
 * Whether one filing may go forward, and everything that keeps it back.
 *
 * There is no score and no percentage. Each check is met or it is not, one that could not be made
 * is not met, and each one that is not says why.
 *
 * @phpstan-import-type Reason from FilingCloses
 */
final class FilingReadiness
{
    /** Something keeps it back. */
    public const HELD = 'held';

    public const READY_FOR_REVIEW = 'ready_for_review';

    public const READY_FOR_APPROVAL = 'ready_for_approval';

    /** Approved here, and waiting for somebody to hand it in. */
    public const READY_TO_SUBMIT = 'ready_to_submit';

    /** It has left. What happens now is the authority's to say. */
    public const HANDED_IN = 'handed_in';

    public const STATES = [self::HELD, self::READY_FOR_REVIEW, self::READY_FOR_APPROVAL, self::READY_TO_SUBMIT, self::HANDED_IN];

    public const FIELDS = 'fields';

    public const DOCUMENT = 'document';

    public const VALIDATION = 'validation';

    public const CLOSES = 'closes';

    /** What a reviewer needs before them. The closes can still be on their way. */
    public const BEFORE_REVIEW = [self::FIELDS, self::DOCUMENT, self::VALIDATION];

    public function __construct(
        private readonly FilingContents $contents,
        private readonly FilingCloses $closes,
    ) {}

    /**
     * @param  ?User  $reader  whose words the reasons are for; null where only the answer matters
     * @return array{
     *     state: string,
     *     may_ask: list<string>,
     *     checks: list<array{key: string, met: bool, reasons: list<Reason>}>,
     *     holding: list<string>,
     *     closes: list<array<string, mixed>>,
     *     figures_moved: bool,
     *     disclaimer: array{en: string, ar: string},
     * }
     */
    public function of(LegalFiling $filing, ?User $reader = null, ?FilingContent $content = null): array
    {
        $content ??= $this->contents->of($filing);
        $document = FilingApproval::documentOf($filing);
        $moved = $document !== null && ($document->figures_digest !== $content->digest()
            // A company that takes another name later did not hand in a wrong one.
            || (! $filing->isFiled() && FilingContents::movedBeside($filing, $document)));
        $closes = $this->closes->covering($filing->book(), $filing->period_from->toDateString(), $filing->period_to->toDateString(), $reader);

        $checks = [
            self::check(self::FIELDS, array_map(static fn (FilingLine $line): array => [
                'code' => $line->state.':'.$line->key,
                'message' => $line->label.': '.($line->why ?? 'Not filled.'),
                'message_ar' => $line->labelAr.': '.($line->whyAr ?? 'غير معبّأة.'),
            ], $content->holding())),
            self::check(self::DOCUMENT, self::aboutTheDocument($document, $moved)),
            self::check(self::VALIDATION, self::aboutItsValidation($document)),
            ['key' => self::CLOSES, 'met' => $closes['met'], 'reasons' => $closes['reasons']],
        ];

        $holding = array_values(array_column(array_filter($checks, static fn (array $check): bool => ! $check['met']), 'key'));
        $reviewed = $filing->status === LegalFiling::IN_REVIEW && FilingApproval::standing($filing, FilingApproval::REVIEW, $document) !== null;
        $approved = $filing->status === LegalFiling::APPROVED && FilingApproval::standing($filing, FilingApproval::APPROVE, $document) !== null;

        return [
            'state' => match (true) {
                $filing->isFiled() => self::HANDED_IN,
                $holding !== [] => self::HELD,
                $approved => self::READY_TO_SUBMIT,
                $reviewed => self::READY_FOR_APPROVAL,
                default => self::READY_FOR_REVIEW,
            },
            // A review may be asked for while the books are still being closed. An approval may not.
            'may_ask' => $filing->isFiled() || $approved || FilingApproval::waiting($filing) !== null ? [] : array_values(array_filter([
                ! $reviewed && array_intersect($holding, self::BEFORE_REVIEW) === [] ? FilingApproval::REVIEW : null,
                $reviewed && $holding === [] ? FilingApproval::APPROVE : null,
            ])),
            'checks' => $checks,
            'holding' => $holding,
            'closes' => $closes['periods'],
            'figures_moved' => $moved,
            'disclaimer' => self::disclaimer(),
        ];
    }

    /**
     * What a review or an approval may not go ahead over.
     *
     * @return list<string>
     */
    public function problemsAsking(LegalFiling $filing, string $stage): array
    {
        $holding = $this->of($filing)['holding'];

        if ($stage === FilingApproval::REVIEW) {
            $holding = array_values(array_intersect($holding, self::BEFORE_REVIEW));
        }

        $problems = array_map(static fn (string $check): string => 'held_by_'.$check, $holding);

        if ($stage === FilingApproval::APPROVE
            && FilingApproval::standing($filing, FilingApproval::REVIEW, FilingApproval::documentOf($filing)) === null) {
            $problems[] = 'review_not_standing';
        }

        return $problems;
    }

    /** @return array{en: string, ar: string} */
    public static function disclaimer(): array
    {
        return [
            'en' => 'Approving a filing here sends it to nobody. It has been submitted only once somebody records the submission, and accepted only once the authority says so.',
            'ar' => 'اعتماد الإقرار هنا لا يرسله إلى أي جهة. ولا يُعدّ مقدَّماً إلا بعد تسجيل تقديمه، ولا مقبولاً إلا حين تقول الجهة ذلك.',
        ];
    }

    /** @return list<Reason> */
    private static function aboutTheDocument(?LegalFilingArtifact $document, bool $moved): array
    {
        return match (true) {
            $document === null => [[
                'code' => 'no_document',
                'message' => 'No document has been made from it yet.',
                'message_ar' => 'لم يُعَدّ منه مستند بعد.',
            ]],
            $moved => [[
                'code' => 'figures_moved',
                'message' => 'The figures, the answers, the rules, or a number or name on record changed after the last document was made. Make it again.',
                'message_ar' => 'تغيّرت بعد إعداد آخر مستند الأرقام أو الإجابات أو القواعد، أو رقم أو اسم مسجَّل. أعِد إعداده.',
            ]],
            FilingApproval::hashInStorage($document) !== $document->content_sha256 => [[
                'code' => 'document_not_as_made',
                'message' => 'The file in storage is not the one that was made. Make it again.',
                'message_ar' => 'الملف المحفوظ ليس هو الذي أُعدّ. أعِد إعداده.',
            ]],
            default => [],
        };
    }

    /** @return list<Reason> */
    private static function aboutItsValidation(?LegalFilingArtifact $document): array
    {
        $said = $document?->validation;

        if ($document !== null && in_array($said['outcome'] ?? null, FilingChecks::PASSED, true)) {
            return [];
        }

        $outcome = $said['outcome'] ?? null;

        return match ($outcome) {
            FilingChecks::INVALID, FilingChecks::INCOMPLETE => array_map(static fn (array $finding): array => [
                'code' => $outcome.':'.$finding['rule'],
                'message' => $finding['message'],
                'message_ar' => $finding['message_ar'],
            ], $said['findings']),
            FilingChecks::NOT_VALIDATED => [[
                'code' => FilingChecks::NOT_VALIDATED,
                'message' => 'No maintained validator has checked this document against its taxonomy, so nobody can say it is valid.',
                'message_ar' => 'لم يفحص مدقّق معتمد هذا المستند وفق تصنيفه، فلا يمكن القول إنه صالح.',
            ]],
            default => [[
                'code' => 'nothing_to_check',
                'message' => 'There is no document to check yet.',
                'message_ar' => 'لا يوجد مستند لفحصه بعد.',
            ]],
        };
    }

    /**
     * @param  list<Reason>  $reasons
     * @return array{key: string, met: bool, reasons: list<Reason>}
     */
    private static function check(string $key, array $reasons): array
    {
        return ['key' => $key, 'met' => $reasons === [], 'reasons' => $reasons];
    }
}
