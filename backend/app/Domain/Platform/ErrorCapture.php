<?php

declare(strict_types=1);

namespace App\Domain\Platform;

use App\Models\PlatformErrorEvent;
use App\Models\PlatformErrorGroup;
use App\Models\PlatformIntegration;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Writes a fault into this platform's own store — V4-OPS.
 *
 * Everything that reaches here has already been through {@see ErrorScrubber}, or goes through it on
 * the way in. Nothing is written as it arrived.
 *
 * ## Capturing must never be the thing that breaks
 *
 * A capturer that throws inside an exception handler turns one fault into two and loses the first.
 * Every public method here swallows its own failures: if the store cannot be written, the original
 * exception still reaches the handler and the log, and the explorer is missing a row — which is a
 * worse explorer and not a worse platform. The one thing that must not happen is a 500 whose cause
 * is the code that was meant to record 500s.
 *
 * ## Counting without reading
 *
 * A fault that fires a thousand times in a minute must not become a thousand read-modify-writes on
 * one row. The group is upserted and the counters are moved with SQL expressions, inside one
 * statement, so concurrent captures of the same fault do not lose each other's increments — which a
 * fetch, `$group->occurrences++`, save would, and would do so precisely during the incident when
 * the count matters most.
 *
 * ## Who is affected is counted from the events
 *
 * `affected_users` is recomputed from the distinct users on the group's events rather than
 * incremented, because a person who hits the same fault forty times must count once. Forty
 * occurrences by one person and forty by forty people are different problems with the same
 * occurrence count, and the second is the one that needs somebody tonight.
 */
final class ErrorCapture
{
    public function __construct(private readonly ErrorScrubber $scrubber) {}

    /**
     * Record a thrown exception.
     *
     * @param  array<string, mixed>  $context
     */
    public function exception(
        Throwable $e,
        string $surface = 'api',
        ?User $user = null,
        ?int $companyId = null,
        array $context = [],
    ): ?PlatformErrorGroup {
        try {
            $frames = $e->getTrace();
            $topFrame = $this->scrubber->topApplicationFrame($frames);

            return $this->record(
                surface: $surface,
                kind: $e::class,
                /*
                 * @redaction-exempt `record()` scrubs this before it is stored or grouped, and
                 * does so unconditionally — see the comment on `$title` there, which explains why
                 * the scrubber runs even when nothing is being forwarded anywhere.
                 *
                 * Scrubbing here instead would scrub it twice and, worse, would mean the
                 * fingerprint was built on a differently-scrubbed string than the title, which is
                 * how one fault becomes two groups.
                 *
                 * The invariant that justifies this exemption is tested rather than asserted:
                 * `ErrorCaptureTest::a_thrown_exceptions_own_message_is_scrubbed_before_it_is_stored`
                 * throws a message carrying a host, an invoice reference, an amount and an address,
                 * and fails if any of them reaches the stored row.
                 *
                 * @redaction-exempt scrubbed in `record()`; proven by the test named above
                 */
                message: $e->getMessage(),
                topFrame: $topFrame,
                user: $user,
                companyId: $companyId,
                context: [
                    'trace' => $this->scrubber->trace($frames),
                    'at' => $this->scrubber->text(
                        str_replace(base_path().'/', '', $e->getFile()).':'.$e->getLine(),
                    ),
                ] + $this->scrubber->payload($context),
            );
        } catch (Throwable) {
            /*
             * Deliberately silent. A capturer that throws inside an exception handler turns one
             * fault into two and loses the first; the original exception is already on its way to
             * the handler and the log, and a missing row makes a worse explorer, not a worse
             * platform.
             */
            return null;
        }
    }

