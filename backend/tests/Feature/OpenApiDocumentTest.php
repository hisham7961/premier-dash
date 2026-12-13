<?php

declare(strict_types=1);

namespace Tests\Feature;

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

        // If this list ever grows, something was exposed. The document is derived from the
        // router, so this is a genuine check on the application and not just on the file.
        self::assertSame(
            ['/api/v1/auth/login', '/api/v1/auth/login/two-factor'],
            $public,
        );
    }
}
