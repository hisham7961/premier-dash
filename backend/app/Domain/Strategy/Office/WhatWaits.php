<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Office;

use App\Domain\Strategy\Contracts\SaysWhatWaits;
use App\Domain\Strategy\Contracts\Waiting;
use App\Domain\Strategy\Profile\Knowledge;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Throwable;

/** What waits for one reader just now, over every part, the most pressing first. It is asked and never kept. */
final readonly class WhatWaits
{
    /** @param  iterable<SaysWhatWaits>  $parts */
    public function __construct(private iterable $parts) {}

    /** @return array{0: list<Waiting>, 1: int} and how many parts could not say */
    public function of(Knowledge $who, User $reader): array
    {
        $all = [];
        $failed = 0;

        foreach ($this->parts as $part) {
            try {
                foreach (DB::transaction(static fn (): array => $part->waiting($who->company, $reader)) as $one) {
                    $all[$one->kind.':'.$one->recordId] = $one;
                }
            } catch (Throwable $e) {
                report($e);
                $failed++;
            }
        }

        usort($all, static fn (Waiting $a, Waiting $b): int => [! $a->isTheirs, BriefMaker::rank($a->severity), $a->dueOn ?? '9999', $a->since, $a->kind, $a->recordId]
            <=> [! $b->isTheirs, BriefMaker::rank($b->severity), $b->dueOn ?? '9999', $b->since, $b->kind, $b->recordId]);

        return [$all, $failed];
    }
}
