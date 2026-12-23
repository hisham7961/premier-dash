<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Access\Recovery\RecoveryTerms;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Letting somebody back into their account made no way round the second factor.
 *
 * The behaviour is walked in `RecoveryDoorsTest`. This reads the code, because the next way round would
 * be new code: a second place where a session begins, a column that excuses somebody, a command that
 * finishes a recovery, or a person acting as another.
 */
final class NoWayRoundTheSecondFactorTest extends TestCase
{
    use RefreshDatabase;

    private const WHERE_A_SESSION_BEGINS = 'app/Http/Controllers/Api/V1/Auth/LoginController.php';

    /** Who hands somebody on to it, each after the second factor was asked about. */
    private const LEADS_TO_IT = [
        'app/Http/Controllers/Api/V1/Auth/FederatedSignInController.php',
        'app/Http/Controllers/Api/V1/Auth/LoginController.php',
        'app/Http/Controllers/Api/V1/Auth/TwoFactorChallengeController.php',
    ];

    private const LOOKS_AT_A_CODE = 'app/Domain/Access/SecondFactorCheck.php';

    /** The only code that takes the second factor off an account, or puts another in its place. */
    private const CHANGES_IT = [
        'app/Domain/Access/Recovery/RecoveryUse.php',
        'app/Domain/Access/TwoFactor.php',
    ];

    /** @var array<string, array<string, string>> */
    private static array $read = [];

    #[Test]
    public function a_session_begins_in_one_place_and_only_after_the_second_factor_was_asked_about(): void
    {
        self::assertSame([self::WHERE_A_SESSION_BEGINS], $this->filesWith('/->createToken\(/'));
        self::assertSame(self::LEADS_TO_IT, $this->filesWith('/->issueToken\(/'));

        // Nobody is signed in by being named.
        self::assertSame([], $this->filesWith('/\b(?:loginUsingId|onceUsingId|actingAs)\(|\bAuth::(?:login|setUser)\(|auth\(\)->(?:login|setUser)\(/'));

        $source = $this->code('app/Http/Controllers/Api/V1/Auth/LoginController.php');
        $asks = strpos($source, '$user->hasTwoFactorEnabled()');
        self::assertNotFalse($asks);
        self::assertLessThan(strpos($source, 'return $this->issueToken('), $asks, 'the password alone signs somebody in');

        $federated = $this->code('app/Domain/Access/FederatedSignIn.php').$this->code('app/Http/Controllers/Api/V1/Auth/FederatedSignInController.php');
        self::assertStringContainsString('hasTwoFactorEnabled()', $federated, 'a provider signs somebody in without the second factor');

        $challenge = $this->code('app/Http/Controllers/Api/V1/Auth/TwoFactorChallengeController.php');
        $looks = strpos($challenge, '$this->codes->whyNot(');
        self::assertNotFalse($looks);
        self::assertLessThan(strpos($challenge, '->issueToken('), $looks, 'the code is not looked at first');
        self::assertLessThan($looks, strpos($challenge, '->assertNotLocked('), 'a locked account has its code looked at');
    }

    /**
     * A door that looks at a code by itself would neither count a wrong one nor use a right one up. The
     * two that do are setting up an authenticator, which is somebody's new one and opens nothing yet.
     */
    #[Test]
    public function a_code_is_looked_at_in_one_place_which_counts_it(): void
    {
        self::assertSame([self::LOOKS_AT_A_CODE], $this->filesWith('/->consumeRecoveryCode\(/'));
        self::assertSame([
            'app/Domain/Access/Recovery/RecoveryUse.php',
            self::LOOKS_AT_A_CODE,
            'app/Domain/Access/TwoFactor.php',
        ], $this->filesWith('/(?:twoFactor|this)->verify\(\s*(?:\(string\)\s*)?\$\w+(?:->\w+)?,\s*(?:\(string\)\s*)?\$code/'));
        self::assertSame(1, preg_match_all('/->verify\(/', $this->code('app/Domain/Access/Recovery/RecoveryUse.php')));
        self::assertStringContainsString('->verify((string) $recovery->new_secret', $this->code('app/Domain/Access/Recovery/RecoveryUse.php'));
    }

