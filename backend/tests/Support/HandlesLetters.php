<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Access\Permissions;
use App\Models\Jurisdiction;
use App\Models\LegalAuthority;
use App\Models\LegalEntity;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Testing\TestResponse;

/**
 * An invented authority that writes letters, and the people who answer them.
 *
 * Today is 20 January 2027 in Kuwait, so that what a letter says about time can be read beside
 * what is expected of it.
 */
trait HandlesLetters
{
    use KeepsLegalDocuments;

    private const RECEIPT = [
        'proof_reference' => 'STO/IN/0041',
        'proof_party' => 'Front desk',
        'proof_received_on' => '2027-01-15',
    ];

    private function handleLetters(): void
    {
        $this->travelTo(CarbonImmutable::parse('2027-01-20 09:00', 'Asia/Kuwait'));
        $this->keepLegalDocuments();
    }

    private function lettersUrl(?LegalEntity $entity = null): string
    {
        return '/api/v1/legal/entities/'.($entity ?? $this->cedar)->id.'/correspondence';
    }

    /** What the authority wrote, with its last line, which is where the time to answer is given. */
    private function noticePaper(string $last = 'Please reply no later than 28 February 2027.'): string
    {
        return $this->pdf([
            "SYNTHETIC TAX OFFICE\nLetter No: STO/2027/0412\nDate: 14 January 2027\nTo: Cedarline Trading\nSubject: Audited statements for 2026",
            "Please provide the audited financial statements for the year 2026.\nKindly submit a copy of the current trade licence.\n".$last,
        ]);
    }

    /** The authority, in a country that exists nowhere. */
    private function taxOffice(): LegalAuthority
    {
        /** @var LegalAuthority $authority */
        $authority = LegalAuthority::query()->firstOrCreate(['code' => 'synthetic-tax-office'], [
            'jurisdiction_id' => $this->cedarFollowsALaw(),
            'kind' => 'tax',
            'name' => 'Synthetic Tax Office',
            'name_ar' => 'مكتب الضرائب التجريبي',
        ]);

        return $authority;
    }

    /**
     * File what arrived and open the letter it is.
     *
     * @param  array<string, mixed>  $fields
     * @return array<string, mixed> the letter as the API gives it back
     */
    private function letterArrives(?string $paper = null, array $fields = [], ?User $by = null): array
    {
        // One form stands for several letters here, and the second copy of a file is kept only when that is said.
        $file = $this->file($paper ?? $this->noticePaper(), 'letter-'.uniqid().'.pdf', ['classification' => 'government_correspondence', 'allow_duplicate' => true], $by);

        return $this->letterRecorded(['legal_document_id' => $file['id']] + $fields, $by);
    }

    /**
     * Record a letter by hand.
     *
     * @param  array<string, mixed>  $fields
     * @return array<string, mixed>
     */
    private function letterRecorded(array $fields = [], ?User $by = null): array
    {
        return $this->actingAs($by ?? $this->clerk())->postJson($this->lettersUrl(), $fields + self::RECEIPT + [
            'direction' => 'incoming',
            'classification' => 'information_request',
            'subject' => 'Audited statements for 2026',
            'subject_ar' => 'القوائم المالية المدققة لعام 2026',
            'received_on' => '2027-01-15',
        ])->assertCreated()->json('data');
    }

    /** @param  array<string, mixed>  $body */
    private function onLetter(int $letter, string $act, array $body = [], ?User $by = null, string $method = 'POST'): TestResponse
    {
        return $this->actingAs($by ?? $this->clerk())->json($method, $this->lettersUrl().'/'.$letter.($act === '' ? '' : '/'.$act), $body);
    }

    /** @return array<string, mixed> */
    private function letter(int $letter, ?User $by = null): array
    {
        return $this->onLetter($letter, '', [], $by, 'GET')->assertOk()->json('data');
    }

    /** Settle by when a letter is to be answered, as a person who read it. */
    private function deadlineConfirmed(int $letter, string $day, string $zone = 'Asia/Kuwait'): array
    {
        return $this->onLetter($letter, 'extraction-review', ['field' => 'response_due_at', 'value' => $day, 'zone' => $zone])->assertOk()->json('data');
    }

    /**
     * Save the words of a reply on top of whatever version it has.
     *
     * @param  list<array<string, mixed>>|null  $paragraphs
     */
    private function writes(int $reply, ?array $paragraphs = null, ?User $by = null): TestResponse
    {
        return $this->onLetter($reply, 'drafts', [
            'based_on_version' => $this->letter($reply)['draft']['version'] ?? 0,
            'paragraphs' => $paragraphs ?? [[
                'kind' => 'statement',
                'text' => 'We refer to your letter and will answer it in full.',
                'text_ar' => 'نشير إلى كتابكم وسنجيب عليه كاملاً.',
                'rests_on' => [['kind' => 'letter']],
            ]],
        ], $by);
    }

    /** Somebody who may let a letter go out, and may not write one. */
    private function approver(): User
    {
        return $this->person([Permissions::LEGAL_VIEW, Permissions::LEGAL_VIEW_SENSITIVE_PARTIES, Permissions::LEGAL_APPROVE_ACTIONS]);
    }

    /** @return array{id: int, digest: string} the request somebody is asked to decide */
    private function putUp(int $reply): array
    {
        $asked = $this->onLetter($reply, 'approval-request')->assertCreated()->json('data');

        return ['id' => $asked['approval_id'], 'digest' => $asked['payload_digest']];
    }

    /** @param  array{id: int, digest: string}  $asked */
    private function decide(array $asked, string $answer = 'approval', ?User $by = null): TestResponse
    {
        return $this->actingAs($by ?? $this->approver())
            ->postJson('/api/v1/legal/approvals/'.$asked['id'].'/'.$answer, ['seen_digest' => $asked['digest']]);
    }

    /**
     * A reply somebody wrote and somebody else approved.
     *
     * @return array{notice: int, reply: int, approval: int}
     */
    private function approvedReply(): array
    {
        $notice = $this->letterArrives();
        $reply = $this->onLetter($notice['id'], 'reply')->assertCreated()->json('data');
        $this->writes($reply['id'])->assertCreated();
        $asked = $this->putUp($reply['id']);
        $this->decide($asked)->assertOk();

        return ['notice' => $notice['id'], 'reply' => $reply['id'], 'approval' => $asked['id']];
    }

    /** The place the authority is in, for a letter whose clock is that place's. */
    private function placeWithClock(string $code, string $zone): int
    {
        return (int) Jurisdiction::query()->firstOrCreate(['code' => $code], [
            'level' => 'country',
            'country_code' => $code,
            'name' => 'Synthetic Place '.$code,
            'name_ar' => 'مكان تجريبي '.$code,
            'timezone' => $zone,
            'coverage_status' => Jurisdiction::COVERAGE_UNKNOWN,
        ])->id;
    }
}
