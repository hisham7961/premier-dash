<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Access\PasswordPolicy;
use App\Domain\Access\Roles;
use App\Models\Company;
use App\Models\Role;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

/**
 * Creates the owner account.
 *
 * There is no default account and no default password anywhere in this repository. The
 * password is read from a hidden prompt, never from an argument, and the account is
 * created with two-factor authentication unconfirmed so that it must be set up on first
 * sign-in.
 */
class CreateOwner extends Command
{
    protected $signature = 'premier:create-owner
                            {--email= : The owner\'s email address}
                            {--name= : The owner\'s display name}';

    protected $description = 'Create the owner account (password entered at a hidden prompt)';

    public function handle(): int
    {
        if (User::query()->where('is_owner', true)->exists()) {
            $this->error('An owner account already exists. Use the admin panel to add further users.');

            return self::FAILURE;
        }

        $email = (string) ($this->option('email') ?: $this->ask('Owner email address'));
        $name = (string) ($this->option('name') ?: $this->ask('Owner display name'));

        $password = (string) $this->secret('Password (input is hidden)');
        $confirm = (string) $this->secret('Confirm password');

        if ($password !== $confirm) {
            $this->error('The passwords do not match. Nothing was created.');

            return self::FAILURE;
        }

        $validator = Validator::make(
            ['email' => $email, 'name' => $name, 'password' => $password],
            [
                'email' => ['required', 'email:rfc', 'max:255', 'unique:users,email'],
                'name' => ['required', 'string', 'min:2', 'max:120'],
                // The one stored policy, so the first account this installation ever has is
                // held to the same rule as every account created after it. A fifth copy of
                // `Password::min(14)->...` lived here and meant the owner could be refused, at
                // the moment he set his own password, by a rule he had already relaxed.
                'password' => ['required', ...PasswordPolicy::current()->rules()],
            ],
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        $role = Role::query()->where('key', Roles::OWNER)->first();

        if ($role === null) {
            $this->error('The owner role is missing. Run: php artisan premier:upgrade');

            return self::FAILURE;
        }

        // Typed at the server's own keyboard, so nobody on the platform is named beside the password.
        $user = (new User)->givePassword(Hash::make($password), null)->fill([
            'name' => $name,
            'email' => $email,
            'is_owner' => true,
            'role_id' => $role->id,
            'locale' => config('app.locale', 'ar'),
            'timezone' => config('premier.business_timezone', 'Asia/Kuwait'),
            'reporting_currency' => config('premier.default_reporting_currency', 'KWD'),
            'theme' => 'system',
            'email_verified_at' => now(),
        ]);
        $user->save();

        $password = str_repeat("\0", strlen($password));
        unset($password, $confirm);

        // The owner sees every company. New companies are granted on discovery.
        $companyIds = Company::query()->pluck('id')->all();

        if ($companyIds !== []) {
            $user->companies()->sync($companyIds);
        }

        Log::channel('security')->info('owner.created', ['user_id' => $user->id]);

        $this->newLine();
        $this->info("Owner account created for {$user->email}.");
        $this->line('Companies granted: '.(count($companyIds) ?: 'none yet — run a sync, then grant access in the admin panel'));
        $this->newLine();
        $this->warn('Set up two-factor authentication on first sign-in. Until then this account is protected by a password alone.');

        return self::SUCCESS;
    }
}
