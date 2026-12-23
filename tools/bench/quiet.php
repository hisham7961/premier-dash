<?php

declare(strict_types=1);

/**
 * From here on this process tells nobody anything, gives no other process work and waits for no statement
 * without end. Required after the platform has started and before it asks the database anything, by the
 * scripts that ask it something.
 *
 * What is measured can be a copy of a business. That has its people, their telephones and its keys in it,
 * and the workers of the installation would take a job it queued for one of their own.
 */
config([
    'queue.default' => 'sync',
    'mail.default' => 'array',
    'premier.notifications.fcm_enabled' => false,
]);

// Nobody listens there, so a request to another machine ends where it begins.
foreach (['HTTPS_PROXY' => 'http://127.0.0.1:9', 'HTTP_PROXY' => 'http://127.0.0.1:9', 'NO_PROXY' => ''] as $name => $said) {
    putenv("{$name}={$said}");
    $_ENV[$name] = $_SERVER[$name] = $said;
}

// A page that finds no end is named, and the ones after it are still asked. PATIENCE is in seconds, and
// how many they are is what this file answers.
$patience = max(1, (int) (getenv('PATIENCE') ?: 120));
putenv("PGOPTIONS=-c statement_timeout={$patience}s");

return $patience;
