<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Approvals\DecisionRules;
use App\Domain\Legal\Documents\DocumentCategory;
use App\Http\Controllers\Api\V1\Legal\LegalApprovalController;
use App\Http\Support\Requests\RequestInWords;
use App\Models\Approval;
use App\Models\LegalDataRoom;
use App\Models\LegalDocument;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\KeepsLegalDocuments;
use Tests\TestCase;

/**
 * What an approval is about, in words: said for every operation, from what was signed, and to nobody
 * who may not read the request itself.
 */
final class RequestsSaidInWordsTest extends TestCase
{
    use KeepsLegalDocuments, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->keepLegalDocuments();
    }

    #[Test]
    public function every_operation_somebody_can_be_asked_about_is_said_in_words(): void
    {
        self::assertSame([], array_values(array_diff(ApprovalOperation::keys(), RequestInWords::operations())), 'An operation with no words would show whoever decides a list of codes.');
        self::assertSame([], array_values(array_diff(RequestInWords::operations(), ApprovalOperation::keys())));
    }

    #[Test]
    public function every_operation_can_really_be_put_into_words(): void
    {
        $owner = User::factory()->create(['is_owner' => true]);

        foreach (RequestInWords::operations() as $operation) {
            $request = (new Approval)->forceFill(['operation' => $operation, 'legal_entity_id' => $this->cedar->id, 'payload' => []]);

            self::assertIsList(app(RequestInWords::class)->of($request, [], $owner), $operation);
        }
    }

    /** Whoever says yes to something that has changed since is stopped, and an empty refusal would not say why. */
    #[Test]
    public function whoever_decides_about_what_has_changed_since_is_told_so_in_both_languages(): void
    {
        $inWords = new \ReflectionMethod(LegalApprovalController::class, 'inWords');
        $rules = app(DecisionRules::class);
        $asked = [];

        foreach (ApprovalOperation::keys() as $operation) {
            $rule = $rules->for($operation);

            if ($rule === null || ! str_contains((string) file_get_contents((string) (new \ReflectionObject($rule))->getFileName()), "'state_moved'")) {
                continue;
            }

            $asked[] = $operation;
            $said = $inWords->invoke(null, (new Approval)->forceFill(['operation' => $operation]), ['state_moved']);
            self::assertNotSame(['', ''], [(string) ($said[0]['en'] ?? ''), (string) ($said[0]['ar'] ?? '')], $operation);
            self::assertMatchesRegularExpression('/\p{Arabic}/u', (string) ($said[0]['ar'] ?? ''), $operation);
        }

        self::assertGreaterThan(10, count($asked));
    }

    #[Test]
    public function a_record_and_a_month_of_books_kept_by_hand_say_what_is_agreed_to(): void
    {
        $owner = User::factory()->create(['is_owner' => true]);
        $said = fn (string $operation, array $asked): string => (string) json_encode(app(RequestInWords::class)->of(
            (new Approval)->forceFill(['operation' => $operation, 'legal_entity_id' => $this->cedar->id, 'payload' => $asked]), $asked, $owner,
        ), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);

        $record = $said(ApprovalOperation::OWN_BOOKS_RECORD, ['kind' => 'typed', 'covers_from' => '2026-03-01', 'covers_to' => '2026-03-31', 'lines' => 4]);
        self::assertStringContainsString('An entry', $record);
        self::assertStringContainsString('"count":4', $record);

        $month = $said(ApprovalOperation::OWN_BOOKS_COMPLETE, [
            'month_from' => '2026-03-01', 'month_to' => '2026-03-31', 'gaps' => 1, 'taken_on' => ['nothing_expected' => null, 'without_paper' => 2],
        ]);
        self::assertStringContainsString('Nobody has said what to expect in it.', $month);
        self::assertStringContainsString('بعض القيود يستند إلى ما ذكره شخص', $month);
    }

    #[Test]
    public function every_line_and_every_word_is_there_in_both_languages(): void
    {
        $english = (array) __('legal_requests', [], 'en');
        $arabic = (array) __('legal_requests', [], 'ar');

        self::assertSame(self::keysOf($english), self::keysOf($arabic));

        // A label a line asks for and nobody wrote would be shown as its own key.
        $used = [];
        foreach (glob(app_path('Http/Support/Requests/*.php')) as $file) {
            preg_match_all("/->(?:words|typed|code|from|among|day|days|money|count|items|record|person|because)\\('([a-z_]+)'/", (string) file_get_contents($file), $found);
            $used = [...$used, ...$found[1]];
        }

        self::assertNotSame([], $used);
        self::assertSame([], array_values(array_diff(array_unique($used), array_keys($english['label']))));
    }

    #[Test]
    public function the_words_say_what_was_signed_and_go_only_to_whoever_may_read_the_request(): void
    {
        $asker = $this->person([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_OBLIGATIONS]);
        $request = $this->ask($asker, ApprovalOperation::PAYMENT_AUTHORISE, [
            'operation' => 'pay', 'legal_entity_id' => $this->cedar->id, 'subject_kind' => 'entity', 'subject_id' => $this->cedar->id,
            'amount' => '1250.500', 'currency' => 'KWD', 'pay_to' => 'An invented authority', 'reference' => 'Q3', 'due_on' => '2026-09-30',
        ]);

        $summary = $this->actingAs($asker)->getJson('/api/v1/legal/approvals/'.$request->id)->assertOk()->json('data.summary');
        $said = array_column($summary, null, 'kind');

        self::assertSame('1250.500', $said['money']['amount']);
        self::assertSame('KWD', $said['money']['currency']);
        self::assertSame('2026-09-30', $said['day']['on']);
        self::assertContains('An invented authority', array_column(array_column($summary, 'text'), 'en'));
        self::assertContains($this->cedar->displayName('en'), array_column(array_column($summary, 'text'), 'en'));

        // Somebody who may look at the queue and may not decide this gets neither the request nor its words.
        $onlooker = $this->person([Permissions::LEGAL_VIEW]);
        $answer = $this->actingAs($onlooker)->getJson('/api/v1/legal/approvals/'.$request->id)->assertOk();

        $answer->assertJsonPath('data.payload', null)->assertJsonPath('data.summary', null);
        self::assertStringNotContainsString('An invented authority', (string) $answer->getContent());
    }

    #[Test]
    public function a_paper_the_reader_is_not_told_of_is_not_named_in_the_words(): void
    {
        $asker = $this->person([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_DOCUMENTS]);
        $paper = $this->aPrivilegedOpinion($asker);
        $request = $this->ask($asker, ApprovalOperation::DOCUMENT_SHARE_EXTERNAL, [
            'operation' => 'share_a_document', 'legal_entity_id' => $this->cedar->id, 'subject_kind' => 'document', 'subject_id' => $paper->id,
            'document_id' => $paper->id, 'document_version' => 1, 'document_sha256' => str_repeat('a', 64),
            'recipient' => 'An invented bank', 'purpose' => 'Opening an account', 'until' => '2026-09-30', 'as_privileged' => true,
        ]);

        $answer = $this->actingAs($asker)->getJson('/api/v1/legal/approvals/'.$request->id)->assertOk();

        self::assertNotNull($answer->json('data.summary'));
        self::assertStringNotContainsString('A privileged opinion', (string) $answer->getContent());
    }

    /** Whoever agrees to a room lets out every paper in it, so a paper they are not told of is counted and not left out. */
    #[Test]
    public function a_room_is_agreed_to_by_the_papers_it_lets_out(): void
    {
        $asker = $this->person([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_DOCUMENTS]);
        // Its kind is settled by whoever filed it: a paper nobody has said the kind of keeps its title from this reader.
        $licence = $this->file($this->licencePaper(), 'licence.pdf', [
            'title' => 'The trade licence', 'title_ar' => 'الرخصة التجارية', 'classification' => DocumentCategory::COMMERCIAL_LICENCE,
        ]);
        $opinion = $this->aPrivilegedOpinion($asker);
        $kept = static fn (int $document, string $title, string $allows, ?int $copies): array => [
            'id' => $document, 'document_id' => $document, 'title' => $title, 'version' => 1, 'sha256' => str_repeat('a', 64), 'allows' => $allows, 'download_limit' => $copies,
        ];

        [$request, $problems] = app(ApprovalGate::class)->request(ApprovalOperation::DOCUMENT_SHARE_EXTERNAL, $asker, [
            'legal_entity_id' => $this->cedar->id, 'room_id' => 7, 'room' => 'Papers for a loan', 'recipient' => 'An invented bank', 'purpose' => 'To consider a loan',
            'from' => '2026-09-01', 'until' => '2026-09-30',
            'documents' => [$kept($licence['id'], 'The trade licence', 'download', 3), $kept((int) $opinion->id, 'A privileged opinion', 'view', null)],
        ], legalEntityId: (int) $this->cedar->id, subjectType: LegalDataRoom::class, subjectId: 7);
        self::assertSame([], $problems);

        $answer = $this->actingAs($asker)->getJson('/api/v1/legal/approvals/'.$request->id)->assertOk();
        $list = array_column((array) $answer->json('data.summary'), null, 'kind')['list'];

        self::assertSame(
            ['The trade licence, version 1: Read, print and take a copy, 3 times at most', 'One paper you cannot open'],
            array_column($list['items'], 'en'),
        );
        self::assertStringNotContainsString('A privileged opinion', (string) $answer->getContent());
    }

    /** Marked by somebody and for a reason, because the register keeps no other. */
    private function aPrivilegedOpinion(User $by): LegalDocument
    {
        $opinion = LegalDocument::query()->findOrFail($this->file($this->contractPaper(), 'opinion.pdf', ['title' => 'A privileged opinion', 'title_ar' => 'رأي محمي'])['id']);
        $opinion->forceFill(['privileged_at' => now(), 'privileged_by' => $by->id, 'privilege_reason' => 'Advice of counsel.'])->saveQuietly();

        return $opinion;
    }

    /** @param array<string, mixed> $payload */
    private function ask(User $by, string $operation, array $payload): Approval
    {
        [$request, $problems] = app(ApprovalGate::class)->request($operation, $by, $payload, legalEntityId: (int) $this->cedar->id);
        self::assertSame([], $problems);

        return $request;
    }

    /**
     * @param  array<array-key, mixed>  $words
     * @return list<string>
     */
    private static function keysOf(array $words, string $under = ''): array
    {
        $keys = [];

        foreach ($words as $key => $value) {
            $keys = is_array($value) ? [...$keys, ...self::keysOf($value, $under.$key.'.')] : [...$keys, $under.$key];
        }

        sort($keys);

        return $keys;
    }
}
