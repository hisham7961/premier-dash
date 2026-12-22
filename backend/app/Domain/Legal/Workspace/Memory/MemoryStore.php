<?php

declare(strict_types=1);

namespace App\Domain\Legal\Workspace\Memory;

use App\Models\LegalEntity;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * One store that already exists, read as part of a legal entity's history.
 *
 * Nothing is copied out of it. It says which of its records belong to the entity and on what day each
 * one falls, and it is asked again, for the reader who is asking now, before any of them is shown.
 */
interface MemoryStore
{
    public const CONSULTATION = 'consultation';

    public const LETTER = 'letter';

    public const DECISION = 'decision';

    public const FILING = 'filing';

    public const PAPER = 'paper';

    public const REVIEW = 'review';

    /** One of the words above, which is what the history is narrowed by. */
    public function kind(): string;

    /**
     * What happened, by its name, with the records it happened to.
     *
     * Each query gives `id`, `day`, `moment` and `stated`: the day by the entity's own clock, when it
     * was written here, and whether the day is the record's own or only the day it was put here. It
     * leaves in whatever the reader has lost since, so that its place in the line can be kept.
     *
     * @return array<string, Builder<covariant \Illuminate\Database\Eloquent\Model>>
     */
    public function events(LegalEntity $entity, User $reader, string $zone): array;

    /**
     * These records as this reader may have them today. One that is missing from the answer is one
     * they may no longer see.
     *
     * @param  list<int>  $ids
     * @return array<int, array{title: ?array{en: string, ar: string}, detail: ?array{en: string, ar: string}, state: ?array{code: string, en: string, ar: string}, by: ?string, href: ?string, masked: bool}>
     */
    public function read(string $event, array $ids, LegalEntity $entity, User $reader): array;
}