    /**
     * Record a fault a client reported.
     *
     * The handset and the browser cannot be trusted to have scrubbed anything — a client is code
     * this platform ships but not code it controls at runtime, and a report arriving over HTTP is
     * a payload anybody with a token can shape. So the message is scrubbed here regardless of what
     * the client did, and the trace lines are capped and scrubbed as text.
     *
     * @param  list<string>  $trace
     * @param  array<string, mixed>  $context
     */
    public function fromClient(
        string $surface,
        string $kind,
        string $message,
        array $trace = [],
        ?User $user = null,
        ?int $companyId = null,
        ?string $release = null,
        ?string $route = null,
        array $context = [],
    ): ?PlatformErrorGroup {
        try {
            $lines = [];

            foreach (array_slice($trace, 0, 30) as $line) {
                if (is_string($line) && trim($line) !== '') {
                    $lines[] = $this->scrubber->text(mb_substr(trim($line), 0, 300));
                }
            }

            return $this->record(
                surface: in_array($surface, PlatformErrorGroup::SURFACES, true) ? $surface : 'web',

                // Capped, because `kind` is a 160-character column and a client sending a 4 KB
                // "class name" is a client whose write would fail rather than be truncated.
                kind: mb_substr($this->scrubber->text($kind), 0, 160),
                message: $message,
                topFrame: $lines[0] ?? null,
                user: $user,
                companyId: $companyId,
                release: $release,
                route: $route === null ? null : mb_substr($this->scrubber->text($route), 0, 255),
                context: ['trace' => $lines, 'reported_by_client' => true]
                    + $this->scrubber->payload($context),
            );
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * The one write.
     *
     * @param  array<string, mixed>  $context
     */
    private function record(
        string $surface,
        string $kind,
        string $message,
        ?string $topFrame,
        ?User $user = null,
        ?int $companyId = null,
        ?string $release = null,
        ?string $route = null,
        ?string $method = null,
        ?int $status = null,
        array $context = [],
    ): ?PlatformErrorGroup {
        $policy = PlatformIntegration::liveSentry();

        $scrubMoney = $policy?->mayShare('scrub_money') ?? true;
        $scrubHostnames = $policy?->mayShare('scrub_hostnames') ?? true;

        /*
         * The title is the scrubbed message, and it is what the fingerprint is built on. Scrubbing
         * before grouping is what makes `no row for id 4821` and `... id 5190` one fault instead of
         * two — the privacy rule and the grouping rule are the same rule here, which is why the
         * scrubber is not optional even when nothing is being forwarded.
         */
        $title = $this->scrubber->text($message, $scrubMoney, $scrubHostnames);
        $title = $title === '' ? '(no message)' : mb_substr($title, 0, 1000);

        $fingerprint = $this->scrubber->fingerprint($surface, $kind, $message, $topFrame);
        $now = CarbonImmutable::now();
        $release ??= $this->release();

        return DB::transaction(function () use (
            $fingerprint, $surface, $kind, $title, $topFrame, $now, $release,
            $user, $companyId, $route, $method, $status, $context,
        ): PlatformErrorGroup {
            /*
             * One statement. A fault firing a thousand times in a minute must not become a thousand
             * read-modify-writes on one row, and two concurrent captures of the same fault must not
             * lose each other's increments — which a fetch, increment, save would, precisely during
             * the incident when the count matters most.
             */
            DB::table('platform_error_groups')->upsert(
                [[
                    'fingerprint' => $fingerprint,
                    'surface' => $surface,
                    'kind' => $kind,
                    'title' => $title,
                    'top_frame' => $topFrame === null ? null : mb_substr($topFrame, 0, 512),
                    'occurrences' => 1,
                    'first_seen_at' => $now,
                    'last_seen_at' => $now,
                    'first_seen_release' => $release,
                    'last_seen_release' => $release,
                    'affected_users' => 0,
                    'state' => PlatformErrorGroup::OPEN,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]],
                ['fingerprint'],
                [
                    'occurrences' => DB::raw('platform_error_groups.occurrences + 1'),
                    'last_seen_at' => DB::raw('EXCLUDED.last_seen_at'),

                    /*
                     * The LAST release moves and the first does not. "Which deploy introduced this"
                     * is answered by the first, and an upsert that overwrote it would answer every
                     * such question with "the one running now".
                     */
                    'last_seen_release' => DB::raw('EXCLUDED.last_seen_release'),

                    // The title and the top frame are refreshed because a scrubber improvement or a
                    // line move should not leave a group describing itself the old way for ever.
                    'title' => DB::raw('EXCLUDED.title'),
                    'top_frame' => DB::raw('EXCLUDED.top_frame'),
                    'updated_at' => DB::raw('EXCLUDED.updated_at'),
                ],
            );

            /** @var PlatformErrorGroup $group */
            $group = PlatformErrorGroup::query()->where('fingerprint', $fingerprint)->firstOrFail();

            PlatformErrorEvent::query()->create([
                'platform_error_group_id' => $group->id,
                'occurred_at' => $now,
                'release' => $release,

                /*
                 * Who hit it is recorded HERE and forwarded nowhere unless the owner allows it.
                 * The explorer is inside the platform, so naming the person is how a fault becomes
                 * "ask them what they were doing" rather than a mystery; sending that name outside
                 * is a different decision, and it has its own switch.
                 */
                'user_id' => $user?->id,
                'company_id' => $companyId,
                'route' => $route,
                'method' => $method,
                'status' => $status,
                'context' => $context,
                'created_at' => $now,
            ]);

            /*
             * Recomputed, not incremented: a person who hits the same fault forty times counts
             * once. Forty occurrences by one person and forty by forty people are different
             * problems with the same occurrence count, and the second needs somebody tonight.
             */
            $distinct = (int) PlatformErrorEvent::query()
                ->where('platform_error_group_id', $group->id)
                ->whereNotNull('user_id')
                ->distinct()
                ->count('user_id');

            if ($distinct !== (int) $group->affected_users) {
                $group->forceFill(['affected_users' => $distinct])->save();
            }

            return $group->refresh();
        });
    }

    /**
     * Which release this is, as the deployment told us.
     *
     * Read from configuration rather than from git: a container does not carry a `.git`, and a
     * capturer that shelled out to find a commit would be doing so inside an exception handler.
     */
    private function release(): ?string
    {
        $release = config('platform.release');

        return is_string($release) && trim($release) !== '' ? mb_substr(trim($release), 0, 64) : null;
    }
}
