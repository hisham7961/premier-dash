<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Notifications\Channels\ChannelRegistry;
use App\Domain\Notifications\Channels\Channels;
use App\Domain\Notifications\Channels\InAppChannel;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Tests\TestCase;

/**
 * The list of channels is written once.
 *
 * It used to be written in five places, two of them validating a rule and three reading it back. A
 * list in two places is a channel one of them accepts and the other drops.
 */
final class NotificationChannelVocabularyTest extends TestCase
{
    #[Test]
    public function the_channel_words_appear_in_one_file_and_both_readers_use_it(): void
    {
        $found = [];

        /** @var SplFileInfo $file */
        foreach (new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator(app_path(), RecursiveDirectoryIterator::SKIP_DOTS),
        ) as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }

            $source = (string) file_get_contents($file->getPathname());

            // Two channel words within one array literal: a list, whatever order it is in.
            $list = preg_match('/\[[^\]]*[\'"](in_app|push|email|whatsapp)[\'"]\s*,[^\]]*[\'"](in_app|push|email|whatsapp)[\'"]/', $source) === 1;

            if ($list) {
                $found[] = $file->getFilename();
            }
        }

        self::assertSame([], $found, 'A second list of channels: '.implode(', ', $found));

        foreach (['Domain/Notifications/RuleResolver.php', 'Http/Controllers/Api/V1/NotificationRuleController.php'] as $reader) {
            self::assertStringContainsString('Channels::ALL', (string) file_get_contents(app_path($reader)), $reader);
        }
    }

    #[Test]
    public function every_channel_has_something_behind_it_and_the_registry_refuses_to_exist_without(): void
    {
        self::assertCount(count(Channels::ALL), app(ChannelRegistry::class)->describe());

        $this->expectException(InvalidArgumentException::class);

        new ChannelRegistry(new InAppChannel);
    }

    #[Test]
    public function a_channel_that_cannot_carry_anything_says_why_in_both_languages(): void
    {
        foreach (app(ChannelRegistry::class)->describe() as $channel) {
            if ($channel['available']) {
                self::assertNull($channel['reason'], $channel['key']);

                continue;
            }

            self::assertNotSame('', (string) $channel['reason'], $channel['key']);
            self::assertMatchesRegularExpression('/\p{Arabic}/u', (string) $channel['reason_ar'], $channel['key']);
        }
    }
}
