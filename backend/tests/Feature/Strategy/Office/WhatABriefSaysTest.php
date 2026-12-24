<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Office;

use App\Domain\Access\Permissions as P;
use App\Domain\Strategy\Contracts\BriefAsk;
use App\Domain\Strategy\Contracts\BriefPart;
use App\Domain\Strategy\Contracts\Severity;
use App\Domain\Strategy\Evidence\EvidenceDesk;
use App\Domain\Strategy\Evidence\EvidenceDraft;
use App\Domain\Strategy\Evidence\EvidenceKind;
use App\Domain\Strategy\Office\BriefReader;
use App\Domain\Strategy\Office\FiguresOfTheDays;
use App\Domain\Strategy\Standing;
use App\Models\LegalEntity;
use App\Models\StrategyBrief;
use App\Models\StrategyProfileVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BreaksWhenAsked;
use Tests\Support\OfficeWorld;
use Tests\Support\SpeaksAsTold;
use Tests\TestCase;

/** What stands in a brief, and that none of its four answers is told for another. */
final class WhatABriefSaysTest extends TestCase
{
    use OfficeWorld;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->guardFrom();
    }

    #[Test]
    public function nothing_changed_and_nothing_known_and_a_failure_are_three_answers(): void
    {
        $this->speaking([SpeaksAsTold::class], static fn (): BriefPart => self::section());
        $quiet = $this->readBy($this->insider, $this->briefOf('2026-07-01'));
        $this->assertSame([BriefReader::NOTHING_CHANGED, 'strategy_office.came_to.nothing_changed'], [$quiet->sections[0]['state'], $quiet->inOneSentence()->key]);

        $this->speaking([SpeaksAsTold::class]);
        $silent = $this->readBy($this->insider, $this->briefOf('2026-07-02'));
        $this->assertSame([[], 'strategy_office.came_to.not_known'], [$silent->sections, $silent->inOneSentence()->key]);
        $this->assertSame('Guarding', $silent->notKnown()['silent'][0]->in('en'), 'It is called what it called itself the day before.');

        $this->speaking([BreaksWhenAsked::class, SpeaksAsTold::class], static fn (): BriefPart => self::section());
        $broken = $this->readBy($this->insider, $this->briefOf('2026-07-03'));
        $this->assertSame([1, 0, 'strategy_office.came_to.partly_known'], [$broken->notKnown()['failed_without_a_name'], $broken->notKnown()['silent_without_a_name'], $broken->inOneSentence()->key]);
        $this->assertCount(1, $broken->sections, 'The part after the one that broke was asked all the same.');
    }

    #[Test]
    public function written_twice_it_is_one_and_known_better_it_is_a_second_edition(): void
    {
        $this->speaking([SpeaksAsTold::class], static fn (): BriefPart => self::section(self::fact('First')));
        $first = $this->briefOf('2026-07-01');
        $this->assertSame($first->id, $this->briefOf('2026-07-01')->id);

        SpeaksAsTold::$says = static fn (): BriefPart => self::section(self::fact('First'), self::fact('Second', Severity::HIGH));
        $second = $this->briefOf('2026-07-01');
        $this->assertSame([2, ['Second', 'First']], [$second->edition, self::said($this->readBy($this->insider, $second))], 'The gravest stands first.');
        $this->assertSame(['First'], self::said($this->readBy($this->insider, $first->refresh())), 'What was told stays as it was told.');

        $this->callAs($this->insider, 'GET', $this->officeAt('/briefs/'.$first->id))->assertOk()->assertJsonPath('data.later_edition', $second->id);
        $this->expectExceptionMessage('strategy_briefs');
        $this->unattended($this->ours, static fn () => StrategyBrief::query()->whereKey($first->id)->update(['sections' => '[]']));
    }

    #[Test]
    public function a_point_is_open_to_who_may_see_what_it_rests_on_and_only_then(): void
    {
        $this->speaking([SpeaksAsTold::class], static fn (): BriefPart => self::section(self::fact('Wages rose', Severity::CRITICAL, [P::FINANCE_VIEW_PAYROLL_EXPENSES])));
        $brief = $this->briefOf('2026-07-01');

        $kept = $this->callAs($this->insider, 'GET', $this->officeAt('/briefs/'.$brief->id))->assertOk()
            ->assertJsonPath('data.sections.0.state', 'withheld')->assertJsonPath('data.sections.0.facts', [])->assertJsonPath('data.came_to.key', 'strategy_office.came_to.withheld');
        $this->assertStringNotContainsString('Wages', $kept->getContent());
        $this->assertStringNotContainsString('critical', $kept->getContent(), 'Not even how grave it is.');

        $this->callAs($this->owner, 'GET', $this->officeAt('/briefs/'.$brief->id))->assertOk()->assertJsonPath('data.sections.0.facts.0.severity', 'critical');
    }

    #[Test]
    public function the_figures_of_the_books_stand_beside_the_same_day_of_the_week_before(): void
    {
        $this->mirror('ours')->invoice('INV/2026-06-27', '2026-06-27', ['untaxed' => '100.000']);
        $this->mirror('ours')->invoice('INV/2026-07-04', '2026-07-04', ['untaxed' => '150.000']);
        $this->mirror('ours')->readEverything();
        $this->speaking([FiguresOfTheDays::class]);

        $read = $this->readBy($this->insider, $this->briefOf('2026-07-04'));
        $sales = $read->facts()[0];
        $this->assertSame('strategy_office.books.more_day', $sales['said']->key, (string) json_encode(self::said($read)));
        $this->assertSame('50.0', $sales['said']->with['percent']);
        $this->assertNotSame([], $sales['evidence_ids']);
        $meeting = $this->callAs($this->insider, 'POST', $this->officeAt('/meetings'))->assertCreated();
        $rows = array_column($meeting->json('data.brief.evidence.rows'), 'id');
        $this->assertSame([], array_diff(array_merge(...array_column(array_merge(...array_column($meeting->json('data.answers'), 'facts')), 'evidence_ids')), $rows), 'The meeting brings along what its points rest on.');
        $this->assertContains($sales['evidence_ids'][0], $rows);
        $this->assertNotSame([], $read->lines, 'And the line it stands at the end of.');
        $source = $this->callAs($this->insider, 'GET', $this->officeAt('/briefs/'.$read->brief->id))->assertOk()->json('data.rests_on.sources.0');
        $this->assertSame(['invoices', 'الفواتير', 'up to date'], [$source['source'], $source['name']['text_ar'], $source['state_said']['text']]);

        $blind = $this->letInto($this->userWith([P::STRATEGY_VIEW], [$this->books['ours']->id]));
        $this->assertSame([[], []], [self::said($this->readBy($blind, $read->brief)), $this->readBy($blind, $read->brief)->lines]);
    }

    #[Test]
    public function days_whose_books_were_not_read_are_told_as_not_known(): void
    {
        $this->mirror('ours')->invoice('INV/2026-07-04', '2026-07-04', ['untaxed' => '150.000']);
        $this->mirror('ours')->readEverything();
        $this->travelTo(now()->addDays(3));
        $this->speaking([FiguresOfTheDays::class]);

        $read = $this->readBy($this->insider, $this->briefOf('2026-07-07'));
        $this->assertSame(['strategy_office.books.not_known'], array_values(array_unique(array_map(static fn (array $one): string => $one['said']->key, $read->facts()))));
        $this->assertSame([null], array_column($read->facts(), 'figure'));
        $points = $read->lines[0]['lines'][0]['points'];
        $last = end($points);
        $this->assertFalse($last['metric']->isAvailable(), 'And the last point of the line is a gap and not nought.');
    }

    #[Test]
    public function what_was_corrected_since_says_so_and_a_missing_proof_takes_the_point_with_it(): void
    {
        $this->mirror('ours')->invoice('INV/2026-07-04', '2026-07-04', ['untaxed' => '150.000']);
        $this->mirror('ours')->readEverything();
        $this->speaking([FiguresOfTheDays::class]);
        $brief = $this->briefOf('2026-07-04');
        $fact = $this->readBy($this->insider, $brief)->facts()[0];
        $this->assertNull($fact['stale']);
        $company = (int) $this->ours->id;

        $this->unattended($this->ours, static function () use ($fact, $company): void {
            app(EvidenceDesk::class)->keep(LegalEntity::query()->findOrFail($company), new EvidenceDraft(
                EvidenceKind::STATEMENT, ['text' => 'Invented', 'by' => 1], Standing::OWNER_STATED, value: '149.000', supersedes: $fact['evidence_ids'][0],
            ));
        });
        $this->assertSame('corrected', $this->readBy($this->insider, $brief)->facts()[0]['stale']);
    }

    #[Test]
    public function a_brief_is_written_of_the_profile_as_it_stands_and_says_which(): void
    {
        $asked = [];
        $this->speaking([SpeaksAsTold::class], static function (BriefAsk $ask) use (&$asked): BriefPart {
            $asked[] = [$ask->who->versionId, $ask->reader];

            return self::section();
        });
        $version = $this->unattended($this->ours, fn (): StrategyProfileVersion => StrategyProfileVersion::make($this->ours, [], $this->owner));
        $brief = $this->briefOf('2026-07-01');

        $this->assertSame([[(int) $version->id, null]], $asked, 'It is asked on nobody\'s behalf.');
        $this->assertSame((int) $version->id, (int) $brief->profile_version_id);
    }

    #[Test]
    public function a_brief_of_one_company_is_not_there_for_another(): void
    {
        $this->speaking([SpeaksAsTold::class], static fn (): BriefPart => self::section(self::fact()));
        $theirs = $this->briefOf('2026-07-01', company: $this->theirs);

        $this->callAs($this->insider, 'GET', $this->officeAt('/briefs/'.$theirs->id))->assertNotFound();
        $this->callAs($this->insider, 'GET', $this->officeAt('/briefs/'.$theirs->id, $this->theirs))->assertNotFound();
        $this->callAs($this->insider, 'GET', $this->officeAt('/briefs'))->assertOk()->assertJsonPath('meta.total', 0);
    }
}
