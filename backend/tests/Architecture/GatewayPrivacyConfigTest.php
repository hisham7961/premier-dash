<?php

declare(strict_types=1);

namespace Tests\Architecture;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The two gateway settings that keep questions and answers out of a second database.
 *
 * Premier's own code is careful: no prompt and no answer is ever logged in
 * `app/Domain/Ai/Gateway/`, and the request carries no owner, company or address. But the
 * gateway sitting between Premier and a provider keeps its own records, and by default those
 * records include the text of every request. Two lines in `infrastructure/litellm/config.yaml`
 * turn that off.
 *
 * Until this file existed, `grep -rn turn_off_message_logging` over the whole repository
 * returned exactly one hit: the config line itself. Nothing asserted it, nothing documented it,
 * and the setting most likely to be lost in a merge or a version bump was the one with no
 * guard at all. A privacy property that rests on a single unreferenced line of YAML is a
 * property until somebody tidies the file.
 *
 * What this test can and cannot do is worth being plain about. It checks that the committed
 * configuration still carries both settings and still sets them the safe way. It cannot check
 * that a running LiteLLM honours them, which needs a live gateway this environment does not
 * have — that half stays recorded as a limitation rather than quietly implied to be covered.
 */
final class GatewayPrivacyConfigTest extends TestCase
{
    private const CONFIG = __DIR__.'/../../../infrastructure/litellm/config.yaml';

    #[Test]
    public function the_gateway_config_is_where_the_repository_says_it_is(): void
    {
        self::assertFileExists(
            self::CONFIG,
            'the gateway configuration moved; the privacy settings it carries need a guard wherever it went',
        );
    }

    #[Test]
    public function prompts_and_completions_are_kept_out_of_the_gateway_s_records(): void
    {
        self::assertMatchesRegularExpression(
            '/^\s*turn_off_message_logging:\s*true\s*$/m',
            self::config(),
            'the gateway would keep a second copy of every question and every answer',
        );
    }

    #[Test]
    public function verbose_logging_is_off_because_it_prints_request_bodies(): void
    {
        self::assertMatchesRegularExpression(
            '/^\s*set_verbose:\s*false\s*$/m',
            self::config(),
            'verbose output prints request bodies, which here are business figures',
        );
    }

    /**
     * Neither setting may be left to an environment variable.
     *
     * `turn_off_message_logging: ${SOMETHING}` would satisfy a grep and a careless reader while
     * defaulting to logging everything on any deployment that forgot to set it.
     */
    #[Test]
    public function neither_setting_is_deferred_to_an_environment_variable(): void
    {
        $offenders = [];

        foreach (['turn_off_message_logging', 'set_verbose'] as $key) {
            if (preg_match('/^\s*'.$key.':\s*(.+)$/m', self::config(), $found) !== 1) {
                $offenders[] = "{$key} is absent";

                continue;
            }

            $value = trim($found[1]);

            if (! in_array($value, ['true', 'false'], true)) {
                $offenders[] = "{$key} is '{$value}', not a literal";
            }
        }

        self::assertSame([], $offenders);
    }

    private static function config(): string
    {
        return (string) file_get_contents(self::CONFIG);
    }
}
