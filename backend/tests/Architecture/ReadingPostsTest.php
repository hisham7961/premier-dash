<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Connect\Manifest\Manifest;
use App\Domain\Connect\Manifest\ManifestCheck;
use App\Domain\Connect\Manifest\ShippedManifests;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Some providers are asked by POST and change nothing by it. Each such question says so with the address of the
 * documentation, and its address ends in a word for reading or stands by name in `ManifestCheck::READING_POSTS`.
 */
final class ReadingPostsTest extends TestCase
{
    #[Test]
    public function every_question_by_post_is_proven_to_read(): void
    {
        $named = [];

        foreach ([...(new ShippedManifests(resource_path('connect')))->all(), ...(new ShippedManifests(base_path('tests/Fixtures/connect/_shape')))->all()] as $told) {
            $manifest = Manifest::of($told);

            foreach ($manifest->asks as $of => $asked) {
                self::assertContains($asked->method, ['GET', 'POST'], "{$manifest->key} {$of}");

                if ($asked->method === 'POST') {
                    self::assertMatchesRegularExpression('~https://[a-z0-9.-]+/~', self::reasonOf($told, (string) $of), "{$manifest->key} {$of}");
                    $named[] = "{$manifest->key} {$asked->path}";
                }

                if ($asked->isGraph()) {
                    self::assertTrue(ManifestCheck::onlyReads((string) $asked->body['query']), "{$manifest->key} {$of}");
                }
            }
        }

        // Whoever names a path for a right by hand shows that it stands in a manifest, and why.
        foreach (ManifestCheck::EXCHANGES as $provider => $paths) {
            foreach ($paths as $path => $why) {
                self::assertSame($path, (require resource_path("connect/{$provider}.php"))['auth']['ask']['path']);
                self::assertMatchesRegularExpression('~https://[a-z0-9.-]+/~', $why, $path);
            }
        }

        // One that is named by hand and asked by nobody has no reason to stand there.
        self::assertNotSame([], $named, 'the invented ones ask by POST too');

        foreach (ManifestCheck::READING_POSTS as $provider => $paths) {
            foreach ($paths as $path => $why) {
                self::assertContains("{$provider} {$path}", $named);
                self::assertGreaterThan(30, mb_strlen($why), $path);
            }
        }
    }

    /** @param  array<string, mixed>  $told */
    private static function reasonOf(array $told, string $of): string
    {
        // A part of a dataset is a question like the dataset's own, and those beside it say theirs under `ask`.
        [$dataset, $part] = explode('.', $of, 2) + [1 => null];
        $set = $told['datasets'][$dataset] ?? null;
        $ask = match (true) {
            $of === 'probe' => $told['probe'],
            $of === 'granted' => $told['auth']['granted'],
            $of === 'sources' => $told['sources']['list']['ask'],
            $part === null => $set['ask'],
            $part === 'one' => $set['one'],
            default => $set['then'][$part] ?? $set['beside'][$part] ?? $set['parts'][$part] ?? $set['report']['asks'][$part] ?? $set['made'][$part],
        };

        return (string) ($ask['reading'] ?? $ask['ask']['reading'] ?? '');
    }
}
