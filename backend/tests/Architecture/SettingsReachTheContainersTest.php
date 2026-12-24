<?php

declare(strict_types=1);

namespace Tests\Architecture;

use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** What the platform asks its settings file for can be set where it runs, and the examples name what there is. */
final class SettingsReachTheContainersTest extends TestCase
{
    /** What a container has no use for, and why. */
    private const NOT_FOR_A_CONTAINER = [
        'APP_SUPPORTED_LOCALES' => 'the languages are those of the pages in the image',
        'EXPORT_DISK' => 'the volume of the containers is the one place both the pages and the workers see',
        'AI_ATTACHMENT_DISK' => 'the same',
        'EXPORT_QUEUE' => 'the lanes of the workers are written in the image',
        'AI_BREAKER_ENABLED' => 'it is turned off for looking for a fault on a development machine',
    ];

    #[Test]
    public function every_setting_of_the_platform_is_handed_to_the_containers_or_says_why_not(): void
    {
        $compose = $this->file('infrastructure/docker-compose.prod.yml');
        $application = explode("\nx-app-base:", explode("\nx-app-settings:", $compose)[1])[0];
        $nowhere = [];

        foreach ([...$this->asked('premier.php'), 'OUTGOING_PROXY'] as $setting) {
            if (preg_match("/^(?! *#).*\\b{$setting}\\b/m", $application) !== 1) {
                $nowhere[] = $setting;
            }
        }

        self::assertEqualsCanonicalizing(array_keys(self::NOT_FOR_A_CONTAINER), $nowhere);
    }

    #[Test]
    public function every_setting_for_reading_the_public_web_stands_in_both_examples_with_the_number_it_has(): void
    {
        $settings = array_values(array_filter($this->asked('premier.php'), static fn (string $one): bool => str_starts_with($one, 'RESEARCH_')));
        self::assertGreaterThan(12, count($settings));

        foreach (['backend/.env.example' => '', 'infrastructure/.env.prod.example' => '#'] as $example => $mark) {
            $text = $this->file($example);

            foreach ($settings as $setting) {
                self::assertSame(1, preg_match("/^{$mark}{$setting}=(.*)$/m", $text, $said), "{$setting} in {$example}");

                if (preg_match("/env\\('{$setting}', ([0-9_]+)\\)/", $this->file('backend/config/premier.php'), $number) === 1) {
                    self::assertSame(str_replace('_', '', $number[1]), $said[1], "{$setting} in {$example}");
                }
            }
        }
    }

    #[Test]
    public function the_guide_for_this_release_names_every_setting_and_every_lane_it_brought(): void
    {
        $guide = $this->file('docs/v5/UPGRADE.md');

        foreach ($this->asked('premier.php') as $setting) {
            if (str_starts_with($setting, 'RESEARCH_')) {
                self::assertStringContainsString("`{$setting}`", $guide);
            }
        }

        foreach (['`strategy`', '`research`', '`browser`', 'premier:strategy-turns', 'premier:research-upkeep'] as $one) {
            self::assertStringContainsString($one, $guide);
        }
    }

    /** @return list<string> */
    private function asked(string $config): array
    {
        preg_match_all("/env\\('([A-Z0-9_]+)'/", $this->file('backend/config/'.$config), $found);

        return array_values(array_unique($found[1]));
    }

    private function file(string $path): string
    {
        return (string) file_get_contents(base_path('../'.$path));
    }
}
