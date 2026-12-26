<?php

declare(strict_types=1);

namespace Tests\Architecture;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

/** There is one client of providers, three who may use it and nobody who hands a question to it from an address of ours. */
final class ConnectReachesOnlyThroughTheGateTest extends TestCase
{
    #[Test]
    public function only_one_file_can_reach_out(): void
    {
        $found = [];

        foreach (self::files(['Domain/Connect', 'Domain/Enterprise', 'Domain/Fabric']) as $path => $code) {
            if (preg_match('/\b(?:Http::|Guzzle|curl_|fsockopen|stream_socket_client|stream_context_create|SoapClient|PublicRequest|ssh2_|ftp_|proc_open|shell_exec|popen|file_get_contents\(\s*[\'"]https?:)/', $code) === 1) {
                $found[] = $path;
            }
        }

        self::assertSame(['Domain/Connect/Way/Line.php'], $found);
    }

    #[Test]
    public function the_line_is_held_by_the_gate_and_by_the_exchange_of_rights(): void
    {
        $holds = [];

        foreach (self::files(['']) as $path => $code) {
            if (preg_match('/\bLine \$|Way\\\\Line\b|\bLine::class/', $code) === 1 && str_contains($path, 'Connect')) {
                $holds[] = $path;
            }
        }

        self::assertSame(['Domain/Connect/Way/Gate.php', 'Domain/Connect/Way/Signing.php'], $holds);
    }

    /** A right is got from a provider inside a question, and otherwise only by the gate. */
    #[Test]
    public function a_right_is_exchanged_by_the_gate_alone(): void
    {
        $asks = [];

        foreach (self::files(['Domain/Connect']) as $path => $code) {
            if (preg_match('/signing->(?:exchange|on)\(/', $code) === 1) {
                $asks[] = $path;
            }
        }

        self::assertSame(['Domain/Connect/Way/Gate.php'], $asks);
    }

    /** What asks a provider runs in the queue or from the desk of an account, never out of an answer, a skill or a page. */
    #[Test]
    public function nobody_at_an_address_a_tool_or_a_skill_holds_the_gate(): void
    {
        foreach (self::files(['']) as $path => $code) {
            if (! str_starts_with($path, 'Domain/Connect/') && ! str_starts_with($path, 'Providers/Enterprise/')) {
                self::assertStringNotContainsString('AsksAProvider', $code, $path);
                self::assertStringNotContainsString('Connect\\Way\\', $code, $path);
            }
        }
    }

    /** Neither a dataset nor a class for one provider can bring its own way to ask. */
    #[Test]
    public function what_changes_something_is_nowhere_in_the_words_of_the_connectors(): void
    {
        foreach (self::files(['Domain/Connect']) as $path => $code) {
            self::assertDoesNotMatchRegularExpression('/->(?:put|patch|delete)\(\s*[\'"]https?:/i', $code, $path);
        }

        foreach (glob(dirname(__DIR__, 2).'/resources/connect/*.php') ?: [] as $file) {
            self::assertDoesNotMatchRegularExpression('/\bmutation\b\s*[({\w]|\'(?:PUT|PATCH|DELETE)\'/i', (string) file_get_contents($file), basename($file));
        }
    }

    /**
     * @param  list<string>  $folders
     * @return array<string, string> without remarks
     */
    private static function files(array $folders): array
    {
        $app = dirname(__DIR__, 2).'/app';
        $files = [];

        foreach ((new Finder)->files()->name('*.php')->in(array_map(static fn (string $one): string => rtrim("{$app}/{$one}", '/'), $folders)) as $file) {
            $path = substr($file->getPathname(), strlen($app) + 1);
            $files[$path] = (string) preg_replace('~/\*[\s\S]*?\*/|^\s*//[^\n]*$~m', '', $file->getContents());
        }

        ksort($files);

        return $files;
    }
}
