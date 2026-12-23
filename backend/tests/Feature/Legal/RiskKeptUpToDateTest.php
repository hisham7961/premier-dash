<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Risk\AffectedFigure;
use App\Domain\Legal\Risk\RiskRegister;
use App\Domain\Legal\Risk\RiskVocabulary;
use App\Domain\Legal\Work\WorkHolder;
use App\Models\AuditLog;
use App\Models\LegalDocument;
use App\Models\LegalRisk;
use App\Models\LegalRiskChange;
use App\Models\LegalRiskEvidence;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\KeepsARiskRegister;
use Tests\Support\WritesDatedLegalRecords;
use Tests\TestCase;

/** A risk that is open is corrected and completed, with why, by whoever may read what they correct. */
final class RiskKeptUpToDateTest extends TestCase
{
    use KeepsARiskRegister;
    use RefreshDatabase;
    use WritesDatedLegalRecords;

    private const WHY = 'The letter of the authority came in today.';

    /** The trail has other readers than the register, so neither a sentence nor an amount goes there. */
    #[Test]
    public function the_trail_says_what_a_correction_changed_and_repeats_no_sentence_and_no_amount(): void
    {
        $risk = $this->recorded(['financial_impact' => '500.000', 'financial_impact_currency' => 'KWD']);

        $this->corrected($risk, [
            'description' => 'Saffron Trading has written about it once more.', 'likelihood' => RiskVocabulary::POSSIBLE_LIKELIHOOD,
            'statutory_deadline' => '2026-05-01', 'financial_impact' => '750.000',
        ])->assertOk();

        $entry = AuditLog::query()->where('action', RiskRegister::CORRECTED)->sole();
        self::assertEquals([
            'likelihood' => ['from' => RiskVocabulary::LIKELY, 'to' => RiskVocabulary::POSSIBLE_LIKELIHOOD],
            'statutory_deadline' => ['from' => null, 'to' => '2026-05-01'],
        ], $entry->changes);
        self::assertEqualsCanonicalizing(['description', 'financial_impact'], $entry->context['fields']);

        // The risk's own history asks who is reading.
        $seen = $this->toldOfIt($risk, $this->officer());
        $cost = collect($seen['said'])->sole(static fn (array $line): bool => $line['label']['en'] === 'Other cost');
        self::assertSame([self::WHY, false, '750.000000', '500.000000'], [$seen['why'], $seen['why_withheld'], $cost['now']['amount'], $cost['was']['amount']]);
        self::assertStringNotContainsString('Saffron', (string) json_encode($seen));

        $less = $this->toldOfIt($risk, $this->director());
        self::assertSame([null, true], [$less['why'], $less['why_withheld']]);
        self::assertStringNotContainsString('750.000', (string) json_encode($less));
        self::assertStringNotContainsString('500.000', (string) json_encode($less));
    }

    #[Test]
    public function nobody_corrects_what_they_may_not_read(): void
    {
        $risk = $this->recorded();
        $writer = $this->person('writer', [Permissions::LEGAL_MANAGE_OBLIGATIONS]);

        foreach ([
            ['description' => 'It never happened.'],
            ['financial_impact' => '1.000', 'financial_impact_currency' => 'KWD'],
            ['penalty_basis' => RiskVocabulary::ASSUMED, 'penalty_amount' => '1.000', 'penalty_currency' => 'KWD'],
        ] as $given) {
            $this->corrected($risk, $given, $writer)->assertUnprocessable()->assertJsonPath('problems', ['not_shown_to_you']);
        }

        // What every reader of the risk is shown is theirs to put right.
        $this->corrected($risk, ['likelihood' => RiskVocabulary::RARE], $writer)->assertOk();

        $this->corrected($risk, ['likelihood' => RiskVocabulary::LIKELY], $this->person('reader', []))->assertForbidden();
        $theirs = $this->anotherCompany('Harbour Goods', 'بضائع الميناء');
        $stranger = $this->person('stranger', [Permissions::LEGAL_MANAGE_OBLIGATIONS], $theirs);
        $this->corrected($risk, ['likelihood' => RiskVocabulary::LIKELY], $stranger)->assertNotFound();
        $this->actingAs($stranger)->postJson('/api/v1/legal/entities/'.$theirs->id.'/risks/'.$risk->id.'/corrections', [
            'reason' => self::WHY, 'likelihood' => RiskVocabulary::LIKELY,
        ])->assertNotFound();

        self::assertSame(RiskVocabulary::RARE, $risk->fresh()?->likelihood);
        self::assertSame(1, LegalRiskChange::query()->withoutGlobalScopes()->count());
    }