    #[Test]
    public function a_recovery_signs_nobody_in_and_leaves_no_account_without_a_second_factor(): void
    {
        foreach ($this->files('app') as $path => $code) {
            if (preg_match('/recover/i', $path) !== 1) {
                continue;
            }

            self::assertDoesNotMatchRegularExpression('/createToken|issueToken|->disable\(|two_factor_confirmed_at\'\s*=>\s*null|two_factor_secret\'\s*=>\s*null/', $code, $path);
        }

        // The model says what kind of value it is, which changes nothing.
        self::assertSame(self::CHANGES_IT, $this->filesWith("/'two_factor_confirmed_at'\\s*=>\\s*+(?!'datetime')/"));
    }

    /**
     * Whether two accounts are two people rests on who knows a password, so there is one way of writing
     * one, and it asks for that.
     */
    #[Test]
    public function a_password_is_written_in_one_place_which_says_who_knows_it(): void
    {
        self::assertSame(['app/Models/User.php'], $this->filesWith("/'password_set_by'\\s*=>|->password_set_by\\s*=[^=]/"));
        self::assertSame([], $this->filesWith("/->password\\s*=[^=]|'password'\\s*=>\\s*(?:Hash::|bcrypt\\()/"));
    }

    /** No column, setting or list says of anybody that they need none. */
    #[Test]
    public function nothing_excuses_anybody(): void
    {
        $excuses = '/exempt|bypass|excus|skip|waive|master|universal|impersonat/i';

        self::assertSame([], preg_grep($excuses, Schema::getColumnListing('users')) ?: []);
        self::assertSame([], preg_grep($excuses, Schema::getColumnListing('account_recoveries')) ?: []);
        self::assertDoesNotMatchRegularExpression('/bypass|exempt|impersonat|master_?password/i', $this->code('app/Domain/Access/TwoFactorPolicy.php').$this->code('app/Models/User.php'));
        self::assertSame([], $this->filesWith('/impersonat|master_?password|universal_?password/i'));

        self::assertContains('two_factor_secret', (new User)->getHidden());
        self::assertGreaterThan(0, RecoveryTerms::LEAST_WAIT);
    }

    /** The server's own console ends a forgotten one. Nothing there opens one, agrees to one or finishes one. */
    #[Test]
    public function no_command_and_no_job_lets_anybody_in(): void
    {
        $touching = array_filter(
            [...$this->files('app/Console'), ...$this->files('app/Jobs')],
            static fn (string $code): bool => str_contains($code, 'Access\\Recovery\\'),
        );

        self::assertSame(['app/Console/Commands/ExpireAccountRecoveries.php', 'app/Jobs/ExpireAccountRecovery.php'], array_keys($touching));

        foreach ($touching as $path => $code) {
            self::assertDoesNotMatchRegularExpression('/->(?:open|approve|answer|makeLink|begin|finish)\(/', $code, $path);
        }

        self::assertSame(['app/Http/Controllers/Api/V1/Auth/RecoveryController.php'], array_values(array_diff(
            $this->filesWith('/\bRecoveryUse \$/'), ['app/Domain/Access/Recovery/RecoveryUse.php'],
        )));
    }

    /** @return list<string> */
    private function filesWith(string $pattern): array
    {
        return array_keys(array_filter($this->files('app'), static fn (string $code): bool => preg_match($pattern, $code) === 1));
    }

    private function code(string $path): string
    {
        return $this->files('app')[$path] ?? self::fail("{$path} is not there any more");
    }

    /** @return array<string, string> path => what it says, without its comments */
    private function files(string $folder): array
    {
        if (isset(self::$read[$folder])) {
            return self::$read[$folder];
        }

        $found = [];

        /** @var \SplFileInfo $file */
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path($folder), \FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() === 'php') {
                $found[str_replace(base_path().'/', '', $file->getPathname())] = implode('', array_map(
                    static fn (\PhpToken $token): string => $token->is([T_COMMENT, T_DOC_COMMENT]) ? '' : $token->text,
                    \PhpToken::tokenize((string) file_get_contents($file->getPathname())),
                ));
            }
        }

        ksort($found);

        return self::$read[$folder] = $found;
    }
}
