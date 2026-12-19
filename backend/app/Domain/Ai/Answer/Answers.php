<?php

declare(strict_types=1);

namespace App\Domain\Ai\Answer;

use App\Domain\Access\CompanyContext;
use App\Domain\Ai\Chat\AskedAbout;
use App\Models\AiAttachment;
use App\Models\User;

/**
 * One question in, one `Answer` out.
 *
 * The seam between the conversation store and the engine that fills it. `Answerer` is the only
 * implementation that talks to a model, and it stays `final` because nothing should inherit
 * twelve ordered steps and override step seven. Everything that needs an answer depends on this
 * instead — which is also what lets the HTTP tests exercise the surface around the engine
 * without a gateway, a budget or a model in sight.
 */
interface Answers
{
    /**
     * @param  list<array{role: string, content: string, identities?: list<array{kind: string, id: int|string, name: ?string}>}>  $history
     * @param  list<AiAttachment>  $attachments  files this question carries, already
     *                                           checked for ownership and scope
     * @param  ?AskedAbout  $about  the screen the question came from, already resolved and
     *                              re-authorised against this reader
     */
    public function answer(
        User $user,
        CompanyContext $companies,
        string $question,
        array $history = [],
        string $locale = 'en',
        string $profileKey = 'chat',
        array $attachments = [],
        ?AskedAbout $about = null,
    ): Answer;
}