    #[Test]
    public function it_is_given_only_to_somebody_who_can_open_it_and_put_only_under_a_duty_of_the_same_company(): void
    {
        $risk = $this->recorded();
        $theirs = $this->anotherCompany('Harbour Goods', 'بضائع الميناء');
        $place = $this->place('KW', 'Kuwait', 'الكويت');

        foreach ([
            [['responsible_user_id' => $this->person('stranger', [Permissions::LEGAL_MANAGE_OBLIGATIONS], $theirs)->id], WorkHolder::NOT_THIS_ENTITY],
            [['responsible_user_id' => $this->userWith([Permissions::DASHBOARD_VIEW])->id], WorkHolder::NO_LEGAL_ACCESS],
            [['legal_obligation_id' => $this->duty($theirs, $place, null, null)->id], 'unknown:legal_obligation_id'],
        ] as [$given, $problem]) {
            $this->corrected($risk, $given)->assertUnprocessable()->assertJsonPath('problems', [$problem]);
        }

        self::assertSame(0, LegalRiskChange::query()->withoutGlobalScopes()->count());

        $duty = $this->duty($this->company(), $place, null, null);
        $this->corrected($risk, ['responsible_user_id' => $this->director()->id, 'legal_obligation_id' => $duty->id])->assertOk();
        $kept = $risk->fresh();
        self::assertSame([$this->director()->id, $this->officer()->id, $duty->id], [
            $kept?->responsible_user_id, $kept?->responsible_named_by, $kept?->legal_obligation_id,
        ]);
    }

    /** What nobody may do alone is not done in two steps by one person either. */
    #[Test]
    public function whoever_takes_a_confirmed_breach_out_of_what_is_critical_does_not_close_it(): void
    {
        $risk = $this->recorded(['severity' => RiskVocabulary::CRITICAL]);
        $this->evidence($risk, ['kind' => LegalRiskEvidence::EXTERNAL_REFERENCE, 'reference' => 'FIX-77'])->assertCreated();
        $this->actingAs($this->officer())->postJson($this->riskUrl($risk, '/promotion'), ['determination' => RiskVocabulary::ESTABLISHED])->assertOk();

        $this->corrected($risk, ['severity' => RiskVocabulary::MEDIUM], why: '')->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->corrected($risk, ['severity' => RiskVocabulary::MEDIUM])->assertOk();

        $asks = fn (User $by): TestResponse => $this->actingAs($by)->postJson($this->riskUrl($risk, '/closure-approval'), [
            'close_as' => RiskVocabulary::ACCEPTED, 'note' => 'Settled with the authority.',
        ]);
        $asks($this->officer())->assertUnprocessable()->assertJsonPath('problems', ['whoever_lowered_it_does_not_close_it']);

        $other = $this->person('another officer', [Permissions::LEGAL_MANAGE_OBLIGATIONS]);
        $asked = $asks($other)->assertCreated();
        $this->actingAs($this->director())->postJson('/api/v1/legal/approvals/'.$asked->json('data.approval_id').'/approval', [
            'seen_digest' => $asked->json('data.payload_digest'),
        ])->assertOk();

        // Nor do they close it on what somebody else asked for.
        $closes = fn (User $by): TestResponse => $this->actingAs($by)->postJson($this->riskUrl($risk, '/closure'), ['approval_id' => $asked->json('data.approval_id')]);
        $closes($this->officer())->assertUnprocessable()->assertJsonPath('problems', ['whoever_lowered_it_does_not_close_it']);
        self::assertNull($risk->fresh()?->closed_at);
        $closes($other)->assertOk();

        $this->corrected($risk, ['severity' => RiskVocabulary::LOW])->assertUnprocessable()->assertJsonPath('problems', ['the_risk_is_closed']);
    }

