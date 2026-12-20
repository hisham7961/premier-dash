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
];
