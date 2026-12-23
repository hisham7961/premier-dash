<?php

declare(strict_types=1);

/**
 * From here on this process tells nobody anything and gives no other process work. Required after the
 * platform has started, by the scripts that ask it something.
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
