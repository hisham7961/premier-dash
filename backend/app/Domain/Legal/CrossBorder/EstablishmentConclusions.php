<?php

declare(strict_types=1);

namespace App\Domain\Legal\CrossBorder;

use App\Domain\Access\AuditLogger;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Models\Approval;
use App\Models\CrossBorderDetermination;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * What a qualified person concluded where only one may: on a permanent establishment in a country, on
 * residence there, on being answerable there, on a supplier's claim to a treaty's rate.
 *
 * The conclusion is about one answer and stays with it. When the facts or the rules change, the
 * platform gives a new answer with no conclusion on it, and somebody has to look again.
 */
final readonly class EstablishmentConclusions
{
    /** question => the operation its conclusion is approved under, and what the audit log calls it */
    private const CONCLUDED = [
        CrossBorderVocabulary::PERMANENT_ESTABLISHMENT => [ApprovalOperation::ESTABLISHMENT_CONCLUDE, 'legal.permanent_establishment.concluded'],
        CrossBorderVocabulary::RESIDENCE => [ApprovalOperation::TAX_STANDING_CONCLUDE, 'legal.tax_standing.concluded'],
        CrossBorderVocabulary::ECONOMIC_NEXUS => [ApprovalOperation::TAX_STANDING_CONCLUDE, 'legal.tax_standing.concluded'],
        CrossBorderVocabulary::TREATY_ENTITLEMENT => [ApprovalOperation::TAX_STANDING_CONCLUDE, 'legal.tax_standing.concluded'],
    ];

    public function __construct(private ApprovalGate $approvals, private AuditLogger $audit) {}

    /** @return array<string, mixed> */
    public static function payload(CrossBorderDetermination $row, string $conclusion, string $why): array
    {
        return [
            'operation' => self::CONCLUDED[$row->question][0],
            'question' => $row->question,
            'determination_id' => (int) $row->id,
            'fingerprint' => $row->fingerprint,
            'conclusion' => $conclusion,
            'why' => trim($why),
        ];
    }

    /**
     * The open approvals of some answers, each with the words it is for.
     *
     * @param  array<int, array{id: int, status: string}>  $open
     * @return array<int, array{id: int, status: string, asked: array{conclusion: string, why: string}}>
     */
    public static function withTheirWords(array $open): array
    {
        $payloads = Approval::query()->whereKey(array_column($open, 'id'))->get(['id', 'payload'])->keyBy('id');

        return array_map(static fn (array $one): array => [
            ...$one, 'asked' => Arr::only($payloads->get($one['id'])->payload, ['conclusion', 'why']),
        ], $open);
    }

    /** @return array{0: Approval|null, 1: list<string>} */
    public function request(CrossBorderDetermination $row, string $conclusion, string $why, User $by): array
    {
        $problems = self::problemsWith($row, $conclusion, $why);

        return $problems !== [] ? [null, $problems] : $this->approvals->request(
            self::CONCLUDED[$row->question][0],
            $by,
            self::payload($row, $conclusion, $why),
            legalEntityId: (int) $row->legal_entity_id,
            jurisdictionId: $row->jurisdiction_id === null ? null : (int) $row->jurisdiction_id,
            subjectType: CrossBorderDetermination::class,
            subjectId: (int) $row->id,
            idempotencyKey: 'establishment:'.$row->id,
        );
    }

    /** @return array{0: CrossBorderDetermination|null, 1: list<string>} */
    public function conclude(CrossBorderDetermination $row, string $conclusion, string $why, int $approvalId, User $by): array
    {
        $problems = self::problemsWith($row, $conclusion, $why);

        if ($problems !== []) {
            return [null, $problems];
        }

        return DB::transaction(function () use ($row, $conclusion, $why, $approvalId, $by): array {
            [$approval, $refused] = $this->approvals->consume(
                self::CONCLUDED[$row->question][0], $approvalId, $by, self::payload($row, $conclusion, $why), 'establishment:'.$row->id,
            );

            if (! $approval instanceof Approval) {
                return [null, $refused];
            }

            $row->forceFill([
                'conclusion' => $conclusion,
                'conclusion_note' => trim($why),
                'approval_id' => (int) $approval->id,
                // Whoever answered for it, which is not always whoever wrote it down here.
                'concluded_by' => (int) ($approval->decided_by ?? $by->id),
                'concluded_at' => CarbonImmutable::now(),
            ])->save();

            $this->audit->log(self::CONCLUDED[$row->question][1], $row, [], [
                'legal_entity_id' => (int) $row->legal_entity_id,
                'question' => $row->question,
                'jurisdiction_id' => (int) $row->jurisdiction_id,
                'conclusion' => $conclusion,
                'approval_id' => (int) $approval->id,
            ], $by);

            return [$row, []];
        });
    }

    /** @return list<string> */
    private static function problemsWith(CrossBorderDetermination $row, string $conclusion, string $why): array
    {
        return array_keys(array_filter([
            'this_is_not_about_an_establishment' => ! isset(self::CONCLUDED[$row->question]),
            'a_newer_answer_has_replaced_it' => $row->superseded_by_id !== null,
            'it_already_has_a_conclusion' => $row->conclusion !== null,
            'the_conclusion_is_not_one_of_ours' => ! in_array($conclusion, CrossBorderVocabulary::CONCLUSIONS, true),
            'a_conclusion_needs_its_reasons' => trim($why) === '',
        ]));
    }
}
