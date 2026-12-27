<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The published contract must match the server.
 *
 * A specification that has drifted is worse than none: a client is written against it, the
 * mismatch is discovered in production, and nobody can tell which side is wrong. This test is
 * the thing that makes the document trustworthy — it fails when a route is added, a permission
 * changes, or the committed file is stale.
 */
final class OpenApiDocumentTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function the_committed_document_matches_the_current_routes(): void
    {
        $exitCode = Artisan::call('premier:openapi', ['--check' => true]);

        self::assertSame(
            0,
            $exitCode,
            "docs/openapi.json is out of date. Run: php artisan premier:openapi\n".Artisan::output(),
        );
    }

    /**
     * Every enumerated query value in the document is a value the server accepts.
     *
     * `range` was published as `type: string` with an enum of 0, 1, 2 … on every analytics
     * endpoint, because the generator called `array_keys()` on a list. A client generated
     * from that document could not name a single range the server would take, and a contract
     * validator would have rejected every real request.
     */
    #[Test]
    public function an_enumerated_query_value_is_one_the_server_accepts(): void
    {
        $document = json_decode(
            (string) file_get_contents(base_path('../docs/openapi.json')),
            associative: true,
        );

        $checked = 0;

        foreach ($document['paths'] as $path => $operations) {
            foreach ($operations as $operation) {
                foreach ($operation['parameters'] ?? [] as $parameter) {
                    $enum = $parameter['schema']['enum'] ?? null;

                    if ($enum === null) {
                        continue;
                    }

                    $checked++;

                    foreach ($enum as $value) {
                        self::assertIsString(
                            $value,
                            $path.' declares '.$parameter['name'].' as a string and enumerates a '
                                .get_debug_type($value).'.',
                        );
                    }

                    if ($parameter['name'] === 'range') {
                        self::assertContains('last_30_days', $enum, $path.' does not offer last_30_days.');
                    }
                }
            }
        }

        self::assertGreaterThan(0, $checked, 'no enumerated parameter was found to check');
    }

    #[Test]
    public function the_meta_every_list_shares_is_described_in_the_document(): void
    {
        // The document used to describe `meta` as "object" and nothing else, so a consumer
        // learned that it exists and not one thing about it (ARC-04). Now it is declared —
        // and a declaration nobody checks drifts, so this compares it against real responses.
        // Keys an endpoint adds for itself are its own business; the ones EVERY list returns
        // are the shared shape, and those have to be in the schema.
        $this->seedPermissions();
        $this->seedCompanies();
        $user = $this->userWithEverything();

        $metas = [];

        foreach (['/api/v1/orders', '/api/v1/invoices', '/api/v1/products'] as $path) {
            $response = $this->actingAs($user)->getJson($path);
            $response->assertOk();

            $meta = $response->json('meta');
            self::assertIsArray($meta, "{$path} returned no meta");
            $metas[$path] = array_keys($meta);
        }

        $shared = array_values(array_intersect(...array_values($metas)));
        self::assertNotEmpty($shared, 'the list endpoints share no meta at all');

        $declared = array_keys($this->document()['components']['schemas']['Meta']['properties']);
        $undocumented = array_values(array_diff($shared, $declared));

        self::assertSame([], $undocumented, sprintf(
            'every list returns %s and the Meta schema does not mention %s',
            implode(', ', $shared),
            implode(', ', $undocumented),
        ));
    }

    #[Test]
    public function a_real_metric_carries_only_the_fields_the_document_declares(): void
    {
        $this->seedPermissions();
        $this->seedCompanies();

        $response = $this->actingAs($this->userWithEverything())->getJson('/api/v1/dashboard');
        $response->assertOk();

        $declared = array_keys($this->document()['components']['schemas']['Metric']['properties']);

        $seen = [];
        $walk = function (mixed $node) use (&$walk, &$seen): void {
            if (! is_array($node)) {
                return;
            }

            // A metric is the thing with a `state` of its own.
            if (isset($node['state']) && is_string($node['state']) && array_key_exists('value', $node)) {
                $seen = array_unique([...$seen, ...array_keys($node)]);

                return;
            }

            foreach ($node as $child) {
                $walk($child);
            }
        };
        $walk($response->json('data'));

        self::assertNotEmpty($seen, 'the dashboard returned no metric to check the schema against');
        self::assertSame([], array_values(array_diff($seen, $declared)), sprintf(
            'a metric carries %s; the Metric schema declares %s',
            implode(', ', $seen),
            implode(', ', $declared),
        ));
    }

    /**
     * @return array<string, mixed>
     */
    private function document(): array
    {
        $raw = file_get_contents(base_path('../docs/openapi.json'));
        self::assertIsString($raw, 'docs/openapi.json is unreadable');

        $document = json_decode($raw, true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($document);

        return $document;
    }

    #[Test]
    public function every_route_carries_a_written_description(): void
    {
        // The generator exits non-zero when a route has no prose, so generating into a scratch
        // path is how we find out. A blank summary in a shipped spec looks documented.
        $scratch = sys_get_temp_dir().'/openapi-coverage-'.getmypid().'.json';

        $exitCode = Artisan::call('premier:openapi', ['--output' => $scratch]);

        @unlink($scratch);

        self::assertSame(0, $exitCode, Artisan::output());
    }

    #[Test]
    public function only_the_sign_in_endpoints_are_reachable_without_a_token(): void
    {
        $document = json_decode(
            (string) file_get_contents(base_path('../docs/openapi.json')),
            associative: true,
        );

        $public = [];

        foreach ($document['paths'] as $path => $operations) {
            foreach ($operations as $operation) {
                if (($operation['security'] ?? null) === []) {
                    $public[] = $path;
                }
            }
        }

        sort($public);

        /*
         * If this list ever grows, something was exposed. The document is derived from the
         * router, so this is a genuine check on the application and not just on the file.
         *
         * `login/federated` is the third, added by OPS5, and it belongs here for the reason the
         * other two do: somebody signing in has no token yet. It is not a weaker door — it
         * verifies a provider's signature, resolves only through an existing link, creates no
         * account, and answers the second factor, the deactivation and the lockout gates exactly
         * as the password path does, from the same `throttle:login` bucket so a lockout cannot be
         * waited out by switching endpoints.
         *
         * This test found that route when OPS5 landed, which is the whole point of asserting the
         * list rather than a pattern.
         *
         * The others are for people who have no session to show. Each asks for something one person
         * was given, and never in the address, and a link that does not work gets one answer,
         * whatever is the matter with it.
         *
         * - `invitation`: an adviser somebody let in, with the link they were given, choosing a
         *   password. The account was made before, behind a permission.
         * - `hooks/{door}`: a provider that sends word of something new. The door is a long random name that says whose it
         *   is, nothing is believed without the signature of the provider, and the answer never tells what is there.
         * - `outside/room`: whoever holds the link of one room of papers. It opens that room.
         * - `recovery`: a colleague who lost their phone and their codes, with the link an
         *   administrator gave them. It leads to a new second factor and signs nobody in.
         *   `contest` ends a recovery, and takes what signing in takes.
         */
        self::assertSame(
            [
                '/api/v1/auth/invitation',
                '/api/v1/auth/invitation/look',
                '/api/v1/auth/login',
                '/api/v1/auth/login/federated',
                '/api/v1/auth/login/two-factor',
                '/api/v1/auth/recovery/begin',
                '/api/v1/auth/recovery/contest',
                '/api/v1/auth/recovery/enrolment',
                '/api/v1/auth/recovery/finish',
                '/api/v1/auth/recovery/look',
                '/api/v1/hooks/{door}',
                '/api/v1/outside/room',
                '/api/v1/outside/room/documents/{document}',
                '/api/v1/outside/room/documents/{document}/copy',
            ],
            $public,
        );
    }
}
