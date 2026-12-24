<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Profile;

use App\Domain\Access\Permissions as P;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Profile\Gap;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Profile\Purpose;
use App\Domain\Strategy\Profile\Readiness;
use App\Domain\Strategy\Profile\Section;
use App\Domain\Strategy\Profile\Statement;
use App\Domain\Strategy\Standing;
use App\Models\StrategyProfileVersion;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\StandsBehindAProfile;
use Tests\Support\StrategyWorld;
use Tests\TestCase;

/** What is known about a company, what is not, and who may read which of it. */
final class KnowledgeTest extends TestCase
{
    use RefreshDatabase;
    use StandsBehindAProfile;
    use StrategyWorld;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheStrategy();
    }

    #[Test]
    public function a_company_nobody_wrote_about_is_version_0_and_every_section_that_has_to_be_there_is_a_gap(): void
    {
        $knowledge = $this->unattended($this->ours, fn () => app(CompanyKnowledge::class)->of($this->ours));

        $this->assertFalse($knowledge->isWritten());
        $this->assertSame([0, null], [$knowledge->version, $knowledge->versionId]);
        $this->assertSame([], $knowledge->publicTerms('en'));
        $this->assertEqualsCanonicalizing(
            array_values(array_diff(Section::ALL, Section::MAY_BE_NONE)),
            array_map(static fn (Gap $gap): string => $gap->section, $knowledge->gaps()),
        );

        foreach (Purpose::all() as $purpose) {
            $this->assertSame(Readiness::MISSING, $knowledge->isReadyFor($purpose)->state, $purpose);
        }
    }

    #[Test]
    public function what_is_marked_as_not_known_or_disputed_is_no_answer_and_leaves_the_purpose_open(): void
    {
        $says = [
            Section::ACTIVITIES => [new Statement('a1', ['name' => 'Selling fragrance', 'name_ar' => 'بيع العطور'], Standing::OWNER_STATED)],
            Section::OFFERS => [new Statement('o1', ['name' => 'Rosalie Mist', 'name_ar' => 'روزالي ميست'], Standing::OWNER_STATED, isPublic: true)],
        ];
        $market = static fn (string $standing): array => [Section::MARKETS => [new Statement('m1', ['country' => 'KW', 'state' => 'active'], $standing)]];

        $this->write($says + $market(Standing::UNKNOWN));
        $this->assertSame(Readiness::MISSING, $this->known()->isReadyFor(Purpose::MATCHING)->state);

        $this->write($says + $market(Standing::CONFLICTING));
        $this->assertSame(Readiness::MISSING, $this->known()->isReadyFor(Purpose::MATCHING)->state);
        $this->assertContains(Gap::CONFLICTING, array_map(static fn (Gap $gap): string => $gap->kind, $this->known()->gaps()));

        $this->write($says + $market(Standing::OWNER_STATED));
        $ready = $this->known()->isReadyFor(Purpose::MATCHING);
        $this->assertSame(Readiness::EXPLORATORY, $ready->state);
        $this->assertNotContains(Section::MARKETS, array_map(static fn (Gap $gap): string => $gap->section, $ready->gaps));
        $this->assertSame(3, $this->known()->version);
    }

    /** What goes to a search service is a name the company shows the public itself, and nothing it keeps. */
    #[Test]
    public function only_a_name_the_company_marked_as_public_may_leave(): void
    {
        $sections = [Section::OFFERS => [
            new Statement('offer:1', ['name' => 'Rosalie Mist', 'name_ar' => 'روزالي ميست'], Standing::OWNER_STATED, isPublic: true),
            new Statement('offer:2', ['name' => 'Next Spring', 'name_ar' => 'الربيع القادم'], Standing::OWNER_STATED),
            new Statement('offer:3', ['name' => 'Night Line', 'name_ar' => 'خط الليل'], Standing::OWNER_STATED, needs: [P::FINANCE_VIEW], isPublic: true),
        ]];
        $this->write($sections);
        $this->unattended($this->ours, fn () => $this->standBehind($this->ours, $sections, $this->owner));

        $names = $this->unattended($this->ours, fn (): array => array_map(static fn ($term): string => $term->term, $this->known()->publicTerms('en')));
        $this->assertSame(['Rosalie Mist'], $names);
    }

    #[Test]
    public function what_a_reader_may_not_see_is_left_out_and_said_to_be_there(): void
    {
        $this->write([Section::GOALS => [
            new Statement('g1', ['text' => 'Two shops'], Standing::OWNER_STATED),
            new Statement('g2', ['text' => 'A margin'], Standing::OWNER_STATED, needs: [P::FINANCE_VIEW_PROFIT]),
        ]]);

        $this->assertCount(2, $this->known()->goals());
        $forReader = $this->known()->without($this->insider);
        $this->assertSame(['g1'], array_map(static fn (Statement $one): string => $one->key, $forReader->goals()));
        $this->assertSame([Section::GOALS], $forReader->withheld);
        $this->assertStringNotContainsString('A margin', json_encode($forReader, JSON_THROW_ON_ERROR));

        $all = $this->userWith([P::STRATEGY_VIEW, P::FINANCE_VIEW_PROFIT, P::FINANCE_VIEW], [$this->books['ours']->id]);
        $this->assertCount(2, $this->known()->without($all)->goals());
    }

    #[Test]
    public function an_approved_version_is_changed_by_nobody_and_no_company_reads_that_of_another(): void
    {
        $version = $this->write([Section::ACTIVITIES => [new Statement('a1', 'Trade', Standing::OWNER_STATED)]]);

        $this->assertSame(0, $this->unattended($this->twoBooks, static fn (): int => StrategyProfileVersion::query()->count()));
        $this->assertSame(0, $this->unattended($this->twoBooks, fn () => app(CompanyKnowledge::class)->of($this->twoBooks)->version));

        $this->expectException(QueryException::class);
        $this->unattended($this->ours, static fn () => $version->update(['note' => 'Something else']));
    }

    /** @param  array<string, list<Statement>>  $sections */
    private function write(array $sections): StrategyProfileVersion
    {
        return $this->unattended($this->ours, fn () => StrategyProfileVersion::make($this->ours, $sections, $this->owner));
    }

    private function known(): Knowledge
    {
        return $this->unattended($this->ours, fn () => app(CompanyKnowledge::class)->of($this->ours));
    }
}
