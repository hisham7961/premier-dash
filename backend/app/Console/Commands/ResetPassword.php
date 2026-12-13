<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Access\AuditLogger;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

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

    public function handle(AuditLogger $audit): int
    {
        $email = $this->option('email') ?: $this->ask('Email address');
        $email = mb_strtolower(trim((string) $email));

        $user = User::query()->withTrashed()->where('email', $email)->first();

        if ($user === null) {
            $this->error("No account found for {$email}.");

            return self::FAILURE;
        }

        if ($user->trashed()) {
            $this->warn('This account is deactivated. Restore it before setting a password.');

            return self::FAILURE;
        }

        $this->line("Account: <info>{$user->name}</info> <{$user->email}>".($user->is_owner ? ' (owner)' : ''));

        $plain = promptPassword(label: 'New password', required: true);
        $again = promptPassword(label: 'Confirm password', required: true);

        if (! hash_equals($plain, $again)) {
            $this->error('The two passwords do not match. Nothing was changed.');

            return self::FAILURE;
        }

        // Strength is checked locally. Deliberately not ->uncompromised(): that calls an external
        // breach API which this deployment may not reach, and which fails open when unreachable —
        // a check that silently passes is worse than no check at all.
        $validator = Validator::make(
            ['password' => $plain],
            ['password' => [Password::min(14)->letters()->mixedCase()->numbers()->symbols()]],
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->get('password') as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        $revoked = $user->tokens()->count();

        $user->password = $plain;
        $user->password_changed_at = CarbonImmutable::now();
        $user->must_change_password = false;
        $user->failed_login_count = 0;
        $user->locked_until = null;
        $user->save();

        $user->tokens()->delete();

        // Overwrite the copy we hold before it can linger in a dump or a crash report.
        $plain = str_repeat("\0", strlen($plain));
        $again = str_repeat("\0", strlen($again));
        unset($plain, $again);

        $audit->log('auth.password_reset_by_console', $user, context: [
            'sessions_revoked' => $revoked,
            'source' => 'console',
        ], actor: $user);

        $this->newLine();
        $this->info('Password set.');
        $this->line("Sessions revoked: {$revoked}. Every device will have to sign in again.");

        if ($user->hasTwoFactorEnabled()) {
            $this->line('Two-factor authentication is still enabled and unchanged.');
        }

        return self::SUCCESS;
    }
}
