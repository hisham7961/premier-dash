<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Insights\Watch;

/** A detector that is told what stands of its earlier answers before it is asked again. */
interface KnowsWhatStands
{
    public function knowing(WhatStands $its): static;
}
