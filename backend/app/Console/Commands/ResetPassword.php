<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\PasswordPolicy;
use App\Domain\Access\SignedInDevices;
use App\Domain\Access\Vouching;
use App\Models\AdvisorAccountEvent;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

use function Laravel\Prompts\password as promptPassword;

/**
 * Set an account's password from the server console.
 *
 * The password is typed into a hidden prompt and never appears as an argument, so it stays out
 * of the shell history, the process list and any transcript of the session. Every other session
 * for that account is revoked, because a password change that leaves the old sessions alive
 * does not actually end anyone's access.
 */
final class ResetPassword extends Command
{
    protected $signature = 'premier:reset-password {--email= : The account to reset}';

    protected $description = 'Set a password for an account, with a hidden prompt, and revoke its other sessions';

    public function handle(AuditLogger $audit, Vouching $vouching): int
    {
        // Either identifier. An account created from the admin screen may have a username and
        // no address at all, and this command is the shell-side answer to a forgotten password,
        // so looking only in `email` would have been unable to reach exactly the accounts the
        // owner now creates most often. The option keeps its name so existing runbooks and shell
        // history still work.
        $identifier = $this->option('email') ?: $this->ask('Email address or username');
        $identifier = User::normaliseIdentifier((string) $identifier);

        $user = User::query()
            ->withTrashed()
            ->where(fn ($query) => $query->where('email', $identifier)->orWhere('username', $identifier))
            ->first();

        if ($user === null) {
            $this->error("No account found for {$identifier}.");

            return self::FAILURE;
        }

        if ($user->trashed()) {
            $this->warn('This account is deactivated. Restore it before setting a password.');

            return self::FAILURE;
        }

        $this->line("Account: <info>{$user->name}</info> <{$user->signInLabel()}>".($user->is_owner ? ' (owner)' : ''));

        $plain = promptPassword(label: 'New password', required: true);
        $again = promptPassword(label: 'Confirm password', required: true);

        if (! hash_equals($plain, $again)) {
            $this->error('The two passwords do not match. Nothing was changed.');

            return self::FAILURE;
        }

        // The one stored policy, the same one the admin screen and the change-password endpoint
        // read. The rules were written out here as a fourth copy of `Password::min(14)->...`, so
        // an owner who had relaxed the policy could still not set the password he had just been
        // told was acceptable — and this command is how he recovers an account that has no
        // e-mail address to reset through. {@see PasswordPolicy} for what ships and why.
        $validator = Validator::make(
            ['password' => $plain],
            ['password' => PasswordPolicy::current()->rules()],
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->get('password') as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        $user->givePassword(Hash::make($plain), $user);
        $user->failed_login_count = 0;
        $user->locked_until = null;
        $user->save();

        $revoked = SignedInDevices::end($user);

        // Overwrite the copy we hold before it can linger in a dump or a crash report.
        $plain = str_repeat("\0", strlen($plain));
        $again = str_repeat("\0", strlen($again));
        unset($plain, $again);

        $audit->log('auth.password_reset_by_console', $user, context: [
            'sessions_revoked' => $revoked,
            'source' => 'console',
        ], actor: $user);

        // Whoever typed it here knows it, and is not the adviser whose account it is.
        if ($user->isFromOutside()) {
            $vouching->changed($user, AdvisorAccountEvent::PASSWORD, null);
        }

        $this->newLine();
        $this->info('Password set.');
        $this->line("Sessions revoked: {$revoked}. Every device will have to sign in again.");

        if ($user->hasTwoFactorEnabled()) {
            $this->line('Two-factor authentication is still enabled and unchanged.');
        }

        return self::SUCCESS;
    }
}