    #[Test]
    public function a_paper_of_the_archive_brings_its_own_hash_and_is_one_its_namer_can_open(): void
    {
        Storage::fake('local');
        $risk = $this->recorded();
        $bytes = 'The invented authority asks for the return again.';
        $paper = (int) $this->actingAs($this->person('keeper', [Permissions::LEGAL_MANAGE_DOCUMENTS, Permissions::LEGAL_VIEW_SENSITIVE_PARTIES]))
            ->postJson('/api/v1/legal/entities/'.$this->company()->id.'/documents', [
                'classification' => 'government_correspondence', 'title' => 'Invented letter', 'title_ar' => 'رسالة مختلقة',
                'file' => UploadedFile::fake()->createWithContent('letter.txt', $bytes),
            ])->assertCreated()->json('data.id');

        $this->evidence($risk, ['legal_document_id' => $paper, 'content_digest' => str_repeat('0', 64)])->assertUnprocessable()->assertJsonValidationErrors('content_digest');
        $taken = $this->evidence($risk, ['legal_document_id' => $paper, 'affects' => [AffectedFigure::PENALTY, AffectedFigure::FINANCIAL_IMPACT]])->assertCreated();
        self::assertSame([hash('sha256', $bytes), $paper], [$taken->json('data.content_digest'), $taken->json('data.document.id')]);
        self::assertSame([AffectedFigure::PENALTY, AffectedFigure::FINANCIAL_IMPACT], array_column($taken->json('data.affects'), 'code'));

        // One without a stored file is evidence of nothing.
        $this->evidence($risk, ['legal_document_id' => $this->paper($this->company(), null)->id])->assertUnprocessable()->assertJsonPath('problems', ['integrity:no_original']);

        // Another company's paper and one kept between the company and its lawyer are answered alike.
        $privileged = $this->paper($this->company(), null);
        $privileged->forceFill(['privileged_by' => $this->director()->id, 'privileged_at' => now(), 'privilege_reason' => 'Advice of counsel.'])->save();

        foreach ([$this->paper($this->anotherCompany('Harbour Goods', 'بضائع الميناء'), null), $privileged] as $hidden) {
            /** @var LegalDocument $hidden */
            $this->evidence($risk, ['legal_document_id' => $hidden->id])->assertUnprocessable()->assertJsonPath('problems', ['unknown:legal_document_id']);
        }

        self::assertSame(1, LegalRiskEvidence::query()->withoutGlobalScopes()->count());
    }

    /** @param  array<string, mixed>  $given */
    private function corrected(LegalRisk $risk, array $given, ?User $by = null, string $why = self::WHY): TestResponse
    {
        return $this->actingAs($by ?? $this->officer())->postJson($this->riskUrl($risk, '/corrections'), ['reason' => $why, ...$given]);
    }

    /** @param  array<string, mixed>  $said */
    private function evidence(LegalRisk $risk, array $said): TestResponse
    {
        return $this->actingAs($this->officer())->postJson($this->riskUrl($risk, '/evidence'), $said + ['kind' => LegalRiskEvidence::DOCUMENT, 'provenance' => 'observed']);
    }

    /** @return array<string, mixed> the entry of the correction as this person reads it */
    private function toldOfIt(LegalRisk $risk, User $reader): array
    {
        return collect($this->actingAs($reader)->getJson($this->riskUrl($risk, '/history'))->assertOk()->json('data'))
            ->sole(static fn (array $entry): bool => $entry['action'] === RiskRegister::CORRECTED);
    }
}
