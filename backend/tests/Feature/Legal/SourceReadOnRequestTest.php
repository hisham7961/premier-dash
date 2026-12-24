<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Fetch\ReadOnRequest;
use App\Jobs\CheckLegalSource;
use App\Models\LegalSource;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\LegalRuleHarness;
use Tests\Support\WatchesALegalSource;
use Tests\TestCase;

/**
 * Asking for a source to be read now goes through the same two leaves as the scheduled look, and an
 * authority's site is not called on again because somebody pressed twice.
 */
final class SourceReadOnRequestTest extends TestCase
{
    use LegalRuleHarness;
    use RefreshDatabase;
    use WatchesALegalSource;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-20 09:00:00');
        $this->allowTheNetwork();
        Queue::fake([CheckLegalSource::class]);
        $this->entity();
    }

    /** @return TestResponse<Response> */
    private function asked(LegalSource $source, ?User $by = null): TestResponse
    {
        return $this->actingAs($by ?? $this->watcher())->postJson("/api/v1/legal/sources/{$source->id}/readings");
    }

    #[Test]
    public function a_source_is_read_on_request_only_where_a_person_and_the_server_allow_it(): void
    {
        $this->asked($this->watchedSource(mayFetch: false))->assertStatus(422)->assertJsonPath('problems', ['nobody_allowed_its_reading']);

        $source = $this->watchedSource();
        config(['premier.legal.fetch.allowed_hosts' => ['another.example.gov']]);
        $this->asked($source)->assertStatus(422)->assertJsonPath('problems', ['the_server_may_not_reach_it']);
        self::assertNull($source->refresh()->read_asked_at);
        Queue::assertNotPushed(CheckLegalSource::class);

        config(['premier.legal.fetch.allowed_hosts' => ['tax.example.gov']]);
        $this->asked($source)->assertStatus(202);
        Queue::assertPushed(CheckLegalSource::class, static fn (CheckLegalSource $job): bool => $job->sourceId === (int) $source->id);
    }

    #[Test]
    public function asking_takes_the_right_to_manage_sources(): void
    {
        $this->asked($this->watchedSource(), $this->userWith([Permissions::LEGAL_VIEW], []))->assertForbidden();
        Queue::assertNotPushed(CheckLegalSource::class);
    }

    #[Test]
    public function an_authority_is_called_on_once_however_often_somebody_asks(): void
    {
        $source = $this->watchedSource();
        $this->asked($source)->assertStatus(202);
        $this->asked($source)->assertStatus(422)->assertJsonPath('problems', ['it_is_being_read']);

        $this->travel(1)->minutes();
        $this->lookAt($source, self::page('Article 1', 'Nothing is asked for in this place.'));
        $this->asked($source)->assertStatus(422)->assertJsonPath('problems', ['it_was_just_read']);
        Queue::assertPushed(CheckLegalSource::class, 1);

        $this->travel(ReadOnRequest::MINUTES_BETWEEN + 1)->minutes();
        $this->asked($source)->assertStatus(202);
    }
}
