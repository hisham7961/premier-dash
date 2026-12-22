<?php

declare(strict_types=1);

/**
 * Sign-in messages.
 *
 * `failed` is deliberately the same sentence for an unknown address and a wrong password,
 * so the endpoint cannot be asked which addresses have accounts. `disabled` is only ever
 * reached by someone who already supplied the right password, so naming the real reason
 * tells them nothing they did not already know — and saves them retyping a password that
 * was never the problem.
 */
return [
    'failed' => 'These credentials do not match our records.',
    'password' => 'The provided password is incorrect.',
    'throttle' => 'Too many login attempts. Please try again in :seconds seconds.',
    'disabled' => 'This account has been deactivated. Contact the administrator.',

    /*
     * V4-OPS. One sentence for every federated refusal but the lockout, because the reasons are
     * told apart in the audit log and must not be told apart here: "no account is linked to that
     * Google account" is a membership oracle, and its absence says one is. `throttle_generic`
     * exists because the federated path has no seconds to quote — it never read the password, so
     * it never learned how long the lockout has left.
     */
    'federated_failed' => 'Could not sign in with that account. Sign in with your password, or ask the administrator to link it.',
    'federated_link_failed' => 'That account could not be linked.',
    'federated_link_missing' => 'There is no such link on this account.',
    'throttle_generic' => 'Too many login attempts. Please try again later.',
];
