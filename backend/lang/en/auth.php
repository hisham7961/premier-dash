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

    'attempt_expired' => 'This sign-in attempt has expired. Please sign in again.',
    'attempt_over' => 'This sign-in attempt is no longer valid. Please sign in again.',
    'code_missing' => 'Enter the code from your authenticator app.',
    'code_used_before' => 'That code was used a moment ago. Wait for the next one.',
    'code_wrong' => 'That code is not correct.',
    'code_wrong_at_setup' => 'That code is not correct. Check your authenticator and try again.',
    'password_same' => 'Choose a password you have not used here before.',
    'password_wrong' => 'That password is not correct.',
    'recovery_code_wrong' => 'That recovery code is not correct.',
    'too_many_codes' => 'Too many incorrect codes. Please sign in again.',
];
