<?php

declare(strict_types=1);

namespace App\Jobs\Contracts;

/**
 * A job that works on somebody's legal file.
 *
 * It goes on the queue of its own that the legal supervisor reads, so a long evaluation never stands in
 * front of a sync, a notice or a file somebody waits for. It says how often it is tried, how long it
 * waits between two attempts and how long it may take, and when it gives up it says so on the record it
 * was working on. That it gave up is counted, and an operator is told.
 */
interface LegalWork {}
