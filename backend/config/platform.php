<?php

declare(strict_types=1);

/*
 * Platform operations.
 *
 * Everything the owner configures — which outside services are connected, what may be sent to them —
 * lives in the database, because they configure it from the dashboard and a value they can change
 * must not require a deploy. What is HERE is what the deployment knows and the owner does not: which
 * build is running, and the ceilings that stop a burst of faults from becoming its own incident.
 */
return [
    /*
     * The build this process is running, stamped by the deployment.
     *
     * Read from the environment rather than from git: a container does not carry a `.git`, and the
     * error capturer runs inside an exception handler where shelling out to find a commit is the
     * last thing that should happen. A release that is absent is honest — the explorer says "not
     * recorded" rather than guessing — but a deployment that sets it lets the owner answer "did we
     * break this on Tuesday" without reading a log.
     */
    'release' => env('PLATFORM_RELEASE'),

    'errors' => [
        /*
         * How many events to keep per fault group.
         *
         * The GROUP keeps its count for ever; the individual occurrences are pruned. A fault that
         * fires a million times does not need a million rows to be understood — the first few and
         * the most recent few answer every question anybody asks of it — and keeping them all is
         * how an error store becomes the biggest table in the database and then the reason the
         * platform is slow.
         */
        'events_per_group' => (int) env('PLATFORM_ERROR_EVENTS_PER_GROUP', 50),

        /*
         * How long a resolved or ignored group's events are kept.
         *
         * Separate from the above because a quiet group's occurrences are the first thing worth
         * dropping and the last thing anybody reads.
         */
        'quiet_group_event_days' => (int) env('PLATFORM_ERROR_QUIET_DAYS', 30),
    ],
];
