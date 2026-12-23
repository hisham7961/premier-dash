<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Legal\Filings\FilingApproval;
use App\Domain\Legal\Filings\FilingRegister;
use App\Domain\Legal\Filings\FilingSubmissions;
use App\Models\LegalFiling;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AtTheSameMoment;
use Tests\Support\PreparesFilings;
use Tests\TestCase;

final class FilingAtTheSameMomentTest extends TestCase
{
    use AtTheSameMoment;
    use PreparesFilings;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAFilingDesk();
        Http::preventStrayRequests();
        Http::fake();
    }

    /** The unattended look at it had begun, and reads the books, when somebody wrote down that it was handed in. */
    #[Test]
    public function a_return_handed_in_while_the_schedule_looks_at_it_stays_handed_in(): void
    {
        $id = $this->approvedFiling();
        $this->document($this->company, '2026-11-25', '200.000', '10.000');
        $filing = $this->freshly($id);
        $this->meanwhile(fn () => $this->handsIn($id));

        $this->here(fn (): bool => app(FilingRegister::class)->lapse($filing));

        self::assertSame('submitted', $this->statusOf($id));
    }

    #[Test]
    public function answers_saved_while_it_is_handed_in_do_not_rewrite_the_return_that_was_filed(): void
    {
        $id = $this->approvedFiling();
        $filing = $this->freshly($id);
        $this->meanwhile(fn () => $this->handsIn($id));

        $this->here(fn (): array => app(FilingRegister::class)->answer($filing, ['C1' => 'Somebody Else'], $this->owner));

        self::assertSame(['submitted', 'Fixture Accountant'], [$this->statusOf($id), $this->freshly($id)->answers['C1'] ?? null]);
    }

    /** Two who prepare one return, each with a field of their own. */
    #[Test]
    public function two_people_who_fill_in_different_fields_lose_nothing(): void
    {
        $more = ['key' => 'C2', 'label' => 'Capacity', 'label_ar' => 'الصفة', 'type' => 'text', 'source' => 'answer', 'from' => null, 'required' => false];
        $id = (int) $this->opening(['form_definition_id' => $this->adoptedForm($this->fields([$more]))])->assertCreated()->json('data.id');
        $filing = $this->freshly($id);
        $this->meanwhile(fn () => app(FilingRegister::class)->answer($this->freshly($id), ['C1' => 'Fixture Accountant'], $this->owner));

        $this->here(fn (): array => app(FilingRegister::class)->answer($filing, ['C2' => 'Partner'], $this->owner));

        self::assertSame(['C1' => 'Fixture Accountant', 'C2' => 'Partner'], $this->freshly($id)->answers);
    }

    /** Whoever was named first stays among those who prepared it, or they could approve their own work. */
    #[Test]
    public function two_who_write_in_one_return_are_both_among_those_who_prepared_it(): void
    {
        $id = (int) $this->opening(['form_definition_id' => $this->adoptedForm($this->fields())])->assertCreated()->json('data.id');
        $other = $this->userWith([], [], isOwner: true);
        $third = $this->userWith([], [], isOwner: true);
        $filing = $this->freshly($id);
        $this->meanwhile(fn () => app(FilingRegister::class)->answer($this->freshly($id), ['C1' => 'First'], $other));

        $this->here(fn (): array => app(FilingRegister::class)->answer($filing, ['C1' => 'Second'], $third));

        self::assertEqualsCanonicalizing([(int) $this->owner->id, (int) $other->id, (int) $third->id], $this->freshly($id)->preparers());
    }

    #[Test]
    public function a_return_handed_in_while_its_form_is_changed_keeps_its_form(): void
    {
        $id = $this->approvedFiling();
        $filing = $this->freshly($id);
        $form = $filing->form_definition_id;
        $this->meanwhile(fn () => $this->handsIn($id));

        self::assertSame(['already_filed'], $this->here(fn (): array => app(FilingRegister::class)->useForm($filing, null, $this->owner)));
        self::assertSame(['submitted', $form], [$this->statusOf($id), $this->freshly($id)->form_definition_id]);
    }

    #[Test]
    public function nobody_is_asked_to_review_a_return_that_was_handed_in_meanwhile(): void
    {
        $id = $this->approvedFiling();
        $filing = $this->freshly($id);
        $this->meanwhile(fn () => $this->handsIn($id));

        [$asked, $problems] = $this->here(fn (): array => app(FilingRegister::class)->requestStage($filing, FilingApproval::REVIEW, $this->owner));

        self::assertSame([null, ['already_filed'], 'submitted'], [$asked, $problems, $this->statusOf($id)]);
    }

    /** The first of the two amendments is the one there is. */
    #[Test]
    public function a_return_that_two_people_amend_at_once_has_one_amendment(): void
    {
        $id = $this->approvedFiling();
        $this->here(fn () => $this->handsIn($id));
        $filing = $this->freshly($id);
        $first = null;
        $this->meanwhile(function () use ($id, &$first): void {
            [$first] = app(FilingRegister::class)->amend($this->freshly($id), 'A late invoice.', $this->owner);
        });

        [$second, $problems] = $this->here(fn (): array => app(FilingRegister::class)->amend($filing, 'Another late invoice.', $this->owner));

        self::assertSame([null, ['already_amended']], [$second, $problems]);
        self::assertSame([(int) $first?->id], LegalFiling::query()->withoutGlobalScopes()->where('supersedes_id', $id)->pluck('id')->map(intval(...))->all());
    }

    private function handsIn(int $id): void
    {
        [, $problems] = app(FilingSubmissions::class)->record($this->freshly($id), [
            'submitted_at' => now()->toIso8601String(), 'submission_reference' => 'FX-1',
        ], $this->owner);
        self::assertSame([], $problems);
    }

    private function freshly(int $id): LegalFiling
    {
        return LegalFiling::query()->withoutGlobalScopes()->with(['form', 'company', 'legalEntity'])->findOrFail($id);
    }

    private function here(Closure $do): mixed
    {
        return app(CompanyContext::class)->runOver([(int) $this->company->id], fn () => app(LegalEntityContext::class)->runOnly((int) $this->entity->id, $do));
    }
}
