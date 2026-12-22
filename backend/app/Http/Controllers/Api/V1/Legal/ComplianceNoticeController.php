<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Legal\Modules\Notices\ComplianceNotices;
use App\Domain\Legal\Modules\Notices\NoticeDisclosure;
use App\Domain\Legal\Modules\Notices\NoticeVocabulary as Words;
use App\Http\Controllers\Api\V1\Legal\Concerns\AnswersForCompliance;
use App\Http\Controllers\Controller;
use App\Models\ComplianceNotice;
use App\Models\ComplianceRecord;
use App\Models\LegalEntity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The text of a breach notice or an answer to a person, from draft to "somebody handed it over".
 *
 * No route here delivers anything. The last one records what a person did by their own means.
 */
class ComplianceNoticeController extends Controller
{
    use AnswersForCompliance;

    public function __construct(private readonly ComplianceNotices $notices) {}

    public function store(Request $request, LegalEntity $entity, ComplianceRecord $record): JsonResponse
    {
        $this->sameEntity($entity, $record);

        $data = $request->validate([
            'purpose' => ['required', 'string', 'in:'.implode(',', Words::PURPOSES)],
            ...self::textRules(),
        ]);

        [$notice, $problems] = $this->notices->draft($record, $data, $this->reader($request));

        return $notice === null ? $this->refused($problems) : $this->answer($request, $notice, 201);
    }

    public function show(Request $request, LegalEntity $entity, ComplianceNotice $notice): JsonResponse
    {
        $this->sameEntity($entity, $notice);

        return $this->answer($request, $notice);
    }

    public function update(Request $request, LegalEntity $entity, ComplianceNotice $notice): JsonResponse
    {
        $this->sameEntity($entity, $notice);

        [$revised, $problems] = $this->notices->revise($notice, $request->validate(self::textRules()), $this->reader($request));

        return $revised === null ? $this->refused($problems) : $this->answer($request, $revised);
    }

    public function askForApproval(Request $request, LegalEntity $entity, ComplianceNotice $notice): JsonResponse
    {
        $this->sameEntity($entity, $notice);

        $data = $request->validate(['note' => ['sometimes', 'nullable', 'string', 'max:2000']]);
        [$asked, $problems] = $this->notices->askForApproval($notice, $this->reader($request), $data['note'] ?? null);

        return $asked === null ? $this->refused($problems) : $this->answer($request, $asked, 201);
    }

    /** A person says they gave the approved text to whoever it is for, and how. */
    public function recordHandover(Request $request, LegalEntity $entity, ComplianceNotice $notice): JsonResponse
    {
        $this->sameEntity($entity, $notice);

        $data = $request->validate([
            'given_at' => ['required', 'date'],
            'given_by_name' => ['required', 'string', 'max:160'],
            'given_how' => ['required', 'string', 'max:24'],
            'given_reference' => ['sometimes', 'nullable', 'string', 'max:160'],
            'proof_document_id' => ['sometimes', 'nullable', 'integer'],
        ]);

        [$given, $problems] = $this->notices->recordGiven($notice, $data, $this->reader($request));

        return $given === null ? $this->refused($problems) : $this->answer($request, $given);
    }

    public function withdraw(Request $request, LegalEntity $entity, ComplianceNotice $notice): JsonResponse
    {
        $this->sameEntity($entity, $notice);

        $data = $request->validate(['withdrawn_because' => ['required', 'string', 'max:255']]);
        [$withdrawn, $problems] = $this->notices->withdraw($notice, $data['withdrawn_because'], $this->reader($request));

        return $withdrawn === null ? $this->refused($problems) : $this->answer($request, $withdrawn);
    }

    private function answer(Request $request, ComplianceNotice $notice, int $status = 200): JsonResponse
    {
        $means = Words::meansLabels();

        $body = [
            'data' => NoticeDisclosure::visibleTo($this->reader($request))->payload($notice->load(NoticeDisclosure::WITH)),
            'meta' => [
                'legal_entity_id' => (int) $notice->legal_entity_id,
                'delivery_note' => __('legal.notice_is_never_delivered_from_here', [], 'en'),
                'delivery_note_ar' => __('legal.notice_is_never_delivered_from_here', [], 'ar'),
                'means' => array_map(static fn (string $value): array => [
                    'value' => $value, 'label' => $means[$value]['en'], 'label_ar' => $means[$value]['ar'],
                ], Words::MEANS),
            ],
        ];

        return $status === 201 ? response()->json($body, 201) : response()->json($body);
    }

    /** @return array<string, list<string>> */
    private static function textRules(): array
    {
        return [
            'language' => ['sometimes', 'string', 'in:ar,en'],
            'recipient' => ['sometimes', 'nullable', 'string', 'max:500'],
            'body' => ['sometimes', 'nullable', 'string', 'max:20000'],
            'jurisdiction_id' => ['sometimes', 'nullable', 'integer'],
            'authority_id' => ['sometimes', 'nullable', 'integer'],
        ];
    }
}
